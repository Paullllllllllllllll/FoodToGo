<?php
session_start();
include("conn.php");

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// Initialize variables
$customers = [];
$search_query = "";
$message = "";

// Handle search
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_query = trim($_GET['search']);
}

// Ensure status column exists in users table
if ($conn) {
    try {
        $check_columns = $conn->query("SHOW COLUMNS FROM users LIKE 'status'");
        if ($check_columns->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN status ENUM('active', 'inactive') DEFAULT 'active'");
        }
        $check_columns->close();
    } catch (Exception $e) {
        error_log("Error checking/adding status column: " . $e->getMessage());
    }
}

// Handle block/unblock customer
if (isset($_POST['block_customer'])) {
    $user_id = intval($_POST['user_id']);
    
    try {
        // Check if user is a customer
        $check_sql = "SELECT role, status FROM users WHERE id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result && $check_result->num_rows > 0) {
            $user_data = $check_result->fetch_assoc();
            if ($user_data['role'] === 'customer') {
                // Toggle between active and inactive (blocked)
                $new_status = ($user_data['status'] === 'inactive') ? 'active' : 'inactive';
                $update_sql = "UPDATE users SET status = ? WHERE id = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param("si", $new_status, $user_id);
                
                if ($update_stmt->execute()) {
                    $_SESSION['success_message'] = $new_status === 'inactive' ? "Customer blocked successfully" : "Customer unblocked successfully";
                } else {
                    $_SESSION['error_message'] = "Error updating customer status";
                }
                $update_stmt->close();
            } else {
                $_SESSION['error_message'] = "This action is only for customers";
            }
        }
        $check_stmt->close();
        
        // Redirect to prevent resubmission
        $redirect_url = "ManageUsers.php";
        if (isset($_GET['search']) && !empty($_GET['search'])) {
            $redirect_url .= "?search=" . urlencode($_GET['search']);
        }
        header("Location: " . $redirect_url);
        exit;
    } catch (Exception $e) {
        $_SESSION['error_message'] = "Error: " . $e->getMessage();
        header("Location: ManageUsers.php");
        exit;
    }
}

// Handle toggle active/inactive for riders and admins
if (isset($_POST['toggle_status'])) {
    $user_id = intval($_POST['user_id']);
    
    try {
        // Check if user is rider or admin
        $check_sql = "SELECT role, status FROM users WHERE id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result && $check_result->num_rows > 0) {
            $user_data = $check_result->fetch_assoc();
            if ($user_data['role'] === 'rider') {
                // Toggle between active and inactive
                $new_status = ($user_data['status'] === 'active') ? 'inactive' : 'active';
                $update_sql = "UPDATE users SET status = ? WHERE id = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param("si", $new_status, $user_id);
                
                if ($update_stmt->execute()) {
                    $_SESSION['success_message'] = "User status updated to " . $new_status;
                } else {
                    $_SESSION['error_message'] = "Error updating user status";
                }
                $update_stmt->close();
            } else {
                $_SESSION['error_message'] = "This action is only for riders";
            }
        }
        $check_stmt->close();
        
        // Redirect to prevent resubmission
        $redirect_url = "ManageUsers.php";
        if (isset($_GET['search']) && !empty($_GET['search'])) {
            $redirect_url .= "?search=" . urlencode($_GET['search']);
        }
        header("Location: " . $redirect_url);
        exit;
    } catch (Exception $e) {
        $_SESSION['error_message'] = "Error: " . $e->getMessage();
        header("Location: ManageUsers.php");
        exit;
    }
}

// Fetch all users data only if connection is successful
if ($conn) {
    try {
        // Build query based on search - fetch all users from users table including status
        if (!empty($search_query)) {
            $customer_sql = "SELECT id, firebase_uid, fullname, phone, vehicle, email, password, role, created_at, address, 
                             COALESCE(status, 'active') as status
                             FROM users WHERE 
                             (fullname LIKE ? OR email LIKE ? OR phone LIKE ? OR role LIKE ?) 
                             ORDER BY id DESC";
            $stmt = $conn->prepare($customer_sql);
            $search_param = "%" . $search_query . "%";
            $stmt->bind_param("ssss", $search_param, $search_param, $search_param, $search_param);
        } else {
            $customer_sql = "SELECT id, firebase_uid, fullname, phone, vehicle, email, password, role, created_at, address,
                             COALESCE(status, 'active') as status
                             FROM users ORDER BY id DESC";
            $stmt = $conn->prepare($customer_sql);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            while($customer = $result->fetch_assoc()) {
                // Add default values for display purposes if not present
                if (empty($customer['address'])) {
                    $customer['address'] = 'No address provided';
                }
                if (empty($customer['status'])) {
                    $customer['status'] = 'active';
                }
                if (empty($customer['created_at'])) {
                    $customer['created_at'] = date('Y-m-d H:i:s');
                }
                $customers[] = $customer;
            }
        }
        
    } catch (Exception $e) {
        error_log("Database query error: " . $e->getMessage());
        $message = "Error fetching user data";
    }
} else {
    error_log("No database connection available");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FoodTogo - Customer Management</title>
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
        
        .dashboard-title {
            margin-bottom: 30px;
            color: var(--dark);
        }
        
        .dashboard-title h1 {
            font-size: 32px;
            font-weight: 700;
        }
        
        .page-title {
            margin-bottom: 25px;
            color: var(--dark);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .page-title h1 {
            font-size: 28px;
            font-weight: 600;
        }
        
        .page-actions {
            display: flex;
            gap: 15px;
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
        
        /* Search and Filter Section */
        .search-section {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            margin-bottom: 28px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid rgba(255, 255, 255, 0.5);
        }
        
        .search-section:hover {
            transform: translateY(-4px);
            box-shadow: var(--card-shadow-hover);
            border-color: rgba(242, 89, 18, 0.2);
        }
        
        .search-form {
            display: flex;
            gap: 15px;
            align-items: center;
        }
        
        .search-input {
            flex: 1;
            padding: 14px 20px;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            font-weight: 500;
        }
        
        .search-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(242, 89, 18, 0.15);
            background: white;
            transform: translateY(-1px);
        }
        
        .search-input:hover {
            border-color: rgba(242, 89, 18, 0.3);
        }
        
        /* Customers Section */
        .customers-section {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid rgba(255, 255, 255, 0.5);
        }
        
        .customers-section:hover {
            transform: translateY(-4px);
            box-shadow: var(--card-shadow-hover);
            border-color: rgba(242, 89, 18, 0.2);
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }
        
        .section-header h2 {
            color: var(--dark);
            font-size: 22px;
            font-weight: 600;
        }
        
        .customers-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        
        .customers-table th {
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
        
        .customers-table th:first-child {
            border-top-left-radius: 12px;
        }
        
        .customers-table th:last-child {
            border-top-right-radius: 12px;
        }
        
        .customers-table td {
            padding: 18px 16px;
            border-bottom: 1px solid var(--border);
            transition: all 0.2s ease;
        }
        
        .customers-table tr {
            transition: all 0.2s ease;
        }
        
        .customers-table tr:last-child td:first-child {
            border-bottom-left-radius: 12px;
        }
        
        .customers-table tr:last-child td:last-child {
            border-bottom-right-radius: 12px;
        }
        
        .customers-table tr:hover {
            background: linear-gradient(90deg, rgba(242, 89, 18, 0.05) 0%, transparent 100%);
            transform: scale(1.01);
        }
        
        .customer-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 12px;
            box-shadow: 0 2px 5px rgba(242, 89, 18, 0.3);
        }
        
        .customer-info {
            display: flex;
            align-items: center;
        }
        
        .customer-details h4 {
            color: var(--dark);
            margin-bottom: 3px;
            font-size: 16px;
            font-weight: 600;
        }
        
        .customer-details p {
            color: var(--gray);
            font-size: 14px;
        }
        
        .status-active {
            color: #065F46;
            font-weight: 700;
            padding: 8px 16px;
            border-radius: 20px;
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            border: 1px solid rgba(6, 95, 70, 0.2);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            letter-spacing: 0.3px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
        }
        
        .status-active:hover {
            transform: scale(1.05);
        }
        
        .status-inactive {
            color: #991B1B;
            font-weight: 700;
            padding: 8px 16px;
            border-radius: 20px;
            background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
            border: 1px solid rgba(153, 27, 27, 0.2);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            letter-spacing: 0.3px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
        }
        
        .status-inactive:hover {
            transform: scale(1.05);
        }
        
        .status-blocked {
            color: #991B1B;
            font-weight: 700;
            padding: 8px 16px;
            border-radius: 20px;
            background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
            border: 1px solid rgba(153, 27, 27, 0.2);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            letter-spacing: 0.3px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
        }
        
        .status-blocked:hover {
            transform: scale(1.05);
        }
        
        .action-buttons {
            display: flex;
            gap: 8px;
        }
        
        .action-btn {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            text-decoration: none;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
            border: none;
            cursor: pointer;
            font-size: 15px;
        }
        
        .action-btn.view {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
        }
        
        .action-btn.edit {
            background: linear-gradient(135deg, var(--warning) 0%, #e67e22 100%);
        }
        
        .action-btn.delete {
            background: linear-gradient(135deg, var(--danger) 0%, #c0392b 100%);
        }
        
        .action-btn:hover {
            transform: translateY(-3px) scale(1.05);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.3);
        }
        
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: var(--gray);
        }
        
        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            color: var(--border);
        }
        
        .empty-state h3 {
            font-size: 20px;
            margin-bottom: 10px;
            color: var(--dark);
        }
        
        .empty-state p {
            font-size: 14px;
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
        
        .db-error {
            background: #f8d7da;
            color: #721c24;
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid var(--danger);
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 25px;
            gap: 5px;
        }
        
        .pagination a, .pagination span {
            padding: 10px 15px;
            border: 1px solid var(--border);
            text-decoration: none;
            color: var(--dark);
            border-radius: 8px;
            transition: all 0.3s;
            font-weight: 500;
        }
        
        .pagination a:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
            transform: translateY(-2px);
        }
        
        .pagination .current {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        /* Responsive Design */
        @media (max-width: 1200px) {
            .search-form {
                flex-direction: column;
                align-items: stretch;
            }
            
            .search-input {
                margin-bottom: 10px;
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
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .page-title {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .page-actions {
                width: 100%;
                justify-content: flex-end;
            }
            
            .customers-table {
                display: block;
                overflow-x: auto;
            }
            
            .section-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
        }
        
        @media (max-width: 576px) {
            .sidebar {
                width: 0;
                overflow: hidden;
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
            }
            
            .content {
                padding: 20px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .action-btn {
                width: 32px;
                height: 32px;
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
                <li><a href="ManageUsers.php" class="active"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
                <li><a href="ManageDelivery.php"><i class="fas fa-truck"></i> <span>Manage Delivery</span></a></li>
                <li><a href="manage_cancellation.php"><i class="fas fa-ban"></i> <span>Manage Cancellations</span></a></li>
            </ul>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <h1>User Management</h1>
                <p>Manage all user accounts and information</p>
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
            <?php if (!$conn): ?>
                <div class="db-error">
                    <strong>Database Connection Error:</strong> Unable to connect to database. Please check your connection settings in conn.php
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($_SESSION['success_message']); ?>
                    <?php unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($_SESSION['error_message']); ?>
                    <?php unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($message)): ?>
                <div class="alert <?php echo strpos($message, 'Error') !== false ? 'alert-error' : 'alert-success'; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <div class="page-title">
                <h1>All Users</h1>
                <div class="page-actions">
                    <!-- <a href="add_customer.php" class="btn btn-success"><i class="fas fa-plus"></i> Add User</a> -->
                </div>
            </div>
            
            <div class="search-section">
                <form method="GET" class="search-form">
                    <input type="text" name="search" class="search-input" placeholder="Search users by name, email, phone, or role..." value="<?php echo htmlspecialchars($search_query); ?>">
                    <button type="submit" class="btn"><i class="fas fa-search"></i> Search</button>
                    <?php if (!empty($search_query)): ?>
                        <a href="ManageUsers.php" class="btn btn-outline"><i class="fas fa-times"></i> Clear</a>
                    <?php endif; ?>
                </form>
            </div>
            
            <div class="customers-section">
                <div class="section-header">
                    <h2>User List</h2>
                    <span><?php echo count($customers); ?> users found</span>
                </div>
                
                <?php if (!empty($customers)): ?>
                    <table class="customers-table">
                        <thead>
                            <tr>
                                <th>USER</th>
                                <th>CONTACT</th>
                                <th>ROLE</th>
                                <th>VEHICLE</th>
                                <th>STATUS</th>
                                <th>REGISTERED</th>
                                <th>ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($customers as $customer): ?>
                                <tr>
                                    <td>
                                        <div class="customer-info">
                                            <div class="customer-avatar">
                                                <?php echo strtoupper(substr($customer['fullname'], 0, 1)); ?>
                                            </div>
                                            <div class="customer-details">
                                                <h4><?php echo htmlspecialchars($customer['fullname']); ?></h4>
                                                <p>ID: <?php echo htmlspecialchars($customer['id']); ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div><?php echo htmlspecialchars($customer['email']); ?></div>
                                        <div style="color: var(--gray); font-size: 14px;">
                                            <?php echo !empty($customer['phone']) ? htmlspecialchars($customer['phone']) : 'No phone'; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php 
                                        $role = isset($customer['role']) ? $customer['role'] : 'customer';
                                        $role_colors = [
                                            'admin' => 'background: #e74c3c; color: white;',
                                            'rider' => 'background: #3498db; color: white;',
                                            'customer' => 'background: #27ae60; color: white;'
                                        ];
                                        $role_style = isset($role_colors[$role]) ? $role_colors[$role] : 'background: #95a5a6; color: white;';
                                        ?>
                                        <span style="padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; display: inline-block; <?php echo $role_style; ?>">
                                            <?php echo strtoupper($role); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php 
                                        if (!empty($customer['vehicle'])) {
                                            echo htmlspecialchars($customer['vehicle']);
                                        } else {
                                            echo 'No vehicle';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php 
                                        $status = isset($customer['status']) ? $customer['status'] : 'active';
                                        $display_status = $status;
                                        
                                        // For customers, display "Blocked" instead of "inactive"
                                        if ($status === 'inactive' && isset($customer['role']) && $customer['role'] === 'customer') {
                                            $display_status = 'Blocked';
                                            $status_class = 'status-blocked';
                                        } elseif ($status === 'active') {
                                            $status_class = 'status-active';
                                        } else {
                                            $status_class = 'status-inactive';
                                        }
                                        ?>
                                        <span class="<?php echo $status_class; ?>">
                                            <?php echo ucfirst($display_status); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php 
                                        if (!empty($customer['created_at'])) {
                                            echo date('M j, Y', strtotime($customer['created_at']));
                                        } else {
                                            echo 'N/A';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <?php 
                                            $user_role = isset($customer['role']) ? $customer['role'] : 'customer';
                                            $user_status = isset($customer['status']) ? $customer['status'] : 'active';
                                            
                                            if ($user_role === 'customer'): 
                                                // For customers: Only show Block/Unblock button
                                                $is_blocked = ($user_status === 'inactive');
                                            ?>
                                                <form method="POST" style="display: inline-block;">
                                                    <input type="hidden" name="user_id" value="<?php echo $customer['id']; ?>">
                                                    <button type="submit" name="block_customer" class="action-btn <?php echo $is_blocked ? 'edit' : 'delete'; ?>" 
                                                            title="<?php echo $is_blocked ? 'Unblock Customer' : 'Block Customer'; ?>"
                                                            onclick="return confirm('Are you sure you want to <?php echo $is_blocked ? 'unblock' : 'block'; ?> this customer?');">
                                                        <i class="fas fa-<?php echo $is_blocked ? 'unlock' : 'ban'; ?>"></i>
                                                    </button>
                                                </form>
                                            <?php elseif ($user_role === 'rider'): 
                                                // For riders: Show Active/Inactive toggle
                                                $is_active = ($user_status === 'active');
                                            ?>
                                                <form method="POST" style="display: inline-block;">
                                                    <input type="hidden" name="user_id" value="<?php echo $customer['id']; ?>">
                                                    <button type="submit" name="toggle_status" class="action-btn <?php echo $is_active ? 'edit' : 'view'; ?>" 
                                                            title="<?php echo $is_active ? 'Set to Inactive' : 'Set to Active'; ?>"
                                                            onclick="return confirm('Are you sure you want to set this user to <?php echo $is_active ? 'inactive' : 'active'; ?>?');">
                                                        <i class="fas fa-<?php echo $is_active ? 'toggle-on' : 'toggle-off'; ?>"></i>
                                                    </button>
                                                </form>
                                            <?php elseif ($user_role === 'admin'): ?>
                                                <span class="text-muted" style="font-size: 12px; font-weight: 600;">No actions available</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <!-- Simple pagination (you can enhance this with actual pagination logic) -->
                    <div class="pagination">
                        <a href="#"><i class="fas fa-chevron-left"></i></a>
                        <span class="current">1</span>
                        <a href="#">2</a>
                        <a href="#">3</a>
                        <a href="#"><i class="fas fa-chevron-right"></i></a>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-users"></i>
                        <h3>No users found</h3>
                        <p><?php echo !empty($search_query) ? 'Try adjusting your search terms' : 'No users in the database'; ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>