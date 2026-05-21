<?php
// rider_dashboard.php - Rider Dashboard for Food Delivery System

// Start session first
session_start();

// Check if user is logged in and is a rider
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser']['type'] !== 'rider') {
    header('Location: ../Customer/Menu.php');
    exit();
}

// Function to validate rider session and check for blocked status
function validateRiderSession() {
    // If user is logged in, verify their status
    if (isset($_SESSION['currentUser']) && $_SESSION['currentUser'] !== null) {
        $userId = $_SESSION['currentUser']['id'];
        $userType = $_SESSION['currentUser']['type'] ?? $_SESSION['currentUser']['role'] ?? '';
        
        // If customer tries to access rider pages, redirect to customer menu
        if ($userType === 'customer') {
            $_SESSION['login_error'] = "❌ Customers cannot access rider pages.";
            header('Location: ../Customer/Menu.php');
            exit();
        }
        
        // Check if rider is blocked - need to get database connection first
        $conn_paths = [
            '../Customer/conn.php',
            '../conn.php',
            '../../conn.php',
            'conn.php'
        ];
        
        $conn = null;
        foreach ($conn_paths as $path) {
            if (file_exists($path)) {
                try {
                    include $path;
                    if ($conn && $conn->ping()) {
                        break;
                    }
                } catch (Exception $e) {
                    continue;
                }
            }
        }
        
        if (!$conn) {
            $conn = new mysqli("localhost", "root", "", "foodtogo");
        }
        
        if ($conn && !$conn->connect_error) {
            $check_sql = "SELECT status, role FROM users WHERE id = ?";
            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bind_param("i", $userId);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result && $check_result->num_rows > 0) {
                $user_data = $check_result->fetch_assoc();
                
                // If rider is blocked, log them out and redirect
                if (isset($user_data['status']) && $user_data['status'] === 'inactive' && $user_data['role'] === 'rider') {
                    // Clear session
                    $_SESSION['currentUser'] = null;
                    $_SESSION['loggedin'] = false;
                    $_SESSION['login_error'] = "❌ Your account has been blocked. Please contact support.";
                    $check_stmt->close();
                    header('Location: ../Customer/Menu.php');
                    exit();
                }
            }
            if (isset($check_stmt)) {
                $check_stmt->close();
            }
        }
    }
}

// Validate rider session
validateRiderSession();

$riderId = $_SESSION['currentUser']['id'];
$riderName = $_SESSION['currentUser']['fullname'];

require_once __DIR__ . '/message_helpers.php';
$sidebarUnreadMessages = 0;

// Initialize database connection variables
$conn = null;
$db_connected = false;
$database_error = '';

// Try to include conn.php from different possible locations
$conn_paths = [
    '../conn.php',
    '../../conn.php',
    'conn.php'
];

foreach ($conn_paths as $path) {
    if (file_exists($path)) {
        try {
            include $path;
            // Test the connection
            if ($conn && $conn->ping()) {
                $db_connected = true;
                break;
            }
        } catch (Exception $e) {
            $database_error = $e->getMessage();
            continue;
        }
    }
}

// If conn.php doesn't exist or connection failed, try direct connection
if (!$db_connected) {
    try {
        // Try different database names that might exist
        $databases = ['foodtogo'];
        $db_host = 'localhost';
        $db_user = 'root';
        $db_pass = '';
        
        foreach ($databases as $db_name) {
            $test_conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
            if (!$test_conn->connect_error) {
                $conn = $test_conn;
                $db_connected = true;
                break;
            }
        }
        
        // If no database found, try connection without database
        if (!$db_connected) {
            $conn = @new mysqli($db_host, $db_user, $db_pass);
            if ($conn->connect_error) {
                $conn = null;
                $database_error = "Database connection failed: " . $conn->connect_error;
            } else {
                $db_connected = true;
            }
        }
    } catch (Exception $e) {
        $database_error = $e->getMessage();
        $conn = null;
    }
}

// Initialize variables
$totalDeliveries = 0;
$pendingDeliveries = 0;
$completedToday = 0;
$totalCompleted = 0;
$recentDeliveries = [];

// Create uploads directory if it doesn't exist
$uploadDir = 'proof_of_delivery/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Fetch data from database if connected
if ($db_connected && $conn) {
    try {
        // Check if deliveries table exists
        $table_check = $conn->query("SHOW TABLES LIKE 'deliveries'");
        
        if ($table_check && $table_check->num_rows > 0) {
            // Get total deliveries count
            $sql = "SELECT COUNT(*) as total FROM deliveries WHERE rider_id = ?";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $riderId);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($row = $result->fetch_assoc()) {
                    $totalDeliveries = $row['total'];
                }
                $stmt->close();
            }

            // Get pending deliveries count
            $sql = "SELECT COUNT(*) as pending FROM deliveries WHERE rider_id = ? AND (delivery_status = 'out for delivery' OR delivery_status = 'Out for Delivery')";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $riderId);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($row = $result->fetch_assoc()) {
                    $pendingDeliveries = $row['pending'];
                }
                $stmt->close();
            }

            // Get today's completed deliveries
            $today = date('Y-m-d');
            $sql = "SELECT COUNT(*) as completed_today FROM deliveries WHERE rider_id = ? AND delivery_status = 'delivered' AND DATE(delivery_date) = ?";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("is", $riderId, $today);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($row = $result->fetch_assoc()) {
                    $completedToday = $row['completed_today'];
                }
                $stmt->close();
            }

            // Get total completed deliveries
            $sql = "SELECT COUNT(*) as total_completed FROM deliveries WHERE rider_id = ? AND delivery_status = 'delivered'";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $riderId);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($row = $result->fetch_assoc()) {
                    $totalCompleted = $row['total_completed'];
                }
                $stmt->close();
            }

            // Fetch recent deliveries
            $sql = "SELECT d.*, o.total_amount, o.status as order_status, u.fullname as customer_name, u.phone as customer_phone, u.email as customer_email
                    FROM deliveries d 
                    LEFT JOIN orders o ON d.order_id = o.id 
                    LEFT JOIN users u ON o.user_id = u.id 
                    WHERE d.rider_id = ? 
                    ORDER BY d.id DESC 
                    LIMIT 10";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $riderId);
                $stmt->execute();
                $result = $stmt->get_result();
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
                    
                    $recentDeliveries[] = $row;
                }
                $stmt->close();
            }
        }

        // Handle delivery status updates
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            if ($_POST['action'] === 'update_status') {
                $deliveryId = $_POST['delivery_id'];
                $newStatus = $_POST['status'];
                
                // Debug information
                error_log("Updating delivery status - Delivery ID: $deliveryId, New Status: $newStatus, Rider ID: $riderId");
                
                // Start transaction to ensure both updates happen
                $conn->begin_transaction();
                
                try {
                    // Update delivery status in deliveries table
                    $sql = "UPDATE deliveries SET delivery_status = ? WHERE id = ? AND rider_id = ?";
                    $stmt = $conn->prepare($sql);
                    if ($stmt) {
                        $stmt->bind_param("sii", $newStatus, $deliveryId, $riderId);
                        
                        if ($stmt->execute()) {
                            error_log("Successfully updated delivery status in deliveries table");
                            
                            // Get the order_id from the delivery
                            $getOrderSql = "SELECT order_id FROM deliveries WHERE id = ? AND rider_id = ?";
                            $getOrderStmt = $conn->prepare($getOrderSql);
                            if ($getOrderStmt) {
                                $getOrderStmt->bind_param("ii", $deliveryId, $riderId);
                                $getOrderStmt->execute();
                                $orderResult = $getOrderStmt->get_result();
                                
                                if ($orderRow = $orderResult->fetch_assoc()) {
                                    $orderId = $orderRow['order_id'];
                                    error_log("Found order ID: $orderId for delivery ID: $deliveryId");
                                    
                                    // Update the order status based on delivery status
                                    if ($newStatus === 'picked') {
                                        // Update order status to 'Picked'
                                        $updateOrderSql = "UPDATE orders SET status = 'Picked' WHERE id = ?";
                                        $updateStmt = $conn->prepare($updateOrderSql);
                                        if ($updateStmt) {
                                            $updateStmt->bind_param("i", $orderId);
                                            if ($updateStmt->execute()) {
                                                error_log("Successfully updated order status to 'Picked' for order ID: $orderId");
                                            } else {
                                                throw new Exception("Failed to update order status to Picked: " . $updateStmt->error);
                                            }
                                            $updateStmt->close();
                                        } else {
                                            throw new Exception("Failed to prepare order status update statement");
                                        }
                                    } elseif ($newStatus === 'delivered') {
                                        // Update order status to 'Completed' and settle COD payments
                                        $updateOrderSql = "
                                            UPDATE orders 
                                            SET status = 'Completed',
                                                payment_status = CASE 
                                                    WHEN LOWER(payment_method) = 'cod' THEN 'paid' 
                                                    ELSE payment_status 
                                                END
                                            WHERE id = ?
                                        ";
                                        $updateStmt = $conn->prepare($updateOrderSql);
                                        if ($updateStmt) {
                                            $updateStmt->bind_param("i", $orderId);
                                            if ($updateStmt->execute()) {
                                                error_log("Successfully updated order status to 'Completed' for order ID: $orderId");
                                            } else {
                                                throw new Exception("Failed to update order status to Completed: " . $updateStmt->error);
                                            }
                                            $updateStmt->close();
                                        } else {
                                            throw new Exception("Failed to prepare order status update statement");
                                        }
                                    } else {
                                        error_log("No order status update needed for delivery status: $newStatus");
                                    }
                                } else {
                                    throw new Exception("Could not find order_id for delivery ID: $deliveryId");
                                }
                                $getOrderStmt->close();
                            } else {
                                throw new Exception("Failed to prepare order_id retrieval statement");
                            }
                            
                            $conn->commit();
                            $_SESSION['success_message'] = "Delivery status updated successfully! Both delivery and order status have been synchronized.";
                            error_log("Transaction committed successfully");
                            
                        } else {
                            throw new Exception("Failed to update delivery status: " . $stmt->error);
                        }
                        $stmt->close();
                    } else {
                        throw new Exception("Database error: Could not prepare delivery status update statement");
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $_SESSION['error_message'] = "Error updating delivery status: " . $e->getMessage();
                    error_log("Error updating delivery status: " . $e->getMessage());
                }
                
                // Refresh page to show updated data
                header("Location: rider_dashboard.php");
                exit();
            }
            
            // Handle proof of delivery image upload
            if ($_POST['action'] === 'upload_proof') {
                $deliveryId = $_POST['delivery_id'];
                $customerEmail = $_POST['customer_email'];
                
                // Check if proof has already been uploaded
                $checkProof = $conn->prepare("SELECT proof_of_delivery FROM deliveries WHERE id = ? AND rider_id = ?");
                $checkProof->bind_param("ii", $deliveryId, $riderId);
                $checkProof->execute();
                $proofResult = $checkProof->get_result();
                $proofRow = $proofResult->fetch_assoc();
                $checkProof->close();
                
                if ($proofRow && !empty($proofRow['proof_of_delivery'])) {
                    $_SESSION['error_message'] = "Proof of delivery has already been uploaded for this delivery.";
                    header("Location: rider_dashboard.php");
                    exit();
                }
                
                // Check if file was uploaded
                if (isset($_FILES['proof_of_delivery']) && $_FILES['proof_of_delivery']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['proof_of_delivery'];
                    
                    // Validate file type
                    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
                    $fileType = mime_content_type($file['tmp_name']);
                    
                    if (!in_array($fileType, $allowedTypes)) {
                        $_SESSION['error_message'] = "Only JPG, PNG, and GIF images are allowed.";
                        header("Location: rider_dashboard.php");
                        exit();
                    }
                    
                    // Validate file size (max 5MB)
                    if ($file['size'] > 5 * 1024 * 1024) {
                        $_SESSION['error_message'] = "File size must be less than 5MB.";
                        header("Location: rider_dashboard.php");
                        exit();
                    }
                    
                    // Generate unique filename
                    $fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $fileName = 'proof_' . $deliveryId . '_' . time() . '.' . $fileExtension;
                    $filePath = $uploadDir . $fileName;
                    
                    // Move uploaded file
                    if (move_uploaded_file($file['tmp_name'], $filePath)) {
                        // Update delivery record with proof of delivery path
                        $sql = "UPDATE deliveries SET proof_of_delivery = ?, delivery_status = 'delivered', delivery_date = NOW() WHERE id = ? AND rider_id = ?";
                        $stmt = $conn->prepare($sql);
                        if ($stmt) {
                            $stmt->bind_param("sii", $filePath, $deliveryId, $riderId);
                            
                            if ($stmt->execute()) {
                                // Also update the order status to completed and settle COD payments
                                $updateOrderSql = "
                                    UPDATE orders 
                                    SET status = 'Completed',
                                        payment_status = CASE 
                                            WHEN LOWER(payment_method) = 'cod' THEN 'paid' 
                                            ELSE payment_status 
                                        END
                                    WHERE id IN (SELECT order_id FROM deliveries WHERE id = ?)
                                ";
                                $updateStmt = $conn->prepare($updateOrderSql);
                                if ($updateStmt) {
                                    $updateStmt->bind_param("i", $deliveryId);
                                    $updateStmt->execute();
                                    $updateStmt->close();
                                }
                                
                                $_SESSION['success_message'] = "Proof of delivery uploaded successfully! The customer has been notified.";
                                
                                // Here you could add code to send email notification to customer
                                // sendProofNotification($customerEmail, $filePath);
                                
                            } else {
                                $_SESSION['error_message'] = "Failed to update delivery record: " . $stmt->error;
                            }
                            $stmt->close();
                        } else {
                            $_SESSION['error_message'] = "Database error: Could not prepare update statement";
                        }
                    } else {
                        $_SESSION['error_message'] = "Failed to upload image. Please try again.";
                    }
                } else {
                    $_SESSION['error_message'] = "Please select a valid image file.";
                }
                
                header("Location: rider_dashboard.php");
                exit();
            }
        }
    } catch (Exception $e) {
        $database_error = $e->getMessage();
        error_log("Database error in rider dashboard: " . $e->getMessage());
    }
}

// Calculate unread messages for sidebar badge before closing connection
$sidebarUnreadMessages = getRiderUnreadMessages($conn, $riderId);

// Close database connection if it exists
if ($conn) {
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rider Dashboard - FOOD-2-GO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #3a86ff;
            --primary-dark: #2667cc;
            --primary-light: rgba(58, 134, 255, 0.1);
            --secondary: #ff006e;
            --secondary-light: rgba(255, 0, 110, 0.1);
            --success: #06d6a0;
            --success-light: rgba(6, 214, 160, 0.1);
            --warning: #ffd166;
            --warning-light: rgba(255, 209, 102, 0.1);
            --danger: #ef476f;
            --danger-light: rgba(239, 71, 111, 0.1);
            --dark: #1a1a2e;
            --dark-light: #2d3047;
            --light: #f8f9fa;
            --gray: #6c757d;
            --gray-light: #e9ecef;
            --border: #e0e0e0;
            --shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            --shadow-lg: 0 10px 25px rgba(0, 0, 0, 0.1);
            --radius: 12px;
            --radius-sm: 8px;
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f5f7fb 0%, #f0f2f5 100%);
            color: var(--dark);
            line-height: 1.6;
            min-height: 100vh;
        }

        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 280px;
            background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 25px 0;
            box-shadow: var(--shadow-lg);
            z-index: 100;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: var(--transition);
        }

        .sidebar-header {
            padding: 0 25px 25px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.15);
            margin-bottom: 25px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.6rem;
            font-weight: 800;
            font-family: 'Poppins', sans-serif;
        }

        .logo-icon {
            font-size: 2rem;
            background: rgba(255, 255, 255, 0.2);
            width: 45px;
            height: 45px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .logo-text span {
            color: var(--warning);
        }

        .sidebar-menu {
            list-style: none;
        }

        .menu-section {
            margin-bottom: 30px;
        }

        .menu-title {
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 0 25px;
            margin-bottom: 12px;
            color: rgba(255, 255, 255, 0.6);
            font-weight: 600;
        }

        .menu-item {
            padding: 14px 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            cursor: pointer;
            transition: var(--transition);
            border-left: 4px solid transparent;
            margin: 4px 0;
            border-radius: 0 8px 8px 0;
        }

        .menu-item:hover {
            background-color: rgba(255, 255, 255, 0.12);
            transform: translateX(4px);
        }

        .sidebar-unread-badge {
            margin-left: auto;
            background: var(--warning);
            color: #1a1a2e;
            font-weight: 700;
            padding: 2px 10px;
            border-radius: 999px;
            font-size: 0.85rem;
            min-width: 26px;
            text-align: center;
            box-shadow: var(--shadow);
        }

        .menu-item.active {
            background-color: rgba(255, 255, 255, 0.18);
            border-left-color: var(--warning);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .menu-item i {
            width: 20px;
            text-align: center;
            font-size: 1.1rem;
        }

        /* Main Content Styles */
        .main-content {
            flex: 1;
            padding: 30px;
            margin-left: 280px;
            transition: var(--transition);
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 35px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border);
        }

        .page-title {
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--dark);
            font-family: 'Poppins', sans-serif;
            position: relative;
            display: inline-block;
        }

        .page-title::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 0;
            width: 60px;
            height: 4px;
            background: var(--primary);
            border-radius: 2px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
            background: white;
            padding: 10px 20px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
        }

        .user-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 1.1rem;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .user-details {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            font-size: 1rem;
        }

        .user-role {
            font-size: 0.85rem;
            color: var(--gray);
        }

        .logout-btn {
            background: var(--danger-light);
            border: none;
            color: var(--danger);
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: var(--radius-sm);
            transition: var(--transition);
            font-weight: 500;
        }

        .logout-btn:hover {
            background: var(--danger);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(239, 71, 111, 0.3);
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: white;
            border-radius: var(--radius);
            padding: 25px;
            box-shadow: var(--shadow);
            display: flex;
            flex-direction: column;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--primary);
        }

        .stat-card:nth-child(2)::before {
            background: var(--warning);
        }

        .stat-card:nth-child(3)::before {
            background: var(--success);
        }

        .stat-card:nth-child(4)::before {
            background: var(--secondary);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
        }

        .stat-title {
            font-size: 0.9rem;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.4rem;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .stat-icon.total {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
        }

        .stat-icon.pending {
            background: linear-gradient(135deg, var(--warning) 0%, #e6b400 100%);
        }

        .stat-icon.today {
            background: linear-gradient(135deg, var(--success) 0%, #05b388 100%);
        }

        .stat-icon.completed {
            background: linear-gradient(135deg, var(--secondary) 0%, #cc0058 100%);
        }

        .stat-value {
            font-size: 2.4rem;
            font-weight: 700;
            margin-bottom: 8px;
            font-family: 'Poppins', sans-serif;
        }

        .stat-description {
            font-size: 0.9rem;
            color: var(--gray);
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .stat-trend {
            font-size: 0.8rem;
            padding: 3px 8px;
            border-radius: 20px;
            font-weight: 600;
        }

        .trend-up {
            background: var(--success-light);
            color: var(--success);
        }

        .trend-down {
            background: var(--danger-light);
            color: var(--danger);
        }

        /* Content Sections */
        .content-section {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            margin-bottom: 30px;
            overflow: hidden;
            transition: var(--transition);
        }

        .content-section:hover {
            box-shadow: var(--shadow-lg);
        }

        .section-header {
            padding: 20px 25px;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(to right, var(--primary-light), transparent);
        }

        .section-title {
            font-size: 1.4rem;
            font-weight: 600;
            font-family: 'Poppins', sans-serif;
            color: var(--dark);
        }

        .section-actions {
            display: flex;
            gap: 10px;
        }

        .section-action-btn {
            background: var(--primary-light);
            border: none;
            color: var(--primary);
            padding: 8px 15px;
            border-radius: var(--radius-sm);
            font-size: 0.85rem;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .section-action-btn:hover {
            background: var(--primary);
            color: white;
        }

        .section-content {
            padding: 25px;
        }

        /* Table Styles */
        .deliveries-table {
            width: 100%;
            border-collapse: collapse;
        }

        .deliveries-table th {
            text-align: left;
            padding: 15px;
            background-color: var(--light);
            font-weight: 600;
            color: var(--dark);
            border-bottom: 1px solid var(--border);
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .deliveries-table td {
            padding: 15px;
            border-bottom: 1px solid var(--border);
            font-size: 0.95rem;
        }

        .deliveries-table tr:last-child td {
            border-bottom: none;
        }

        .deliveries-table tr:hover {
            background-color: var(--primary-light);
        }

        .status-badge {
            display: inline-block;
            padding: 7px 14px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-out-for-delivery {
            background-color: var(--warning-light);
            color: #b38f00;
        }

        .status-picked {
            background-color: var(--primary-light);
            color: var(--primary);
        }

        .status-delivered {
            background-color: var(--success-light);
            color: var(--success);
        }

        .status-cancelled {
            background-color: var(--danger-light);
            color: var(--danger);
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
        }

        .action-card {
            background: white;
            border-radius: var(--radius);
            padding: 25px;
            box-shadow: var(--shadow);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            border: 1px solid transparent;
        }

        .action-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary);
        }

        .action-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 18px;
            color: white;
            font-size: 1.6rem;
            box-shadow: 0 4px 10px rgba(58, 134, 255, 0.3);
        }

        .action-card:nth-child(2) .action-icon {
            background: linear-gradient(135deg, var(--success) 0%, #05b388 100%);
        }

        .action-card:nth-child(3) .action-icon {
            background: linear-gradient(135deg, var(--warning) 0%, #e6b400 100%);
        }

        .action-title {
            font-weight: 600;
            margin-bottom: 10px;
            font-size: 1.1rem;
        }

        .action-description {
            font-size: 0.9rem;
            color: var(--gray);
            line-height: 1.5;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: var(--gray);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 1.4rem;
            margin-bottom: 10px;
            color: var(--dark);
        }

        /* Database Error Notice */
        .error-notice {
            background: var(--danger-light);
            border: 1px solid rgba(239, 71, 111, 0.3);
            color: var(--danger);
            padding: 15px 20px;
            border-radius: var(--radius);
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: var(--shadow);
        }

        .error-notice i {
            color: var(--danger);
            font-size: 1.2rem;
        }

        /* Success/Error Messages */
        .alert-message {
            padding: 15px 20px;
            border-radius: var(--radius);
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: var(--shadow);
        }

        .alert-success {
            background: var(--success-light);
            border: 1px solid rgba(6, 214, 160, 0.3);
            color: var(--success);
        }

        .alert-error {
            background: var(--danger-light);
            border: 1px solid rgba(239, 71, 111, 0.3);
            color: var(--danger);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            padding: 20px 25px;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(to right, var(--primary-light), transparent);
        }

        .modal-title {
            font-size: 1.3rem;
            font-weight: 600;
            font-family: 'Poppins', sans-serif;
            color: var(--dark);
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray);
            transition: var(--transition);
        }

        .close-modal:hover {
            color: var(--danger);
        }

        .modal-body {
            padding: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--dark);
        }

        .form-input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            font-size: 1rem;
            transition: var(--transition);
        }

        .form-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-light);
        }

        .file-input-wrapper {
            position: relative;
            display: inline-block;
            width: 100%;
        }

        .file-input {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .file-input-label {
            display: block;
            padding: 12px 15px;
            border: 2px dashed var(--border);
            border-radius: var(--radius-sm);
            text-align: center;
            cursor: pointer;
            transition: var(--transition);
            background: var(--light);
        }

        .file-input-label:hover {
            border-color: var(--primary);
            background: var(--primary-light);
        }

        .file-input-label.has-file {
            border-color: var(--success);
            background: var(--success-light);
            color: var(--success);
        }

        .image-preview {
            margin-top: 15px;
            text-align: center;
        }

        .preview-image {
            max-width: 100%;
            max-height: 200px;
            border-radius: var(--radius-sm);
            box-shadow: var(--shadow);
        }

        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 500;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
            box-shadow: 0 2px 5px rgba(58, 134, 255, 0.3);
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(58, 134, 255, 0.4);
        }

        .btn-secondary {
            background: var(--gray-light);
            color: var(--gray);
        }

        .btn-secondary:hover {
            background: var(--gray);
            color: white;
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .sidebar {
                width: 240px;
            }
            
            .main-content {
                margin-left: 240px;
                padding: 20px;
            }
        }

        @media (max-width: 768px) {
            .dashboard-container {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main-content {
                margin-left: 0;
                padding: 20px 15px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .deliveries-table {
                display: block;
                overflow-x: auto;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .user-info {
                width: 100%;
                justify-content: space-between;
            }
            
            .modal-content {
                width: 95%;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <i class="fas fa-motorcycle logo-icon"></i>
                    <div class="logo-text">FOOD<span>-2-GO</span></div>
                </div>
            </div>
            
            <ul class="sidebar-menu">
                <div class="menu-section">
                    <div class="menu-title">Delivery Management</div>
                    <li class="menu-item active" onclick="window.location.href='rider_dashboard.php'">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </li>
                </div>
                
                <div class="menu-section">
                    <div class="menu-title">My Deliveries</div>
                    <li class="menu-item" onclick="window.location.href='my_deliveries.php'">
                        <i class="fas fa-clipboard-list"></i>
                        <span>My Deliveries</span>
                    </li>
                    <li class="menu-item" onclick="window.location.href='delivery_history.php'">
                        <i class="fas fa-history"></i>
                        <span>Delivery History</span>
                    </li>
                </div>
                
                <div class="menu-section">
                    <div class="menu-title">Communication</div>
                    <li class="menu-item" data-menu="messages" onclick="window.location.href='messages.php'">
                        <i class="fas fa-envelope"></i>
                        <span>Messages</span>
                        <?php if ($sidebarUnreadMessages > 0): ?>
                            <span class="sidebar-unread-badge"><?php echo $sidebarUnreadMessages; ?></span>
                        <?php endif; ?>
                    </li>
                </div>
                
                <div class="menu-section">
                    <div class="menu-title">Profile</div>
                    <li class="menu-item" onclick="window.location.href='profiles.php'">
                        <i class="fas fa-user-circle"></i>
                        <span>Profile</span>
                    </li>
                    <li class="menu-item" onclick="logout()">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </li>
                </div>
            </ul>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <h1 class="page-title">Rider Dashboard</h1>
                <div class="user-info">
                    <div class="user-details">
                        <div class="user-name"><?php echo htmlspecialchars($riderName); ?></div>
                        <div class="user-role">Delivery Rider</div>
                    </div>
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($riderName, 0, 1)); ?>
                    </div>
                </div>
            </div>

            <!-- Database Error Notice -->
            <?php if (!empty($database_error)): ?>
            <div class="error-notice">
                <i class="fas fa-exclamation-triangle"></i>
                <div>
                    <strong>Database Connection Error:</strong> <?php echo htmlspecialchars($database_error); ?><br>
                    <small>Please check your database connection and try again.</small>
                </div>
            </div>
            <?php endif; ?>

            <!-- Success/Error Messages -->
            <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert-message alert-success">
                <i class="fas fa-check-circle"></i>
                <div><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
            </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert-message alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <div><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
            </div>
            <?php endif; ?>
            
            <!-- Stats Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">TOTAL DELIVERIES</div>
                        <div class="stat-icon total">
                            <i class="fas fa-shipping-fast"></i>
                        </div>
                    </div>
                    <div class="stat-value"><?php echo $totalDeliveries; ?></div>
                    <div class="stat-description">
                        All time deliveries
                        <?php if ($totalDeliveries > 0): ?>
                        <span class="stat-trend trend-up">+<?php echo $totalDeliveries; ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">PENDING DELIVERIES</div>
                        <div class="stat-icon pending">
                            <i class="fas fa-clock"></i>
                        </div>
                    </div>
                    <div class="stat-value"><?php echo $pendingDeliveries; ?></div>
                    <div class="stat-description">
                        <?php echo $pendingDeliveries > 0 ? 'Deliveries waiting' : 'All caught up'; ?>
                        <?php if ($pendingDeliveries > 0): ?>
                        <span class="stat-trend trend-down">Attention needed</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">COMPLETED TODAY</div>
                        <div class="stat-icon today">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                    <div class="stat-value"><?php echo $completedToday; ?></div>
                    <div class="stat-description">
                        Today's completed
                        <?php if ($completedToday > 0): ?>
                        <span class="stat-trend trend-up">Great job!</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-header">
                        <div class="stat-title">TOTAL COMPLETED</div>
                        <div class="stat-icon completed">
                            <i class="fas fa-trophy"></i>
                        </div>
                    </div>
                    <div class="stat-value"><?php echo $totalCompleted; ?></div>
                    <div class="stat-description">
                        Great job!
                        <?php if ($totalCompleted > 0): ?>
                        <span class="stat-trend trend-up">Excellent!</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Recent Deliveries Section -->
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Recent Deliveries</h2>
                    <div class="section-actions">
                        <button class="section-action-btn" onclick="refreshPage()">
                            <i class="fas fa-sync-alt"></i>
                            Refresh
                        </button>
                        <button class="section-action-btn" onclick="window.location.href='my_deliveries.php'">
                            <i class="fas fa-clipboard-list"></i>
                            View All
                        </button>
                    </div>
                </div>
                <div class="section-content">
                    <?php if (count($recentDeliveries) > 0): ?>
                    <table class="deliveries-table">
                        <thead>
                            <tr>
                                <th>DELIVERY ID</th>
                                <th>ORDER ID</th>
                                <th>CUSTOMER</th>
                                <th>ADDRESS</th>
                                <th>AMOUNT</th>
                                <th>STATUS</th>
                                <th>DATE</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentDeliveries as $delivery): ?>
                            <tr>
                                <td><strong>#<?php echo str_pad($delivery['id'], 6, '0', STR_PAD_LEFT); ?></strong></td>
                                <td><strong>#<?php echo isset($delivery['order_id']) ? str_pad($delivery['order_id'], 6, '0', STR_PAD_LEFT) : 'N/A'; ?></strong></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($delivery['customer_name']); ?></strong>
                                    <?php if (!empty($delivery['customer_phone'])): ?>
                                    <br><small><?php echo htmlspecialchars($delivery['customer_phone']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($delivery['delivery_address']); ?></td>
                                <td><strong>₱<?php echo number_format($delivery['display_total'] ?? $delivery['total_amount'] ?? 0, 2); ?></strong></td>
                                <td>
                                    <?php 
                                    // Map status values to CSS classes
                                    $statusClass = strtolower(str_replace(' ', '-', $delivery['delivery_status']));
                                    if ($statusClass === 'out-for-delivery') {
                                        $statusClass = 'out-for-delivery';
                                    }
                                    ?>
                                    <span class="status-badge status-<?php echo $statusClass; ?>">
                                        <?php echo ucfirst($delivery['delivery_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($delivery['delivery_date'])): ?>
                                        <?php echo date('M j, Y', strtotime($delivery['delivery_date'])); ?>
                                    <?php else: ?>
                                        Not set
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No deliveries assigned yet</h3>
                        <p>You'll see your assigned deliveries here once the admin assigns them to you.</p>
                        <button class="btn btn-primary" onclick="window.location.href='my_deliveries.php'" style="margin-top: 15px;">
                            <i class="fas fa-clipboard-list"></i> Check All Deliveries
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Quick Actions Section -->
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Quick Actions</h2>
                </div>
                <div class="section-content">
                    <div class="quick-actions">
                        <div class="action-card" onclick="window.location.href='my_deliveries.php'">
                            <div class="action-icon">
                                <i class="fas fa-clipboard-list"></i>
                            </div>
                            <div class="action-title">View Deliveries</div>
                            <div class="action-description">Check your assigned deliveries and current status</div>
                        </div>
                        
                        <div class="action-card" onclick="window.location.href='delivery_history.php'">
                            <div class="action-icon">
                                <i class="fas fa-history"></i>
                            </div>
                            <div class="action-title">Delivery History</div>
                            <div class="action-description">View past deliveries and performance metrics</div>
                        </div>
                        
                        <div class="action-card" onclick="window.location.href='messages.php'">
                            <div class="action-icon">
                                <i class="fas fa-envelope"></i>
                            </div>
                            <div class="action-title">Messages</div>
                            <div class="action-description">Chat with customers about deliveries</div>
                        </div>
                        
                        <div class="action-card" onclick="refreshPage()">
                            <div class="action-icon">
                                <i class="fas fa-sync-alt"></i>
                            </div>
                            <div class="action-title">Refresh</div>
                            <div class="action-description">Update dashboard with latest delivery information</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function refreshPage() {
            location.reload();
        }
        
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
    </script>
    <script>
        (function () {
            const messagesSelector = '.menu-item[data-menu="messages"]';

            function applySidebarBadge(totalUnread) {
                const messagesItem = document.querySelector(messagesSelector);
                if (!messagesItem) return;

                let badge = messagesItem.querySelector('.sidebar-unread-badge');
                if (totalUnread > 0) {
                    if (!badge) {
                        badge = document.createElement('span');
                        badge.className = 'sidebar-unread-badge';
                        messagesItem.appendChild(badge);
                    }
                    badge.textContent = totalUnread;
                } else if (badge) {
                    badge.remove();
                }
            }

            function fetchSidebarUnread() {
                fetch('get_unread_count.php', { cache: 'no-store' })
                    .then(response => response.json())
                    .then(data => {
                        const total = parseInt(data.total_unread || 0, 10);
                        applySidebarBadge(isNaN(total) ? 0 : total);
                    })
                    .catch(() => {});
            }

            fetchSidebarUnread();
            setInterval(fetchSidebarUnread, 5000);
        })();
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