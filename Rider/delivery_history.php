<?php
// delivery_history.php - Delivery History Page for Food Delivery System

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
$completedDeliveries = [];
$searchQuery = isset($_GET['search']) ? $_GET['search'] : '';
$dateFilter = isset($_GET['date']) ? $_GET['date'] : '';

// Fetch completed deliveries from database if connected
if ($db_connected && $conn) {
    try {
        // Check if deliveries table exists
        $table_check = $conn->query("SHOW TABLES LIKE 'deliveries'");
        
        if ($table_check && $table_check->num_rows > 0) {
            // Build base query for completed deliveries only - only show deliveries with proof of delivery
            $sql = "SELECT d.*, o.total_amount, o.status as order_status, o.order_date, 
                           u.fullname as customer_name, u.phone as customer_phone, u.address as customer_address,
                           u.email as customer_email, d.delivery_date as completed_date
                    FROM deliveries d 
                    LEFT JOIN orders o ON d.order_id = o.id 
                    LEFT JOIN users u ON o.user_id = u.id 
                    WHERE d.rider_id = ? AND d.delivery_status = 'delivered' 
                    AND d.proof_of_delivery IS NOT NULL AND d.proof_of_delivery != ''";
            
            // Add search filter if provided
            if (!empty($searchQuery)) {
                $sql .= " AND (u.fullname LIKE ? OR u.phone LIKE ? OR d.delivery_address LIKE ? OR o.id LIKE ?)";
            }
            
            // Add date filter if provided
            if (!empty($dateFilter)) {
                $sql .= " AND DATE(d.delivery_date) = ?";
            }
            
            $sql .= " ORDER BY d.id DESC";
            
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                // Bind parameters based on filters
                if (!empty($searchQuery) && !empty($dateFilter)) {
                    $searchParam = "%$searchQuery%";
                    $stmt->bind_param("isssss", $riderId, $searchParam, $searchParam, $searchParam, $searchParam, $dateFilter);
                } elseif (!empty($searchQuery)) {
                    $searchParam = "%$searchQuery%";
                    $stmt->bind_param("issss", $riderId, $searchParam, $searchParam, $searchParam, $searchParam);
                } elseif (!empty($dateFilter)) {
                    $stmt->bind_param("is", $riderId, $dateFilter);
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
                    
                    $completedDeliveries[] = $row;
                }
                $stmt->close();
            }
        }
    } catch (Exception $e) {
        $database_error = $e->getMessage();
    }
}

// Calculate statistics
$totalCompleted = count($completedDeliveries);
$totalEarnings = 0;
foreach ($completedDeliveries as $delivery) {
    $totalEarnings += $delivery['display_total'] ?? $delivery['total_amount'] ?? 0;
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
    <title>Delivery History - FOOD-2-GO</title>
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
            background: linear-gradient(to right, var(--success-light), transparent);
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
            background: var(--success-light);
            border: none;
            color: var(--success);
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
            background: var(--success);
            color: white;
        }

        .section-content {
            padding: 25px;
        }

        /* Stats Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 25px;
            display: flex;
            align-items: center;
            gap: 20px;
            transition: var(--transition);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
        }

        .stat-icon.primary {
            background: var(--primary-light);
            color: var(--primary);
        }

        .stat-icon.success {
            background: var(--success-light);
            color: var(--success);
        }

        .stat-icon.warning {
            background: var(--warning-light);
            color: #b38f00;
        }

        .stat-details {
            flex: 1;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark);
            line-height: 1;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 0.9rem;
            color: var(--gray);
            font-weight: 500;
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

        .search-box {
            display: flex;
            gap: 10px;
        }

        .search-input, .date-input {
            padding: 10px 15px;
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: inherit;
            transition: var(--transition);
        }

        .search-input {
            width: 300px;
        }

        .date-input {
            width: 200px;
        }

        .search-input:focus, .date-input:focus {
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

        .clear-filters {
            background: var(--gray-light);
            border: none;
            color: var(--gray);
            padding: 10px 20px;
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: var(--transition);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .clear-filters:hover {
            background: var(--gray);
            color: white;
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
            background-color: var(--success-light);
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

        .status-delivered {
            background-color: var(--success-light);
            color: var(--success);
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

        .action-btn.success {
            background: var(--success-light);
            color: var(--success);
            box-shadow: 0 2px 5px rgba(6, 214, 160, 0.2);
        }

        .action-btn.success:hover {
            background: var(--success);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(6, 214, 160, 0.3);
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

        /* Proof Image Modal */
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
            max-width: 700px;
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
            text-align: center;
        }

        .proof-image {
            max-width: 100%;
            max-height: 500px;
            border-radius: var(--radius-sm);
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }

        .proof-details {
            text-align: left;
            background: var(--light);
            padding: 20px;
            border-radius: var(--radius);
            margin-top: 20px;
        }

        .proof-detail-item {
            margin-bottom: 10px;
            display: flex;
        }

        .proof-detail-label {
            font-weight: 600;
            width: 150px;
            color: var(--dark);
        }

        .proof-detail-value {
            flex: 1;
            color: var(--gray);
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

            .search-input, .date-input {
                width: 100%;
            }

            .stats-container {
                grid-template-columns: 1fr;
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
                    <li class="menu-item" onclick="window.location.href='my_deliveries.php'">
                        <i class="fas fa-clipboard-list"></i>
                        <span>My Deliveries</span>
                    </li>
                    <li class="menu-item active">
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
                <h1 class="page-title">Delivery History</h1>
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
            
            <!-- Stats Section -->
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-details">
                        <div class="stat-value"><?php echo $totalCompleted; ?></div>
                        <div class="stat-label">Completed Deliveries</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon primary">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-details">
                        <div class="stat-value">₱<?php echo number_format($totalEarnings, 2); ?></div>
                        <div class="stat-label">Total Earnings</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="stat-details">
                        <div class="stat-value"><?php echo date('M Y'); ?></div>
                        <div class="stat-label">Current Month</div>
                    </div>
                </div>
            </div>
            
            <!-- Deliveries Section -->
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Completed Deliveries</h2>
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
                        <form method="GET" class="search-box">
                            <input type="text" name="search" class="search-input" placeholder="Search by customer, address, phone..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                            <input type="date" name="date" class="date-input" value="<?php echo htmlspecialchars($dateFilter); ?>">
                            <button type="submit" class="search-btn">
                                <i class="fas fa-search"></i> Search
                            </button>
                        </form>
                        
                        <?php if (!empty($searchQuery) || !empty($dateFilter)): ?>
                        <button class="clear-filters" onclick="clearFilters()">
                            <i class="fas fa-times"></i> Clear Filters
                        </button>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (count($completedDeliveries) > 0): ?>
                    <table class="deliveries-table">
                        <thead>
                            <tr>
                                <th>DELIVERY ID</th>
                                <th>ORDER ID</th>
                                <th>CUSTOMER</th>
                                <th>ADDRESS</th>
                                <th>AMOUNT</th>
                                <th>COMPLETED DATE</th>
                                <th>PROOF</th>
                                <th>ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($completedDeliveries as $delivery): ?>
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
                                    <?php if (!empty($delivery['completed_date'])): ?>
                                        <?php echo date('M j, Y', strtotime($delivery['completed_date'])); ?>
                                    <?php else: ?>
                                        Not recorded
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($delivery['proof_of_delivery'])): ?>
                                        <span class="status-badge status-delivered">
                                            <i class="fas fa-check"></i> Uploaded
                                        </span>
                                    <?php else: ?>
                                        <span style="color: var(--gray);">
                                            <i class="fas fa-times"></i> Not uploaded
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                        <?php if (!empty($delivery['proof_of_delivery'])): ?>
                                        <button class="action-btn info" onclick="viewProof('<?php echo htmlspecialchars($delivery['proof_of_delivery']); ?>', <?php echo $delivery['id']; ?>, '<?php echo htmlspecialchars($delivery['customer_name']); ?>', '<?php echo htmlspecialchars($delivery['delivery_address']); ?>', '<?php echo date('M j, Y', strtotime($delivery['completed_date'])); ?>')">
                                            <i class="fas fa-eye"></i> View Proof
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No completed deliveries found</h3>
                        <p>
                            <?php if (!empty($searchQuery) || !empty($dateFilter)): ?>
                                Try changing your search filters to see more results.
                            <?php else: ?>
                                Your completed deliveries will appear here once you finish your deliveries.
                            <?php endif; ?>
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Proof Image Modal -->
    <div class="modal-overlay" id="proofModal">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title">Proof of Delivery</h3>
                <button class="modal-close" onclick="closeProofModal()">&times;</button>
            </div>
            <div class="modal-body">
                <img id="proofImage" class="proof-image" src="" alt="Proof of Delivery">
                
                <div class="proof-details">
                    <div class="proof-detail-item">
                        <div class="proof-detail-label">Delivery ID:</div>
                        <div class="proof-detail-value" id="proofDeliveryId"></div>
                    </div>
                    <div class="proof-detail-item">
                        <div class="proof-detail-label">Customer:</div>
                        <div class="proof-detail-value" id="proofCustomerName"></div>
                    </div>
                    <div class="proof-detail-item">
                        <div class="proof-detail-label">Address:</div>
                        <div class="proof-detail-value" id="proofDeliveryAddress"></div>
                    </div>
                    <div class="proof-detail-item">
                        <div class="proof-detail-label">Completed:</div>
                        <div class="proof-detail-value" id="proofCompletedDate"></div>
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
        
        function clearFilters() {
            window.location.href = 'delivery_history.php';
        }
        
        function viewProof(imagePath, deliveryId, customerName, deliveryAddress, completedDate) {
            document.getElementById('proofImage').src = imagePath;
            document.getElementById('proofDeliveryId').textContent = '#' + String(deliveryId).padStart(6, '0');
            document.getElementById('proofCustomerName').textContent = customerName;
            document.getElementById('proofDeliveryAddress').textContent = deliveryAddress;
            document.getElementById('proofCompletedDate').textContent = completedDate;
            document.getElementById('proofModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeProofModal() {
            document.getElementById('proofModal').classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        // Close modal when clicking outside
        document.getElementById('proofModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeProofModal();
            }
        });
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeProofModal();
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