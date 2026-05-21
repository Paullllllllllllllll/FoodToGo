<?php
session_start();
include("conn.php");

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// Helper function to convert URL status parameters to database ENUM values
function convertStatusToDB($status) {
    $status_map = [
        'pending' => 'Pending',
        'accepted' => 'Accepted',
        'preparing' => 'Preparing',
        'ready_for_pickup' => 'Ready for Pickup',
        'out_for_delivery' => 'Out for Delivery',
        'cancelled' => 'Cancelled',
        'completed' => 'Completed'
    ];
    
    return isset($status_map[$status]) ? $status_map[$status] : $status;
}

// Handle order acceptance
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept_order'])) {
    $orderId = intval($_POST['order_id']);
    
    try {
        // Update order status to 'Accepted' (note the capital A)
        $sql = "UPDATE orders SET status = 'Accepted' WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $orderId);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Order accepted successfully!';
        } else {
            $_SESSION['error_message'] = 'Failed to update order status';
        }
        
        $stmt->close();
        
        // Redirect back to dashboard to refresh data
        header("Location: dashboard.php");
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
        header("Location: dashboard.php");
        exit;
    }
}

// Handle order cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    $orderId = intval($_POST['order_id']);
    
    try {
        // Update order status to 'Cancelled'
        $sql = "UPDATE orders SET status = 'Cancelled' WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $orderId);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Order cancelled successfully!';
        } else {
            $_SESSION['error_message'] = 'Failed to cancel order';
        }
        
        $stmt->close();
        
        // Redirect back to dashboard to refresh data
        header("Location: dashboard.php");
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
        header("Location: dashboard.php");
        exit;
    }
}

// Handle order completion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_order'])) {
    $orderId = intval($_POST['order_id']);
    
    try {
        // Update order status to 'Completed' and settle COD payments
        $sql = "UPDATE orders 
                SET status = 'Completed',
                    payment_status = CASE 
                        WHEN LOWER(payment_method) = 'cod' THEN 'paid' 
                        ELSE payment_status 
                    END
                WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $orderId);
        
        if ($stmt->execute()) {
            $_SESSION['success_message'] = 'Order marked as completed!';
        } else {
            $_SESSION['error_message'] = 'Failed to complete order';
        }
        
        $stmt->close();
        
        // Redirect back to dashboard
        header("Location: dashboard.php");
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
        header("Location: dashboard.php");
        exit;
    }
}

// Initialize variables
$recent_orders = [];
$total_revenue = 0;
$pending_orders = 0;
$total_products = 0;
$total_users = 0;
$total_orders = 0;

try {
    // Count total products
    $product_sql = "SELECT COUNT(*) as total FROM menu_items WHERE status = 'active'";
    $product_result = $conn->query($product_sql);
    if ($product_result) {
        $product_data = $product_result->fetch_assoc();
        $total_products = $product_data['total'];
        error_log("Products query successful: " . $total_products);
    } else {
        error_log("Product query error: " . $conn->error);
    }
    
    // Count total users
    $user_sql = "SELECT COUNT(*) as total FROM users WHERE role = 'customer'";
    $user_result = $conn->query($user_sql);
    if ($user_result) {
        $user_data = $user_result->fetch_assoc();
        $total_users = $user_data['total'];
        error_log("Users query successful: " . $total_users);
    } else {
        error_log("User query error: " . $conn->error);
    }
    
    // Count total orders
    $total_orders_sql = "SELECT COUNT(*) as total FROM orders";
    $total_orders_result = $conn->query($total_orders_sql);
    if ($total_orders_result) {
        $total_orders_data = $total_orders_result->fetch_assoc();
        $total_orders = $total_orders_data['total'];
    }
    
    // Count pending orders using database ENUM value
    $pending_sql = "SELECT COUNT(*) as total FROM orders WHERE status = 'Pending'";
    $pending_result = $conn->query($pending_sql);
    if ($pending_result) {
        $pending_data = $pending_result->fetch_assoc();
        $pending_orders = $pending_data['total'];
        error_log("Pending orders query successful: " . $pending_orders);
    } else {
        error_log("Pending orders query error: " . $conn->error);
    }
    
    // Calculate total revenue from completed orders using database ENUM value
    $revenue_sql = "SELECT SUM(total_amount) as total FROM orders WHERE status = 'Completed'";
    $revenue_result = $conn->query($revenue_sql);
    if ($revenue_result) {
        $revenue_data = $revenue_result->fetch_assoc();
        $total_revenue = $revenue_data['total'] ? floatval($revenue_data['total']) : 0;
        error_log("Revenue query successful: " . $total_revenue);
    } else {
        error_log("Revenue query error: " . $conn->error);
    }
    
    // Fetch recent orders (last 10 orders)
    $order_sql = "SELECT o.*, u.fullname as customer_name 
                FROM orders o 
                LEFT JOIN users u ON o.user_id = u.id 
                ORDER BY o.order_date DESC LIMIT 10";
    
    $order_result = $conn->query($order_sql);
    
    if ($order_result && $order_result->num_rows > 0) {
        while($order = $order_result->fetch_assoc()) {
            // Get order items to calculate subtotal
            $order_items = [];
            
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
            }
            
            // Calculate subtotal from items (to match order details calculation)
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
            // This ensures consistency with order details dialog
            if ($calculated_subtotal > 0) {
                $order['display_total'] = $calculated_subtotal;
            } else {
                $order['display_total'] = floatval($order['total_amount']);
            }
            
            $recent_orders[] = $order;
        }
    }
    
    // Debug output
    error_log("=== DASHBOARD DEBUG ===");
    error_log("Total Users: " . $total_users);
    error_log("Total Products: " . $total_products);
    error_log("Total Orders: " . $total_orders);
    error_log("Pending Orders: " . $pending_orders);
    error_log("Total Revenue: " . $total_revenue);
    error_log("Recent Orders Count: " . count($recent_orders));
    
} catch (Exception $e) {
    error_log("Database query error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FoodTogo - Dashboard</title>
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
            --glass-bg: rgba(255, 255, 255, 0.7);
            --glass-border: rgba(255, 255, 255, 0.18);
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
            position: relative;
            z-index: 1;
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
            padding: 35px;
            flex: 1;
        }
        
        .dashboard-title {
            margin-bottom: 35px;
            color: var(--dark);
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
        
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 28px;
            margin-bottom: 45px;
        }
        
        .card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid rgba(255, 255, 255, 0.5);
            position: relative;
            overflow: hidden;
            animation: fadeInUp 0.6s ease forwards;
            opacity: 0;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .card:nth-child(1) { animation-delay: 0.1s; }
        .card:nth-child(2) { animation-delay: 0.2s; }
        .card:nth-child(3) { animation-delay: 0.3s; }
        .card:nth-child(4) { animation-delay: 0.4s; }
        
        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, var(--primary) 0%, var(--primary-light) 100%);
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 0.4s ease;
        }
        
        .card:hover::before {
            transform: scaleX(1);
        }
        
        .card::after {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(242, 89, 18, 0.05) 0%, transparent 70%);
            opacity: 0;
            transition: opacity 0.4s ease;
        }
        
        .card:hover::after {
            opacity: 1;
        }
        
        .card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: var(--card-shadow-hover);
            border-color: rgba(242, 89, 18, 0.2);
        }
        
        .card.users { 
            border-left: 5px solid var(--primary);
        }
        .card.products { 
            border-left: 5px solid var(--success);
        }
        .card.pending { 
            border-left: 5px solid var(--warning);
        }
        .card.revenue { 
            border-left: 5px solid var(--accent);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 18px;
        }
        
        .card-header h3 {
            font-size: 13px;
            color: var(--gray);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .card-icon {
            width: 65px;
            height: 65px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            transition: all 0.3s ease;
        }
        
        .card:hover .card-icon {
            transform: scale(1.1) rotate(5deg);
        }
        
        .card-icon.users { 
            background: linear-gradient(135deg, rgba(242, 89, 18, 0.15) 0%, rgba(242, 89, 18, 0.25) 100%);
            color: var(--primary);
        }
        .card-icon.products { 
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.15) 0%, rgba(16, 185, 129, 0.25) 100%);
            color: var(--success);
        }
        .card-icon.pending { 
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.15) 0%, rgba(245, 158, 11, 0.25) 100%);
            color: var(--warning);
        }
        .card-icon.revenue { 
            background: linear-gradient(135deg, rgba(255, 159, 77, 0.15) 0%, rgba(255, 159, 77, 0.25) 100%);
            color: var(--accent);
        }
        
        .value {
            font-size: 42px;
            font-weight: 800;
            color: var(--dark);
            margin-bottom: 10px;
            letter-spacing: -1px;
            line-height: 1.2;
        }
        
        .change {
            font-size: 14px;
            color: var(--gray);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .dashboard-sections {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 32px;
        }
        
        .section {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            border: 1px solid rgba(255, 255, 255, 0.5);
            transition: all 0.3s ease;
        }
        
        .section:hover {
            box-shadow: var(--card-shadow-hover);
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding-bottom: 18px;
            border-bottom: 2px solid var(--border);
        }
        
        .section-header h2 {
            font-size: 24px;
            color: var(--dark);
            font-weight: 700;
            letter-spacing: -0.5px;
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
        
        .btn-sm {
            padding: 11px 18px;
            font-size: 13px;
        }
        
        .orders-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .orders-table th {
            text-align: left;
            padding: 18px 16px;
            background: linear-gradient(135deg, #f8f9fa 0%, #f1f3f5 100%);
            border-bottom: 2px solid var(--border);
            color: var(--gray);
            font-weight: 700;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .orders-table th:first-child {
            border-top-left-radius: 12px;
        }
        
        .orders-table th:last-child {
            border-top-right-radius: 12px;
        }
        
        .orders-table td {
            padding: 18px 16px;
            border-bottom: 1px solid var(--border);
            transition: all 0.2s ease;
        }
        
        .orders-table tr {
            transition: all 0.2s ease;
        }
        
        .orders-table tr:hover {
            background: linear-gradient(90deg, rgba(242, 89, 18, 0.05) 0%, transparent 100%);
            transform: scale(1.01);
        }
        
        .orders-table tr:last-child td:first-child {
            border-bottom-left-radius: 12px;
        }
        
        .orders-table tr:last-child td:last-child {
            border-bottom-right-radius: 12px;
        }
        
        .quick-actions {
            display: grid;
            gap: 16px;
        }
        
        .action-item {
            display: flex;
            align-items: center;
            padding: 22px;
            border: 2px solid var(--border);
            border-radius: 16px;
            text-decoration: none;
            color: var(--dark);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: rgba(255, 255, 255, 0.6);
            backdrop-filter: blur(10px);
            position: relative;
            overflow: hidden;
        }
        
        .action-item::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(242, 89, 18, 0.1), transparent);
            transition: left 0.5s;
        }
        
        .action-item:hover::before {
            left: 100%;
        }
        
        .action-item:hover {
            border-color: var(--primary);
            background: rgba(255, 255, 255, 0.9);
            transform: translateY(-4px) scale(1.02);
            box-shadow: 0 8px 20px rgba(242, 89, 18, 0.15);
        }
        
        .action-icon {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            background: linear-gradient(135deg, rgba(242, 89, 18, 0.15) 0%, rgba(242, 89, 18, 0.25) 100%);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            margin-right: 18px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.2);
        }
        
        .action-item:hover .action-icon {
            transform: scale(1.1) rotate(5deg);
            background: linear-gradient(135deg, rgba(242, 89, 18, 0.25) 0%, rgba(242, 89, 18, 0.35) 100%);
        }
        
        .action-details h4 {
            margin-bottom: 6px;
            font-size: 17px;
            font-weight: 700;
            letter-spacing: -0.3px;
        }
        
        .action-details p {
            color: var(--gray);
            font-size: 14px;
            font-weight: 500;
        }
        
        .action-buttons {
            margin-top: 24px;
            display: flex;
            gap: 12px;
        }

        /* Accept Button Styles */
        .btn-accept {
            background: linear-gradient(135deg, var(--success) 0%, #059669 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.35);
        }

        .btn-accept:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.45);
        }

        /* Complete Button Styles */
        .btn-complete {
            background: linear-gradient(135deg, #06B6D4 0%, #0891B2 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(6, 182, 212, 0.35);
        }

        .btn-complete:hover {
            background: linear-gradient(135deg, #0891B2 0%, #0E7490 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(6, 182, 212, 0.45);
        }

        /* Cancel Button Styles */
        .btn-cancel {
            background: linear-gradient(135deg, var(--danger) 0%, #DC2626 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.35);
        }

        .btn-cancel:hover {
            background: linear-gradient(135deg, #DC2626 0%, #B91C1C 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.45);
        }

        /* Disabled Button Styles */
        .btn-disabled {
            background: linear-gradient(135deg, var(--gray) 0%, #4B5563 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 12px;
            cursor: not-allowed;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 6px;
            opacity: 0.6;
            font-weight: 600;
        }

        /* Dialog Styles */
        .dialog-overlay {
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
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        .dialog-content {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 24px;
            width: 90%;
            max-width: 720px;
            max-height: 90vh;
            overflow-y: auto;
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

        .dialog-content::-webkit-scrollbar {
            width: 8px;
        }

        .dialog-content::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.05);
            border-radius: 4px;
        }

        .dialog-content::-webkit-scrollbar-thumb {
            background: rgba(242, 89, 18, 0.3);
            border-radius: 4px;
        }

        .dialog-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 24px 28px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border-radius: 24px 24px 0 0;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .dialog-header h3 {
            margin: 0;
            color: white;
            font-size: 22px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .dialog-close {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            color: white;
            padding: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            transition: all 0.3s ease;
        }

        .dialog-close:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg) scale(1.1);
        }

        .dialog-body {
            padding: 28px;
        }

        .dialog-footer {
            padding: 24px 28px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            background: rgba(248, 249, 250, 0.5);
        }

        .action-buttons-left {
            display: flex;
            gap: 12px;
        }

        .info-row {
            display: flex;
            margin-bottom: 20px;
            align-items: flex-start;
            padding: 12px;
            border-radius: 12px;
            transition: all 0.2s ease;
        }

        .info-row:hover {
            background: rgba(242, 89, 18, 0.03);
        }

        .info-row label {
            font-weight: 700;
            color: var(--dark);
            width: 180px;
            flex-shrink: 0;
            font-size: 14px;
            letter-spacing: -0.2px;
        }

        .info-row span {
            color: var(--gray);
            flex: 1;
            font-weight: 500;
            font-size: 14px;
        }

        .order-items {
            flex: 1;
        }

        .order-item {
            padding: 20px;
            border: 2px solid var(--border);
            border-radius: 16px;
            margin-bottom: 14px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }

        .order-item:hover {
            border-color: var(--primary);
            background: rgba(255, 255, 255, 0.95);
            transform: translateX(4px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .order-item:last-child {
            margin-bottom: 0;
        }

        .item-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 12px;
        }

        .item-header strong {
            color: var(--dark);
            font-size: 1.15rem;
            font-weight: 700;
            letter-spacing: -0.3px;
        }

        .item-price {
            font-weight: 700;
            color: var(--success);
            font-size: 1.1rem;
        }

        .item-details {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .quantity-info {
            display: flex;
            gap: 12px;
            align-items: center;
        }

        .item-quantity {
            color: var(--dark);
            font-weight: 600;
        }

        .item-unit-price {
            color: var(--gray);
            font-size: 0.9rem;
            font-weight: 500;
        }

        .item-description {
            color: var(--gray);
            font-size: 0.9rem;
            line-height: 1.5;
            font-weight: 500;
        }

        .item-category {
            color: var(--dark);
            font-size: 0.8rem;
            background: linear-gradient(135deg, rgba(242, 89, 18, 0.1) 0%, rgba(242, 89, 18, 0.15) 100%);
            padding: 6px 12px;
            border-radius: 12px;
            display: inline-block;
            width: fit-content;
            font-weight: 600;
            border: 1px solid rgba(242, 89, 18, 0.2);
        }

        .item-image img {
            max-width: 90px;
            max-height: 70px;
            border-radius: 10px;
            object-fit: cover;
            margin-top: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }

        .item-image img:hover {
            transform: scale(1.05);
        }

        .order-summary {
            margin-top: 24px;
            padding: 22px;
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1) 0%, rgba(16, 185, 129, 0.15) 100%);
            border-radius: 16px;
            border-left: 5px solid var(--success);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);
        }

        .btn-secondary {
            background: linear-gradient(135deg, var(--gray) 0%, #4B5563 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 600;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
        }

        .btn-secondary:hover {
            background: linear-gradient(135deg, #4B5563 0%, #374151 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(107, 114, 128, 0.4);
        }

        /* Status Styles */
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
            transition: all 0.3s ease;
        }

        .order-status:hover {
            transform: scale(1.05);
        }

        .status-pending {
            background: linear-gradient(135deg, #FEF3C7 0%, #FDE68A 100%);
            color: #92400E;
            border: 1px solid rgba(146, 64, 14, 0.2);
        }

        .status-accepted {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
            border: 1px solid rgba(30, 64, 175, 0.2);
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
            color: #1E3A8A;
            border: 1px solid rgba(30, 58, 138, 0.2);
        }

        .status-completed {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 1px solid rgba(6, 95, 70, 0.2);
        }

        .status-cancelled {
            background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
            color: #991B1B;
            border: 1px solid rgba(153, 27, 27, 0.2);
        }
        
        /* Message Styles */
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

        /* Responsive Design */
        @media (max-width: 1200px) {
            .dashboard-sections {
                grid-template-columns: 1fr;
            }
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
            .stats-cards {
                grid-template-columns: 1fr 1fr;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .info-row {
                flex-direction: column;
                gap: 5px;
            }
            
            .info-row label {
                width: 100%;
            }

            .dialog-footer {
                flex-direction: column;
                align-items: stretch;
            }

            .action-buttons-left {
                justify-content: center;
                margin-bottom: 10px;
            }
        }
        
        @media (max-width: 576px) {
            .stats-cards {
                grid-template-columns: 1fr;
            }
            
            .sidebar {
                width: 0;
                overflow: hidden;
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
            }
            
            .dialog-content {
                width: 95%;
                margin: 10px;
            }

            .action-buttons-left {
                flex-direction: column;
            }
            
            .content {
                padding: 20px;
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
                <li><a href="dashboard.php" class="active"><i class="fas fa-home"></i> <span>Dashboard</span></a></li>
                <li><a href="orders.php"><i class="fas fa-shopping-cart"></i> <span>Orders</span></a></li>
                <li><a href="orderhistory.php"><i class="fas fa-history"></i> <span>Order History</span></a></li>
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
                <h1>Dashboard Management</h1>
                <p>Welcome back, <?php echo htmlspecialchars($_SESSION['currentUser']['email']); ?>! Here's what's happening today.</p>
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
            <!-- Display success/error messages -->
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success">
                    <?php echo $_SESSION['success_message']; ?>
                    <?php unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-error">
                    <?php echo $_SESSION['error_message']; ?>
                    <?php unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>
            
            <div class="dashboard-title">
                <h1>Dashboard Overview</h1>
            </div>
            
            <div class="stats-cards">
                <!-- Total Users Card -->
                <div class="card users">
                    <div class="card-header">
                        <h3>TOTAL USERS</h3>
                        <div class="card-icon users">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                    <div class="value"><?php echo $total_users; ?></div>
                    <div class="change"><i class="fas fa-arrow-up"></i> Active customers</div>
                </div>
                
                <!-- Total Products Card -->
                <div class="card products">
                    <div class="card-header">
                        <h3>TOTAL PRODUCTS</h3>
                        <div class="card-icon products">
                            <i class="fas fa-utensils"></i>
                        </div>
                    </div>
                    <div class="value"><?php echo $total_products; ?></div>
                    <div class="change">Available menu items</div>
                </div>
                
                <!-- Pending Orders Card -->
                <div class="card pending">
                    <div class="card-header">
                        <h3>PENDING ORDERS</h3>
                        <div class="card-icon pending">
                            <i class="fas fa-clock"></i>
                        </div>

                    </div>
                    <div class="value"><?php echo $pending_orders; ?></div>
                    <div class="change">Need attention</div>
                </div>
                
                <!-- Total Revenue Card -->
                <div class="card revenue">
                    <div class="card-header">
                        <h3>TOTAL REVENUE</h3>
                        <div class="card-icon revenue">
                            <i class="fas fa-dollar-sign"></i>
                        </div>
                    </div>
                    <div class="value">₱<?php echo number_format($total_revenue, 2); ?></div>
                    <div class="change">From completed orders</div>
                </div>
            </div>
            
            <div class="dashboard-sections">
                <div class="section">
                    <div class="section-header">
                        <h2>Recent Orders</h2>
                    </div>
                    <table class="orders-table">
                        <thead>
                            <tr>
                                <th>ORDER ID</th>
                                <th>CUSTOMER</th>
                                <th>AMOUNT</th>
                                <th>STATUS</th>
                                <th>DATE</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($recent_orders)): ?>
                                <?php foreach ($recent_orders as $order): ?>
                                    <tr onclick="showOrderDetails(<?php echo htmlspecialchars($order['id']); ?>)" style="cursor: pointer;">
                                        <td>#<?php echo htmlspecialchars($order['id']); ?></td>
                                        <td>
                                            <?php 
                                            echo $order['customer_name'] ? htmlspecialchars($order['customer_name']) : 'Customer';
                                            ?>
                                        </td>
                                        <td>₱<?php echo number_format($order['display_total'] ?? $order['total_amount'], 2); ?></td>
                                        <td>
                                            <?php
                                                // Handle NULL or empty status - default to 'pending'
                                                $order_status = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
                                                    ? trim($order['status']) 
                                                    : 'pending';
                                                $status_class = strtolower(str_replace(' ', '_', $order_status));
                                                // Capitalize first letter of each word for display
                                                $status_text = ucwords(strtolower($order_status));
                                            ?>
                                            <span class="order-status status-<?php echo htmlspecialchars($status_class); ?>">
                                                <?php echo htmlspecialchars($status_text); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M j, Y g:i A', strtotime($order['order_date'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; padding: 20px; color: #6c757d;">
                                        No orders found
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <div class="action-buttons">
                        <a href="orders.php" class="btn"><i class="fas fa-list"></i> View All Orders</a>
                    </div>
                </div>
                
                <div class="section">
                    <div class="section-header">
                        <h2>Quick Actions</h2>
                    </div>
                    <div class="quick-actions">
                        <a href="MenuManage.php" class="action-item">
                            <div class="action-icon">
                                <i class="fas fa-plus"></i>
                            </div>
                            <div class="action-details">
                                <h4>Add Product</h4>
                                <p>Create a new product listing</p>
                            </div>
                        </a>
                        <a href="orders.php" class="action-item">
                            <div class="action-icon">
                                <i class="fas fa-shopping-cart"></i>
                            </div>
                            <div class="action-details">
                                <h4>View Orders</h4>
                                <p>Review and manage orders</p>
                            </div>
                        </a>
                        <a href="ManageUsers.php" class="action-item">
                            <div class="action-icon">
                                <i class="fas fa-user-plus"></i>
                            </div>
                            <div class="action-details">
                                <h4>View Users</h4>
                                <p>Manage customer accounts</p>
                            </div>
                        </a>
                        <a href="ManageDelivery.php" class="action-item">
                            <div class="action-icon">
                                <i class="fas fa-truck"></i>
                            </div>
                            <div class="action-details">
                                <h4>Track Deliveries</h4>
                                <p>Monitor delivery status</p>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Order Details Dialog -->
    <div id="orderDialog" class="dialog-overlay">
        <div class="dialog-content">
            <div class="dialog-header">
                <h3>Order Details</h3>
                <button class="dialog-close" onclick="closeOrderDialog()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="dialog-body">
                <div class="order-info">
                    <div class="info-row">
                        <label>Order ID:</label>
                        <span id="dialogOrderId">-</span>
                    </div>
                    <div class="info-row">
                        <label>Customer:</label>
                        <span id="dialogCustomer">-</span>
                    </div>
                    <div class="info-row">
                        <label>Amount:</label>
                        <span id="dialogAmount">-</span>
                    </div>
                    <div class="info-row">
                        <label>Status:</label>
                        <span id="dialogStatus">-</span>
                    </div>
                    <div class="info-row">
                        <label>Date:</label>
                        <span id="dialogDate">-</span>
                    </div>
                    <div class="info-row">
                        <label>Delivery Address:</label>
                        <span id="dialogAddress">-</span>
                    </div>
                    <div class="info-row">
                        <label>Payment Method:</label>
                        <span id="dialogPayment">-</span>
                    </div>
                    <div class="info-row">
                        <label>Customer Notes:</label>
                        <span id="dialogNotes">-</span>
                    </div>
                    <div class="info-row">
                        <label>Order Items:</label>
                        <div id="dialogItems" class="order-items">
                            <!-- Order items will be populated here -->
                        </div>
                    </div>
                </div>
            </div>
            <div class="dialog-footer">
                <div class="action-buttons-left">
                    <!-- Cancel Order Form -->
                    <form id="cancelOrderForm" method="POST" style="display: inline;">
                        <input type="hidden" name="cancel_order" value="1">
                        <input type="hidden" name="order_id" id="cancelOrderId">
                        <button type="submit" class="btn-cancel" id="cancelOrderBtn" style="display: none;">
                            <i class="fas fa-times"></i> Cancel Order
                        </button>
                    </form>
                </div>
                
                <div style="display: flex; gap: 10px; align-items: center;">
                    <button class="btn btn-secondary" onclick="closeOrderDialog()">Close</button>
                    
                    <!-- Accept Order Form -->
                    <form id="acceptOrderForm" method="POST" style="display: inline;">
                        <input type="hidden" name="accept_order" value="1">
                        <input type="hidden" name="order_id" id="acceptOrderId">
                        <button type="submit" class="btn-accept" id="acceptOrderBtn" style="display: none;">
                            <i class="fas fa-check"></i> Accept Order
                        </button>
                    </form>

                    <!-- Complete Order Form -->
                    <form id="completeOrderForm" method="POST" style="display: inline;">
                        <input type="hidden" name="complete_order" value="1">
                        <input type="hidden" name="order_id" id="completeOrderId">
                        <button type="submit" class="btn-complete" id="completeOrderBtn" style="display: none;">
                            <i class="fas fa-check-circle"></i> Mark as Completed
                        </button>
                    </form>
                    
                    <!-- Disabled Button for non-pending orders -->
                    <button type="button" class="btn-disabled" id="disabledOrderBtn" style="display: none;">
                        <i class="fas fa-ban"></i> Order Processed
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
    function showOrderDetails(orderId) {
        // Create AJAX request to fetch order details
        const xhr = new XMLHttpRequest();
        xhr.open('GET', `get_order_details.php?order_id=${orderId}`, true);
        xhr.onload = function () {
            if (xhr.status === 200) {
                try {
                    const order = JSON.parse(xhr.responseText);
                    console.log('Order data:', order); // Debug log

                    // Populate dialog with order data
                    document.getElementById('dialogOrderId').textContent = `#${order.id || 'N/A'}`;
                    document.getElementById('dialogCustomer').textContent = order.customer_name || 'Customer';
                    document.getElementById('dialogAmount').textContent = `₱${parseFloat(order.total_amount || 0).toFixed(2)}`;
                    document.getElementById('dialogDate').textContent = order.order_date ? 
                        new Date(order.order_date).toLocaleString('en-US', {
                            month: 'short',
                            day: 'numeric',
                            year: 'numeric',
                            hour: 'numeric',
                            minute: 'numeric',
                            hour12: true
                        }) : 'N/A';
                    document.getElementById('dialogAddress').textContent = order.delivery_address || 'Not specified';
                    document.getElementById('dialogPayment').textContent = order.payment_method || 'Not specified';
                    document.getElementById('dialogNotes').textContent = order.customer_notes || 'No notes';

                    // Set status with appropriate styling
                    const statusElement = document.getElementById('dialogStatus');
                    // Handle NULL or empty status - default to 'pending'
                    const status = (order.status && order.status.trim() !== '') ? order.status.trim() : 'pending';
                    const statusDisplay = status.split(' ').map(word => word.charAt(0).toUpperCase() + word.slice(1).toLowerCase()).join(' ');
                    statusElement.textContent = statusDisplay;
                    const statusClass = status.toLowerCase().replace(/ /g, '_');
                    statusElement.className = `order-status status-${statusClass}`;

                    // Set the order ID in all forms
                    document.getElementById('acceptOrderId').value = order.id;
                    document.getElementById('cancelOrderId').value = order.id;
                    document.getElementById('completeOrderId').value = order.id;

                    // Show/hide buttons based on order status
                    const acceptBtn = document.getElementById('acceptOrderBtn');
                    const cancelBtn = document.getElementById('cancelOrderBtn');
                    const completeBtn = document.getElementById('completeOrderBtn');
                    const disabledBtn = document.getElementById('disabledOrderBtn');
                    
                    // Hide all buttons first
                    acceptBtn.style.display = 'none';
                    cancelBtn.style.display = 'none';
                    completeBtn.style.display = 'none';
                    disabledBtn.style.display = 'none';
                    
                    // Check status (case-insensitive, handle NULL/empty)
                    const orderStatus = (order.status && order.status.trim() !== '') ? order.status.trim().toLowerCase() : 'pending';
                    
                    if (orderStatus === 'pending') {
                        // Show both Accept and Cancel buttons for pending orders
                        acceptBtn.style.display = 'flex';
                        cancelBtn.style.display = 'flex';
                    } else if (orderStatus === 'out for delivery') {
                        // Show Complete and Cancel buttons for Out for Delivery orders
                        completeBtn.style.display = 'flex';
                        cancelBtn.style.display = 'flex';
                    } else if (orderStatus === 'completed' || orderStatus === 'cancelled') {
                        // Show only disabled button for completed/cancelled orders
                        disabledBtn.style.display = 'flex';
                    } else {
                        // For other statuses (Accepted, Preparing, Ready for Pickup), show only cancel button
                        cancelBtn.style.display = 'flex';
                    }

                    // Populate order items with enhanced quantity display
                    const itemsContainer = document.getElementById('dialogItems');
                    if (order.items && Array.isArray(order.items) && order.items.length > 0) {
                        itemsContainer.innerHTML = order.items.map(item => {
                            const itemName = item.name || item.menu_item_name || 'Unknown Item';
                            const itemPrice = parseFloat(item.unit_price || item.menu_price || item.price || 0);
                            const itemQuantity = parseInt(item.quantity || 1);
                            const itemTotal = itemPrice * itemQuantity;
                            const itemDescription = item.description || '';
                            const itemCategory = item.category || '';
                            const itemImage = item.image_url || item.image || '';

                            return `
                                <div class="order-item">
                                    <div class="item-header">
                                        <strong>${itemName}</strong>
                                        <span class="item-price">₱${itemTotal.toFixed(2)}</span>
                                    </div>
                                    <div class="item-details">
                                        <div class="quantity-info">
                                            <span class="item-quantity">Quantity: <strong>${itemQuantity}</strong></span>
                                            <span class="item-unit-price">(₱${itemPrice.toFixed(2)} each)</span>
                                        </div>
                                        ${itemDescription ? `<div class="item-description">${itemDescription}</div>` : ''}
                                        ${itemCategory ? `<div class="item-category">Category: ${itemCategory}</div>` : ''}
                                    </div>
                                    ${itemImage ? `<div class="item-image"><img src="${itemImage}" alt="${itemName}" onerror="this.style.display='none'"></div>` : ''}
                                </div>
                            `;
                        }).join('');

                        // Add total quantity summary
                        const totalQuantity = order.total_quantity || order.items.reduce((sum, item) => sum + parseInt(item.quantity || 1), 0);
                        itemsContainer.innerHTML += `
                            <div class="order-summary">
                                <div style="display: flex; justify-content: space-between; font-weight: bold; font-size: 1.1rem;">
                                    <span>Total Items:</span>
                                    <span>${totalQuantity}</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; font-weight: bold; font-size: 1.1rem; margin-top: 8px; color: #28a745;">
                                    <span>Order Total:</span>
                                    <span>₱${parseFloat(order.total_amount || 0).toFixed(2)}</span>
                                </div>
                            </div>
                        `;
                    } else {
                        itemsContainer.innerHTML = '<div class="order-item">No items found for this order</div>';
                    }

                    // Show the dialog
                    document.getElementById('orderDialog').style.display = 'flex';
                } catch (e) {
                    console.error('Error parsing order data:', e);
                    console.error('Response text:', xhr.responseText);
                    alert('Error parsing order details. Please check the console for details.');
                }
            } else {
                console.error('Server error:', xhr.status, xhr.responseText);
                alert('Error fetching order details. Server returned: ' + xhr.status);
            }
        };
        xhr.onerror = function () {
            alert('Error fetching order details. Please try again.');
        };
        xhr.send();
    }

    function closeOrderDialog() {
        document.getElementById('orderDialog').style.display = 'none';
    }

    // Close dialog when clicking outside
    document.getElementById('orderDialog').addEventListener('click', function(e) {
        if (e.target === this) {
            closeOrderDialog();
        }
    });

    // Close dialog with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeOrderDialog();
        }
    });

    // Handle accept order form submission
    document.getElementById('acceptOrderForm').addEventListener('submit', function(e) {
        const acceptBtn = document.getElementById('acceptOrderBtn');
        acceptBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Accepting...';
        acceptBtn.disabled = true;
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
                
                // Fetch product image, description, and PRICE from menu_items table
                // Get the actual price from menu_items to ensure accuracy
                $image_url = '';
                $description = '';
                $menu_price = 0; // Price from menu_items table
                if ($conn) {
                    $menu_query = "SELECT image_url, description, price FROM menu_items WHERE name = ? LIMIT 1";
                    $menu_stmt = $conn->prepare($menu_query);
                    if ($menu_stmt) {
                        $menu_stmt->bind_param("s", $itemName);
                        $menu_stmt->execute();
                        $menu_result = $menu_stmt->get_result();
                        
                        if ($menu_result && $menu_result->num_rows > 0) {
                            $menu_data = $menu_result->fetch_assoc();
                            $image_url = $menu_data['image_url'] ?? '';
                            $description = $menu_data['description'] ?? '';
                            $menu_price = floatval($menu_data['price'] ?? 0);
                        }
                        $menu_stmt->close();
                    }
                }
                
                // Use price from menu_items table if available, otherwise fallback to parsed price
                // This ensures we get the correct current price from the menu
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
                    'total_price' => $totalPrice,
                    'image_url' => $image_url,
                    'description' => $description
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
                        // Fetch product image, description, and PRICE from menu_items table
                        // Get the actual price from menu_items to ensure accuracy
                        $image_url = '';
                        $description = '';
                        $menu_price = 0; // Price from menu_items table
                        if ($conn) {
                            $menu_query = "SELECT image_url, description, price FROM menu_items WHERE name = ? LIMIT 1";
                            $menu_stmt = $conn->prepare($menu_query);
                            if ($menu_stmt) {
                                $menu_stmt->bind_param("s", $name);
                                $menu_stmt->execute();
                                $menu_result = $menu_stmt->get_result();
                                
                                if ($menu_result && $menu_result->num_rows > 0) {
                                    $menu_data = $menu_result->fetch_assoc();
                                    $image_url = $menu_data['image_url'] ?? '';
                                    $description = $menu_data['description'] ?? '';
                                    $menu_price = floatval($menu_data['price'] ?? 0);
                                }
                                $menu_stmt->close();
                            }
                        }
                        
                        // Use price from menu_items table if available, otherwise fallback to parsed price
                        // This ensures we get the correct current price from the menu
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
                            'total_price' => $totalPrice,
                            'image_url' => $image_url,
                            'description' => $description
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
</html>