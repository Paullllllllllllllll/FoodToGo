<?php
session_start();
include("conn.php");

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

$message = '';
$error = '';

// Function to restore stock when order is cancelled
function restoreOrderStock($conn, $order_id, $order_items_string = '') {
    if (empty($order_id)) {
        return;
    }
    
    // First, try to get items from order_items table (more reliable)
    $order_items_query = $conn->prepare("SELECT oi.menu_item_id, oi.quantity, mi.name 
                                         FROM order_items oi 
                                         LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id 
                                         WHERE oi.order_id = ?");
    $order_items_query->bind_param("i", $order_id);
    $order_items_query->execute();
    $order_items_result = $order_items_query->get_result();
    
    $items_restored = false;
    
    // If order_items table has data, use it
    if ($order_items_result && $order_items_result->num_rows > 0) {
        while ($order_item = $order_items_result->fetch_assoc()) {
            $item_id = $order_item['menu_item_id'];
            $quantity = (int)$order_item['quantity'];
            $item_name = $order_item['name'] ?? 'Unknown';
            
            if ($item_id && $quantity > 0) {
                // Restore stock (increase by quantity)
                $update_stock = $conn->prepare("UPDATE menu_items SET stocks = stocks + ? WHERE id = ?");
                $update_stock->bind_param("ii", $quantity, $item_id);
                
                if ($update_stock->execute()) {
                    error_log("Stock restored: {$item_name} (+{$quantity})");
                } else {
                    error_log("Failed to restore stock for {$item_name}: " . $update_stock->error);
                }
                $update_stock->close();
                
                // Decrease items_sold (return items to menu)
                $update_sold = $conn->prepare("UPDATE menu_items SET items_sold = GREATEST(COALESCE(items_sold, 0) - ?, 0) WHERE id = ?");
                $update_sold->bind_param("ii", $quantity, $item_id);
                
                if ($update_sold->execute()) {
                    error_log("Items sold decreased: {$item_name} (-{$quantity})");
                } else {
                    error_log("Failed to decrease items_sold for {$item_name}: " . $update_sold->error);
                }
                $update_sold->close();
                
                $items_restored = true;
            }
        }
        $order_items_query->close();
    }
    
    // If order_items table doesn't have data, fallback to parsing order_items string
    if (!$items_restored && !empty($order_items_string)) {
        // Parse order items string (format: "Item Name x2 ₱150.00, Another Item x1 ₱200.00")
        $parts = explode(',', $order_items_string);
        
        foreach ($parts as $part) {
            $part = trim($part);
            // Match pattern: "Item Name x2 ₱150.00"
            if (preg_match('/(.+?) x(\d+) ₱([\d.]+)/', $part, $matches)) {
                $item_name = trim($matches[1]);
                $quantity = (int)$matches[2];
                
                // Find the menu item by name
                $item_query = $conn->prepare("SELECT id, name, stocks FROM menu_items WHERE name = ? LIMIT 1");
                $item_query->bind_param("s", $item_name);
                $item_query->execute();
                $item_result = $item_query->get_result();
                
                if ($item_result && $item_result->num_rows > 0) {
                    $item_data = $item_result->fetch_assoc();
                    $item_id = $item_data['id'];
                    
                    // Restore stock (increase by quantity)
                    $update_stock = $conn->prepare("UPDATE menu_items SET stocks = stocks + ? WHERE id = ?");
                    $update_stock->bind_param("ii", $quantity, $item_id);
                    
                    if ($update_stock->execute()) {
                        error_log("Stock restored: {$item_name} (+{$quantity})");
                    } else {
                        error_log("Failed to restore stock for {$item_name}: " . $update_stock->error);
                    }
                    $update_stock->close();
                    
                    // Decrease items_sold (return items to menu)
                    $update_sold = $conn->prepare("UPDATE menu_items SET items_sold = GREATEST(COALESCE(items_sold, 0) - ?, 0) WHERE id = ?");
                    $update_sold->bind_param("ii", $quantity, $item_id);
                    
                    if ($update_sold->execute()) {
                        error_log("Items sold decreased: {$item_name} (-{$quantity})");
                    } else {
                        error_log("Failed to decrease items_sold for {$item_name}: " . $update_sold->error);
                    }
                    $update_sold->close();
                } else {
                    error_log("Item not found for stock restoration: {$item_name}");
                }
                
                $item_query->close();
            }
        }
    }
}

// Handle cancellation actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['cancellation_id'])) {
    $cancellation_id = intval($_POST['cancellation_id']);
    $action = $_POST['action'];
    $admin_notes = isset($_POST['admin_notes']) ? trim($_POST['admin_notes']) : '';
    $admin_id = isset($_SESSION['currentUser']['id']) ? $_SESSION['currentUser']['id'] : 0;
    
    try {
        if ($action === 'approve') {
            // Update cancellation status to approved
            $stmt = $conn->prepare("UPDATE order_cancellations SET status = 'approved', approved_by = ?, approved_at = NOW(), admin_notes = ? WHERE id = ? AND status = 'pending'");
            $stmt->bind_param("isi", $admin_id, $admin_notes, $cancellation_id);
            
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    // Get order details to restore stock
                    $order_query = $conn->prepare("SELECT o.id, o.order_items FROM orders o JOIN order_cancellations oc ON o.id = oc.order_id WHERE oc.id = ?");
                    $order_query->bind_param("i", $cancellation_id);
                    $order_query->execute();
                    $order_result = $order_query->get_result();
                    
                    if ($order_result->num_rows > 0) {
                        $order_data = $order_result->fetch_assoc();
                        $order_id = $order_data['id'];
                        $order_items = $order_data['order_items'] ?? '';
                        
                        // Restore stock for all items in the order and return items to menu
                        restoreOrderStock($conn, $order_id, $order_items);
                    }
                    $order_query->close();
                    
                    // Update order status to cancelled
                    $update_stmt = $conn->prepare("UPDATE orders o JOIN order_cancellations oc ON o.id = oc.order_id SET o.status = 'cancelled' WHERE oc.id = ?");
                    $update_stmt->bind_param("i", $cancellation_id);
                    $update_stmt->execute();
                    $update_stmt->close();
                    
                    $message = "Cancellation request approved successfully. Items have been returned to the menu (stock restored and items_sold decreased).";
                } else {
                    $error = "Failed to approve cancellation request.";
                }
            } else {
                $error = "Error: " . $conn->error;
            }
            $stmt->close();
            
        }
        
    } catch (Exception $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    if (isset($_POST['selected_cancellations']) && is_array($_POST['selected_cancellations'])) {
        $selected_ids = array_map('intval', $_POST['selected_cancellations']);
        $admin_id = isset($_SESSION['currentUser']['id']) ? $_SESSION['currentUser']['id'] : 0;
        
        if (empty($selected_ids)) {
            $error = "Please select at least one cancellation request.";
        } else {
            try {
                // Build IN clause with sanitized IDs
                $ids_str = implode(',', $selected_ids);
                
                if ($_POST['bulk_action'] === 'approve') {
                    // Get all order items for stock restoration
                    $orders_query = "SELECT o.id, o.order_items FROM orders o JOIN order_cancellations oc ON o.id = oc.order_id WHERE oc.id IN ($ids_str)";
                    $orders_result = $conn->query($orders_query);
                    
                    // Restore stock for each order and return items to menu
                    if ($orders_result) {
                        while ($order_row = $orders_result->fetch_assoc()) {
                            restoreOrderStock($conn, $order_row['id'], $order_row['order_items'] ?? '');
                        }
                    }
                    
                    // Update cancellations
                    $sql = "UPDATE order_cancellations SET status = 'approved', approved_by = $admin_id, approved_at = NOW() WHERE id IN ($ids_str) AND status = 'pending'";
                    if ($conn->query($sql)) {
                        // Update corresponding orders
                        $update_sql = "UPDATE orders o JOIN order_cancellations oc ON o.id = oc.order_id SET o.status = 'cancelled' WHERE oc.id IN ($ids_str)";
                        $conn->query($update_sql);
                        $message = "Bulk approval completed successfully. Items have been returned to the menu (stock restored and items_sold decreased).";
                    } else {
                        $error = "Error: " . $conn->error;
                    }
                    
                }
                
            } catch (Exception $e) {
                $error = "Database error during bulk action: " . $e->getMessage();
            }
        }
    }
}

// Fetch cancellation requests with filtering
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'pending';
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';

$cancellations = [];

try {
    $where_conditions = [];
    $params = [];
    $types = '';
    
    if ($status_filter !== 'all') {
        $where_conditions[] = "oc.status = ?";
        $params[] = $status_filter;
        $types .= 's';
    }
    
    if (!empty($search_term)) {
        // Check if search term is numeric (for order ID search)
        if (is_numeric($search_term)) {
            $where_conditions[] = "(o.id = ? OR u.fullname LIKE ? OR u.email LIKE ?)";
            $params[] = intval($search_term);
            $search_like = "%$search_term%";
            $params[] = $search_like;
            $params[] = $search_like;
            $types .= 'iss';
        } else {
            $where_conditions[] = "(u.fullname LIKE ? OR u.email LIKE ?)";
            $search_like = "%$search_term%";
            $params[] = $search_like;
            $params[] = $search_like;
            $types .= 'ss';
        }
    }
    
    $where_clause = '';
    if (!empty($where_conditions)) {
        $where_clause = "WHERE " . implode(" AND ", $where_conditions);
    }
    
    $sql = "SELECT 
                oc.id,
                oc.order_id,
                o.id as order_number,
                o.total_amount,
                o.order_date,
                u.fullname as customer_name,
                u.email as customer_email,
                oc.reason,
                oc.admin_notes,
                oc.status,
                oc.requested_at,
                oc.approved_at,
                admin_user.fullname as approved_by_name
            FROM order_cancellations oc
            JOIN orders o ON oc.order_id = o.id
            JOIN users u ON o.user_id = u.id
            LEFT JOIN users admin_user ON oc.approved_by = admin_user.id
            $where_clause
            ORDER BY oc.requested_at DESC";
    
    if (!empty($params)) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql);
    }
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            // Calculate subtotal from order items (same as Admin/orders.php)
            $order_items = [];
            $order_id = $row['order_id'];
            
            // First try to get from order_items table
            try {
                $items_sql = "SELECT oi.*, mi.name, mi.price, mi.description, mi.image_url 
                             FROM order_items oi 
                             LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id 
                             WHERE oi.order_id = ?";
                $items_stmt = $conn->prepare($items_sql);
                $items_stmt->bind_param("i", $order_id);
                $items_stmt->execute();
                $items_result = $items_stmt->get_result();

                if ($items_result && $items_result->num_rows > 0) {
                    while ($item = $items_result->fetch_assoc()) {
                        $order_items[] = $item;
                    }
                }
                $items_stmt->close();
            } catch (Exception $e) {
                // Continue to parse from string
            }
            
            // If no items from order_items table, parse from order_items string column
            if (empty($order_items)) {
                $order_sql = "SELECT order_items FROM orders WHERE id = ?";
                $order_stmt = $conn->prepare($order_sql);
                $order_stmt->bind_param("i", $order_id);
                $order_stmt->execute();
                $order_result = $order_stmt->get_result();
                if ($order_row = $order_result->fetch_assoc()) {
                    if (!empty($order_row['order_items'])) {
                        $parsedItems = parseOrderItemsStringForTable($order_row['order_items'], $conn);
                        $order_items = $parsedItems;
                    }
                }
                $order_stmt->close();
            }
            
            // Calculate subtotal from items
            $calculated_subtotal = 0;
            foreach ($order_items as $item) {
                if (isset($item['total_price'])) {
                    $calculated_subtotal += floatval($item['total_price']);
                } elseif (isset($item['price']) && isset($item['quantity'])) {
                    $calculated_subtotal += floatval($item['price']) * intval($item['quantity']);
                } elseif (isset($item['menu_price']) && isset($item['quantity'])) {
                    $calculated_subtotal += floatval($item['menu_price']) * intval($item['quantity']);
                }
            }
            
            // Use calculated subtotal if available, otherwise use database total_amount
            if ($calculated_subtotal > 0) {
                $row['display_total'] = $calculated_subtotal;
            } else {
                $row['display_total'] = floatval($row['total_amount']);
            }
            
            $cancellations[] = $row;
        }
    }
    
    if (isset($stmt)) {
        $stmt->close();
    }
    
} catch (Exception $e) {
    $error = "Failed to fetch cancellation requests: " . $e->getMessage();
    $cancellations = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FoodTogo - Manage Cancellations</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #F25912;
            --primary-light: #FEA405;
            --primary-dark: #D94B0B;
            --primary-bg: linear-gradient(135deg, #FFF5EB 0%, #FEF9F3 50%, #FFF5EB 100%);
            --secondary: #2D3748;
            --accent: #FF9F4D;
            --success: #10B981;
            --warning: #F59E0B;
            --danger: #EF4444;
            --dark: #1F2937;
            --light: #FDF6E3;
            --gray: #6B7280;
            --gray-light: #E5E7EB;
            --border: #E5E7EB;
            --card-shadow: 0 1px 3px rgba(0, 0, 0, 0.05), 0 10px 30px rgba(0, 0, 0, 0.08);
            --card-shadow-hover: 0 4px 6px rgba(0, 0, 0, 0.07), 0 20px 40px rgba(0, 0, 0, 0.12);
            --sidebar-width: 280px;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', 'Segoe UI', -apple-system, BlinkMacSystemFont, 'Roboto', 'Oxygen', 'Ubuntu', 'Cantarell', sans-serif;
        }
        
        body {
            background: var(--primary-bg);
            background-attachment: fixed;
            color: var(--dark);
            display: flex;
            min-height: 100vh;
            overflow-x: hidden;
            position: relative;
        }
        
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: 
                radial-gradient(circle at 20% 50%, rgba(242, 89, 18, 0.05) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(254, 164, 5, 0.05) 0%, transparent 50%);
            pointer-events: none;
            z-index: 0;
        }
        
        /* Sidebar Styles */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 4px 0 20px rgba(0, 0, 0, 0.15);
            z-index: 100;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            backdrop-filter: blur(10px);
        }
        
        .sidebar::-webkit-scrollbar {
            width: 6px;
        }
        
        .sidebar::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.1);
        }
        
        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.3);
            border-radius: 3px;
        }
        
        .sidebar-header {
            padding: 30px 25px;
            background: rgba(0, 0, 0, 0.12);
            border-bottom: 1px solid rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
        }
        
        .sidebar-header h2 {
            font-size: 26px;
            color: white;
            display: flex;
            align-items: center;
            gap: 14px;
            font-weight: 800;
            letter-spacing: -0.5px;
        }
        
        .sidebar-header h2 i {
            color: white;
            background: rgba(255, 255, 255, 0.25);
            width: 45px;
            height: 45px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            transition: all 0.3s ease;
        }
        
        .sidebar-header h2:hover i {
            transform: scale(1.05) rotate(5deg);
            background: rgba(255, 255, 255, 0.35);
        }
        
        .sidebar-menu {
            padding: 25px 0;
        }
        
        .sidebar-menu ul {
            list-style: none;
        }
        
        .sidebar-menu li {
            margin-bottom: 8px;
            padding: 0 15px;
        }
        
        .sidebar-menu a {
            display: flex;
            align-items: center;
            padding: 16px 20px;
            color: rgba(255, 255, 255, 0.95);
            text-decoration: none;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            gap: 16px;
            font-weight: 600;
            border-left: 4px solid transparent;
            border-radius: 12px;
            margin: 0 5px;
            position: relative;
            overflow: hidden;
        }
        
        .sidebar-menu a::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 0;
            height: 100%;
            background: rgba(255, 255, 255, 0.1);
            transition: width 0.3s ease;
            z-index: 0;
        }
        
        .sidebar-menu a:hover::before,
        .sidebar-menu a.active::before {
            width: 100%;
        }
        
        .sidebar-menu a:hover, .sidebar-menu a.active {
            background: rgba(255, 255, 255, 0.18);
            color: white;
            border-left: 4px solid white;
            transform: translateX(5px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .sidebar-menu a span,
        .sidebar-menu a i {
            position: relative;
            z-index: 1;
        }
        
        .sidebar-menu a i {
            width: 22px;
            text-align: center;
            font-size: 19px;
        }
        
        /* Main Content Styles */
        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            margin-left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
        }
        
        .header {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            padding: 25px 35px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 99;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .header-left h1 {
            font-size: 28px;
            color: var(--dark);
            margin-bottom: 6px;
            font-weight: 800;
            letter-spacing: -0.5px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .header-left p {
            color: var(--gray);
            font-size: 14px;
            font-weight: 500;
        }
        
        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 8px 16px;
            background: rgba(242, 89, 18, 0.08);
            border-radius: 50px;
            transition: all 0.3s ease;
        }
        
        .user-info:hover {
            background: rgba(242, 89, 18, 0.12);
            transform: translateY(-2px);
        }
        
        .user-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 19px;
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
            transition: all 0.3s ease;
        }
        
        .user-info:hover .user-avatar {
            transform: scale(1.1) rotate(5deg);
            box-shadow: 0 6px 20px rgba(242, 89, 18, 0.45);
        }
        
        .logout-btn {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border: none;
            padding: 12px 22px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
            position: relative;
            overflow: hidden;
        }
        
        .logout-btn::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }
        
        .logout-btn:hover::before {
            width: 300px;
            height: 300px;
        }
        
        .logout-btn:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(242, 89, 18, 0.45);
        }
        
        .logout-btn span,
        .logout-btn i {
            position: relative;
            z-index: 1;
        }
        
        .content {
            padding: 30px;
            flex: 1;
        }
        
        .alert {
            padding: 18px 24px;
            border-radius: 14px;
            margin-bottom: 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            animation: slideDown 0.4s ease;
        }
        
        @keyframes slideDown {
            from {
                transform: translateY(-10px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .alert-success {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 2px solid rgba(6, 95, 70, 0.2);
        }
        
        .alert-error {
            background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
            color: #991B1B;
            border: 2px solid rgba(153, 27, 27, 0.2);
        }
        
        .card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            margin-bottom: 28px;
            border: 1px solid rgba(255, 255, 255, 0.5);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .card:hover {
            transform: translateY(-4px);
            box-shadow: var(--card-shadow-hover);
            border-color: rgba(242, 89, 18, 0.2);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }
        
        .card-header h2 {
            color: var(--dark);
            font-size: 22px;
            font-weight: 600;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
        }
        
        .form-control {
            width: 100%;
            padding: 14px 18px;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 14px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            font-weight: 500;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(242, 89, 18, 0.15);
            background: white;
            transform: translateY(-1px);
        }
        
        .form-control:hover {
            border-color: rgba(242, 89, 18, 0.3);
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 14px 24px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: none;
            cursor: pointer;
            font-size: 14px;
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
            position: relative;
            overflow: hidden;
        }
        
        .btn::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }
        
        .btn:hover::before {
            width: 300px;
            height: 300px;
        }
        
        .btn:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(242, 89, 18, 0.45);
        }
        
        .btn span,
        .btn i {
            position: relative;
            z-index: 1;
        }
        
        .btn-success {
            background: linear-gradient(135deg, var(--success) 0%, #059669 100%);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.35);
        }
        
        .btn-success:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.45);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, var(--danger) 0%, #DC2626 100%);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.35);
        }
        
        .btn-danger:hover {
            background: linear-gradient(135deg, #DC2626 0%, #B91C1C 100%);
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.45);
        }
        
        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
            box-shadow: none;
        }
        
        .btn-outline:hover {
            background: var(--primary);
            color: white;
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
        }
        
        .btn-sm {
            padding: 8px 14px;
            font-size: 13px;
        }
        
        .btn-info {
            background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
            box-shadow: 0 2px 5px rgba(23, 162, 184, 0.3);
        }
        
        .btn-info:hover {
            background: linear-gradient(135deg, #138496 0%, #17a2b8 100%);
            box-shadow: 0 4px 8px rgba(23, 162, 184, 0.4);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            box-shadow: 0 2px 5px rgba(242, 89, 18, 0.3);
        }
        
        .btn-primary:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            box-shadow: 0 4px 8px rgba(242, 89, 18, 0.4);
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        .data-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .data-table th {
            text-align: left;
            padding: 18px 16px;
            background: linear-gradient(135deg, #f8f9fa 0%, #f1f3f5 100%);
            border-bottom: 2px solid var(--border);
            color: var(--dark);
            font-weight: 700;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .data-table th:first-child {
            border-top-left-radius: 12px;
        }
        
        .data-table th:last-child {
            border-top-right-radius: 12px;
        }
        
        .data-table td {
            padding: 18px 16px;
            border-bottom: 1px solid var(--border);
            transition: all 0.2s ease;
        }
        
        .data-table tr {
            transition: all 0.2s ease;
        }
        
        .data-table tr:last-child td:first-child {
            border-bottom-left-radius: 12px;
        }
        
        .data-table tr:last-child td:last-child {
            border-bottom-right-radius: 12px;
        }
        
        .data-table tr:hover {
            background: linear-gradient(90deg, rgba(242, 89, 18, 0.05) 0%, transparent 100%);
            transform: scale(1.01);
        }
        
        .badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.3px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .badge:hover {
            transform: scale(1.05);
        }
        
        .badge-warning {
            background: linear-gradient(135deg, #FEF3C7 0%, #FDE68A 100%);
            color: #92400E;
            border: 1px solid rgba(146, 64, 14, 0.2);
        }
        
        .badge-success {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 1px solid rgba(6, 95, 70, 0.2);
        }
        
        .badge-danger {
            background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
            color: #991B1B;
            border: 1px solid rgba(153, 27, 27, 0.2);
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .modal-content {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 24px;
            padding: 28px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.5);
            animation: slideUp 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        @keyframes slideUp {
            from {
                transform: translateY(30px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .modal-content::-webkit-scrollbar {
            width: 8px;
        }
        
        .modal-content::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.05);
            border-radius: 4px;
        }
        
        .modal-content::-webkit-scrollbar-thumb {
            background: rgba(242, 89, 18, 0.3);
            border-radius: 4px;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding-bottom: 18px;
            border-bottom: 2px solid var(--border);
        }
        
        .modal-header h3 {
            color: var(--dark);
            font-size: 22px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }
        
        .close-modal {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: var(--gray);
            padding: 8px;
            transition: all 0.3s ease;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .close-modal:hover {
            background: rgba(242, 89, 18, 0.1);
            color: var(--dark);
            transform: rotate(90deg) scale(1.1);
        }
        
        .modal-footer {
            display: flex;
            gap: 10px;
            margin-top: 20px;
            justify-content: flex-end;
        }
        
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: var(--gray);
        }
        
        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            color: var(--gray-light);
        }
        
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
            }
            
            .sidebar-header span, .sidebar-menu span {
                display: none;
            }
            
            .main-content {
                margin-left: 70px;
                width: calc(100% - 70px);
            }
        }
        
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .action-buttons {
                flex-direction: column;
                align-items: stretch;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2><i class="fas fa-utensils"></i> <span>FOOD-2-GO!</span></h2>
        </div>
        <div class="sidebar-menu">
            <ul>
                <li><a href="dashboard.php"><i class="fas fa-home"></i> <span>Dashboard</span></a></li>
                <li><a href="orders.php"><i class="fas fa-shopping-cart"></i> <span>Orders</span></a></li>
                <li><a href="orderhistory.php"><i class="fas fa-history"></i> <span>Order History</span></a></li>
                <li><a href="MenuManage.php"><i class="fas fa-utensils"></i> <span>Menu</span></a></li>
                <li><a href="ManageUsers.php"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
                <li><a href="ManageDelivery.php"><i class="fas fa-truck"></i> <span>Manage Delivery</span></a></li>
                <li><a href="manage_cancellation.php" class="active"><i class="fas fa-ban"></i> <span>Manage Cancellations</span></a></li>
            </ul>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <h1>Manage Cancellations</h1>
                <p>Review and manage order cancellation requests</p>
            </div>
            <div class="header-right">
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['currentUser']['email'], 0, 1)); ?></div>
                    <span><?php echo htmlspecialchars($_SESSION['currentUser']['email']); ?></span>
                </div>
                <a href="logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <div class="content">
            <?php if ($message): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <!-- Filters and Search -->
            <div class="card">
                <div class="card-header">
                    <h2>Filters</h2>
                </div>
                <form method="GET" style="display: grid; grid-template-columns: 1fr 2fr auto; gap: 15px; align-items: end;">
                    <div class="form-group">
                        <label for="status">Status Filter</label>
                        <select name="status" id="status" class="form-control">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="search">Search</label>
                        <input type="text" name="search" id="search" class="form-control" 
                               placeholder="Search by order ID, customer name or email..." 
                               value="<?php echo htmlspecialchars($search_term); ?>">
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn">Apply Filters</button>
                        <a href="manage_cancellation.php" class="btn btn-outline">Reset</a>
                    </div>
                </form>
            </div>
            
            <!-- Bulk Actions -->
            <?php if (!empty($cancellations) && $status_filter === 'pending'): ?>
            <div class="card">
                <form method="POST" id="bulkForm">
                    <div class="form-group">
                        <label for="bulk_action">Bulk Actions</label>
                        <select name="bulk_action" id="bulk_action" class="form-control" onchange="confirmBulkAction()" style="max-width: 300px;">
                            <option value="">Select Action</option>
                            <option value="approve">Approve Selected</option>
                        </select>
                    </div>
            <?php endif; ?>
            
            <!-- Cancellations List -->
            <div class="card">
                <div class="card-header">
                    <h2>Cancellation Requests</h2>
                    <button type="button" class="btn btn-primary" onclick="window.location.reload();">
                        <i class="fas fa-sync-alt"></i>
                        Refresh Data
                    </button>
                </div>
                <div style="padding: 0 28px;">
                    <!-- Action Buttons Container -->
                    <div class="action-buttons">
                    </div>
                </div>
                <?php if (empty($cancellations)): ?>
                    <div class="empty-state">
                        <i class="fas fa-ban"></i>
                        <h3>No cancellation requests found</h3>
                        <p>There are no cancellation requests matching your criteria.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <?php if ($status_filter === 'pending'): ?>
                                    <th style="width: 50px;">
                                        <input type="checkbox" id="selectAll" onclick="toggleSelectAll()">
                                    </th>
                                    <?php endif; ?>
                                    <th>Order ID</th>
                                    <th>Customer</th>
                                    <th>Order Date</th>
                                    <th>Amount</th>
                                    <th>Reason</th>
                                    <th>Requested</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($cancellations as $cancellation): ?>
                                <tr>
                                    <?php if ($status_filter === 'pending'): ?>
                                    <td>
                                        <input type="checkbox" name="selected_cancellations[]" 
                                               value="<?php echo $cancellation['id']; ?>" 
                                               class="cancellation-checkbox">
                                    </td>
                                    <?php endif; ?>
                                    <td><strong>#<?php echo str_pad($cancellation['order_id'], 6, '0', STR_PAD_LEFT); ?></strong></td>
                                    <td>
                                        <div><strong><?php echo htmlspecialchars($cancellation['customer_name']); ?></strong></div>
                                        <small style="color: var(--gray);"><?php echo htmlspecialchars($cancellation['customer_email']); ?></small>
                                    </td>
                                    <td><?php echo date('M j, Y', strtotime($cancellation['order_date'])); ?></td>
                                    <td>₱<?php echo number_format($cancellation['display_total'] ?? $cancellation['total_amount'] ?? 0, 2); ?></td>
                                    <td>
                                        <span class="badge badge-warning"><?php echo htmlspecialchars($cancellation['reason']); ?></span>
                                    </td>
                                    <td><?php echo date('M j, Y g:i A', strtotime($cancellation['requested_at'])); ?></td>
                                    <td>
                                        <span class="badge <?php echo $cancellation['status'] === 'pending' ? 'badge-warning' : ($cancellation['status'] === 'approved' ? 'badge-success' : 'badge-danger'); ?>">
                                            <?php echo ucfirst($cancellation['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                                            <button type="button" class="btn btn-sm btn-outline" onclick="showDetails(<?php echo htmlspecialchars(json_encode($cancellation)); ?>)">
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                            
                                            <?php if ($cancellation['status'] === 'pending'): ?>
                                            <button type="button" class="btn btn-sm btn-success" onclick="approveCancellation(<?php echo $cancellation['id']; ?>)">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            
            <?php if (!empty($cancellations) && $status_filter === 'pending'): ?>
                </form>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Action Modal -->
    <div class="modal" id="actionModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Process Cancellation</h3>
                <button type="button" class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <form method="POST" id="actionForm">
                <input type="hidden" name="cancellation_id" id="cancellation_id">
                <input type="hidden" name="action" id="action_type">
                <input type="hidden" name="admin_notes" value="">
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn" id="modalActionButton">Confirm</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Details Modal -->
    <div class="modal" id="detailsModal">
        <div class="modal-content" style="max-width: 700px;">
            <div class="modal-header">
                <h3 id="detailsTitle">Cancellation Details</h3>
                <button type="button" class="close-modal" onclick="closeDetailsModal()">&times;</button>
            </div>
            <div id="detailsContent"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeDetailsModal()">Close</button>
            </div>
        </div>
    </div>
    
    <script>
        function approveCancellation(id) {
            document.getElementById('cancellation_id').value = id;
            document.getElementById('action_type').value = 'approve';
            document.getElementById('modalTitle').textContent = 'Approve Cancellation';
            document.getElementById('modalActionButton').textContent = 'Approve Cancellation';
            document.getElementById('modalActionButton').className = 'btn btn-success';
            document.getElementById('actionModal').style.display = 'flex';
        }
        
        function closeModal() {
            document.getElementById('actionModal').style.display = 'none';
        }
        
        function showDetails(cancellation) {
            const content = `
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div>
                        <h4 style="margin-bottom: 10px; color: var(--dark);">Order Information</h4>
                        <p><strong>Order ID:</strong> #${String(cancellation.order_id).padStart(6, '0')}</p>
                        <p><strong>Order Date:</strong> ${new Date(cancellation.order_date).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })}</p>
                        <p><strong>Total Amount:</strong> ₱${parseFloat(cancellation.display_total || cancellation.total_amount || 0).toFixed(2)}</p>
                    </div>
                    <div>
                        <h4 style="margin-bottom: 10px; color: var(--dark);">Customer Information</h4>
                        <p><strong>Name:</strong> ${cancellation.customer_name}</p>
                        <p><strong>Email:</strong> ${cancellation.customer_email}</p>
                    </div>
                </div>
                <hr style="margin: 20px 0;">
                <div>
                    <h4 style="margin-bottom: 10px; color: var(--dark);">Cancellation Details</h4>
                    <p><strong>Reason:</strong> ${cancellation.reason}</p>
                    <p><strong>Requested At:</strong> ${new Date(cancellation.requested_at).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: 'numeric', hour12: true })}</p>
                        ${cancellation.status !== 'pending' ? `
                        <p><strong>Status:</strong> <span class="badge ${cancellation.status === 'approved' ? 'badge-success' : 'badge-danger'}">${cancellation.status.charAt(0).toUpperCase() + cancellation.status.slice(1)}</span></p>
                        ${cancellation.approved_by_name ? `<p><strong>Processed By:</strong> ${cancellation.approved_by_name}</p>` : ''}
                        ${cancellation.approved_at ? `<p><strong>Processed At:</strong> ${new Date(cancellation.approved_at).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: 'numeric', hour12: true })}</p>` : ''}
                    ` : ''}
                </div>
            `;
            document.getElementById('detailsContent').innerHTML = content;
            document.getElementById('detailsTitle').textContent = `Cancellation Details - Order #${String(cancellation.order_id).padStart(6, '0')}`;
            document.getElementById('detailsModal').style.display = 'flex';
        }
        
        function closeDetailsModal() {
            document.getElementById('detailsModal').style.display = 'none';
        }
        
        function toggleSelectAll() {
            const checkboxes = document.querySelectorAll('.cancellation-checkbox');
            const selectAll = document.getElementById('selectAll');
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
            });
        }
        
        function confirmBulkAction() {
            const bulkAction = document.getElementById('bulk_action');
            const selectedCheckboxes = document.querySelectorAll('.cancellation-checkbox:checked');
            
            if (bulkAction.value && selectedCheckboxes.length > 0) {
                if (confirm(`Are you sure you want to ${bulkAction.value} ${selectedCheckboxes.length} cancellation request(s)?`)) {
                    document.getElementById('bulkForm').submit();
                } else {
                    bulkAction.value = '';
                }
            } else if (bulkAction.value) {
                alert('Please select at least one cancellation request.');
                bulkAction.value = '';
            }
        }
        
        // Close modals when clicking outside
        window.addEventListener('click', function(event) {
            const actionModal = document.getElementById('actionModal');
            const detailsModal = document.getElementById('detailsModal');
            if (event.target === actionModal) {
                closeModal();
            }
            if (event.target === detailsModal) {
                closeDetailsModal();
            }
        });
    </script>
<?php
// Function to parse order items string from database for table display
// Format: "Item Name x2 ₱100.00, Item2 x1 ₱50.00"
function parseOrderItemsStringForTable($orderItemsString, $conn) {
    $items = [];
    if (empty($orderItemsString)) {
        return $items;
    }
    
    // Split by comma to get individual items
    $itemStrings = explode(',', $orderItemsString);
    
    foreach ($itemStrings as $itemString) {
        $itemString = trim($itemString);
        if (empty($itemString)) continue;
        
        // Pattern: "Item Name x2 ₱100.00" or "Item Name x2 ₱100.00" (with or without spaces)
        // Try multiple patterns to handle variations
        $patterns = [
            '/^(.+?)\s+x(\d+)\s+₱([\d,]+\.?\d*)$/',  // Standard: "Item x2 ₱100.00"
            '/^(.+?)\s+x\s*(\d+)\s+₱\s*([\d,]+\.?\d*)$/',  // With extra spaces
            '/^(.+?)\s+x(\d+)\s+P([\d,]+\.?\d*)$/i',  // With P instead of ₱
            '/^(.+?)\s+x(\d+)\s+PHP([\d,]+\.?\d*)$/i',  // With PHP
        ];
        
        $matched = false;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $itemString, $matches)) {
                $totalPrice = (float)str_replace(',', '', $matches[3]);
                $quantity = (int)$matches[2];
                $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                
                $itemName = trim($matches[1]);
                
                // Fetch price from menu_items table to ensure accuracy
                $menu_price = 0;
                if ($conn) {
                    $menu_query = "SELECT price FROM menu_items WHERE name = ? LIMIT 1";
                    $menu_stmt = $conn->prepare($menu_query);
                    if ($menu_stmt) {
                        $menu_stmt->bind_param("s", $itemName);
                        $menu_stmt->execute();
                        $menu_result = $menu_stmt->get_result();
                        
                        if ($menu_result && $menu_result->num_rows > 0) {
                            $menu_data = $menu_result->fetch_assoc();
                            $menu_price = floatval($menu_data['price'] ?? 0);
                        }
                        $menu_stmt->close();
                    }
                }
                
                // Use price from menu_items table if available, otherwise fallback to parsed price
                if ($menu_price > 0) {
                    $unitPrice = $menu_price;
                    $totalPrice = $menu_price * $quantity;
                } else {
                    // Keep the parsed values if menu price not found
                    // $unitPrice and $totalPrice already calculated above
                }
                
                $items[] = [
                    'name' => $itemName,
                    'quantity' => $quantity,
                    'price' => $unitPrice,
                    'menu_price' => $unitPrice,
                    'total_price' => $totalPrice
                ];
                $matched = true;
                break;
            }
        }
        
        // If no pattern matched, try to extract manually
        if (!$matched) {
            // Try to find quantity (x followed by number)
            if (preg_match('/x\s*(\d+)/i', $itemString, $qtyMatch)) {
                $quantity = (int)$qtyMatch[1];
                // Try to find price (₱ or P followed by number)
                if (preg_match('/[₱P]\s*([\d,]+\.?\d*)/i', $itemString, $priceMatch)) {
                    $totalPrice = (float)str_replace(',', '', $priceMatch[1]);
                    $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                    // Extract name (everything before "x")
                    $name = trim(preg_replace('/\s+x\s*\d+.*$/i', '', $itemString));
                    
                    if (!empty($name)) {
                        // Fetch price from menu_items table to ensure accuracy
                        $menu_price = 0;
                        if ($conn) {
                            $menu_query = "SELECT price FROM menu_items WHERE name = ? LIMIT 1";
                            $menu_stmt = $conn->prepare($menu_query);
                            if ($menu_stmt) {
                                $menu_stmt->bind_param("s", $name);
                                $menu_stmt->execute();
                                $menu_result = $menu_stmt->get_result();
                                
                                if ($menu_result && $menu_result->num_rows > 0) {
                                    $menu_data = $menu_result->fetch_assoc();
                                    $menu_price = floatval($menu_data['price'] ?? 0);
                                }
                                $menu_stmt->close();
                            }
                        }
                        
                        // Use price from menu_items table if available, otherwise fallback to parsed price
                        if ($menu_price > 0) {
                            $unitPrice = $menu_price;
                            $totalPrice = $menu_price * $quantity;
                        } else {
                            // Keep the parsed values if menu price not found
                            // $unitPrice and $totalPrice already calculated above
                        }
                        
                        $items[] = [
                            'name' => $name,
                            'quantity' => $quantity,
                            'price' => $unitPrice,
                            'menu_price' => $unitPrice,
                            'total_price' => $totalPrice
                        ];
                    }
                }
            }
        }
    }
    
    return $items;
}
?>
</body>
</html>
