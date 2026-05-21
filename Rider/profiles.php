<?php
// rider_profile.php - Rider Profile Page for Food Delivery System

// Start session first
session_start();

// Check if user is logged in and is a rider
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser']['type'] !== 'rider') {
    header('Location: ../menu.php');
    exit();
}

$riderId = $_SESSION['currentUser']['id'];
$riderName = $_SESSION['currentUser']['fullname'];
$riderEmail = $_SESSION['currentUser']['email'] ?? '';
$riderPhone = $_SESSION['currentUser']['phone'] ?? '';
$riderAddress = $_SESSION['currentUser']['address'] ?? '';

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
$riderDetails = [];
$performanceStats = [
    'total_deliveries' => 0,
    'completed_deliveries' => 0,
    'pending_deliveries' => 0,
    'avg_earning_per_delivery' => 0,
    'join_date' => null
];
$vehicleInfo = [];
$recentActivity = [];

// Fetch rider details and statistics from database if connected
if ($db_connected && $conn) {
    // Ensure required database structures exist
    try {
        $createVehiclesTableSql = "
            CREATE TABLE IF NOT EXISTS rider_vehicles (
                id INT PRIMARY KEY AUTO_INCREMENT,
                rider_id INT NOT NULL,
                vehicle_type VARCHAR(50) NOT NULL,
                vehicle_model VARCHAR(100) NOT NULL,
                plate_number VARCHAR(20) NOT NULL,
                vehicle_color VARCHAR(50) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (rider_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ";
        $conn->query($createVehiclesTableSql);

        $existingColumns = [];
        if ($columnsResult = $conn->query("SHOW COLUMNS FROM users")) {
            while ($column = $columnsResult->fetch_assoc()) {
                $existingColumns[] = $column['Field'];
            }
            $columnsResult->close();
        }

        $usersTableAlterations = [
            'phone' => "ALTER TABLE users ADD COLUMN phone VARCHAR(20)",
            'address' => "ALTER TABLE users ADD COLUMN address TEXT",
            'created_at' => "ALTER TABLE users ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP",
            'updated_at' => "ALTER TABLE users ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
        ];

        foreach ($usersTableAlterations as $column => $alterSql) {
            if (!in_array($column, $existingColumns, true)) {
                $conn->query($alterSql);
            }
        }
    } catch (Exception $e) {
        $database_error = $e->getMessage();
    }

    // Inspect available columns for dynamic queries
    $deliveriesColumns = [];
    if ($deliveriesColumnResult = $conn->query("SHOW COLUMNS FROM deliveries")) {
        while ($column = $deliveriesColumnResult->fetch_assoc()) {
            $deliveriesColumns[] = $column['Field'];
        }
        $deliveriesColumnResult->close();
    }

    $ordersColumns = [];
    if ($ordersColumnResult = $conn->query("SHOW COLUMNS FROM orders")) {
        while ($column = $ordersColumnResult->fetch_assoc()) {
            $ordersColumns[] = $column['Field'];
        }
        $ordersColumnResult->close();
    }

    $hasDeliveryTotalAmount = in_array('total_amount', $deliveriesColumns, true);
    $hasOrderTotalAmount = in_array('total_amount', $ordersColumns, true);

    $avgEarningSelect = "0 as avg_earning_per_delivery";
    if ($hasDeliveryTotalAmount) {
        $avgEarningSelect = "AVG(CASE WHEN d.delivery_status = 'delivered' THEN d.total_amount ELSE NULL END) as avg_earning_per_delivery";
    } elseif ($hasOrderTotalAmount) {
        $avgEarningSelect = "AVG(CASE WHEN d.delivery_status = 'delivered' THEN o.total_amount ELSE NULL END) as avg_earning_per_delivery";
    }

    $activityAmountExpr = '0';
    if ($hasOrderTotalAmount) {
        $activityAmountExpr = 'o.total_amount';
    } elseif ($hasDeliveryTotalAmount) {
        $activityAmountExpr = 'd.total_amount';
    }

    try {
        // Get rider details
        $sql = "SELECT * FROM users WHERE id = ? AND role = 'rider'";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $riderId);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $riderDetails = $row;
                // Update session with latest data
                $_SESSION['currentUser'] = array_merge($_SESSION['currentUser'], $row);
            }
            $stmt->close();
        }

        // Get performance statistics
        $stats_sql = "SELECT 
                        COUNT(*) as total_deliveries,
                        SUM(CASE WHEN d.delivery_status = 'delivered' THEN 1 ELSE 0 END) as completed_deliveries,
                        SUM(CASE WHEN d.delivery_status = 'out for delivery' OR d.delivery_status = 'Out for Delivery' THEN 1 ELSE 0 END) as pending_deliveries,
                        {$avgEarningSelect},
                        MIN(d.delivery_date) as join_date
                      FROM deliveries d
                      LEFT JOIN orders o ON d.order_id = o.id
                      WHERE d.rider_id = ?";
        $stats_stmt = $conn->prepare($stats_sql);
        if ($stats_stmt) {
            $stats_stmt->bind_param("i", $riderId);
            $stats_stmt->execute();
            $stats_result = $stats_stmt->get_result();
            if ($stats_row = $stats_result->fetch_assoc()) {
                $stats_row['total_deliveries'] = isset($stats_row['total_deliveries']) ? (int)$stats_row['total_deliveries'] : 0;
                $stats_row['completed_deliveries'] = isset($stats_row['completed_deliveries']) ? (int)$stats_row['completed_deliveries'] : 0;
                $stats_row['pending_deliveries'] = isset($stats_row['pending_deliveries']) ? (int)$stats_row['pending_deliveries'] : 0;
                $stats_row['avg_earning_per_delivery'] = isset($stats_row['avg_earning_per_delivery']) ? (float)$stats_row['avg_earning_per_delivery'] : 0;
                $performanceStats = array_merge($performanceStats, $stats_row);
            }
            $stats_stmt->close();
        }

        // Get vehicle information (if available)
        $vehicle_sql = "SELECT * FROM rider_vehicles WHERE rider_id = ?";
        $vehicle_stmt = $conn->prepare($vehicle_sql);
        if ($vehicle_stmt) {
            $vehicle_stmt->bind_param("i", $riderId);
            $vehicle_stmt->execute();
            $vehicle_result = $vehicle_stmt->get_result();
            if ($vehicle_row = $vehicle_result->fetch_assoc()) {
                $vehicleInfo = $vehicle_row;
            }
            $vehicle_stmt->close();
        }

        // Get recent activity
        $activity_sql = "SELECT d.*, {$activityAmountExpr} AS order_total_amount, u.fullname as customer_name 
                         FROM deliveries d 
                         LEFT JOIN orders o ON d.order_id = o.id 
                         LEFT JOIN users u ON o.user_id = u.id 
                         WHERE d.rider_id = ? 
                         ORDER BY d.delivery_date DESC 
                         LIMIT 5";
        $activity_stmt = $conn->prepare($activity_sql);
        if ($activity_stmt) {
            $activity_stmt->bind_param("i", $riderId);
            $activity_stmt->execute();
            $activity_result = $activity_stmt->get_result();
            while ($activity_row = $activity_result->fetch_assoc()) {
                if (!isset($activity_row['total_amount'])) {
                    $activity_row['total_amount'] = $activity_row['order_total_amount'] ?? 0;
                }
                $recentActivity[] = $activity_row;
            }
            $activity_stmt->close();
        }

        // Handle profile updates
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            if ($_POST['action'] === 'update_profile') {
                $fullname = $_POST['fullname'];
                $phone = $_POST['phone'];
                $address = $_POST['address'];
                
                // Start transaction
                $conn->begin_transaction();
                
                try {
                    // Update basic profile information
                    $update_sql = "UPDATE users SET fullname = ?, phone = ?, address = ? WHERE id = ? AND role = 'rider'";
                    $update_stmt = $conn->prepare($update_sql);
                    if ($update_stmt) {
                        $update_stmt->bind_param("sssi", $fullname, $phone, $address, $riderId);
                        
                        if ($update_stmt->execute()) {
                            // Update session
                            $_SESSION['currentUser']['fullname'] = $fullname;
                            $_SESSION['currentUser']['phone'] = $phone;
                            $_SESSION['currentUser']['address'] = $address;
                            
                            $conn->commit();
                            $_SESSION['success_message'] = "Profile updated successfully!";
                            
                        } else {
                            throw new Exception("Failed to update profile: " . $update_stmt->error);
                        }
                        $update_stmt->close();
                    } else {
                        throw new Exception("Database error: Could not prepare update statement");
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $_SESSION['error_message'] = $e->getMessage();
                }
                
                // Redirect back to profile page
                header("Location: profiles.php");
                exit();
            }
            
            // Handle vehicle information update
            if ($_POST['action'] === 'update_vehicle') {
                $vehicle_type = $_POST['vehicle_type'];
                $vehicle_model = $_POST['vehicle_model'];
                $plate_number = $_POST['plate_number'];
                $vehicle_color = $_POST['vehicle_color'];
                
                try {
                    // Check if vehicle record exists
                    $check_sql = "SELECT id FROM rider_vehicles WHERE rider_id = ?";
                    $check_stmt = $conn->prepare($check_sql);
                    $check_stmt->bind_param("i", $riderId);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    $check_stmt->close();
                    
                    if ($check_result->num_rows > 0) {
                        // Update existing vehicle
                        $update_sql = "UPDATE rider_vehicles SET vehicle_type = ?, vehicle_model = ?, plate_number = ?, vehicle_color = ?, updated_at = NOW() WHERE rider_id = ?";
                        $update_stmt = $conn->prepare($update_sql);
                        if ($update_stmt) {
                            $update_stmt->bind_param("ssssi", $vehicle_type, $vehicle_model, $plate_number, $vehicle_color, $riderId);
                            if ($update_stmt->execute()) {
                                $_SESSION['success_message'] = "Vehicle information updated successfully!";
                            } else {
                                throw new Exception("Failed to update vehicle information");
                            }
                            $update_stmt->close();
                        }
                    } else {
                        // Insert new vehicle record
                        $insert_sql = "INSERT INTO rider_vehicles (rider_id, vehicle_type, vehicle_model, plate_number, vehicle_color, created_at) VALUES (?, ?, ?, ?, ?, NOW())";
                        $insert_stmt = $conn->prepare($insert_sql);
                        if ($insert_stmt) {
                            $insert_stmt->bind_param("issss", $riderId, $vehicle_type, $vehicle_model, $plate_number, $vehicle_color);
                            if ($insert_stmt->execute()) {
                                $_SESSION['success_message'] = "Vehicle information saved successfully!";
                            } else {
                                throw new Exception("Failed to save vehicle information");
                            }
                            $insert_stmt->close();
                        }
                    }
                } catch (Exception $e) {
                    $_SESSION['error_message'] = $e->getMessage();
                }
                
                // Redirect back to profile page
                header("Location: profiles.php");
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

// Calculate additional statistics
$completionRate = 0;
if ($performanceStats['total_deliveries'] > 0) {
    $completionRate = round(($performanceStats['completed_deliveries'] / $performanceStats['total_deliveries']) * 100, 1);
}

$totalEarnings = 0;
if ($performanceStats['completed_deliveries'] > 0 && $performanceStats['avg_earning_per_delivery'] > 0) {
    $totalEarnings = $performanceStats['completed_deliveries'] * $performanceStats['avg_earning_per_delivery'];
}

// Default vehicle information if not set
if (empty($vehicleInfo)) {
    $vehicleInfo = [
        'vehicle_type' => '',
        'vehicle_model' => '',
        'plate_number' => '',
        'vehicle_color' => ''
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rider Profile - FOOD-2-GO</title>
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

        /* Profile Header */
        .profile-header {
            display: flex;
            align-items: center;
            gap: 25px;
            margin-bottom: 30px;
            padding-bottom: 25px;
            border-bottom: 1px solid var(--border);
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            font-weight: 700;
            box-shadow: var(--shadow-lg);
            position: relative;
            overflow: hidden;
        }

        .profile-avatar::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.1), transparent);
            transform: translateX(-100%);
            transition: transform 0.6s;
        }

        .profile-avatar:hover::before {
            transform: translateX(100%);
        }

        .profile-info {
            flex: 1;
        }

        .profile-name {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 8px;
            font-family: 'Poppins', sans-serif;
        }

        .profile-role {
            font-size: 1.1rem;
            color: var(--primary);
            font-weight: 600;
            margin-bottom: 15px;
        }

        .profile-stats {
            display: flex;
            gap: 30px;
            flex-wrap: wrap;
        }

        .profile-stat {
            text-align: center;
        }

        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--dark);
            display: block;
            line-height: 1;
        }

        .stat-label {
            font-size: 0.9rem;
            color: var(--gray);
            margin-top: 5px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: var(--radius);
            padding: 25px;
            box-shadow: var(--shadow);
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
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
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

        .stat-icon.secondary {
            background: var(--secondary-light);
            color: var(--secondary);
        }

        .stat-details {
            flex: 1;
        }

        .stat-value-large {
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

        /* Form Styles */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
        }

        .form-section {
            background: var(--light);
            padding: 25px;
            border-radius: var(--radius);
            border-left: 4px solid var(--primary);
        }

        .form-section-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 20px;
            font-family: 'Poppins', sans-serif;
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

        .form-input:disabled {
            background-color: var(--gray-light);
            color: var(--gray);
            cursor: not-allowed;
        }

        .form-help {
            font-size: 0.85rem;
            color: var(--gray);
            margin-top: 5px;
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

        /* Recent Activity */
        .activity-list {
            list-style: none;
        }

        .activity-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid var(--border);
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary-light);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 1rem;
        }

        .activity-details {
            flex: 1;
        }

        .activity-title {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 4px;
        }

        .activity-description {
            font-size: 0.9rem;
            color: var(--gray);
        }

        .activity-time {
            font-size: 0.8rem;
            color: var(--gray);
            white-space: nowrap;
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
            
            .profile-header {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-stats {
                justify-content: center;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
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
                    <li class="menu-item active">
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
                <h1 class="page-title">Rider Profile</h1>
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
            
            <!-- Profile Header -->
            <div class="content-section">
                <div class="section-content">
                    <div class="profile-header">
                        <div class="profile-avatar">
                            <?php echo strtoupper(substr($riderName, 0, 1)); ?>
                        </div>
                        <div class="profile-info">
                            <h1 class="profile-name"><?php echo htmlspecialchars($riderName); ?></h1>
                            <div class="profile-role">Food Delivery Rider</div>
                            <div class="profile-stats">
                                <div class="profile-stat">
                                    <span class="stat-value"><?php echo $performanceStats['total_deliveries'] ?? 0; ?></span>
                                    <span class="stat-label">Total Deliveries</span>
                                </div>
                                <div class="profile-stat">
                                    <span class="stat-value"><?php echo $completionRate; ?>%</span>
                                    <span class="stat-label">Completion Rate</span>
                                </div>
                                <div class="profile-stat">
                                    <span class="stat-value">₱<?php echo number_format($totalEarnings, 2); ?></span>
                                    <span class="stat-label">Total Earnings</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Performance Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon primary">
                        <i class="fas fa-shipping-fast"></i>
                    </div>
                    <div class="stat-details">
                        <div class="stat-value-large"><?php echo $performanceStats['total_deliveries'] ?? 0; ?></div>
                        <div class="stat-label">Total Deliveries</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-details">
                        <div class="stat-value-large"><?php echo $performanceStats['completed_deliveries'] ?? 0; ?></div>
                        <div class="stat-label">Completed</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon warning">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-details">
                        <div class="stat-value-large"><?php echo $performanceStats['pending_deliveries'] ?? 0; ?></div>
                        <div class="stat-label">Pending</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon secondary">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-details">
                        <div class="stat-value-large">₱<?php echo number_format($performanceStats['avg_earning_per_delivery'] ?? 0, 2); ?></div>
                        <div class="stat-label">Avg per Delivery</div>
                    </div>
                </div>
            </div>
            
            <!-- Profile Information Forms -->
            <div class="form-grid">
                <!-- Personal Information -->
                <div class="content-section">
                    <div class="section-header">
                        <h2 class="section-title">Personal Information</h2>
                    </div>
                    <div class="section-content">
                        <form method="POST">
                            <input type="hidden" name="action" value="update_profile">
                            
                            <div class="form-group">
                                <label class="form-label">Full Name</label>
                                <input type="text" name="fullname" class="form-input" value="<?php echo htmlspecialchars($riderName); ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Email Address</label>
                                <input type="email" class="form-input" value="<?php echo htmlspecialchars($riderEmail); ?>" disabled>
                                <div class="form-help">Email cannot be changed</div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Phone Number</label>
                                <input type="tel" name="phone" class="form-input" value="<?php echo htmlspecialchars($riderPhone); ?>" placeholder="Enter your phone number">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-input" rows="3" placeholder="Enter your address"><?php echo htmlspecialchars($riderAddress); ?></textarea>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Update Profile
                            </button>
                        </form>
                    </div>
                </div>
                
                <!-- Vehicle Information -->
                <div class="content-section">
                    <div class="section-header">
                        <h2 class="section-title">Vehicle Information</h2>
                    </div>
                    <div class="section-content">
                        <form method="POST">
                            <input type="hidden" name="action" value="update_vehicle">
                            
                            <div class="form-group">
                                <label class="form-label">Vehicle Type</label>
                                <select name="vehicle_type" class="form-input" required>
                                    <option value="">Select Vehicle Type</option>
                                    <option value="motorcycle" <?php echo ($vehicleInfo['vehicle_type'] ?? '') === 'motorcycle' ? 'selected' : ''; ?>>Motorcycle</option>
                                    <option value="bicycle" <?php echo ($vehicleInfo['vehicle_type'] ?? '') === 'bicycle' ? 'selected' : ''; ?>>Bicycle</option>
                                    <option value="scooter" <?php echo ($vehicleInfo['vehicle_type'] ?? '') === 'scooter' ? 'selected' : ''; ?>>Scooter</option>
                                    <option value="ebike" <?php echo ($vehicleInfo['vehicle_type'] ?? '') === 'ebike' ? 'selected' : ''; ?>>E-Bike</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Vehicle Model</label>
                                <input type="text" name="vehicle_model" class="form-input" value="<?php echo htmlspecialchars($vehicleInfo['vehicle_model'] ?? ''); ?>" placeholder="e.g., Honda Click 125" required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Plate Number</label>
                                <input type="text" name="plate_number" class="form-input" value="<?php echo htmlspecialchars($vehicleInfo['plate_number'] ?? ''); ?>" placeholder="e.g., ABC 123" required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Vehicle Color</label>
                                <input type="text" name="vehicle_color" class="form-input" value="<?php echo htmlspecialchars($vehicleInfo['vehicle_color'] ?? ''); ?>" placeholder="e.g., Red" required>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-car"></i> Save Vehicle Info
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Recent Activity -->
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Recent Activity</h2>
                    <div class="section-actions">
                        <button class="section-action-btn" onclick="window.location.href='delivery_history.php'">
                            <i class="fas fa-history"></i>
                            View All
                        </button>
                    </div>
                </div>
                <div class="section-content">
                    <?php if (count($recentActivity) > 0): ?>
                    <ul class="activity-list">
                        <?php foreach ($recentActivity as $activity): ?>
                        <li class="activity-item">
                            <div class="activity-icon">
                                <i class="fas fa-<?php echo $activity['delivery_status'] === 'delivered' ? 'check-circle' : 'shipping-fast'; ?>"></i>
                            </div>
                            <div class="activity-details">
                                <div class="activity-title">
                                    Delivery #<?php echo str_pad($activity['id'], 6, '0', STR_PAD_LEFT); ?> 
                                    <?php if (isset($activity['order_id'])): ?>
                                        <span style="color: var(--gray); font-weight: 400;">(Order #<?php echo str_pad($activity['order_id'], 6, '0', STR_PAD_LEFT); ?>)</span>
                                    <?php endif; ?>
                                    - 
                                    <?php echo htmlspecialchars($activity['customer_name']); ?>
                                </div>
                                <div class="activity-description">
                                    Status: <strong><?php echo ucfirst($activity['delivery_status']); ?></strong> • 
                                    Amount: <strong>₱<?php echo number_format($activity['total_amount'] ?? 0, 2); ?></strong>
                                </div>
                            </div>
                            <div class="activity-time">
                                <?php if (!empty($activity['delivery_date'])): ?>
                                    <?php echo date('M j, Y', strtotime($activity['delivery_date'])); ?>
                                <?php else: ?>
                                    Not delivered
                                <?php endif; ?>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No recent activity</h3>
                        <p>Your delivery activity will appear here once you start making deliveries.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
        
        // Vehicle form validation
        document.addEventListener('DOMContentLoaded', function() {
            const vehicleForm = document.querySelector('form[action="update_vehicle"]');
            if (vehicleForm) {
                vehicleForm.addEventListener('submit', function(e) {
                    const plateNumber = vehicleForm.querySelector('input[name="plate_number"]');
                    const plateRegex = /^[A-Z0-9\s-]+$/i;
                    
                    if (!plateRegex.test(plateNumber.value)) {
                        e.preventDefault();
                        alert('Please enter a valid plate number (letters, numbers, spaces, and hyphens only).');
                        return;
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
</body>
</html>