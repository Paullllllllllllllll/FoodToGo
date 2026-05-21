<?php
session_start();
include("conn.php");

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// Initialize variables
$orders = [];
$filtered_orders = [];

try {
    // Fetch all orders with customer information - focus on completed and cancelled orders
    $order_sql = "SELECT o.*, u.fullname as customer_name, u.email as customer_email 
                 FROM orders o 
                 LEFT JOIN users u ON o.user_id = u.id 
                 ORDER BY o.order_date DESC";
    $order_result = $conn->query($order_sql);

    if ($order_result && $order_result->num_rows > 0) {
        while ($order = $order_result->fetch_assoc()) {
            // Get order items for each order
            $order_items = [];
            $items_text = [];
            
            // First try to get from order_items table
            try {
                $items_sql = "SELECT oi.*, mi.name, mi.price, mi.description, mi.image_url 
                             FROM order_items oi 
                             LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id 
                             WHERE oi.order_id = ?";
                $stmt = $conn->prepare($items_sql);
                $stmt->bind_param("i", $order['id']);
                $stmt->execute();
                $items_result = $stmt->get_result();

                if ($items_result && $items_result->num_rows > 0) {
                    while ($item = $items_result->fetch_assoc()) {
                        $order_items[] = $item;
                        $items_text[] = $item['name'] . " (x" . $item['quantity'] . ")";
                    }
                }
                $stmt->close();
            } catch (Exception $e) {
                // Continue to parse from string
            }
            
            // If no items from order_items table, parse from order_items string column
            if (empty($order_items) && !empty($order['order_items'])) {
                $parsedItems = parseOrderItemsStringForTable($order['order_items'], $conn);
                $order_items = $parsedItems;
                foreach ($parsedItems as $item) {
                    $items_text[] = $item['name'] . " (x" . $item['quantity'] . ")";
                }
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
            
            if ($calculated_subtotal > 0) {
                $order['display_total'] = $calculated_subtotal;
            } else {
                $order['display_total'] = floatval($order['total_amount']);
            }
            
            // Add items information to order
            $order['items_list'] = $order_items;
            $order['items_text'] = !empty($items_text) ? implode(", ", $items_text) : "";
            $orders[] = $order;
        }
    }

    // Filter orders based on status - default to showing completed and cancelled
    $status_filter = isset($_GET['status']) ? $_GET['status'] : 'completed';

    if ($status_filter !== 'all') {
        $db_status_filter = convertStatusToDB($status_filter);
        $filtered_orders = array_filter($orders, function ($order) use ($db_status_filter) {
            return strtolower(trim($order['status'])) === strtolower(trim($db_status_filter));
        });
    } else {
        $filtered_orders = $orders;
    }

    // Count orders by status
    $order_counts = [
        'all' => count($orders),
        'completed' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'completed';
        })),
        'cancelled' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'cancelled';
        }))
    ];

} catch (Exception $e) {
    error_log("Database query error: " . $e->getMessage());
    $_SESSION['error_message'] = "Error loading order history: " . $e->getMessage();
}

// Helper function to convert URL status parameters to database ENUM values
function convertStatusToDB($status)
{
    $status_map = [
        'pending' => 'Pending',
        'accepted' => 'Accepted',
        'preparing' => 'Preparing',
        'ready_for_pickup' => 'Ready for Pickup',
        'out_for_delivery' => 'Out for Delivery',
        'picked' => 'picked',
        'cancelled' => 'cancelled',
        'completed' => 'Completed'
    ];

    return isset($status_map[$status]) ? $status_map[$status] : $status;
}

// Function to parse order items string from database for table display
function parseOrderItemsStringForTable($orderItemsString, $conn) {
    $items = [];
    if (empty($orderItemsString)) {
        return $items;
    }
    
    $itemStrings = explode(',', $orderItemsString);
    
    foreach ($itemStrings as $itemString) {
        $itemString = trim($itemString);
        if (empty($itemString)) continue;
        
        $patterns = [
            '/^(.+?)\s+x(\d+)\s+₱([\d,]+\.?\d*)$/',
            '/^(.+?)\s+x\s*(\d+)\s+₱\s*([\d,]+\.?\d*)$/',
            '/^(.+?)\s+x(\d+)\s+P([\d,]+\.?\d*)$/i',
            '/^(.+?)\s+x(\d+)\s+PHP([\d,]+\.?\d*)$/i',
        ];
        
        $matched = false;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $itemString, $matches)) {
                $totalPrice = (float)str_replace(',', '', $matches[3]);
                $quantity = (int)$matches[2];
                $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                
                $itemName = trim($matches[1]);
                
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
                
                if ($menu_price > 0) {
                    $unitPrice = $menu_price;
                    $totalPrice = $menu_price * $quantity;
                }
                
                $items[] = [
                    'name' => $itemName,
                    'quantity' => $quantity,
                    'price' => $unitPrice,
                    'total_price' => $totalPrice
                ];
                $matched = true;
                break;
            }
        }
        
        if (!$matched) {
            if (preg_match('/x\s*(\d+)/i', $itemString, $qtyMatch)) {
                $quantity = (int)$qtyMatch[1];
                if (preg_match('/[₱P]\s*([\d,]+\.?\d*)/i', $itemString, $priceMatch)) {
                    $totalPrice = (float)str_replace(',', '', $priceMatch[1]);
                    $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                    $name = trim(preg_replace('/\s+x\s*\d+.*$/i', '', $itemString));
                    
                    if (!empty($name)) {
                        $items[] = [
                            'name' => $name,
                            'quantity' => $quantity,
                            'price' => $unitPrice,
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

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FoodTogo - Order History</title>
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
            margin: 20px 0;
            border-radius: 14px;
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
        
        .dashboard-title {
            margin-bottom: 30px;
            color: var(--dark);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .dashboard-title h1 {
            font-size: 36px;
            font-weight: 800;
            letter-spacing: -1px;
            background: linear-gradient(135deg, var(--dark) 0%, var(--gray) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .order-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            text-align: center;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-left: 5px solid var(--primary);
        }
        
        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--card-shadow-hover);
            border-color: rgba(242, 89, 18, 0.2);
        }
        
        .stat-card.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
        }
        
        .stat-card.active .stat-value,
        .stat-card.active .stat-label {
            color: white;
        }
        
        .stat-value {
            font-size: 36px;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 8px;
        }
        
        .stat-label {
            font-size: 14px;
            color: var(--gray);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .order-filters {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        
        .filter-btn {
            padding: 12px 20px;
            border: 2px solid var(--border);
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            font-size: 14px;
            font-weight: 600;
            position: relative;
            overflow: hidden;
        }
        
        .filter-btn.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border-color: var(--primary);
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
        }
        
        .filter-btn:hover:not(.active) {
            background: rgba(255, 255, 255, 1);
            border-color: rgba(242, 89, 18, 0.3);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
        
        .orders-table {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: var(--card-shadow);
            margin-bottom: 28px;
            border: 1px solid rgba(255, 255, 255, 0.5);
        }
        
        .table-header {
            display: grid;
            grid-template-columns: 1fr 2fr 1fr 1fr 1fr;
            padding: 20px;
            background: linear-gradient(135deg, #f8f9fa 0%, #f1f3f5 100%);
            border-bottom: 2px solid var(--border);
            font-weight: 700;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--dark);
        }
        
        .order-row {
            display: grid;
            grid-template-columns: 1fr 2fr 1fr 1fr 1fr;
            padding: 20px;
            border-bottom: 1px solid var(--border);
            align-items: center;
            transition: all 0.2s ease;
            cursor: pointer;
        }
        
        .order-row:last-child {
            border-bottom: none;
        }
        
        .order-row:hover {
            background: linear-gradient(90deg, rgba(242, 89, 18, 0.05) 0%, transparent 100%);
            transform: scale(1.01);
        }
        
        .order-id {
            font-weight: 600;
            color: var(--primary);
        }
        
        .order-customer {
            font-weight: 600;
        }
        
        .order-items {
            color: var(--gray);
            font-size: 14px;
        }
        
        .order-total {
            font-weight: 700;
            color: var(--dark);
        }
        
        .order-status {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: capitalize;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            letter-spacing: 0.3px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .status-pending {
            background: linear-gradient(135deg, #FEF3C7 0%, #FDE68A 100%);
            color: #92400E;
            border: 1px solid rgba(146, 64, 14, 0.2);
        }
        
        .status-picked {
            background: linear-gradient(135deg, #E9D5FF 0%, #DDD6FE 100%);
            color: #6B21A8;
            border: 1px solid rgba(107, 33, 168, 0.2);
            font-weight: 700;
        }
        
        .status-preparing {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
            border: 1px solid rgba(30, 64, 175, 0.2);
        }
        
        .status-ready_for_pickup {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 1px solid rgba(6, 95, 70, 0.2);
        }
        
        .status-out_for_delivery {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
            border: 1px solid rgba(30, 64, 175, 0.2);
        }
        
        .status-accepted {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
            border: 1px solid rgba(30, 64, 175, 0.2);
        }
        
        .status-cancelled {
            background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
            color: #991B1B;
            border: 1px solid rgba(153, 27, 27, 0.2);
        }
        
        .status-completed {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 1px solid rgba(6, 95, 70, 0.2);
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
        }
        
        .btn:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(242, 89, 18, 0.45);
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
            padding: 10px 16px;
            font-size: 13px;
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
        
        .empty-state h3 {
            margin-bottom: 10px;
            color: var(--dark);
            font-size: 24px;
        }
        
        .empty-state p {
            font-size: 16px;
        }
        
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
            }
            
            .sidebar-header span, .sidebar-menu a span {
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
            
            .dashboard-title {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .order-filters {
                overflow-x: auto;
                padding-bottom: 10px;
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
                <li><a href="orderhistory.php" class="active"><i class="fas fa-history"></i> <span>Order History</span></a></li>
                <li><a href="MenuManage.php"><i class="fas fa-utensils"></i> <span>Menu</span></a></li>
                <li><a href="ManageUsers.php"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
                <li><a href="ManageDelivery.php"><i class="fas fa-truck"></i> <span>Manage Delivery</span></a></li>
                <li><a href="manage_cancellation.php"><i class="fas fa-ban"></i> <span>Manage Cancellations</span></a></li>
            </ul>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <h1>Order History</h1>
                <p>View completed and cancelled orders</p>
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
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success_message']; ?>
                    <?php unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error_message']; ?>
                    <?php unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>
            
            <div class="dashboard-title">
                <h1>Order History Overview</h1>
                <button class="btn" onclick="window.location.reload();">
                    <i class="fas fa-sync"></i> Refresh
                </button>
            </div>
            
            <div class="order-stats">
                <div class="stat-card <?php echo $status_filter === 'all' ? 'active' : ''; ?>" onclick="filterOrders('all')">
                    <div class="stat-value"><?php echo $order_counts['all']; ?></div>
                    <div class="stat-label">Total Orders</div>
                </div>
                <div class="stat-card <?php echo $status_filter === 'completed' ? 'active' : ''; ?>" onclick="filterOrders('completed')">
                    <div class="stat-value"><?php echo $order_counts['completed']; ?></div>
                    <div class="stat-label">Completed</div>
                </div>
                <div class="stat-card <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>" onclick="filterOrders('cancelled')">
                    <div class="stat-value"><?php echo $order_counts['cancelled']; ?></div>
                    <div class="stat-label">Cancelled</div>
                </div>
            </div>
            
            <div class="order-filters">
                <button class="filter-btn <?php echo $status_filter === 'all' ? 'active' : ''; ?>" onclick="filterOrders('all')">All Orders</button>
                <button class="filter-btn <?php echo $status_filter === 'completed' ? 'active' : ''; ?>" onclick="filterOrders('completed')">Completed</button>
                <button class="filter-btn <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>" onclick="filterOrders('cancelled')">Cancelled</button>
            </div>
            
            <div class="orders-table">
                <div class="table-header">
                    <div>Order ID</div>
                    <div>Customer</div>
                    <div>Total</div>
                    <div>Status</div>
                    <div>Date</div>
                </div>
                
                <?php if (empty($filtered_orders)): ?>
                    <div class="empty-state">
                        <i class="fas fa-history"></i>
                        <h3>No orders found</h3>
                        <p>There are no orders matching your criteria.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($filtered_orders as $order): ?>
                        <div class="order-row">
                            <div class="order-id">#<?php echo $order['id']; ?></div>
                            <div>
                                <div class="order-customer"><?php echo $order['customer_name'] ? htmlspecialchars($order['customer_name']) : 'Customer'; ?></div>
                                <div class="order-items"><?php echo htmlspecialchars($order['items_text']); ?></div>
                            </div>
                            <div class="order-total">₱<?php echo number_format($order['display_total'] ?? $order['total_amount'], 2); ?></div>
                            <div>
                                <?php
                                $status_class = strtolower(str_replace(' ', '_', $order['status']));
                                $status_text = ucwords(strtolower(str_replace('_', ' ', $order['status'])));
                                ?>
                                <span class="order-status status-<?php echo htmlspecialchars($status_class); ?>">
                                    <?php echo htmlspecialchars($status_text); ?>
                                </span>
                            </div>
                            <div><?php echo date('M j, Y g:i A', strtotime($order['order_date'])); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        function filterOrders(status) {
            window.location.href = `orderhistory.php?status=${status}`;
        }
    </script>
</body>
</html>

