<?php
session_start();
include("conn.php");
date_default_timezone_set('Asia/Manila');

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// Handle Refresh Action
if (isset($_POST['refresh_data'])) {
    $_SESSION['success_message'] = "Data refreshed successfully!";
    header("Location: ManageDelivery.php");
    exit;
}

// Handle Assign Rider
if (isset($_POST['assign_rider'])) {
    $order_id = $_POST['order_id'];
    $rider_id = $_POST['rider_id'];
    // Check if delivery record exists
    $check_delivery = $conn->prepare("SELECT id FROM deliveries WHERE order_id = ?");
    $check_delivery->bind_param("i", $order_id);
    $check_delivery->execute();
    $check_result = $check_delivery->get_result();
    
    if ($check_result->num_rows > 0) {
        // Update existing delivery record - set delivery date and rider
        $stmt = $conn->prepare("UPDATE deliveries SET rider_id = ?, delivery_status = 'Out for Delivery', delivery_date = NOW() WHERE order_id = ?");
        $stmt->bind_param("ii", $rider_id, $order_id);
        
        // Also update order status to 'Out for Delivery'
        $update_order = $conn->prepare("UPDATE orders SET status = 'Out for Delivery' WHERE id = ?");
        $update_order->bind_param("i", $order_id);
        if (!$update_order->execute()) {
            $_SESSION['error_message'] = "Error updating order status: " . $conn->error;
            $update_order->close();
            header("Location: ManageDelivery.php");
            exit;
        }
        $update_order->close();
    } else {
        // Create new delivery record with current date
        $order_sql = "SELECT delivery_address FROM orders WHERE id = ?";
        $order_stmt = $conn->prepare($order_sql);
        $order_stmt->bind_param("i", $order_id);
        $order_stmt->execute();
        $order_result = $order_stmt->get_result();
        
        if ($order_result && $order_result->num_rows > 0) {
            $order_data = $order_result->fetch_assoc();
            $delivery_address = $order_data['delivery_address'] ?? 'Address not specified';
            
            $stmt = $conn->prepare("INSERT INTO deliveries (order_id, rider_id, delivery_address, delivery_status, delivery_date) VALUES (?, ?, ?, 'Out for Delivery', NOW())");
            $stmt->bind_param("iis", $order_id, $rider_id, $delivery_address);
            
            // Also update order status to 'Out for Delivery'
            $update_order = $conn->prepare("UPDATE orders SET status = 'Out for Delivery' WHERE id = ?");
            $update_order->bind_param("i", $order_id);
            if (!$update_order->execute()) {
                $_SESSION['error_message'] = "Error updating order status: " . $conn->error;
                $update_order->close();
                $order_stmt->close();
                header("Location: ManageDelivery.php");
                exit;
            }
            $update_order->close();
        } else {
            $_SESSION['error_message'] = "Order not found!";
            $order_stmt->close();
            header("Location: ManageDelivery.php");
            exit;
        }
        $order_stmt->close();
    }
    
    if ($stmt->execute()) {
        // Get customer_id from order
        $customer_query = $conn->prepare("SELECT user_id FROM orders WHERE id = ?");
        $customer_query->bind_param("i", $order_id);
        $customer_query->execute();
        $customer_result = $customer_query->get_result();
        
        if ($customer_result->num_rows > 0) {
            $order_info = $customer_result->fetch_assoc();
            $customer_id = $order_info['user_id'];
            
            // Ensure conversations and messages tables exist
            $createConversationsTable = "
                CREATE TABLE IF NOT EXISTS conversations (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    customer_id INT NOT NULL,
                    rider_id INT NULL,
                    admin_id INT NULL,
                    order_id INT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_customer (customer_id),
                    INDEX idx_rider (rider_id),
                    INDEX idx_order (order_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";
            
            $createMessagesTable = "
                CREATE TABLE IF NOT EXISTS messages (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    conversation_id INT NOT NULL,
                    sender_id INT NOT NULL,
                    message TEXT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    read_at TIMESTAMP NULL,
                    INDEX idx_conversation (conversation_id),
                    INDEX idx_sender (sender_id),
                    INDEX idx_created (created_at),
                    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ";
            
            $conn->query($createConversationsTable);
            $conn->query($createMessagesTable);
            
            // Check if conversation already exists for this order
            $check_conv = $conn->prepare("SELECT id FROM conversations WHERE order_id = ? AND customer_id = ? LIMIT 1");
            $check_conv->bind_param("ii", $order_id, $customer_id);
            $check_conv->execute();
            $conv_result = $check_conv->get_result();
            
            if ($conv_result->num_rows > 0) {
                // Update existing conversation with rider and order_id
                $conv_data = $conv_result->fetch_assoc();
                $conv_id = $conv_data['id'];
                $update_conv = $conn->prepare("UPDATE conversations SET rider_id = ?, order_id = ?, updated_at = NOW() WHERE id = ?");
                $update_conv->bind_param("iii", $rider_id, $order_id, $conv_id);
                $update_conv->execute();
                $update_conv->close();
                
                // Send Out for Delivery message
                $out_for_delivery_message = "Your Order #{$order_id} is now out for delivery! I'm on my way to deliver your order. Please ensure someone is available to receive it.";
                $insert_delivery_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                $insert_delivery_msg->bind_param("iis", $conv_id, $rider_id, $out_for_delivery_message);
                $insert_delivery_msg->execute();
                $insert_delivery_msg->close();
            } else {
                // Create new conversation
                $create_conv = $conn->prepare("INSERT INTO conversations (customer_id, rider_id, order_id) VALUES (?, ?, ?)");
                $create_conv->bind_param("iii", $customer_id, $rider_id, $order_id);
                $create_conv->execute();
                $conv_id = $conn->insert_id;
                $create_conv->close();
                
                // Get rider name
                $rider_query = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
                $rider_query->bind_param("i", $rider_id);
                $rider_query->execute();
                $rider_result = $rider_query->get_result();
                $rider_name = $rider_result->num_rows > 0 ? $rider_result->fetch_assoc()['fullname'] : 'Delivery Rider';
                $rider_query->close();
                
                // Send initial message from rider
                $initial_message = "Hello! I'm {$rider_name}, your delivery rider. I'll be handling your order delivery. Feel free to contact me if you have any questions!";
                $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                $insert_msg->bind_param("iis", $conv_id, $rider_id, $initial_message);
                $insert_msg->execute();
                $insert_msg->close();
                
                // Send Out for Delivery message
                $out_for_delivery_message = "Your Order #{$order_id} is now out for delivery! I'm on my way to deliver your order. Please ensure someone is available to receive it.";
                $insert_delivery_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                $insert_delivery_msg->bind_param("iis", $conv_id, $rider_id, $out_for_delivery_message);
                $insert_delivery_msg->execute();
                $insert_delivery_msg->close();
            }
            
            $check_conv->close();
        }
        
        $customer_query->close();
        $_SESSION['success_message'] = "Rider assigned successfully! Delivery status updated to 'Out for Delivery'.";
    } else {
        $_SESSION['error_message'] = "Error assigning rider: " . $conn->error;
    }
    $stmt->close();
}

// Handle Mark as Picked
if (isset($_POST['mark_picked'])) {
    $order_id = $_POST['order_id'];
    
    // Start transaction to ensure both updates happen
    $conn->begin_transaction();
    
    try {
        // Update delivery status to 'picked'
        $delivery_stmt = $conn->prepare("UPDATE deliveries SET delivery_status = 'picked' WHERE order_id = ?");
        $delivery_stmt->bind_param("i", $order_id);
        $delivery_stmt->execute();
        
        // Update order status to 'Picked'
        $order_stmt = $conn->prepare("UPDATE orders SET status = 'Picked' WHERE id = ?");
        $order_stmt->bind_param("i", $order_id);
        $order_stmt->execute();
        
        $conn->commit();
        $_SESSION['success_message'] = "Order marked as picked successfully! Both delivery and order status updated to 'Picked'.";
        
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = "Error updating delivery and order status: " . $e->getMessage();
    }
    
    $delivery_stmt->close();
    $order_stmt->close();
}

// Handle Mark as Delivered
if (isset($_POST['mark_delivered'])) {
    $order_id = $_POST['order_id'];
    
    // Start transaction to ensure both updates happen
    $conn->begin_transaction();
    
    try {
        // Update delivery status to 'delivered'
        $delivery_stmt = $conn->prepare("UPDATE deliveries SET delivery_status = 'delivered' WHERE order_id = ?");
        $delivery_stmt->bind_param("i", $order_id);
        $delivery_stmt->execute();
        
        // Update order status to 'Completed' and mark COD payments as paid
        $order_stmt = $conn->prepare("
            UPDATE orders 
            SET status = 'Completed',
                payment_status = CASE 
                    WHEN LOWER(payment_method) = 'cod' THEN 'paid' 
                    ELSE payment_status 
                END
            WHERE id = ?
        ");
        $order_stmt->bind_param("i", $order_id);
        $order_stmt->execute();
        
        $conn->commit();
        $_SESSION['success_message'] = "Order marked as delivered successfully! Order status updated to 'Completed'.";
        
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = "Error updating delivery and order status: " . $e->getMessage();
    }
    
    $delivery_stmt->close();
    $order_stmt->close();
}

// Handle Create Missing Deliveries
if (isset($_POST['create_missing_deliveries'])) {
    
    $missing_deliveries_query = "SELECT o.id, o.delivery_address 
                                FROM orders o 
                                LEFT JOIN deliveries d ON o.id = d.order_id 
                                WHERE d.order_id IS NULL AND o.status = 'Ready for Pickup'";
    $result = $conn->query($missing_deliveries_query);
    
    $created_count = 0;
    if ($result && $result->num_rows > 0) {
        $current_date = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("INSERT INTO deliveries (order_id, delivery_address, delivery_status, delivery_date) VALUES (?, ?, 'pending', ?)");
        while ($row = $result->fetch_assoc()) {
            $delivery_address = $row['delivery_address'] ?? 'Address not specified';
            $stmt->bind_param("iss", $row['id'], $delivery_address, $current_date);
            if ($stmt->execute()) {
                $created_count++;
            }
        }
        $stmt->close();
    }
    
    if ($created_count > 0) {
        $_SESSION['success_message'] = "Successfully created $created_count delivery records for existing orders!";
    } else {
        $_SESSION['error_message'] = "No missing delivery records found. All orders already have deliveries.";
    }
}

// Fetch order details if order_id is provided
$order_details = null;
if (isset($_GET['order_id'])) {
    $order_id = intval($_GET['order_id']);
    
    // Check if order status allows delivery management
    $status_check_sql = "SELECT status FROM orders WHERE id = ?";
    $status_stmt = $conn->prepare($status_check_sql);
    $status_stmt->bind_param("i", $order_id);
    $status_stmt->execute();
    $status_result = $status_stmt->get_result();
    
    if ($status_result && $status_result->num_rows > 0) {
        $order_status = $status_result->fetch_assoc()['status'];
        
        // Allow access for orders that are ready for delivery or beyond
        $allowed_statuses = ['Ready for Pickup', 'Out for Delivery', 'Completed', 'Picked'];
        if (!in_array($order_status, $allowed_statuses)) {
            $_SESSION['error_message'] = "You cannot access the delivery management for this order until the order status is updated to 'Ready for Pickup'.";
            header("Location: orders.php");
            exit;
        }
    }
    $status_stmt->close();
    
    $order_sql = "SELECT o.*, u.fullname as customer_name, u.email as customer_email, u.phone as customer_phone,
                 o.order_date, o.order_items
                 FROM orders o 
                 LEFT JOIN users u ON o.user_id = u.id 
                 WHERE o.id = ?";
    $stmt = $conn->prepare($order_sql);
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $order_result = $stmt->get_result();
    
    if ($order_result && $order_result->num_rows > 0) {
        $order_details = $order_result->fetch_assoc();
        
        // Parse order_items JSON from orders table and fetch product images
        $order_text = $order_details['order_items'];
        $order_items = [];
        $parts = explode(',', $order_text);

        foreach ($parts as $part) {
            $part = trim($part);
            if (preg_match('/(.+?) x(\d+) ₱([\d.]+)/', $part, $matches)) {
                $item_name = trim($matches[1]);
                
                // Fetch product image, description, and PRICE from menu_items table
                // Get the actual price from menu_items to ensure accuracy
                $menu_query = "SELECT image_url, description, price FROM menu_items WHERE name = ? LIMIT 1";
                $menu_stmt = $conn->prepare($menu_query);
                $menu_stmt->bind_param("s", $item_name);
                $menu_stmt->execute();
                $menu_result = $menu_stmt->get_result();
                
                $image_url = '';
                $description = '';
                $menu_price = 0; // Price from menu_items table
                
                if ($menu_result && $menu_result->num_rows > 0) {
                    $menu_data = $menu_result->fetch_assoc();
                    $image_url = $menu_data['image_url'] ?? '';
                    $description = $menu_data['description'] ?? '';
                    $menu_price = floatval($menu_data['price'] ?? 0);
                }
                $menu_stmt->close();
                
                $item_quantity = (int)$matches[2];
                
                // Use price from menu_items table if available, otherwise fallback to parsed price
                // This ensures we get the correct current price from the menu
                if ($menu_price > 0) {
                    $item_unit_price = $menu_price;
                    $item_total_price = $menu_price * $item_quantity;
                } else {
                    // Fallback to parsed price if menu price not found
                    $item_total_price = (float)$matches[3];
                    $item_unit_price = $item_quantity > 0 ? $item_total_price / $item_quantity : $item_total_price;
                }
                
                $order_items[] = [
                    'name' => $item_name,
                    'quantity' => $item_quantity,
                    'price' => $item_unit_price,
                    'total_price' => $item_total_price,
                    'image_url' => $image_url,
                    'description' => $description
                ];
            }
        }

        // Attach it to your order details array
        $order_details['items'] = $order_items;
        
        // Check if delivery record exists for this order
        $delivery_sql = "SELECT d.*, u.fullname as rider_name, u.phone as rider_phone 
                        FROM deliveries d 
                        LEFT JOIN users u ON d.rider_id = u.id 
                        WHERE d.order_id = ?";
        $delivery_stmt = $conn->prepare($delivery_sql);
        $delivery_stmt->bind_param("i", $order_id);
        $delivery_stmt->execute();
        $delivery_result = $delivery_stmt->get_result();
        
        if ($delivery_result && $delivery_result->num_rows > 0) {
            $order_details['delivery'] = $delivery_result->fetch_assoc();
        }
        $delivery_stmt->close();
    }
    $stmt->close();
}

// Fetch all deliveries with order and user details - ONLY SHOW READY FOR PICKUP ORDERS
$deliveries = [];

$sql = "SELECT d.id AS delivery_id, o.id AS order_id, 
        d.delivery_date, d.delivery_status, 
        o.status as order_status, d.delivery_address, 
        d.rider_id, d.notes as delivery_notes,
        u.fullname as customer_name, u.email as customer_email, u.phone as customer_phone,
        r.fullname as rider_name, r.phone as rider_phone
        FROM deliveries d
        JOIN orders o ON d.order_id = o.id
        JOIN users u ON o.user_id = u.id
        LEFT JOIN users r ON d.rider_id = r.id
        WHERE o.status = 'Ready for Pickup'  -- ONLY SHOW READY FOR PICKUP ORDERS
        ORDER BY d.delivery_date DESC";

$result = $conn->query($sql);

if ($result === false) {
    $_SESSION['error_message'] = "Error fetching deliveries: " . $conn->error;
    error_log("SQL Error: " . $conn->error);
    error_log("SQL Query: " . $sql);
} else {
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $deliveries[] = $row;
        }
    }
}

// Fetch available riders
$riders = [];
$riders_query = "SELECT id, fullname, phone, email FROM users WHERE role = 'rider' ORDER BY fullname ASC";
$riders_result = $conn->query($riders_query);
if ($riders_result === false) {
    $_SESSION['error_message'] = "Error fetching riders: " . $conn->error;
} else {
    if ($riders_result->num_rows > 0) {
        while ($row = $riders_result->fetch_assoc()) {
            $riders[] = $row;
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FoodTogo - Manage Deliveries</title>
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
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 12px 20px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
            font-size: 14px;
            box-shadow: 0 2px 5px rgba(242, 89, 18, 0.3);
        }
        
        .btn:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(242, 89, 18, 0.4);
        }
        
        .btn-info {
            background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
            box-shadow: 0 2px 5px rgba(23, 162, 184, 0.3);
        }
        
        .btn-info:hover {
            background: linear-gradient(135deg, #138496 0%, #17a2b8 100%);
            box-shadow: 0 4px 8px rgba(23, 162, 184, 0.4);
        }
        
        .btn-warning {
            background: linear-gradient(135deg, var(--warning) 0%, #e67e22 100%);
            box-shadow: 0 2px 5px rgba(243, 156, 18, 0.3);
        }
        
        .btn-warning:hover {
            background: linear-gradient(135deg, #e67e22 0%, var(--warning) 100%);
            box-shadow: 0 4px 8px rgba(243, 156, 18, 0.4);
        }
        
        .btn-success {
            background: linear-gradient(135deg, var(--success) 0%, #219653 100%);
            box-shadow: 0 2px 5px rgba(39, 174, 96, 0.3);
        }
        
        .btn-success:hover {
            background: linear-gradient(135deg, #219653 0%, var(--success) 100%);
            box-shadow: 0 4px 8px rgba(39, 174, 96, 0.4);
        }
        
        .btn-secondary {
            background: linear-gradient(135deg, #6c757d 0%, #5a6268 100%);
            box-shadow: 0 2px 5px rgba(108, 117, 125, 0.3);
        }
        
        .btn-secondary:hover {
            background: linear-gradient(135deg, #5a6268 0%, #6c757d 100%);
            box-shadow: 0 4px 8px rgba(108, 117, 125, 0.4);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            box-shadow: 0 2px 5px rgba(242, 89, 18, 0.3);
        }
        
        .btn-primary:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            box-shadow: 0 4px 8px rgba(242, 89, 18, 0.4);
        }
        
        .btn-sm {
            padding: 10px 16px;
            font-size: 13px;
        }
        
        /* Card Styles */
        .card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            margin-bottom: 28px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-left: 5px solid var(--primary);
            position: relative;
            overflow: hidden;
        }
        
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

        .card:hover {
            transform: translateY(-5px);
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

        .card-title {
            color: var(--dark);
            font-size: 22px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
            border-radius: 12px;
            border: 1px solid var(--border);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .data-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background: white;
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

        /* Status Badges - UPDATED FOR READY FOR PICKUP */
        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: capitalize;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-align: center;
            min-width: 120px;
            justify-content: center;
            letter-spacing: 0.3px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        
        .status-badge:hover {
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
        .status-assigned {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
            border: 1px solid rgba(30, 64, 175, 0.2);
        }

        .status-picked-up {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E3A8A;
            border: 1px solid rgba(30, 58, 138, 0.2);
        }

        .status-out-for-delivery {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
            border: 1px solid rgba(30, 64, 175, 0.2);
        }

        .status-delivered {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 1px solid rgba(6, 95, 70, 0.2);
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

        /* NEW: Specific style for Ready for Pickup - GREEN */
        .status-ready-for-pickup {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 1px solid rgba(6, 95, 70, 0.2);
            font-weight: 700;
        }

        /* NEW: Specific style for Picked - PURPLE */
        .status-picked {
            background: linear-gradient(135deg, #E9D5FF 0%, #DDD6FE 100%);
            color: #6B21A8;
            border: 1px solid rgba(107, 33, 168, 0.2);
            font-weight: 700;
        }

        /* Form Elements */
        .form-select {
            padding: 12px 16px;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 14px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            min-width: 150px;
            font-weight: 500;
            cursor: pointer;
        }

        .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(242, 89, 18, 0.15);
            background: white;
            transform: translateY(-1px);
        }
        
        .form-select:hover {
            border-color: rgba(242, 89, 18, 0.3);
        }

        /* Utility Classes */
        .d-flex { display: flex; }
        .gap-2 { gap: 8px; }
        .align-items-center { align-items: center; }
        .flex-wrap { flex-wrap: wrap; }
        .text-center { text-align: center; }
        .mb-4 { margin-bottom: 16px; }
        .mt-3 { margin-top: 12px; }

        /* Alert Styles */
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

        /* Mobile Menu Toggle */
        .mobile-menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1000;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 8px;
            padding: 10px;
            cursor: pointer;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }

        /* Order Details Styles */
        .order-details-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            margin-bottom: 28px;
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-left: 5px solid var(--success);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .order-details-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--card-shadow-hover);
        }

        .order-details-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .order-details-title {
            color: var(--dark);
            font-size: 22px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .order-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .order-info-item {
            padding: 18px;
            background: rgba(255, 255, 255, 0.6);
            backdrop-filter: blur(10px);
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, 0.5);
            transition: all 0.3s ease;
        }
        
        .order-info-item:hover {
            background: rgba(255, 255, 255, 0.8);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .order-info-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
            font-size: 14px;
        }

        .order-info-value {
            color: var(--gray);
            font-size: 16px;
        }

        .order-items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .order-items-table th {
            background: var(--primary);
            color: white;
            padding: 15px 12px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
        }

        .order-items-table td {
            padding: 12px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }

        .order-items-table tr:last-child td {
            border-bottom: none;
        }

        .order-items-table tr:nth-child(even) {
            background: #f9f9f9;
        }

        .order-items-table tr:hover {
            background: #f1f1f1;
        }

        .item-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid var(--border);
        }

        .item-name {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .item-description {
            color: var(--gray);
            font-size: 12px;
            line-height: 1.4;
        }

        .item-price, .item-quantity, .item-subtotal {
            font-weight: 600;
            color: var(--dark);
        }

        .item-price {
            color: var(--primary);
        }

        .item-subtotal {
            color: var(--success);
        }

        .total-row {
            background: var(--primary-bg) !important;
            font-weight: 700;
            font-size: 16px;
        }

        .total-row td {
            padding: 15px 12px;
            border-top: 2px solid var(--primary);
        }

        /* Delivery Assignment Styles */
        .delivery-assignment {
            background: rgba(248, 249, 250, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            padding: 24px;
            margin-top: 24px;
            border: 1px solid rgba(255, 255, 255, 0.5);
            transition: all 0.3s ease;
        }
        
        .delivery-assignment:hover {
            background: rgba(248, 249, 250, 0.95);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .delivery-assignment h4 {
            margin-bottom: 15px;
            color: var(--dark);
        }

        .assignment-form {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        /* Delivery Actions */
        .delivery-actions {
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid var(--primary);
            margin-top: 15px;
        }

        /* Assign Rider Modal */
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

        .modal-title {
            color: var(--dark);
            font-size: 22px;
            font-weight: 700;
            letter-spacing: -0.5px;
            display: flex;
            align-items: center;
            gap: 10px;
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

        /* Action Buttons Container */
        .action-buttons {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
                transform: translateX(-100%);
            }
            
            .sidebar.open {
                transform: translateX(0);
            }
            
            .sidebar-header span, .sidebar-menu span {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
            }
            
            .mobile-menu-toggle {
                display: block;
            }
        }
        
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .data-table {
                font-size: 14px;
            }
            
            .data-table th,
            .data-table td {
                padding: 10px 8px;
            }
            
            .d-flex.gap-2 {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .form-select {
                min-width: 120px;
            }
            
            .order-info-grid {
                grid-template-columns: 1fr;
            }

            .order-items-table {
                font-size: 14px;
            }

            .order-items-table th,
            .order-items-table td {
                padding: 8px 6px;
            }

            .item-image {
                width: 50px;
                height: 50px;
            }

            .assignment-form {
                flex-direction: column;
                align-items: stretch;
            }

            .status-badge {
                padding: 6px 12px;
                min-width: 100px;
                font-size: 11px;
            }

            .delivery-actions {
                text-align: center;
            }

            .delivery-actions form {
                display: block;
                margin-bottom: 10px;
            }

            .action-buttons {
                flex-direction: column;
                align-items: stretch;
            }
        }
        
        @media (max-width: 576px) {
            .content {
                padding: 20px;
            }
            
            .card {
                padding: 20px;
            }
            
            .card-title {
                font-size: 18px;
            }
            
            .btn {
                padding: 10px 15px;
                font-size: 13px;
            }
            
            .order-items-table {
                font-size: 12px;
            }
            
            .order-items-table th,
            .order-items-table td {
                padding: 6px 4px;
            }

            .item-image {
                width: 40px;
                height: 40px;
            }

            .status-badge {
                padding: 5px 10px;
                min-width: 90px;
                font-size: 10px;
            }
        }
    </style>
</head>
<body>
    <!-- Mobile Menu Toggle -->
    <button class="mobile-menu-toggle" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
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
                <li><a href="ManageDelivery.php" class="active"><i class="fas fa-truck"></i> <span>Manage Delivery</span></a></li>
                <li><a href="manage_cancellation.php"><i class="fas fa-ban"></i> <span>Manage Cancellations</span></a></li>
            </ul>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <h1>Manage Deliveries</h1>
                <p>Track and manage delivery operations</p>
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
                    <i class="fas fa-check-circle"></i>
                    <?php echo $_SESSION['success_message']; ?>
                    <?php unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $_SESSION['error_message']; ?>
                    <?php unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>

            <!-- Show Order Details ONLY when order_id is provided -->
            <?php if (isset($_GET['order_id']) && $order_details): ?>
                <div class="order-details-card">
                    <div class="order-details-header">
                        <h3 class="order-details-title">
                            <i class="fas fa-shopping-bag"></i>
                            Order #<?php echo $order_details['id']; ?> Details
                        </h3>
                        <a href="ManageDelivery.php" class="btn btn-warning">
                            <i class="fas fa-arrow-left"></i> Back to Deliveries
                        </a>
                    </div>
                    
                    <div class="order-info-grid">
                        <div class="order-info-item">
                            <div class="order-info-label">Customer Name</div>
                            <div class="order-info-value"><?php echo htmlspecialchars($order_details['customer_name'] ?: 'Customer'); ?></div>
                        </div>
                        <div class="order-info-item">
                            <div class="order-info-label">Customer Email</div>
                            <div class="order-info-value"><?php echo htmlspecialchars($order_details['customer_email'] ?: 'N/A'); ?></div>
                        </div>
                        <div class="order-info-item">
                            <div class="order-info-label">Customer Phone</div>
                            <div class="order-info-value"><?php echo htmlspecialchars($order_details['customer_phone'] ?: 'N/A'); ?></div>
                        </div>
                        <div class="order-info-item">
                            <div class="order-info-label">Order Date</div>
                            <div class="order-info-value"><?php echo date('M d, Y g:i A', strtotime($order_details['order_date'])); ?></div>
                        </div>
                        <div class="order-info-item">
                            <div class="order-info-label">Total Amount</div>
                            <div class="order-info-value">₱<?php echo number_format($order_details['total_amount'], 2); ?></div>
                        </div>
                        <div class="order-info-item">
                            <div class="order-info-label">Order Status</div>
                            <div class="order-info-value">
                                <?php
                                    // Use the specific class for Ready for Pickup and Picked
                                    if ($order_details['status'] === 'Ready for Pickup') {
                                        $status_class = 'ready-for-pickup';
                                    } elseif ($order_details['status'] === 'Picked') {
                                        $status_class = 'picked';
                                    } else {
                                        $status_class = strtolower(str_replace(' ', '-', $order_details['status']));
                                    }
                                ?>
                                <span class="status-badge status-<?php echo $status_class; ?>">
                                    <?php echo $order_details['status']; ?>
                                </span>
                            </div>
                        </div>
                        <div class="order-info-item">
                            <div class="order-info-label">Delivery Address</div>
                            <div class="order-info-value"><?php echo htmlspecialchars($order_details['delivery_address'] ?: 'N/A'); ?></div>
                        </div>
                        <div class="order-info-item">
                            <div class="order-info-label">Payment Method</div>
                            <div class="order-info-value"><?php echo htmlspecialchars($order_details['payment_method'] ?: 'N/A'); ?></div>
                        </div>
                        <div class="order-info-item">
                            <div class="order-info-label">Customer Notes</div>
                            <div class="order-info-value"><?php echo htmlspecialchars($order_details['customer_notes'] ?: 'No notes'); ?></div>
                        </div>
                    </div>
                    
                    <!-- Delivery Assignment Section -->
                    <?php if (empty($order_details['delivery'])): ?>
                        <div class="delivery-assignment">
                            <h4><i class="fas fa-user-plus"></i> Assign Rider for Delivery</h4>
                            <p class="mb-4">This order is ready for delivery. Please assign a rider to handle the delivery.</p>
                            
                            <form method="POST" class="assignment-form">
                                <input type="hidden" name="order_id" value="<?php echo $order_details['id']; ?>">
                                <select name="rider_id" required class="form-select">
                                    <option value="">Select Delivery Rider</option>
                                    <?php foreach ($riders as $rider): ?>
                                        <option value="<?php echo $rider['id']; ?>">
                                            <?php echo htmlspecialchars($rider['fullname']); ?> 
                                            (<?php echo htmlspecialchars($rider['phone']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" name="assign_rider" class="btn btn-success">
                                    <i class="fas fa-user-check"></i> Assign Rider
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="delivery-assignment" style="background: #e8f5e8;">
                            <h4><i class="fas fa-check-circle"></i> Delivery Assigned</h4>
                            <div class="order-info-grid">
                                <?php if (!empty($order_details['delivery']['rider_name'])): ?>
                                <div class="order-info-item">
                                    <div class="order-info-label">Assigned Rider</div>
                                    <div class="order-info-value">
                                        <strong><?php echo htmlspecialchars($order_details['delivery']['rider_name']); ?></strong>
                                        <br>
                                        <small>Phone: <?php echo htmlspecialchars($order_details['delivery']['rider_phone']); ?></small>
                                    </div>
                                </div>
                                <?php else: ?>
                                <div class="order-info-item">
                                    <div class="order-info-label">Assigned Rider</div>
                                    <div class="order-info-value">
                                        <span style="color: var(--gray); font-style: italic;">Select Rider</span>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <div class="order-info-item">
                                    <div class="order-info-label">Delivery Status</div>
                                    <div class="order-info-value">
                                        <?php
                                            $delivery_status_class = strtolower(str_replace(' ', '-', $order_details['delivery']['delivery_status']));
                                        ?>
                                        <span class="status-badge status-<?php echo $delivery_status_class; ?>">
                                            <?php echo $order_details['delivery']['delivery_status']; ?>
                                        </span>
                                    </div>
                                </div>
                                <?php if (!empty($order_details['delivery']['delivery_date'])): ?>
                                <div class="order-info-item">
                                    <div class="order-info-label">Delivery Date</div>
                                    <div class="order-info-value"><?php echo date('M d, Y', strtotime($order_details['delivery']['delivery_date'])); ?></div>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Assign Rider Button -->
                            <div class="assignment-form">
                                <button type="button" class="btn btn-secondary" onclick="openAssignRiderModal(<?php echo $order_details['id']; ?>, '<?php echo htmlspecialchars($order_details['delivery']['rider_name'] ?? ''); ?>')">
                                    <i class="fas fa-user-plus"></i> Assign Rider
                                </button>
                            </div>

                            <!-- Delivery Actions -->
                            <?php if (!empty($order_details['delivery']) && $order_details['delivery']['delivery_status'] == 'Out for Delivery'): ?>
                            <div class="delivery-actions">
                                <form method="POST" style="display: inline-block;">
                                    <input type="hidden" name="order_id" value="<?php echo $order_details['id']; ?>">
                                    <button type="submit" name="mark_picked" class="btn btn-warning">
                                        <i class="fas fa-box"></i> Mark as Picked
                                    </button>
                                </form>
                                
                                <form method="POST" style="display: inline-block; margin-left: 10px;">
                                    <input type="hidden" name="order_id" value="<?php echo $order_details['id']; ?>">
                                    <button type="submit" name="mark_delivered" class="btn btn-success">
                                        <i class="fas fa-check-circle"></i> Mark as Delivered
                                    </button>
                                </form>
                            </div>
                            <?php elseif (!empty($order_details['delivery']) && $order_details['delivery']['delivery_status'] == 'picked'): ?>
                            <div class="delivery-actions">
                                <form method="POST" style="display: inline-block;">
                                    <input type="hidden" name="order_id" value="<?php echo $order_details['id']; ?>">
                                    <button type="submit" name="mark_delivered" class="btn btn-success">
                                        <i class="fas fa-check-circle"></i> Mark as Delivered
                                    </button>
                                </form>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Order Items Section -->
                    <h4 style="margin: 30px 0 15px 0; color: var(--dark); border-bottom: 2px solid var(--primary); padding-bottom: 10px;">
                        <i class="fas fa-list-alt"></i> Order Items
                    </h4>
                    <div class="table-responsive">
                        <table class="order-items-table">
                            <thead>
                                <tr>
                                    <th style="width: 80px;">Image</th>
                                    <th>Name</th>
                                    <th style="width: 100px;">Price</th>
                                    <th style="width: 80px;">Quantity</th>
                                    <th style="width: 120px;">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($order_details['items'])): ?>
                                    <?php 
                                    $total_amount = 0;
                                    foreach ($order_details['items'] as $item): 
                                        $item_price = $item['price'] ?? 0;
                                        $quantity = $item['quantity'] ?? 1;
                                        $subtotal = $item_price * $quantity;
                                        $total_amount += $subtotal;
                                    ?>
                                        <tr>
                                            <td>
                                                <?php if (!empty($item['image_url'])): ?>
                                                    <img src="<?php echo htmlspecialchars($item['image_url']); ?>" 
                                                         alt="<?php echo htmlspecialchars($item['name']); ?>" 
                                                         class="item-image"
                                                         onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHZpZXdCb3g9IjAgMCA2MCA2MCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHJlY3Qgd2lkdGg9IjYwIiBoZWlnaHQ9IjYwIiBmaWxsPSIjRjBGMEYwIi8+CjxwYXRoIGQ9Ik0yMCAyMEg0MFY0MEgyMFYyMFoiIGZpbGw9IiNDQ0NDQ0MiLz4KPHBhdGggZD0iTTI2IDI2VjM0SDM0VjI2SDI2WiIgZmlsbD0iIzk5OTk5OSIvPgo8L3N2Zz4K'">
                                                <?php else: ?>
                                                    <div style="width: 60px; height: 60px; background: #f0f0f0; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                                                        <i class="fas fa-utensils" style="color: #ccc; font-size: 20px;"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="item-name"><?php echo htmlspecialchars($item['name'] ?? 'Unknown Item'); ?></div>
                                                <?php if (!empty($item['description'])): ?>
                                                    <div class="item-description"><?php echo htmlspecialchars($item['description']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="item-price">₱<?php echo number_format($item_price, 2); ?></td>
                                            <td class="item-quantity"><?php echo $quantity; ?></td>
                                            <td class="item-subtotal">₱<?php echo number_format($subtotal, 2); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="total-row">
                                        <td colspan="4" style="text-align: right; font-weight: bold; color: var(--dark);">
                                            Total Amount:
                                        </td>
                                        <td style="font-weight: bold; color: var(--success); font-size: 18px;">
                                            ₱<?php echo number_format($total_amount, 2); ?>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="text-center" style="padding: 3rem; color: var(--gray);">
                                            <i class="fas fa-shopping-basket" style="font-size: 48px; margin-bottom: 15px; display: block; color: var(--gray-light);"></i>
                                            <h4 style="color: var(--gray); margin-bottom: 10px;">No items found for this order</h4>
                                            <p style="color: var(--gray);">There are no items associated with this order.</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php else: ?>
                <!-- Show All Deliveries Table when no specific order is selected -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-truck"></i>
                            All Deliveries
                        </h3>
                    </div>
                    <div class="card-body">
                        <!-- Action Buttons Container -->
                        <div class="action-buttons">
                            <!-- Create Missing Deliveries Button -->
                            <form method="POST" style="display: inline-block;">
                                <button type="submit" name="create_missing_deliveries" class="btn btn-info">
                                    <i class="fas fa-plus"></i>
                                    Create Missing Delivery Records
                                </button>
                            </form>
                            
                            <!-- Refresh Button -->
                            <form method="POST" style="display: inline-block;">
                                <button type="submit" name="refresh_data" class="btn btn-primary">
                                    <i class="fas fa-sync-alt"></i>
                                    Refresh Data
                                </button>
                            </form>
                        </div>
                        
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Delivery ID</th>
                                        <th>Order ID</th>
                                        <th>Customer</th>
                                        <th>Delivery Date</th>
                                        <th>Order Status</th>
                                        <th>Delivery Status</th>
                                        <th>Rider</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($deliveries)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center" style="padding: 2rem; color: var(--gray);">
                                                <i class="fas fa-truck" style="font-size: 48px; margin-bottom: 10px; display: block;"></i>
                                                No deliveries found.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($deliveries as $delivery): ?>
                                            <tr>
                                                <td>#<?php echo str_pad($delivery['delivery_id'], 4, '0', STR_PAD_LEFT); ?></td>
                                                <td>#<?php echo str_pad($delivery['order_id'], 4, '0', STR_PAD_LEFT); ?></td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($delivery['customer_name']); ?></strong>
                                                    <br>
                                                    <small style="color: var(--gray);"><?php echo htmlspecialchars($delivery['customer_email']); ?></small>
                                                    <br>
                                                    <small style="color: var(--primary);"><?php echo htmlspecialchars($delivery['customer_phone']); ?></small>
                                                </td>
                                                <td>
                                                    <?php if (!empty($delivery['delivery_date'])): ?>
                                                        <?php echo date('M d, Y', strtotime($delivery['delivery_date'])); ?>
                                                    <?php else: ?>
                                                        <span style="color: var(--gray); font-style: italic;">Not set</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php 
                                                    // Use the specific class for Ready for Pickup and Picked
                                                    if ($delivery['order_status'] === 'Ready for Pickup') {
                                                        $orderStatusClass = 'ready-for-pickup';
                                                    } elseif ($delivery['order_status'] === 'Picked') {
                                                        $orderStatusClass = 'picked';
                                                    } else {
                                                        $orderStatusClass = strtolower(str_replace(' ', '-', $delivery['order_status']));
                                                    }
                                                    ?>
                                                    <span class="status-badge status-<?php echo $orderStatusClass; ?>">
                                                        <?php echo $delivery['order_status']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php 
                                                    $deliveryStatusClass = strtolower(str_replace(' ', '-', $delivery['delivery_status']));
                                                    ?>
                                                    <span class="status-badge status-<?php echo $deliveryStatusClass; ?>">
                                                        <?php echo $delivery['delivery_status']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if (!empty($delivery['rider_name'])): ?>
                                                        <div>
                                                            <strong><?php echo htmlspecialchars($delivery['rider_name']); ?></strong>
                                                            <br>
                                                            <small style="color: var(--gray);"><?php echo htmlspecialchars($delivery['rider_phone']); ?></small>
                                                        </div>
                                                    <?php else: ?>
                                                        <span style="color: var(--gray); font-style: italic;">Select Rider</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="d-flex gap-2 flex-wrap">
                                                        <a href="ManageDelivery.php?order_id=<?php echo $delivery['order_id']; ?>" class="btn btn-info btn-sm">
                                                            <i class="fas fa-eye"></i>
                                                            View Details
                                                        </a>
                                                        
                                                        <?php if (!$delivery['rider_id']): ?>
                                                            <form method="POST" class="d-flex gap-2 align-items-center">
                                                                <input type="hidden" name="order_id" value="<?php echo $delivery['order_id']; ?>">
                                                                <select name="rider_id" required class="form-select">
                                                                    <option value="">Select Delivery Rider</option>
                                                                    <?php foreach ($riders as $rider): ?>
                                                                        <option value="<?php echo $rider['id']; ?>">
                                                                            <?php echo htmlspecialchars($rider['fullname']); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <button type="submit" name="assign_rider" class="btn btn-success btn-sm">
                                                                    <i class="fas fa-user-plus"></i>
                                                                    Assign Rider
                                                                </button>
                                                            </form>
                                                        <?php else: ?>
                                                            <div class="d-flex gap-2 align-items-center">
                                                                <button type="button" class="btn btn-secondary btn-sm" onclick="openAssignRiderModal(<?php echo $delivery['order_id']; ?>, '<?php echo htmlspecialchars($delivery['rider_name'] ?? ''); ?>')">
                                                                    <i class="fas fa-user-plus"></i>
                                                                    Assign Rider
                                                                </button>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Assign Rider Modal -->
    <div class="modal" id="assignRiderModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">
                    <i class="fas fa-user-plus"></i>
                    Assign Rider
                </h3>
                <button type="button" class="close-modal" onclick="closeAssignRiderModal()">&times;</button>
            </div>
            <div class="modal-body">
                <p id="currentRiderInfo" class="mb-4"></p>
                <form method="POST" id="assignRiderForm">
                    <input type="hidden" name="order_id" id="assignRiderOrderId">
                    <div class="mb-4">
                        <label for="new_rider_id" class="order-info-label">Select Rider:</label>
                        <select name="rider_id" id="new_rider_id" required class="form-select" style="width: 100%; margin-top: 8px;">
                            <option value="">Select Delivery Rider</option>
                            <?php foreach ($riders as $rider): ?>
                                <option value="<?php echo $rider['id']; ?>">
                                    <?php echo htmlspecialchars($rider['fullname']); ?> 
                                    (<?php echo htmlspecialchars($rider['phone']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-secondary" onclick="closeAssignRiderModal()">Cancel</button>
                        <button type="submit" name="assign_rider" class="btn btn-success">Assign Rider</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Mobile sidebar toggle
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('open');
        }

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('sidebar');
            const toggleBtn = document.querySelector('.mobile-menu-toggle');
            
            if (window.innerWidth <= 992 && 
                !sidebar.contains(event.target) && 
                !toggleBtn.contains(event.target)) {
                sidebar.classList.remove('open');
            }
        });

        // Add active state to current page nav link
        document.addEventListener('DOMContentLoaded', function() {
            const currentPage = window.location.pathname.split('/').pop();
            const navLinks = document.querySelectorAll('.sidebar-menu a');
            navLinks.forEach(link => {
                if (link.getAttribute('href') === currentPage) {
                    link.classList.add('active');
                }
            });
        });

        // Assign Rider Modal Functions
        function openAssignRiderModal(orderId, currentRiderName) {
            document.getElementById('assignRiderOrderId').value = orderId;
            if (currentRiderName && currentRiderName.trim() !== '') {
                document.getElementById('currentRiderInfo').textContent = 'Current Rider: ' + currentRiderName;
            } else {
                document.getElementById('currentRiderInfo').textContent = 'Current Rider: Select Rider';
            }
            document.getElementById('assignRiderModal').style.display = 'flex';
        }

        function closeAssignRiderModal() {
            document.getElementById('assignRiderModal').style.display = 'none';
            document.getElementById('new_rider_id').value = '';
        }

        // Close modal when clicking outside
        document.getElementById('assignRiderModal').addEventListener('click', function(event) {
            if (event.target === this) {
                closeAssignRiderModal();
            }
        });

        // Auto-refresh functionality (optional - uncomment if needed)
        /*
        // Auto-refresh every 30 seconds
        setInterval(function() {
            if (!document.getElementById('assignRiderModal').style.display || 
                document.getElementById('assignRiderModal').style.display === 'none') {
                window.location.reload();
            }
        }, 30000);
        */
    </script>
</body>
</html>