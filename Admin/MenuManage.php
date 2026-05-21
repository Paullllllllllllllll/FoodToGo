<?php
session_start();

// Check if user is logged in and is admin
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || $_SESSION['currentUser']['type'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "foodtogo";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize variables
$message = '';
$error = '';
$menu_items = [];

// Create uploads directory if it doesn't exist
$upload_dir = "../uploads/";
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $name = $conn->real_escape_string($_POST['name'] ?? '');
        $description = $conn->real_escape_string($_POST['description'] ?? '');
        $price = floatval($_POST['price'] ?? 0);
        $category = $conn->real_escape_string($_POST['category'] ?? '');
        $stocks = intval($_POST['stocks'] ?? 0);
        $is_bestseller = isset($_POST['is_bestseller']) ? 1 : 0;
        $is_popular = isset($_POST['is_popular']) ? 1 : 0;
        $is_spicy = isset($_POST['is_spicy']) ? 1 : 0;
        $rating = floatval($_POST['rating'] ?? 4.0);

        // Handle file upload
        $image_url = 'PictureProd/default.jpg'; // Default image
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['image'];
            $file_name = time() . '_' . basename($file['name']);
            $file_tmp = $file['tmp_name'];
            $file_size = $file['size'];
            $file_error = $file['error'];
            
            // Get file extension
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            // Allowed extensions
            $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            
            // Check if file type is allowed
            if (in_array($file_ext, $allowed_ext)) {
                // Check file size (max 5MB)
                if ($file_size <= 5 * 1024 * 1024) {
                    // Generate unique filename
                    $new_filename = uniqid() . '.' . $file_ext;
                    $upload_path = $upload_dir . $new_filename;
                    
                    // Move uploaded file
                    if (move_uploaded_file($file_tmp, $upload_path)) {
                        $image_url = '../uploads/' . $new_filename;
                    } else {
                        $error = "Failed to upload image.";
                    }
                } else {
                    $error = "File size too large. Maximum size is 5MB.";
                }
            } else {
                $error = "Invalid file type. Only JPG, JPEG, PNG, GIF, and WEBP are allowed.";
            }
        } else {
            // If no new file uploaded, use existing image_url or default
            if (isset($_POST['existing_image'])) {
                $image_url = $conn->real_escape_string($_POST['existing_image']);
            }
        }

        $image_url = $conn->real_escape_string($image_url);

        switch ($_POST['action']) {
            case 'add_item':
                $sql = "INSERT INTO menu_items (name, description, price, category, stocks, image_url, is_bestseller, is_popular, is_spicy, rating) 
                        VALUES ('$name', '$description', $price, '$category', $stocks, '$image_url', $is_bestseller, $is_popular, $is_spicy, $rating)";
                
                if ($conn->query($sql)) {
                    $message = "Menu item added successfully!";
                } else {
                    $error = "Error adding menu item: " . $conn->error;
                }
                break;
                
            case 'update_item':
                $id = intval($_POST['id'] ?? 0);
                $status = $conn->real_escape_string($_POST['status'] ?? 'active');
                
                $sql = "UPDATE menu_items SET 
                        name='$name', 
                        description='$description', 
                        price=$price, 
                        category='$category', 
                        stocks=$stocks,
                        image_url='$image_url', 
                        is_bestseller=$is_bestseller, 
                        is_popular=$is_popular, 
                        is_spicy=$is_spicy, 
                        rating=$rating, 
                        status='$status' 
                        WHERE id=$id";
                
                if ($conn->query($sql)) {
                    $message = "Menu item updated successfully!";
                } else {
                    $error = "Error updating menu item: " . $conn->error;
                }
                break;
                
            case 'delete_item':
                $id = intval($_POST['id'] ?? 0);
                
                // Get image URL before deleting to potentially remove the file
                $get_sql = "SELECT image_url FROM menu_items WHERE id=$id";
                $result = $conn->query($get_sql);
                if ($result && $result->num_rows > 0) {
                    $item = $result->fetch_assoc();
                    // Delete the image file if it's not the default one
                    if ($item['image_url'] !== 'PictureProd/default.jpg' && file_exists('../' . $item['image_url'])) {
                        unlink('../' . $item['image_url']);
                    }
                }
                
                $sql = "DELETE FROM menu_items WHERE id=$id";
                
                if ($conn->query($sql)) {
                    $message = "Menu item deleted successfully!";
                } else {
                    $error = "Error deleting menu item: " . $conn->error;
                }
                break;
        }
        
        // Redirect to prevent form resubmission
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Fetch all menu items with items_sold column
$sql = "SELECT *, COALESCE(items_sold, 0) as sold_quantity FROM menu_items ORDER BY created_at DESC";
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    $menu_items = $result->fetch_all(MYSQLI_ASSOC);
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FoodTogo - Menu Management</title>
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

        .admin-container {
            display: flex;
            min-height: 100vh;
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
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            position: relative;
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
            position: relative;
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

        /* Alerts */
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

        /* Section */
        .section {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            margin-bottom: 28px;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-left: 5px solid var(--primary);
            position: relative;
            overflow: hidden;
        }

        .section::before {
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

        .section:hover::before {
            transform: scaleX(1);
        }

        .section:hover {
            transform: translateY(-5px);
            box-shadow: var(--card-shadow-hover);
            border-color: rgba(242, 89, 18, 0.2);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .section-header h2 {
            color: var(--dark);
            font-size: 22px;
            font-weight: 600;
        }

        /* Buttons */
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
        
        .btn-danger {
            background: linear-gradient(135deg, var(--danger) 0%, #DC2626 100%);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.35);
        }
        
        .btn-danger:hover {
            background: linear-gradient(135deg, #DC2626 0%, #B91C1C 100%);
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.45);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
        }
        
        .btn-primary:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            box-shadow: 0 6px 20px rgba(242, 89, 18, 0.45);
        }
        
        .btn-sm {
            padding: 10px 16px;
            font-size: 13px;
        }

        /* Table */
        .table-container {
            overflow-x: auto;
            border-radius: 12px;
            border: 1px solid var(--border);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background: white;
            border-radius: 12px;
            overflow: hidden;
        }

        .table th,
        .table td {
            padding: 18px 16px;
            text-align: left;
            border-bottom: 1px solid var(--border);
            transition: all 0.2s ease;
        }

        .table th {
            background: linear-gradient(135deg, #f8f9fa 0%, #f1f3f5 100%);
            font-weight: 700;
            color: var(--dark);
            position: sticky;
            top: 0;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .table th:first-child {
            border-top-left-radius: 12px;
        }
        
        .table th:last-child {
            border-top-right-radius: 12px;
        }
        
        .table tr {
            transition: all 0.2s ease;
        }
        
        .table tr:hover {
            background: linear-gradient(90deg, rgba(242, 89, 18, 0.05) 0%, transparent 100%);
            transform: scale(1.01);
        }
        
        .table tr:last-child td:first-child {
            border-bottom-left-radius: 12px;
        }
        
        .table tr:last-child td:last-child {
            border-bottom-right-radius: 12px;
        }
        
        .table img {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid var(--border);
            transition: transform 0.3s ease;
        }
        
        .table img:hover {
            transform: scale(1.1);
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

        .stock-high {
            color: var(--success);
            font-weight: 600;
        }

        .stock-medium {
            color: var(--warning);
            font-weight: 600;
        }

        .stock-low {
            color: var(--danger);
            font-weight: 600;
        }

        .stock-out {
            color: var(--gray);
            font-weight: 600;
            text-decoration: line-through;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        /* Modal */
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
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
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
            padding: 30px;
            max-width: 600px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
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

        .modal-header h2 {
            color: var(--dark);
            font-size: 24px;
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
            color: var(--dark);
            background: rgba(242, 89, 18, 0.1);
            transform: rotate(90deg) scale(1.1);
        }

        /* Forms */
        .form-group {
            margin-bottom: 20px;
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
        
        textarea.form-control {
            resize: vertical;
            min-height: 100px;
        }
        
        select.form-control {
            cursor: pointer;
        }

        .checkbox-group {
            display: flex;
            gap: 20px;
            margin: 20px 0;
        }

        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        /* File Upload */
        .file-upload {
            border: 2px dashed var(--border);
            border-radius: 12px;
            padding: 25px;
            text-align: center;
            transition: all 0.3s ease;
            margin-bottom: 15px;
            background: rgba(255, 255, 255, 0.6);
            backdrop-filter: blur(10px);
        }

        .file-upload:hover {
            border-color: var(--primary);
            background: rgba(242, 89, 18, 0.08);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.15);
        }
        
        .file-upload.dragover {
            border-color: var(--primary);
            background: rgba(242, 89, 18, 0.1);
            transform: scale(1.02);
        }

        .file-upload i {
            font-size: 48px;
            color: var(--primary);
            margin-bottom: 10px;
        }

        .file-upload label {
            cursor: pointer;
            color: var(--primary);
            font-weight: 600;
        }

        .file-upload input[type="file"] {
            display: none;
        }

        .image-preview {
            margin-top: 15px;
            text-align: center;
        }

        .image-preview img {
            max-width: 200px;
            max-height: 150px;
            border-radius: 8px;
            border: 2px solid var(--border);
        }

        .current-image {
            margin-bottom: 15px;
            text-align: center;
        }

        .current-image img {
            max-width: 200px;
            max-height: 150px;
            border-radius: 8px;
            border: 2px solid var(--border);
        }

        .file-info {
            font-size: 12px;
            color: var(--gray);
            margin-top: 5px;
        }

        /* Empty State */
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
            margin-bottom: 10px;
            color: var(--dark);
            font-size: 20px;
        }

        /* Responsive */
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
            
            .section-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }

            .action-buttons {
                flex-direction: column;
            }

            .checkbox-group {
                flex-direction: column;
                gap: 10px;
            }
            
            .form-actions {
                flex-direction: column;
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
            
            .table-container {
                border-radius: 8px;
            }
            
            .table th, .table td {
                padding: 10px 8px;
                font-size: 14px;
            }
        }

    </style>
</head>
<body>
    <div class="admin-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <h2><i class="fas fa-utensils"></i> FOOD-2-GO!</h2>
            </div>
            <div class="sidebar-menu">
                <ul>
                    <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="orders.php"><i class="fas fa-shopping-cart"></i> Orders</a></li>
                    <li><a href="orderhistory.php"><i class="fas fa-history"></i> Order History</a></li>
                    <li><a href="MenuManage.php" class="active"><i class="fas fa-utensils"></i> Menu</a></li>
                    <li><a href="ManageUsers.php"><i class="fas fa-users"></i> Manage Users</a></li>
                    <li><a href="ManageDelivery.php"><i class="fas fa-truck"></i> Manage Delivery</a></li>
                    <li><a href="manage_cancellation.php"><i class="fas fa-ban"></i> Manage Cancellations</a></li>
                </ul>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Header -->
            <div class="header">
                <div class="header-left">
                    <h1>Menu Management</h1>
                    <p>Manage your menu items and products</p>
                </div>
                <div class="header-right">
                    <div class="user-info">
                        <div class="user-avatar">
                            <?php echo strtoupper(substr($_SESSION['currentUser']['email'], 0, 1)); ?>
                        </div>
                        <span><?php echo htmlspecialchars($_SESSION['currentUser']['email']); ?></span>
                    </div>
                    <a href="logout.php" class="logout-btn">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>

            <!-- Content -->
            <div class="content">
                <!-- Alerts -->
                <?php if ($message): ?>
                <div class="alert alert-success" id="successAlert">
                    <i class="fas fa-check-circle"></i>
                    <?php echo $message; ?>
                </div>
                <?php endif; ?>

                <?php if ($error): ?>
                <div class="alert alert-error" id="errorAlert">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $error; ?>
                </div>
                <?php endif; ?>

                <!-- Menu Section -->
                <div class="section">
                    <div class="section-header">
                        <h2>Menu Items</h2>
                        <button class="btn btn-primary" onclick="openAddModal()">
                            <i class="fas fa-plus"></i> Add New Item
                        </button>
                    </div>

                    <?php if (empty($menu_items)): ?>
                    <div class="empty-state">
                        <i class="fas fa-utensils"></i>
                        <h3>No Menu Items Found</h3>
                        <p>Get started by adding your first menu item</p>
                        <button class="btn btn-primary" onclick="openAddModal()" style="margin-top: 20px;">
                            <i class="fas fa-plus"></i> Add Your First Item
                        </button>
                    </div>
                    <?php else: ?>
                    <div class="table-container">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Image</th>
                                    <th>Name</th>
                                    <th>Description</th>
                                    <th>Price</th>
                                    <th>Category</th>
                                    <th>Stocks</th>
                                    <th>Sold</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($menu_items as $item): 
                                    $stocks = $item['stocks'] ?? 0;
                                    $stock_class = '';
                                    if ($stocks > 20) {
                                        $stock_class = 'stock-high';
                                    } elseif ($stocks > 10) {
                                        $stock_class = 'stock-medium';
                                    } elseif ($stocks > 0) {
                                        $stock_class = 'stock-low';
                                    } else {
                                        $stock_class = 'stock-out';
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <img src="../<?php echo htmlspecialchars('/uploads/'.$item['image_url']); ?>" 
                                             alt="<?php echo htmlspecialchars($item['name']); ?>"
                                             onerror="this.src='../PictureProd/default.jpg'">
                                    </td>
                                    <td><strong><?php echo htmlspecialchars($item['name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars(substr($item['description'], 0, 50)); ?>...</td>
                                    <td>₱<?php echo number_format($item['price'], 2); ?></td>
                                    <td><?php echo htmlspecialchars($item['category']); ?></td>
                                    <td>
                                        <span class="<?php echo $stock_class; ?>">
                                            <?php echo $stocks; ?> units
                                        </span>
                                    </td>
                                    <td>
                                        <span style="color: var(--success); font-weight: 600;">
                                            <i class="fas fa-shopping-cart"></i> <?php echo number_format($item['sold_quantity'] ?? $item['items_sold'] ?? 0); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="status-<?php echo $item['status']; ?>">
                                            <?php echo ucfirst($item['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="btn btn-primary btn-sm" onclick="openEditModal(<?php echo $item['id']; ?>, '<?php echo addslashes($item['name']); ?>', '<?php echo addslashes($item['description']); ?>', <?php echo $item['price']; ?>, '<?php echo $item['category']; ?>', <?php echo $stocks; ?>, '<?php echo $item['image_url']; ?>', <?php echo $item['rating']; ?>, <?php echo $item['is_bestseller']; ?>, <?php echo $item['is_popular']; ?>, <?php echo $item['is_spicy']; ?>, '<?php echo $item['status']; ?>')">
                                                <i class="fas fa-edit"></i> Edit
                                            </button>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="action" value="delete_item">
                                                <input type="hidden" name="id" value="<?php echo $item['id']; ?>">
                                                <button type="submit" class="btn btn-danger btn-sm" 
                                                        onclick="return confirm('Are you sure you want to delete <?php echo htmlspecialchars(addslashes($item['name'])); ?>? This action cannot be undone.')">
                                                    <i class="fas fa-trash"></i> Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit Modal -->
    <div class="modal" id="itemModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Add New Menu Item</h2>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <form method="POST" id="itemForm" enctype="multipart/form-data">
                <input type="hidden" name="action" id="formAction" value="add_item">
                <input type="hidden" name="id" id="itemId">
                <input type="hidden" name="existing_image" id="existingImage">
                
                <div class="form-group">
                    <label for="name">Item Name</label>
                    <input type="text" id="name" name="name" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" class="form-control" rows="3" required></textarea>
                </div>
                
                <div class="form-group">
                    <label for="price">Price (₱)</label>
                    <input type="number" id="price" name="price" class="form-control" step="0.01" min="0" required>
                </div>
                
                <div class="form-group">
                    <label for="category">Category</label>
                    <select id="category" name="category" class="form-control" required>
                        <option value="">Select Category</option>
                        <option value="Main Dishes">Main Dishes</option>
                        <option value="Softdrinks">Softdrinks</option>
                        <option value="Soups">Soups</option>
                        <option value="Desserts">Desserts</option>
                        <option value="Vegetarian">Vegetarian</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="stocks">Stocks (units)</label>
                    <input type="number" id="stocks" name="stocks" class="form-control" min="0" value="0" required>
                    <small style="color: var(--gray); font-size: 12px;">Enter the number of available units</small>
                </div>
                
                <!-- File Upload Section -->
                <div class="form-group">
                    <label>Product Image</label>
                    <div id="currentImageContainer" style="display: none;">
                        <div class="current-image">
                            <p><strong>Current Image:</strong></p>
                            <img id="currentImagePreview" src="" alt="Current image">
                        </div>
                    </div>
                    <div class="file-upload">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <p>Click to upload or drag and drop</p>
                        <label for="image">
                            <span class="btn btn-primary">
                                <i class="fas fa-upload"></i> Choose File
                            </span>
                        </label>
                        <input type="file" id="image" name="image" accept="image/*" onchange="previewImage(this)">
                        <div class="file-info">PNG, JPG, GIF, WEBP up to 5MB</div>
                    </div>
                    <div class="image-preview" id="imagePreview" style="display: none;">
                        <p><strong>New Image Preview:</strong></p>
                        <img id="preview" src="" alt="Image preview">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="rating">Rating (0-5)</label>
                    <input type="number" id="rating" name="rating" class="form-control" 
                           step="0.1" min="0" max="5" value="4.0">
                </div>
                
                <div class="checkbox-group">
                    <div class="checkbox-item">
                        <input type="checkbox" id="is_bestseller" name="is_bestseller" value="1">
                        <label for="is_bestseller">Bestseller</label>
                    </div>
                    <div class="checkbox-item">
                        <input type="checkbox" id="is_popular" name="is_popular" value="1">
                        <label for="is_popular">Popular</label>
                    </div>
                    <div class="checkbox-item">
                        <input type="checkbox" id="is_spicy" name="is_spicy" value="1">
                        <label for="is_spicy">Spicy</label>
                    </div>
                </div>
                
                <div class="form-group" id="statusField" style="display: none;">
                    <label for="status">Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Item
                    </button>
                    <button type="button" class="btn" onclick="closeModal()" style="background: var(--gray); color: white;">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                if (alert) {
                    alert.style.opacity = '0';
                    alert.style.transition = 'opacity 0.5s ease';
                    setTimeout(() => alert.remove(), 500);
                }
            });
        }, 5000);

        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Add New Menu Item';
            document.getElementById('formAction').value = 'add_item';
            document.getElementById('itemId').value = '';
            document.getElementById('existingImage').value = '';
            document.getElementById('itemForm').reset();
            document.getElementById('statusField').style.display = 'none';
            document.getElementById('currentImageContainer').style.display = 'none';
            document.getElementById('imagePreview').style.display = 'none';
            document.getElementById('itemModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
        
        function openEditModal(id, name, description, price, category, stocks, imageUrl, rating, isBestseller, isPopular, isSpicy, status) {
            document.getElementById('modalTitle').textContent = 'Edit Menu Item';
            document.getElementById('formAction').value = 'update_item';
            document.getElementById('itemId').value = id;
            document.getElementById('name').value = name;
            document.getElementById('description').value = description;
            document.getElementById('price').value = price;
            document.getElementById('category').value = category;
            document.getElementById('stocks').value = stocks;
            document.getElementById('rating').value = rating;
            document.getElementById('status').value = status;
            document.getElementById('existingImage').value = imageUrl;
            
            // Set checkbox values
            document.getElementById('is_bestseller').checked = parseInt(isBestseller) === 1;
            document.getElementById('is_popular').checked = parseInt(isPopular) === 1;
            document.getElementById('is_spicy').checked = parseInt(isSpicy) === 1;
            
            // Show current image
            if (imageUrl && imageUrl !== 'PictureProd/default.jpg') {
                document.getElementById('currentImagePreview').src = '../' + imageUrl;
                document.getElementById('currentImageContainer').style.display = 'block';
            } else {
                document.getElementById('currentImageContainer').style.display = 'none';
            }
            
            document.getElementById('statusField').style.display = 'block';
            document.getElementById('imagePreview').style.display = 'none';
            document.getElementById('itemModal').style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal() {
            document.getElementById('itemModal').style.display = 'none';
            document.body.style.overflow = 'auto';
        }
        
        function previewImage(input) {
            const preview = document.getElementById('preview');
            const imagePreview = document.getElementById('imagePreview');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    imagePreview.style.display = 'block';
                }
                
                reader.readAsDataURL(input.files[0]);
            } else {
                imagePreview.style.display = 'none';
            }
        }
        
        // Close modal when clicking outside or pressing Escape
        window.addEventListener('click', function(event) {
            const modal = document.getElementById('itemModal');
            if (event.target === modal) {
                closeModal();
            }
        });

        window.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeModal();
            }
        });

        // Drag and drop functionality
        const fileUpload = document.querySelector('.file-upload');
        const fileInput = document.getElementById('image');

        fileUpload.addEventListener('dragover', (e) => {
            e.preventDefault();
            fileUpload.style.borderColor = 'var(--primary)';
            fileUpload.style.backgroundColor = 'rgba(67, 97, 238, 0.1)';
        });

        fileUpload.addEventListener('dragleave', () => {
            fileUpload.style.borderColor = 'var(--border)';
            fileUpload.style.backgroundColor = 'transparent';
        });

        fileUpload.addEventListener('drop', (e) => {
            e.preventDefault();
            fileUpload.style.borderColor = 'var(--border)';
            fileUpload.style.backgroundColor = 'transparent';   
            
            if (e.dataTransfer.files.length) {
                fileInput.files = e.dataTransfer.files;
                previewImage(fileInput);
            }
        });

        // Prevent form resubmission on page refresh
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
    </script>
</body>
</html>