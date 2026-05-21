<?php
// my_deliveries.php - My Deliveries Page for Food Delivery System

// Start session first
session_start();

// Check if user is logged in and is a rider
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser']['type'] !== 'rider') {
    header('Location: ../menu.php');
    exit();
}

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
$deliveries = [];
$filterStatus = isset($_GET['status']) ? $_GET['status'] : 'all';
$searchQuery = isset($_GET['search']) ? $_GET['search'] : '';

// Create uploads directory if it doesn't exist
$uploadDir = 'proof_of_delivery/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Fetch deliveries from database if connected
if ($db_connected && $conn) {
    try {
        // Check if deliveries table exists
        $table_check = $conn->query("SHOW TABLES LIKE 'deliveries'");
        
        if ($table_check && $table_check->num_rows > 0) {
            // Build base query - exclude delivered orders that already have proof (they appear in delivery history)
            // Show delivered orders without proof so rider can upload proof before it goes to history
           $sql = "SELECT d.*, o.total_amount, o.status as order_status, o.order_date, 
                       u.fullname as customer_name, u.phone as customer_phone, u.address as customer_address, u.email as customer_email
                FROM deliveries d 
                LEFT JOIN orders o ON d.order_id = o.id 
                LEFT JOIN users u ON o.user_id = u.id 
                WHERE d.rider_id = ? 
                AND (d.delivery_status != 'delivered' OR (d.delivery_status = 'delivered' AND (d.proof_of_delivery IS NULL OR d.proof_of_delivery = '')))";
            
            // Add status filter if not 'all'
            if ($filterStatus !== 'all') {
                $sql .= " AND d.delivery_status = ?";
            }
            
            // Add search filter if provided
            if (!empty($searchQuery)) {
                $sql .= " AND (u.fullname LIKE ? OR u.phone LIKE ? OR d.delivery_address LIKE ? OR o.id LIKE ?)";
            }
            
            $sql .= " ORDER BY d.id DESC";
            
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                // Bind parameters based on filters
                if ($filterStatus !== 'all' && !empty($searchQuery)) {
                    $searchParam = "%$searchQuery%";
                    $stmt->bind_param("issss", $riderId, $filterStatus, $searchParam, $searchParam, $searchParam, $searchParam);
                } elseif ($filterStatus !== 'all') {
                    $stmt->bind_param("is", $riderId, $filterStatus);
                } elseif (!empty($searchQuery)) {
                    $searchParam = "%$searchQuery%";
                    $stmt->bind_param("issss", $riderId, $searchParam, $searchParam, $searchParam, $searchParam);
                } else {
                    $stmt->bind_param("i", $riderId);
                }
                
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
                    
                    $deliveries[] = $row;
                }
                $stmt->close();
            }
        }
        
        // Handle delivery status updates
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            if ($_POST['action'] === 'update_status') {
                $deliveryId = $_POST['delivery_id'];
                $newStatus = $_POST['status'];
                
                // Update delivery status
                $sql = "UPDATE deliveries SET delivery_status = ? WHERE id = ? AND rider_id = ?";
                $stmt = $conn->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param("sii", $newStatus, $deliveryId, $riderId);
                    
                    if ($stmt->execute()) {
                        $_SESSION['success_message'] = "Delivery status updated successfully!";
                        
                        // Get the order_id from the delivery
                        $getOrderSql = "SELECT order_id FROM deliveries WHERE id = ? AND rider_id = ?";
                        $getOrderStmt = $conn->prepare($getOrderSql);
                        if ($getOrderStmt) {
                            $getOrderStmt->bind_param("ii", $deliveryId, $riderId);
                            $getOrderStmt->execute();
                            $orderResult = $getOrderStmt->get_result();
                            
                            if ($orderRow = $orderResult->fetch_assoc()) {
                                $orderId = $orderRow['order_id'];
                                
                                // Update the order status based on delivery status
                                if ($newStatus === 'picked') {
                                    // Update order status to 'Picked'
                                    $updateOrderSql = "UPDATE orders SET status = 'Picked' WHERE id = ?";
                                    $updateStmt = $conn->prepare($updateOrderSql);
                                    if ($updateStmt) {
                                        $updateStmt->bind_param("i", $orderId);
                                        if (!$updateStmt->execute()) {
                                            $_SESSION['error_message'] = "Delivery updated but failed to update order status.";
                                        }
                                        $updateStmt->close();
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
                                        if (!$updateStmt->execute()) {
                                            $_SESSION['error_message'] = "Delivery updated but failed to update order status.";
                                        }
                                        $updateStmt->close();
                                    }
                                }
                            }
                            $getOrderStmt->close();
                        }
                    } else {
                        $_SESSION['error_message'] = "Failed to update delivery status.";
                    }
                    $stmt->close();
                } else {
                    $_SESSION['error_message'] = "Database error: Could not prepare statement.";
                }
                
                // Redirect back to my_deliveries page
                header("Location: my_deliveries.php");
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
                    header("Location: my_deliveries.php");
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
                        header("Location: my_deliveries.php");
                        exit();
                    }
                    
                    // Validate file size (max 5MB)
                    if ($file['size'] > 5 * 1024 * 1024) {
                        $_SESSION['error_message'] = "File size must be less than 5MB.";
                        header("Location: my_deliveries.php");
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
                
                header("Location: my_deliveries.php");
                exit();
            }
        }
    } catch (Exception $e) {
        $database_error = $e->getMessage();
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
    <title>My Deliveries - FOOD-2-GO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
        crossorigin=""
    />
    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet-routing-machine@3.2.12/dist/leaflet-routing-machine.css"
    />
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

        /* Filters and Search */
        .filters-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .status-filters {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .status-filter {
            padding: 10px 20px;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-weight: 500;
            transition: var(--transition);
            border: 1px solid var(--border);
            background: white;
            color: var(--gray);
        }

        .status-filter:hover {
            background: var(--primary-light);
            color: var(--primary);
        }

        .status-filter.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .search-box {
            display: flex;
            gap: 10px;
        }

        .search-input {
            padding: 10px 15px;
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            width: 300px;
            font-family: inherit;
            transition: var(--transition);
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-light);
        }

        .search-btn {
            background: var(--primary);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: var(--transition);
            font-weight: 500;
        }

        .search-btn:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(58, 134, 255, 0.3);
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

        .action-btn {
            padding: 8px 16px;
            border: none;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-size: 0.85rem;
            font-weight: 500;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .action-btn.primary {
            background: var(--primary);
            color: white;
            box-shadow: 0 2px 5px rgba(58, 134, 255, 0.3);
        }

        .action-btn.primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(58, 134, 255, 0.4);
        }

        .action-btn.success {
            background: var(--success);
            color: white;
            box-shadow: 0 2px 5px rgba(6, 214, 160, 0.3);
        }

        .action-btn.success:hover {
            background: #05b388;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(6, 214, 160, 0.4);
        }

        .action-btn.info {
            background: var(--primary-light);
            color: var(--primary);
            box-shadow: 0 2px 5px rgba(58, 134, 255, 0.2);
        }

        .action-btn.info:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(58, 134, 255, 0.3);
        }

        .action-btn.location {
            background: var(--secondary-light);
            color: var(--secondary);
            box-shadow: 0 2px 5px rgba(255, 0, 110, 0.2);
        }

        .action-btn.location:hover {
            background: var(--secondary);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(255, 0, 110, 0.3);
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

        /* Location Modal */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: var(--transition);
        }

        .modal-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .modal {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            width: 90%;
            max-width: 1000px;
            max-height: 90vh;
            overflow-y: auto;
            transform: translateY(-20px);
            transition: var(--transition);
        }

        .modal-overlay.active .modal {
            transform: translateY(0);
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

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray);
            transition: var(--transition);
        }

        .modal-close:hover {
            color: var(--danger);
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 25px;
            display: flex;
            flex-direction: column;
            gap: 20px;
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
            font-family: inherit;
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

        .location-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .location-section {
            background: var(--light);
            padding: 20px;
            border-radius: var(--radius);
            border-left: 4px solid var(--primary);
        }

        .location-section-title {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 10px;
            font-size: 1.1rem;
        }

        .location-details {
            color: var(--gray);
        }

        .route-info {
            background: var(--primary-light);
            padding: 15px 20px;
            border-radius: var(--radius);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .route-distance {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--primary);
        }

        .route-time {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--dark);
        }

        .map-container {
            width: 100%;
            height: 400px;
            background: var(--light);
            border-radius: var(--radius-sm);
            overflow: hidden;
            border: 1px solid var(--border);
            position: relative;
        }

        .map-controls {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            flex-wrap: wrap;
        }

        .map-control-btn {
            padding: 10px 15px;
            border: none;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-weight: 500;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .map-control-btn.primary {
            background: var(--primary);
            color: white;
        }

        .map-control-btn.primary:hover {
            background: var(--primary-dark);
        }

        .map-control-btn.secondary {
            background: var(--secondary-light);
            color: var(--secondary);
        }

        .map-control-btn.secondary:hover {
            background: var(--secondary);
            color: white;
        }

        .directions-btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: var(--transition);
            width: 100%;
            justify-content: center;
        }

        .directions-btn:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(58, 134, 255, 0.3);
        }

        /* Leaflet Routing Machine Customization */
        .leaflet-routing-container {
            background: white;
            border-radius: var(--radius-sm);
            box-shadow: var(--shadow);
            max-height: 300px;
            overflow-y: auto;
        }

        .leaflet-routing-alt {
            max-height: 200px;
            overflow-y: auto;
        }

        .leaflet-routing-collapse-btn {
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 4px;
            padding: 5px 10px;
            cursor: pointer;
        }

        .leaflet-routing-geocoders {
            padding: 10px;
        }

        .leaflet-routing-geocoders input {
            width: 100%;
            padding: 8px;
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            margin-bottom: 5px;
        }

        /* Loading Spinner */
        .loading-spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Location Status */
        .location-status {
            padding: 10px 15px;
            border-radius: var(--radius-sm);
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .location-status.success {
            background: var(--success-light);
            color: var(--success);
            border: 1px solid rgba(6, 214, 160, 0.3);
        }

        .location-status.error {
            background: var(--danger-light);
            color: var(--danger);
            border: 1px solid rgba(239, 71, 111, 0.3);
        }

        .location-status.warning {
            background: var(--warning-light);
            color: #b38f00;
            border: 1px solid rgba(255, 209, 102, 0.3);
        }

        /* Manual Location Input */
        .manual-location {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }

        .manual-location input {
            flex: 1;
            padding: 10px 15px;
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: inherit;
        }

        .manual-location button {
            background: var(--primary);
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-weight: 500;
        }

        /* Order Details Modal Styles */
        .order-section {
            margin-bottom: 25px;
            padding: 20px;
            background: var(--light);
            border-radius: var(--radius-sm);
            border-left: 4px solid var(--primary);
        }

        .order-section-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-family: 'Poppins', sans-serif;
        }

        .order-section-title i {
            color: var(--primary);
        }

        .order-info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .order-info-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .order-info-item.full-width {
            grid-column: 1 / -1;
        }

        .order-info-label {
            font-size: 0.85rem;
            color: var(--gray);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .order-info-value {
            font-size: 1rem;
            color: var(--dark);
            font-weight: 600;
        }

        .order-items-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .order-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: white;
            border-radius: var(--radius-sm);
            border: 1px solid var(--border);
        }

        .order-item-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: var(--radius-sm);
            background: var(--light);
        }

        .order-item-info {
            flex: 1;
        }

        .order-item-name {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .order-item-details {
            font-size: 0.85rem;
            color: var(--gray);
        }

        .order-item-quantity {
            background: var(--primary-light);
            color: var(--primary);
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .order-item-price {
            font-weight: 600;
            color: var(--dark);
            font-size: 1.1rem;
        }

        .order-total {
            background: white;
            padding: 20px;
            border-radius: var(--radius-sm);
            border: 2px solid var(--primary);
        }

        .order-total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .order-total-label {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark);
        }

        .order-total-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
        }

        .customer-notes {
            background: white;
            padding: 15px;
            border-radius: var(--radius-sm);
            border: 1px solid var(--border);
            color: var(--dark);
            line-height: 1.6;
        }

        /* Admin Animation Parity */
        .content-section,
        .order-info,
        .order-item,
        .route-info,
        .location-section {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .content-section:hover,
        .order-item:hover,
        .route-info:hover,
        .location-section:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .menu-item,
        .status-filter,
        .action-btn,
        .btn,
        .search-btn,
        .logout-btn,
        .section-action-btn {
            transition: all 0.3s ease;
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

            .filters-container {
                flex-direction: column;
                align-items: flex-start;
            }

            .search-box {
                width: 100%;
            }

            .search-input {
                width: 100%;
            }

            .location-info {
                grid-template-columns: 1fr;
            }

            .route-info {
                flex-direction: column;
                gap: 10px;
                text-align: center;
            }

            .order-info-grid {
                grid-template-columns: 1fr;
            }

            .order-item {
                flex-wrap: wrap;
            }

            .order-item-image {
                width: 50px;
                height: 50px;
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
                    <li class="menu-item" onclick="window.location.href='rider_dashboard.php'">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </li>
                </div>
                
                <div class="menu-section">
                    <div class="menu-title">My Deliveries</div>
                    <li class="menu-item active">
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
                <h1 class="page-title">My Deliveries</h1>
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
            
            <!-- Deliveries Section -->
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">All Deliveries</h2>
                    <div class="section-actions">
                        <button class="section-action-btn" onclick="refreshPage()">
                            <i class="fas fa-sync-alt"></i>
                            Refresh
                        </button>
                    </div>
                </div>
                <div class="section-content">
                    <!-- Filters and Search -->
                    <div class="filters-container">
                        <div class="status-filters">
                            <div class="status-filter <?php echo $filterStatus === 'all' ? 'active' : ''; ?>" onclick="setStatusFilter('all')">
                                All Deliveries
                            </div>
                            <div class="status-filter <?php echo $filterStatus === 'out for delivery' ? 'active' : ''; ?>" onclick="setStatusFilter('out for delivery')">
                                Out for Delivery
                            </div>
                            <div class="status-filter <?php echo $filterStatus === 'picked' ? 'active' : ''; ?>" onclick="setStatusFilter('picked')">
                                Picked
                            </div>
                            <div class="status-filter <?php echo $filterStatus === 'delivered' ? 'active' : ''; ?>" onclick="setStatusFilter('delivered')">
                                Delivered (Pending Proof)
                            </div>
                            <div class="status-filter" onclick="window.location.href='delivery_history.php'" style="background: var(--success-light); color: var(--success); cursor: pointer;">
                                <i class="fas fa-history"></i> View Delivery History
                            </div>
                        </div>
                        
                        <form method="GET" class="search-box">
                            <input type="text" name="search" class="search-input" placeholder="Search by customer, address, phone..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                            <button type="submit" class="search-btn">
                                <i class="fas fa-search"></i> Search
                            </button>
                            <?php if ($filterStatus !== 'all'): ?>
                                <input type="hidden" name="status" value="<?php echo $filterStatus; ?>">
                            <?php endif; ?>
                        </form>
                    </div>
                    
                    <?php if (count($deliveries) > 0): ?>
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
                                <th>ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($deliveries as $delivery): ?>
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
                                <td>
                                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                        <?php 
                                        $deliveryStatus = strtolower($delivery['delivery_status']);
                                        if ($deliveryStatus == 'out for delivery' || $deliveryStatus == 'out for delivery'): ?>
                                        <button class="action-btn primary" onclick="updateStatus(<?php echo $delivery['id']; ?>, 'picked')">
                                            <i class="fas fa-hand-holding"></i> Pick
                                        </button>
                                        <?php elseif ($deliveryStatus == 'picked'): ?>
                                        <button class="action-btn success" onclick="updateStatus(<?php echo $delivery['id']; ?>, 'delivered')">
                                            <i class="fas fa-check-circle"></i> Delivered
                                        </button>
                                        <?php elseif ($deliveryStatus == 'delivered'): ?>
                                            <?php if (empty($delivery['proof_of_delivery'])): ?>
                                            <button class="action-btn info" onclick="showProofModal(<?php echo $delivery['id']; ?>, '<?php echo htmlspecialchars($delivery['customer_email'] ?? ''); ?>')">
                                                <i class="fas fa-camera"></i> Upload Proof
                                            </button>
                                            <?php else: ?>
                                            <span class="action-btn" style="background: var(--success-light); color: var(--success);">
                                                <i class="fas fa-check-circle"></i> Proof Uploaded
                                            </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                        <span class="action-btn" style="background: var(--gray-light); color: var(--gray);">
                                            <i class="fas fa-check"></i> Completed
                                        </span>
                                        <?php endif; ?>
                                        
                                        <!-- View Location Button -->
                                        <button class="action-btn location" onclick="viewLocation(<?php echo $delivery['id']; ?>, '<?php echo addslashes($delivery['customer_name']); ?>', '<?php echo addslashes($delivery['delivery_address']); ?>', '<?php echo addslashes($delivery['customer_phone']); ?>')">
                                            <i class="fas fa-map-marker-alt"></i> Location
                                        </button>
                                        
                                        <!-- View Order Details Button -->
                                        <button class="action-btn info" onclick="viewOrderDetails(<?php echo $delivery['order_id']; ?>, <?php echo $delivery['id']; ?>)">
                                            <i class="fas fa-info-circle"></i> Details
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No deliveries found</h3>
                        <p>
                            <?php if ($filterStatus !== 'all' || !empty($searchQuery)): ?>
                                Try changing your filters or search query to see more results.
                            <?php else: ?>
                                You'll see your assigned deliveries here once the admin assigns them to you.
                            <?php endif; ?>
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Location Modal -->
    <div class="modal-overlay" id="locationModal">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title">Track Customer</h3>
                <button class="modal-close" onclick="closeLocationModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div id="locationStatus" class="location-status warning">
                    <i class="fas fa-info-circle"></i>
                    <span>Getting your location...</span>
                </div>
                
                <div class="location-info">
                    <div class="location-section">
                        <div class="location-section-title">Destination</div>
                        <div class="location-details" id="modalCustomerName"></div>
                        <div class="location-details" id="modalDeliveryAddress"></div>
                    </div>
                    <div class="location-section">
                        <div class="location-section-title">Your Location</div>
                        <div class="location-details" id="currentLocationText">Getting your location...</div>
                        <div class="manual-location">
                            <input type="text" id="manualLocationInput" placeholder="Enter your location manually">
                            <button id="manualLocationBtn">Set</button>
                        </div>
                    </div>
                </div>
                
                <div class="route-info">
                    <div class="route-distance" id="routeDistance">-- km</div>
                    <div class="route-time" id="routeTime">-- min</div>
                </div>
                
                <div class="map-container">
                    <div id="leafletMap" style="width:100%;height:100%"></div>
                </div>
                
                <div class="map-controls">
                    <button class="map-control-btn primary" id="useMyLocationBtn">
                        <i class="fas fa-location-arrow"></i> Use My Location
                    </button>
                    <button class="map-control-btn secondary" id="retryGeocodingBtn">
                        <i class="fas fa-redo"></i> Retry Address
                    </button>
                    <button class="map-control-btn secondary" id="resetMapBtn">
                        <i class="fas fa-sync"></i> Reset View
                    </button>
                </div>
                
                <button class="directions-btn" id="openDirectionsBtn" style="display: none;">
                    <i class="fas fa-directions"></i> Open in Google Maps
                </button>
            </div>
        </div>
    </div>
    
    <!-- Proof of Delivery Modal -->
    <div class="modal-overlay" id="proofModal">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title">Upload Proof of Delivery</h3>
                <button class="modal-close" onclick="closeProofModal()">&times;</button>
            </div>
            <form id="proofForm" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="action" value="upload_proof">
                    <input type="hidden" id="proofDeliveryId" name="delivery_id">
                    <input type="hidden" id="proofCustomerEmail" name="customer_email">
                    
                    <div class="form-group">
                        <label class="form-label">Delivery Image Proof</label>
                        <div class="file-input-wrapper">
                            <input type="file" id="proofOfDelivery" name="proof_of_delivery" class="file-input" accept="image/*" required>
                            <label for="proofOfDelivery" id="proofOfDeliveryLabel" class="file-input-label">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <span>Click to upload delivery proof image</span>
                            </label>
                        </div>
                        <div class="image-preview" id="imagePreview" style="display: none;">
                            <img id="previewImage" class="preview-image" src="" alt="Preview">
                        </div>
                        <small style="display: block; margin-top: 8px; color: var(--gray);">
                            Supported formats: JPG, PNG, GIF (Max: 5MB)
                        </small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeProofModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i> Submit Proof
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Order Information Modal -->
    <div class="modal-overlay" id="orderDetailsModal">
        <div class="modal" style="max-width: 800px;">
            <div class="modal-header">
                <h3 class="modal-title">Order Information</h3>
                <button class="modal-close" onclick="closeOrderDetailsModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div id="orderDetailsLoading" style="text-align: center; padding: 40px;">
                    <div class="loading-spinner"></div>
                    <p style="margin-top: 15px; color: var(--gray);">Loading order details...</p>
                </div>
                <div id="orderDetailsContent" style="display: none;">
                    <!-- Order Summary -->
                    <div class="order-section">
                        <h4 class="order-section-title">
                            <i class="fas fa-shopping-bag"></i> Order Summary
                        </h4>
                        <div class="order-info-grid">
                            <div class="order-info-item">
                                <span class="order-info-label">Order ID:</span>
                                <span class="order-info-value" id="orderIdValue"></span>
                            </div>
                            <div class="order-info-item">
                                <span class="order-info-label">Delivery ID:</span>
                                <span class="order-info-value" id="deliveryIdValue"></span>
                            </div>
                            <div class="order-info-item">
                                <span class="order-info-label">Order Date:</span>
                                <span class="order-info-value" id="orderDateValue"></span>
                            </div>
                            <div class="order-info-item">
                                <span class="order-info-label">Order Status:</span>
                                <span class="order-info-value" id="orderStatusValue"></span>
                            </div>
                            <div class="order-info-item">
                                <span class="order-info-label">Payment Method:</span>
                                <span class="order-info-value" id="paymentMethodValue"></span>
                            </div>
                            <div class="order-info-item">
                                <span class="order-info-label">Payment Status:</span>
                                <span class="order-info-value" id="paymentStatusValue"></span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Customer Information -->
                    <div class="order-section">
                        <h4 class="order-section-title">
                            <i class="fas fa-user"></i> Customer Information
                        </h4>
                        <div class="order-info-grid">
                            <div class="order-info-item">
                                <span class="order-info-label">Name:</span>
                                <span class="order-info-value" id="customerNameValue"></span>
                            </div>
                            <div class="order-info-item">
                                <span class="order-info-label">Phone:</span>
                                <span class="order-info-value" id="customerPhoneValue"></span>
                            </div>
                            <div class="order-info-item">
                                <span class="order-info-label">Email:</span>
                                <span class="order-info-value" id="customerEmailValue"></span>
                            </div>
                            <div class="order-info-item full-width">
                                <span class="order-info-label">Delivery Address:</span>
                                <span class="order-info-value" id="deliveryAddressValue"></span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Order Items -->
                    <div class="order-section">
                        <h4 class="order-section-title">
                            <i class="fas fa-list"></i> Order Items
                        </h4>
                        <div id="orderItemsList" class="order-items-list">
                            <!-- Order items will be populated here -->
                        </div>
                    </div>
                    
                    <!-- Customer Notes -->
                    <div class="order-section" id="customerNotesSection" style="display: none;">
                        <h4 class="order-section-title">
                            <i class="fas fa-sticky-note"></i> Customer Notes
                        </h4>
                        <div class="customer-notes" id="customerNotesValue"></div>
                    </div>
                </div>
                <div id="orderDetailsError" style="display: none; text-align: center; padding: 40px; color: var(--danger);">
                    <i class="fas fa-exclamation-circle" style="font-size: 3rem; margin-bottom: 15px;"></i>
                    <p id="orderDetailsErrorMessage">Failed to load order details. Please try again.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeOrderDetailsModal()">Close</button>
            </div>
        </div>
    </div>
    
    <script
        src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
        crossorigin="">
    </script>
    <script src="https://unpkg.com/leaflet-routing-machine@3.2.12/dist/leaflet-routing-machine.js"></script>
    <script>
        // Leaflet map state
        let leafletMap = null;
        let routingControl = null;
        let currentLocationMarker = null;
        let destinationMarker = null;
        let currentLocation = null;
        let destinationLocation = null;
        let currentDeliveryAddress = '';
        let currentCustomerName = '';
        let currentDeliveryId = null;
        
        // Philippines boundaries for validation
        const PH_BOUNDS = {
            north: 21.0,
            south: 4.0,
            east: 127.0,
            west: 116.0
        };
        
        // Default Philippines locations
        const PH_LOCATIONS = {
            manila: [14.5995, 120.9842],
            cebu: [10.3157, 123.8854],
            davao: [7.1907, 125.4553],
            center: [12.8797, 121.7740]
        };
        
        function updateStatus(deliveryId, status) {
            let message = '';
            if (status === 'picked') {
                message = 'Are you sure you want to mark this delivery as Picked? This will update the order status to "Picked".';
            } else if (status === 'delivered') {
                message = 'Are you sure you want to mark this delivery as Delivered? This will complete the order.';
            } else {
                message = 'Are you sure you want to update the delivery status?';
            }
            
            if (confirm(message)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';
                
                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'action';
                actionInput.value = 'update_status';
                form.appendChild(actionInput);
                
                const deliveryIdInput = document.createElement('input');
                deliveryIdInput.type = 'hidden';
                deliveryIdInput.name = 'delivery_id';
                deliveryIdInput.value = deliveryId;
                form.appendChild(deliveryIdInput);
                
                const statusInput = document.createElement('input');
                statusInput.type = 'hidden';
                statusInput.name = 'status';
                statusInput.value = status;
                form.appendChild(statusInput);
                
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function setStatusFilter(status) {
            const urlParams = new URLSearchParams(window.location.search);
            urlParams.set('status', status);
            
            // Remove status if it's 'all'
            if (status === 'all') {
                urlParams.delete('status');
            }
            
            window.location.href = 'my_deliveries.php?' + urlParams.toString();
        }
        
        function refreshPage() {
            location.reload();
        }
        
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
        
        // Location Modal Functions
        function viewLocation(deliveryId, customerName, deliveryAddress, customerPhone) {
            // Set modal content
            document.getElementById('modalCustomerName').textContent = customerName;
            document.getElementById('modalDeliveryAddress').textContent = deliveryAddress;
            
            // Store current delivery info
            currentDeliveryId = deliveryId;
            currentDeliveryAddress = deliveryAddress;
            currentCustomerName = customerName;
            
            // Reset status
            updateLocationStatus('warning', 'Getting your location...');
            
            // Initialize or update the map
            initMap(deliveryAddress, customerName);
            
            // Show modal
            document.getElementById('locationModal').classList.add('active');
        }
        
        function initMap(deliveryAddress, customerName) {
            // Initialize Leaflet map if it doesn't exist
            if (!leafletMap) {
                leafletMap = L.map('leafletMap');
                
                // Use OpenStreetMap tiles
                const tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                });
                tiles.addTo(leafletMap);
                
                // Set initial view to Philippines
                leafletMap.setView(PH_LOCATIONS.center, 6);
                
                // Set up map controls
                document.getElementById('useMyLocationBtn').addEventListener('click', useMyLocation);
                document.getElementById('retryGeocodingBtn').addEventListener('click', retryGeocoding);
                document.getElementById('resetMapBtn').addEventListener('click', resetMapView);
                document.getElementById('openDirectionsBtn').addEventListener('click', openInGoogleMaps);
                document.getElementById('manualLocationBtn').addEventListener('click', setManualLocation);
            }
            
            // Clear existing route and markers
            clearRoute();
            
            // Try to geocode the delivery address
            geocodeAddress(deliveryAddress, customerName);
        }
        
        function geocodeAddress(address, customerName) {
            updateLocationStatus('warning', 'Finding customer location in Philippines...');
            
            // Add Philippines context to improve geocoding accuracy
            const philippinesAddress = address + ', Philippines';
            
            fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(philippinesAddress)}&limit=1&countrycodes=ph`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data && data.length > 0) {
                        const lat = parseFloat(data[0].lat);
                        const lng = parseFloat(data[0].lon);
                        
                        // Validate if the result is within Philippines
                        if (isInPhilippines(lat, lng)) {
                            destinationLocation = L.latLng(lat, lng);
                            
                            if (destinationMarker) {
                                leafletMap.removeLayer(destinationMarker);
                            }
                            
                            destinationMarker = L.marker([lat, lng])
                                .addTo(leafletMap)
                                .bindPopup(`<b>${customerName}</b><br>${address}`)
                                .openPopup();
                            
                            updateLocationStatus('success', 'Customer location found in Philippines!');
                            
                            getCurrentLocation();
                        } else {
                            throw new Error('Location outside Philippines');
                        }
                    } else {
                        // Try without Philippines context
                        fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(address)}&limit=1`)
                            .then(response => response.json())
                            .then(data => {
                                if (data && data.length > 0) {
                                    const lat = parseFloat(data[0].lat);
                                    const lng = parseFloat(data[0].lon);
                                    destinationLocation = L.latLng(lat, lng);
                                    
                                    // Add marker for delivery location
                                    if (destinationMarker) {
                                        leafletMap.removeLayer(destinationMarker);
                                    }
                                    
                                    destinationMarker = L.marker([lat, lng])
                                        .addTo(leafletMap)
                                        .bindPopup(`<b>${customerName}</b><br>${address}`)
                                        .openPopup();
                                    
                                    updateLocationStatus('success', 'Customer location found!');
                                    
                                    getCurrentLocation();
                                } else {
                                    throw new Error('Address not found');
                                }
                            })
                            .catch(error => {
                                console.error('Secondary geocoding error:', error);
                                useSamplePhilippinesLocation();
                            });
                    }
                })
                .catch(error => {
                    console.error('Geocoding error:', error);
                    updateLocationStatus('error', 'Error finding customer location. Using sample location.');
                    useSamplePhilippinesLocation();
                });
        }
        
        function isInPhilippines(lat, lng) {
            return lat >= PH_BOUNDS.south && lat <= PH_BOUNDS.north && 
                   lng >= PH_BOUNDS.west && lng <= PH_BOUNDS.east;
        }
        
        function useSamplePhilippinesLocation() {
            // Use a sample location in Philippines
            const sampleCoords = PH_LOCATIONS.manila;
            destinationLocation = L.latLng(sampleCoords[0], sampleCoords[1]);
            
            if (destinationMarker) {
                leafletMap.removeLayer(destinationMarker);
            }
            
            destinationMarker = L.marker(sampleCoords)
                .addTo(leafletMap)
                .bindPopup(`<b>${currentCustomerName}</b><br>Sample Location - Manila<br>Original: ${currentDeliveryAddress}`)
                .openPopup();
            
            leafletMap.setView(sampleCoords, 13);
            updateLocationStatus('warning', 'Using sample Manila location. Please verify the actual address.');
            
            getCurrentLocation();
        }
        
        function getCurrentLocation() {
            updateLocationStatus('warning', 'Getting your current location...');
            
            if (navigator.geolocation) {
                const options = {
                    enableHighAccuracy: true,
                    timeout: 15000,
                    maximumAge: 30000
                };
                
                navigator.geolocation.getCurrentPosition(
                    position => {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;
                        
                        // Validate coordinates are in Philippines
                        if (isInPhilippines(lat, lng)) {
                            currentLocation = L.latLng(lat, lng);
                            handleLocationSuccess(lat, lng);
                        } else {
                            updateLocationStatus('warning', 'Location outside Philippines. Using default location.');
                            useDefaultPhilippinesLocation();
                        }
                    },
                    error => {
                        console.error('Error getting current location:', error);
                        handleGeolocationError(error);
                    },
                    options
                );
            } else {
                updateLocationStatus('error', 'Geolocation is not supported by this browser.');
                useDefaultPhilippinesLocation();
            }
        }
        
        function handleLocationSuccess(lat, lng) {
            // Add marker for rider's current location
            if (currentLocationMarker) {
                leafletMap.removeLayer(currentLocationMarker);
            }
            
            currentLocationMarker = L.marker([lat, lng], {
                icon: L.divIcon({
                    className: 'current-location-marker',
                    html: '<i class="fas fa-location-arrow" style="color: #3a86ff; font-size: 24px;"></i>',
                    iconSize: [24, 24],
                    iconAnchor: [12, 12]
                })
            })
            .addTo(leafletMap)
            .bindPopup('<b>Your Current Location</b>');
            
            // Update current location text
            reverseGeocode(lat, lng);
            
            // Calculate and display route if we have both locations
            if (destinationLocation) {
                calculateRoute(currentLocation, destinationLocation);
            }
            
            updateLocationStatus('success', 'Location found! Route calculated.');
        }
        
        function useDefaultPhilippinesLocation() {
            // Default to Manila coordinates as fallback
            currentLocation = L.latLng(PH_LOCATIONS.manila[0], PH_LOCATIONS.manila[1]);
            
            if (currentLocationMarker) {
                leafletMap.removeLayer(currentLocationMarker);
            }
            
            currentLocationMarker = L.marker(PH_LOCATIONS.manila, {
                icon: L.divIcon({
                    className: 'current-location-marker',
                    html: '<i class="fas fa-location-arrow" style="color: #ff006e; font-size: 24px;"></i>',
                    iconSize: [24, 24],
                    iconAnchor: [12, 12]
                })
            })
            .addTo(leafletMap)
            .bindPopup('<b>Your Location (Default - Manila)</b><br>Enable location services for accurate positioning.');
            
            document.getElementById('currentLocationText').textContent = 'Manila, Philippines (Default Location)';
            
            if (destinationLocation) {
                calculateRoute(currentLocation, destinationLocation);
            }
        }
        
        function handleGeolocationError(error) {
            let errorMessage = 'Location access denied. Please enable location services.';
            
            switch(error.code) {
                case error.PERMISSION_DENIED:
                    errorMessage = "Location access denied. Please enable location permissions.";
                    break;
                case error.POSITION_UNAVAILABLE:
                    errorMessage = "Location information unavailable. Please try again.";
                    break;
                case error.TIMEOUT:
                    errorMessage = "Location request timed out. Please try again.";
                    break;
                default:
                    errorMessage = "An unknown error occurred while getting your location.";
                    break;
            }
            
            document.getElementById('currentLocationText').textContent = errorMessage;
            updateLocationStatus('error', errorMessage);
            
            // If we can't get current location, just show the destination
            if (destinationLocation) {
                leafletMap.setView([destinationLocation.lat, destinationLocation.lng], 13);
            } else {
                useDefaultPhilippinesLocation();
            }
        }
        
        function reverseGeocode(lat, lng) {
            fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}`)
                .then(response => response.json())
                .then(data => {
                    if (data && data.display_name) {
                        document.getElementById('currentLocationText').textContent = data.display_name;
                    }
                })
                .catch(error => {
                    console.error('Reverse geocoding error:', error);
                    document.getElementById('currentLocationText').textContent = `Lat: ${lat.toFixed(4)}, Lng: ${lng.toFixed(4)}`;
                });
        }
        
        function calculateRoute(start, end) {
            // Clear existing route
            if (routingControl) {
                leafletMap.removeControl(routingControl);
            }
            
            // Create new routing control
            routingControl = L.Routing.control({
                waypoints: [start, end],
                routeWhileDragging: false,
                showAlternatives: false,
                lineOptions: {
                    styles: [{color: '#3a86ff', weight: 6, opacity: 0.8}]
                },
                createMarker: function() { return null; }, // Don't create default markers
                formatter: new L.Routing.Formatter({
                    language: 'en',
                    units: 'metric'
                })
            }).addTo(leafletMap);
            
            // Listen for route found event
            routingControl.on('routesfound', function(e) {
                const routes = e.routes;
                if (routes && routes.length > 0) {
                    const route = routes[0];
                    const distance = (route.summary.totalDistance / 1000).toFixed(2);
                    const time = Math.round(route.summary.totalTime / 60);
                    
                    // Update route info display
                    document.getElementById('routeDistance').textContent = `${distance} km`;
                    document.getElementById('routeTime').textContent = `${time} min`;
                    
                    // Show the open directions button
                    document.getElementById('openDirectionsBtn').style.display = 'flex';
                    
                    // Fit map to show the entire route
                    leafletMap.fitBounds(routes[0].coordinates);
                }
            });
            
            // Listen for routing errors
            routingControl.on('routingerror', function(e) {
                console.error('Routing error:', e.error);
                document.getElementById('routeDistance').textContent = 'Route error';
                document.getElementById('routeTime').textContent = '-- min';
                updateLocationStatus('error', 'Error calculating route. Please try again.');
            });
        }
        
        function useMyLocation() {
            getCurrentLocation();
        }
        
        function retryGeocoding() {
            if (currentDeliveryAddress && currentCustomerName) {
                geocodeAddress(currentDeliveryAddress, currentCustomerName);
            }
        }
        
        function clearRoute() {
            if (routingControl) {
                leafletMap.removeControl(routingControl);
                routingControl = null;
            }
            document.getElementById('routeDistance').textContent = '-- km';
            document.getElementById('routeTime').textContent = '-- min';
            document.getElementById('openDirectionsBtn').style.display = 'none';
        }
        
        function resetMapView() {
            if (currentLocation && destinationLocation) {
                // Fit map to show both locations
                const group = new L.featureGroup([currentLocationMarker, destinationMarker]);
                leafletMap.fitBounds(group.getBounds().pad(0.1));
            } else if (destinationLocation) {
                leafletMap.setView([destinationLocation.lat, destinationLocation.lng], 13);
            } else {
                leafletMap.setView(PH_LOCATIONS.center, 6);
            }
        }
        
        function openInGoogleMaps() {
            if (currentLocation && destinationLocation) {
                const start = `${currentLocation.lat},${currentLocation.lng}`;
                const end = `${destinationLocation.lat},${destinationLocation.lng}`;
                const url = `https://www.google.com/maps/dir/${start}/${end}`;
                window.open(url, '_blank');
            }
        }
        
        function setManualLocation() {
            const address = document.getElementById('manualLocationInput').value.trim();
            if (address) {
                // Use the same geocoding function for manual location
                fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(address + ', Philippines')}&limit=1&countrycodes=ph`)
                    .then(response => response.json())
                    .then(data => {
                        if (data && data.length > 0) {
                            const lat = parseFloat(data[0].lat);
                            const lng = parseFloat(data[0].lon);
                            
                            // Update current location
                            currentLocation = L.latLng(lat, lng);
                            
                            // Update marker
                            if (currentLocationMarker) {
                                leafletMap.removeLayer(currentLocationMarker);
                            }
                            
                            currentLocationMarker = L.marker([lat, lng], {
                                icon: L.divIcon({
                                    className: 'current-location-marker',
                                    html: '<i class="fas fa-location-arrow" style="color: #3a86ff; font-size: 24px;"></i>',
                                    iconSize: [24, 24],
                                    iconAnchor: [12, 12]
                                })
                            })
                            .addTo(leafletMap)
                            .bindPopup('<b>Your Location (Manual)</b>');
                            
                            // Update location text
                            document.getElementById('currentLocationText').textContent = address;
                            
                            // Calculate route if we have destination
                            if (destinationLocation) {
                                calculateRoute(currentLocation, destinationLocation);
                            }
                            
                            updateLocationStatus('success', 'Manual location set!');
                        } else {
                            updateLocationStatus('error', 'Could not find the entered address. Please try a different location.');
                        }
                    })
                    .catch(error => {
                        console.error('Manual location geocoding error:', error);
                        updateLocationStatus('error', 'Error setting manual location. Please try again.');
                    });
            }
        }
        
        function updateLocationStatus(type, message) {
            const statusElement = document.getElementById('locationStatus');
            statusElement.className = `location-status ${type}`;
            
            const icon = statusElement.querySelector('i');
            const text = statusElement.querySelector('span');
            
            // Update icon based on status type
            if (type === 'success') {
                icon.className = 'fas fa-check-circle';
            } else if (type === 'error') {
                icon.className = 'fas fa-exclamation-circle';
            } else {
                icon.className = 'fas fa-info-circle';
            }
            
            text.textContent = message;
        }
        
        function closeLocationModal() {
            document.getElementById('locationModal').classList.remove('active');
            // Clear route when modal is closed
            clearRoute();
        }
        
        // Close modal when clicking outside
        document.getElementById('locationModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeLocationModal();
            }
        });
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeLocationModal();
                closeProofModal();
                closeOrderDetailsModal();
            }
        });

        // Order Details Modal Functions
        function viewOrderDetails(orderId, deliveryId) {
            // Show modal and loading state
            document.getElementById('orderDetailsModal').classList.add('active');
            document.getElementById('orderDetailsLoading').style.display = 'block';
            document.getElementById('orderDetailsContent').style.display = 'none';
            document.getElementById('orderDetailsError').style.display = 'none';
            document.body.style.overflow = 'hidden';
            
            // Fetch order details
            fetch(`get_order_details.php?order_id=${orderId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    // Hide loading, show content
                    document.getElementById('orderDetailsLoading').style.display = 'none';
                    document.getElementById('orderDetailsContent').style.display = 'block';
                    
                    // Populate order information
                    document.getElementById('orderIdValue').textContent = '#' + String(data.id).padStart(6, '0');
                    document.getElementById('deliveryIdValue').textContent = '#' + String(deliveryId).padStart(6, '0');
                    document.getElementById('orderDateValue').textContent = formatDate(data.order_date);
                    document.getElementById('orderStatusValue').innerHTML = '<span class="status-badge status-' + data.status.toLowerCase().replace(' ', '-') + '">' + data.status + '</span>';
                    document.getElementById('paymentMethodValue').textContent = data.payment_method ? data.payment_method.toUpperCase() : 'N/A';
                    document.getElementById('paymentStatusValue').textContent = data.payment_status ? data.payment_status.charAt(0).toUpperCase() + data.payment_status.slice(1) : 'N/A';
                    
                    // Populate customer information
                    document.getElementById('customerNameValue').textContent = data.customer_name || 'N/A';
                    document.getElementById('customerPhoneValue').textContent = data.customer_phone || 'N/A';
                    document.getElementById('customerEmailValue').textContent = data.customer_email || 'N/A';
                    document.getElementById('deliveryAddressValue').textContent = data.delivery_address || 'N/A';
                    
                    // Populate order items and calculate subtotal (same logic as Admin/orders.php)
                    const itemsList = document.getElementById('orderItemsList');
                    let calculatedSubtotal = 0;
                    
                    if (data.items && data.items.length > 0) {
                        let itemsHTML = '';
                        
                        data.items.forEach(function(item) {
                            const itemName = item.name || 'Unknown Item';
                            const quantity = parseInt(item.quantity || 1);
                            
                            // Get unit price - prefer price, then menu_price, then calculate from total_price
                            let unitPrice = 0;
                            if (item.price || item.menu_price) {
                                unitPrice = parseFloat(item.price || item.menu_price || 0);
                            } else if (item.total_price && quantity > 0) {
                                // If only total_price is available, calculate unit price
                                unitPrice = parseFloat(item.total_price) / quantity;
                            }
                            
                            // Calculate total price for this item
                            const totalPrice = unitPrice * quantity;
                            calculatedSubtotal += totalPrice;
                            
                            const imageUrl = item.image_url || '../uploads/default-food.png';
                            
                            itemsHTML += `
                                <div class="order-item">
                                    <img src="${imageUrl}" alt="${itemName}" class="order-item-image" onerror="this.src='../uploads/default-food.png'">
                                    <div class="order-item-info">
                                        <div class="order-item-name">${itemName}</div>
                                        <div class="order-item-details">${quantity} × ₱${unitPrice.toFixed(2)}</div>
                                    </div>
                                    <span class="order-item-quantity">x${quantity}</span>
                                    <span class="order-item-price">₱${totalPrice.toFixed(2)}</span>
                                </div>
                            `;
                        });
                        
                        itemsList.innerHTML = itemsHTML;
                    } else {
                        itemsList.innerHTML = '<p style="color: var(--gray); padding: 20px; text-align: center;">No items found</p>';
                    }
                    
                    // Show customer notes if available
                    if (data.customer_notes && data.customer_notes.trim() !== '') {
                        document.getElementById('customerNotesValue').textContent = data.customer_notes;
                        document.getElementById('customerNotesSection').style.display = 'block';
                    } else {
                        document.getElementById('customerNotesSection').style.display = 'none';
                    }
                })
                .catch(error => {
                    console.error('Error fetching order details:', error);
                    document.getElementById('orderDetailsLoading').style.display = 'none';
                    document.getElementById('orderDetailsError').style.display = 'block';
                    document.getElementById('orderDetailsErrorMessage').textContent = 'Failed to load order details: ' + error.message;
                });
        }
        
        function closeOrderDetailsModal() {
            document.getElementById('orderDetailsModal').classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        function formatDate(dateString) {
            if (!dateString) return 'N/A';
            const date = new Date(dateString);
            return date.toLocaleDateString('en-US', { 
                year: 'numeric', 
                month: 'short', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }
        
        // Close order details modal when clicking outside
        document.getElementById('orderDetailsModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeOrderDetailsModal();
            }
        });

        // Proof of Delivery Modal Functions
        function showProofModal(deliveryId, customerEmail) {
            document.getElementById('proofDeliveryId').value = deliveryId;
            document.getElementById('proofCustomerEmail').value = customerEmail || '';
            document.getElementById('proofModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeProofModal() {
            document.getElementById('proofModal').classList.remove('active');
            document.body.style.overflow = 'auto';
            resetProofForm();
        }
        
        function resetProofForm() {
            document.getElementById('proofForm').reset();
            document.getElementById('proofOfDeliveryLabel').classList.remove('has-file');
            document.getElementById('proofOfDeliveryLabel').innerHTML = '<i class="fas fa-cloud-upload-alt"></i><span>Click to upload delivery proof image</span>';
            document.getElementById('imagePreview').style.display = 'none';
        }
        
        // Image preview functionality
        document.addEventListener('DOMContentLoaded', function() {
            const proofOfDeliveryInput = document.getElementById('proofOfDelivery');
            if (proofOfDeliveryInput) {
                proofOfDeliveryInput.addEventListener('change', function(e) {
                    const file = e.target.files[0];
                    const label = document.getElementById('proofOfDeliveryLabel');
                    const preview = document.getElementById('imagePreview');
                    const previewImage = document.getElementById('previewImage');
                    
                    if (file) {
                        label.classList.add('has-file');
                        label.innerHTML = `<i class="fas fa-check-circle"></i> ${file.name}`;
                        
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            previewImage.src = e.target.result;
                            preview.style.display = 'block';
                        }
                        reader.readAsDataURL(file);
                    } else {
                        label.classList.remove('has-file');
                        label.innerHTML = `<i class="fas fa-cloud-upload-alt"></i><span>Click to upload delivery proof image</span>`;
                        preview.style.display = 'none';
                    }
                });
            }

            // Handle form submission
            const proofForm = document.getElementById('proofForm');
            if (proofForm) {
                proofForm.addEventListener('submit', function(e) {
                    const fileInput = document.getElementById('proofOfDelivery');
                    if (!fileInput.files.length) {
                        e.preventDefault();
                        alert('Please select an image file for proof of delivery.');
                        return;
                    }
                    
                    const file = fileInput.files[0];
                    const maxSize = 5 * 1024 * 1024; // 5MB
                    
                    if (file.size > maxSize) {
                        e.preventDefault();
                        alert('File size must be less than 5MB.');
                        return;
                    }
                    
                    // Show loading state
                    const submitBtn = this.querySelector('button[type="submit"]');
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
                    submitBtn.disabled = true;
                });
            }

            // Close proof modal when clicking outside
            const proofModal = document.getElementById('proofModal');
            if (proofModal) {
                proofModal.addEventListener('click', function(e) {
                    if (e.target === this) {
                        closeProofModal();
                    }
                });
            }
        });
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