<?php
// Addtocart.php - Shopping Cart Page with Database Integration
session_start();

// Database configuration
$host = 'localhost';
$dbname = 'foodtogo'; // Your database name
$username = 'root'; // Your database username
$password = ''; // Your database password

// Create database connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Function to validate customer session and check for blocked status
function validateCustomerSession() {
    // If user is logged in, verify their status
    if (isset($_SESSION['currentUser']) && $_SESSION['currentUser'] !== null) {
        $userId = $_SESSION['currentUser']['id'];
        $userType = $_SESSION['currentUser']['type'] ?? $_SESSION['currentUser']['role'] ?? '';
        
        // If rider tries to access customer pages, redirect to rider dashboard
        if ($userType === 'rider') {
            $_SESSION['login_error'] = "❌ Riders cannot access customer pages.";
            header('Location: ../Rider/rider_dashboard.php');
            exit();
        }
        
        // Check if customer is blocked using PDO
        global $pdo;
        $check_sql = "SELECT status, role FROM users WHERE id = ?";
        $check_stmt = $pdo->prepare($check_sql);
        $check_stmt->execute([$userId]);
        $user_data = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user_data) {
            // If customer is blocked, log them out and redirect
            if (isset($user_data['status']) && $user_data['status'] === 'inactive' && $user_data['role'] === 'customer') {
                // Clear session
                $_SESSION['currentUser'] = null;
                $_SESSION['loggedin'] = false;
                $_SESSION['cart'] = [];
                $_SESSION['selectedAddress'] = null;
                $_SESSION['login_error'] = "❌ Your account has been blocked. Please contact support.";
                header('Location: Menu.php');
                exit();
            }
        }
    }
}

// Validate customer session
validateCustomerSession();

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Initialize user if not exists
if (!isset($_SESSION['currentUser'])) {
    $_SESSION['currentUser'] = null;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_quantity':
                $itemName = $_POST['itemName'];
                $quantity = (int) $_POST['quantity'];
                updateCartQuantity($itemName, $quantity);
                break;
            case 'remove_item':
                $itemName = $_POST['itemName'];
                removeFromCart($itemName);
                break;
            case 'clear_cart':
                clearCart();
                break;
            case 'checkout':
                checkout($pdo);
                break;
            case 'logout':
                logout();
                break;
            case 'add_item':
                // This handles adding items from other pages
                $itemName = $_POST['itemName'];
                $itemPrice = (float) $_POST['itemPrice'];
                $itemImage = $_POST['itemImage'] ?? null;
                addToCart($itemName, $itemPrice, $itemImage);
                break;
        }
    }
}

// Cart functions
function addToCart($itemName, $itemPrice, $itemImage = null)
{
    // Check if item already exists in cart
    foreach ($_SESSION['cart'] as &$item) {
        if ($item['name'] === $itemName) {
            $item['quantity'] += 1;
            return;
        }
    }
    
    // Add new item to cart with image URL
    $_SESSION['cart'][] = [
        'name' => $itemName,
        'price' => $itemPrice,
        'quantity' => 1,
        'image_url' => $itemImage // Store the image URL
    ];
}

function updateCartQuantity($itemName, $quantity)
{
    if ($quantity <= 0) {
        removeFromCart($itemName);
        return;
    }

    foreach ($_SESSION['cart'] as &$item) {
        if ($item['name'] === $itemName) {
            $item['quantity'] = $quantity;
            break;
        }
    }
}

function removeFromCart($itemName)
{
    $_SESSION['cart'] = array_filter($_SESSION['cart'], function ($item) use ($itemName) {
        return $item['name'] !== $itemName;
    });
}

function clearCart()
{
    $_SESSION['cart'] = [];
}

function checkout($pdo)
{
    if (!empty($_SESSION['cart'])) {
        // Check if user is logged in
        if (empty($_SESSION['currentUser']) || !isset($_SESSION['currentUser']['id'])) {
            $_SESSION['checkout_error'] = "Please login to complete your order.";
            header("Location: Checkout.php");
            exit();
        }

        // Redirect to checkout page for customer information
        header("Location: Checkout.php");
        exit();
    }
}

function logout()
{
    $_SESSION['currentUser'] = null;
    header('Location: Menu.php');
    exit;
}

// Function to get item image from database
function getItemImageFromDB($pdo, $itemName) {
    try {
        $stmt = $pdo->prepare("SELECT image_url FROM menu_items WHERE name = ?");
        $stmt->execute([$itemName]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result && !empty($result['image_url'])) {
            return $result['image_url'];
        }
    } catch (PDOException $e) {
        error_log("Error fetching image from database: " . $e->getMessage());
    }
    
    return null;
}

// Function to get item image with fallback
function getItemImage($pdo, $itemName, $cartItem = null) {
    // First, check if the cart item already has an image URL
    if ($cartItem && isset($cartItem['image_url']) && !empty($cartItem['image_url'])) {
        return $cartItem['image_url'];
    }
    
    // Then try to get image from database
    $dbImage = getItemImageFromDB($pdo, $itemName);
    
    if ($dbImage) {
        return $dbImage;
    }
    
    // Fallback to hardcoded mapping if database doesn't have image
    $imageMap = [
        'Chicken Adobo' => 'PictureProd/Adobo.jpg',
        'Sinigang na Baboy' => 'PictureProd/sinigang.jpg',
        'Kare-Kare' => 'PictureProd/kare.jpg',
        'Lechon Kawali' => 'PictureProd/Lechon.jpg',
        'Halo-Halo' => 'PictureProd/halohalo.jpg',
        'Pancit Canton' => 'PictureProd/pancitcanton.jpg',
        'Laing' => 'PictureProd/Laing.jpg',
        'Bicol Express' => 'PictureProd/Bicol.jpg',
        'Coke' => 'PictureProd/coke.jpg',
        'Pepsi' => 'PictureProd/pepsi.jpg',
        'Sprite' => 'PictureProd/sprite.jpg',
        'Royal' => 'PictureProd/royal.jpg'
    ];

    return $imageMap[$itemName] ?? 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=400&h=300&fit=crop';
}

// Calculate cart totals
$cartCount = 0;
$subtotal = 0;
$deliveryFee = 50; // Fixed delivery fee
$serviceFee = 20; // Fixed service fee

foreach ($_SESSION['cart'] as $item) {
    $cartCount += $item['quantity'];
    $subtotal += $item['price'] * $item['quantity'];
}

$total = $subtotal + $deliveryFee + $serviceFee;

// Initialize user data
$userFullname = '';
if (isset($_SESSION['currentUser']) && $_SESSION['currentUser']) {
    $userFullname = isset($_SESSION['currentUser']['fullname']) ? $_SESSION['currentUser']['fullname'] : 
                   (isset($_SESSION['currentUser']['name']) ? $_SESSION['currentUser']['name'] : 
                   (isset($_SESSION['currentUser']['username']) ? $_SESSION['currentUser']['username'] : 'User'));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart - FOOD-2-GO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #FF6B35;
            --primary-light: #FF8E6B;
            --primary-dark: #E55A2B;
            --secondary: #2EC4B6;
            --accent: #FF9F1C;
            --dark: #1A1A2E;
            --dark-light: #2D3047;
            --light: #F8F9FA;
            --gray: #6C757D;
            --gray-light: #E9ECEF;
            --success: #28A745;
            --warning: #FFC107;
            --danger: #DC3545;
            --shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            --shadow-lg: 0 10px 30px rgba(0, 0, 0, 0.12);
            --radius: 12px;
            --radius-lg: 16px;
            --transition: all 0.3s ease;
            --transition-fast: all 0.2s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: #f5f7fa;
            color: var(--dark);
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Improved Navigation Styles */
        .header {
            background: white;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 1000;
            backdrop-filter: blur(10px);
        }

        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            transition: var(--transition);
        }

        .logo:hover {
            transform: translateY(-2px);
        }

        .logo-icon {
            font-size: 28px;
            color: var(--primary);
            background: linear-gradient(135deg, var(--primary), var(--accent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .logo-text {
            font-size: 24px;
            font-weight: 700;
            color: var(--dark);
            white-space: nowrap;
        }

        .logo-text span {
            background: linear-gradient(135deg, var(--primary), var(--accent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .nav-menu {
            display: flex;
            list-style: none;
            gap: 25px;
        }

        .nav-link {
            text-decoration: none;
            color: var(--dark);
            font-weight: 500;
            transition: var(--transition);
            padding: 8px 16px;
            border-radius: 30px;
            position: relative;
            white-space: nowrap;
        }

        .nav-link:hover,
        .nav-link.active {
            color: var(--primary);
            background: rgba(255, 107, 53, 0.1);
        }

        .nav-link.active::after {
            content: '';
            position: absolute;
            bottom: -5px;
            left: 50%;
            transform: translateX(-50%);
            width: 5px;
            height: 5px;
            background: var(--primary);
            border-radius: 50%;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .search-bar {
            display: flex;
            background: var(--light);
            border-radius: 30px;
            padding: 10px 18px;
            gap: 10px;
            transition: var(--transition);
            border: 1px solid transparent;
        }

        .search-bar:focus-within {
            box-shadow: 0 0 0 2px rgba(255, 107, 53, 0.2);
            border-color: var(--primary-light);
        }

        .search-bar input {
            border: none;
            background: transparent;
            outline: none;
            width: 200px;
            font-family: 'Inter', sans-serif;
        }

        .search-bar button {
            background: none;
            border: none;
            color: var(--gray);
            cursor: pointer;
            transition: var(--transition);
        }

        .search-bar button:hover {
            color: var(--primary);
        }

        .cart-container {
            position: relative;
            cursor: pointer;
            transition: var(--transition);
        }

        .cart-icon {
            font-size: 22px;
            color: var(--dark);
            padding: 8px;
            transition: var(--transition);
            background: var(--light);
            border-radius: 50%;
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .cart-container:hover .cart-icon {
            color: var(--primary);
            background: rgba(255, 107, 53, 0.1);
            transform: translateY(-2px);
        }

        .cart-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: white;
            border-radius: 50%;
            width: 22px;
            height: 22px;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            box-shadow: 0 2px 5px rgba(255, 107, 53, 0.3);
        }

        .user-actions {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 30px;
            cursor: pointer;
            font-weight: 600;
            transition: var(--transition);
            font-family: 'Inter', sans-serif;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-login {
            background: transparent;
            color: var(--dark);
            border: 2px solid var(--dark);
        }

        .btn-login:hover {
            background: var(--dark);
            color: white;
            transform: translateY(-2px);
        }

        .btn-signup {
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: white;
            box-shadow: 0 4px 10px rgba(255, 107, 53, 0.3);
        }

        .btn-signup:hover {
            background: linear-gradient(135deg, var(--primary-dark), var(--accent));
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(255, 107, 53, 0.4);
        }

        .btn-logout {
            background: var(--gray);
            color: white;
            padding: 8px 16px;
            font-size: 14px;
        }

        .btn-logout:hover {
            background: var(--dark);
            transform: translateY(-2px);
        }

        /* Profile Dropdown Styles */
        .profile-dropdown {
            position: relative;
            display: inline-block;
        }

        .profile-btn {
            background: var(--light);
            border: 2px solid var(--gray-light);
            border-radius: 30px;
            padding: 10px 20px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 500;
            color: var(--dark);
            transition: var(--transition);
            font-family: 'Inter', sans-serif;
            white-space: nowrap;
        }

        .profile-btn:hover {
            background: rgba(255, 107, 53, 0.1);
            border-color: var(--primary-light);
            transform: translateY(-2px);
        }

        .profile-btn i:first-child {
            font-size: 18px;
            color: var(--primary);
        }

        .profile-btn i:last-child {
            font-size: 12px;
            transition: var(--transition);
        }

        .profile-dropdown.active .profile-btn i:last-child {
            transform: rotate(180deg);
        }

        .dropdown-content {
            position: absolute;
            top: 100%;
            right: 0;
            background: white;
            min-width: 200px;
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: var(--transition);
            margin-top: 10px;
            border: 1px solid var(--gray-light);
        }

        .profile-dropdown.active .dropdown-content {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            text-decoration: none;
            color: var(--dark);
            transition: var(--transition);
            border-bottom: 1px solid var(--gray-light);
        }

        .dropdown-item:last-child {
            border-bottom: none;
        }

        .dropdown-item:hover {
            background: rgba(255, 107, 53, 0.1);
            color: var(--primary);
            padding-left: 25px;
        }

        .dropdown-item i {
            width: 16px;
            text-align: center;
            color: var(--gray);
        }

        .dropdown-item:hover i {
            color: var(--primary);
        }

        .dropdown-divider {
            height: 1px;
            background: var(--gray-light);
            margin: 5px 0;
        }

        .logout-item {
            color: var(--danger);
        }

        .logout-item:hover {
            color: var(--danger);
            background: rgba(220, 53, 69, 0.1);
        }

        .logout-item i {
            color: var(--danger);
        }

        .hamburger {
            display: none;
            flex-direction: column;
            cursor: pointer;
            gap: 4px;
            padding: 5px;
        }

        .hamburger span {
            width: 25px;
            height: 3px;
            background: var(--dark);
            border-radius: 2px;
            transition: var(--transition);
        }

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
            color: white;
            padding: 3rem 0;
            text-align: center;
            margin-bottom: 2rem;
        }

        .page-header h1 {
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }

        .page-header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        /* Cart Content */
        .cart-content {
            display: block;
            margin-bottom: 3rem;
        }

        /* Cart Items */
        .cart-items {
            background: white;
            border-radius: var(--radius-lg);
            padding: 2rem;
            box-shadow: var(--shadow);
            max-width: 800px;
            margin: 0 auto;
        }

        .cart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--gray-light);
        }

        .cart-title {
            font-size: 1.5rem;
            color: var(--dark);
        }

        .clear-cart-btn {
            background: var(--danger);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: var(--radius);
            cursor: pointer;
            font-family: inherit;
            font-weight: 500;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .clear-cart-btn:hover {
            background: #c82333;
        }

        /* Empty Cart */
        .empty-cart {
            text-align: center;
            padding: 3rem 2rem;
        }

        .empty-cart-icon {
            font-size: 4rem;
            color: var(--gray-light);
            margin-bottom: 1rem;
        }

        .empty-cart h3 {
            font-size: 1.5rem;
            margin-bottom: 1rem;
            color: var(--dark);
        }

        .empty-cart p {
            color: var(--gray);
            margin-bottom: 2rem;
        }

        .btn-browse {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: var(--primary);
            color: white;
            text-decoration: none;
            padding: 0.75rem 1.5rem;
            border-radius: var(--radius);
            font-weight: 500;
            transition: var(--transition);
        }

        .btn-browse:hover {
            background: var(--primary-dark);
        }

        /* Cart Item */
        .cart-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1.5rem 0;
            border-bottom: 1px solid var(--gray-light);
        }

        .cart-item:last-child {
            border-bottom: none;
        }

        .item-image {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: var(--radius);
        }

        .item-details {
            flex: 1;
        }

        .item-name {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 0.25rem;
            color: var(--dark);
        }

        .item-price {
            font-size: 1rem;
            color: var(--primary);
            font-weight: 500;
        }

        .item-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .quantity-btn {
            width: 32px;
            height: 32px;
            border: 1px solid var(--gray-light);
            background: white;
            border-radius: var(--radius);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }

        .quantity-btn:hover:not(:disabled) {
            background: var(--gray-light);
        }

        .quantity-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .quantity-input {
            width: 40px;
            height: 32px;
            border: 1px solid var(--gray-light);
            border-radius: var(--radius);
            text-align: center;
            font-family: inherit;
        }

        .remove-btn {
            width: 32px;
            height: 32px;
            border: none;
            background: var(--danger);
            color: white;
            border-radius: var(--radius);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }

        .remove-btn:hover {
            background: #c82333;
        }

        /* Checkout Button in Cart */
        .cart-checkout-section {
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid var(--gray-light);
            text-align: center;
        }

        .checkout-btn {
            width: 100%;
            max-width: 300px;
            padding: 1rem;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: var(--radius);
            font-family: inherit;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            margin: 0 auto;
        }

        .checkout-btn:hover:not(:disabled) {
            background: var(--primary-dark);
        }

        .checkout-btn:disabled {
            background: var(--gray);
            cursor: not-allowed;
        }

        /* Messages */
        .success-message {
            background: rgba(40, 167, 69, 0.1);
            border-left: 4px solid var(--success);
            padding: 1.5rem;
            margin-bottom: 2rem;
            border-radius: 4px;
            text-align: center;
        }

        .success-icon {
            color: var(--success);
            font-size: 3rem;
            margin-bottom: 1rem;
        }

        .success-message h3 {
            color: var(--success);
            margin-bottom: 1rem;
        }

        .error-message {
            background: rgba(220, 53, 69, 0.1);
            border-left: 4px solid var(--danger);
            padding: 1rem;
            margin-bottom: 2rem;
            border-radius: 4px;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .error-icon {
            color: var(--danger);
            font-size: 1.5rem;
        }

        /* Footer */
        footer {
            background: var(--dark);
            color: white;
            padding: 3rem 0 1rem;
        }

        .footer-content {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .footer-section h3 {
            margin-bottom: 1rem;
            color: var(--primary);
        }

        .footer-links {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 0.5rem;
        }

        .footer-links a {
            color: white;
            text-decoration: none;
            transition: var(--transition);
        }

        .footer-links a:hover {
            color: var(--primary);
        }

        .social-icons {
            display: flex;
            gap: 1rem;
            margin-top: 1rem;
        }

        .social-icons a {
            color: white;
            font-size: 1.2rem;
            transition: var(--transition);
        }

        .social-icons a:hover {
            color: var(--primary);
        }

        .footer-bottom {
            text-align: center;
            padding-top: 2rem;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        /* Responsive Design for Profile Dropdown */
        @media (max-width: 768px) {
            .profile-btn {
                padding: 8px 15px;
                font-size: 14px;
            }

            .profile-btn span {
                display: none;
            }

            .profile-btn i:first-child {
                margin-right: 0;
            }

            .dropdown-content {
                min-width: 180px;
                right: -10px;
            }
        }

        /* Responsive Design for Navigation */
        @media (max-width: 768px) {
            .nav-menu {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                background: white;
                flex-direction: column;
                padding: 20px;
                box-shadow: var(--shadow);
                border-radius: 0 0 var(--radius) var(--radius);
                gap: 15px;
            }

            .nav-menu.active {
                display: flex;
            }

            .hamburger {
                display: flex;
            }

            .hamburger.active span:nth-child(1) {
                transform: rotate(45deg) translate(5px, 5px);
            }

            .hamburger.active span:nth-child(2) {
                opacity: 0;
            }

            .hamburger.active span:nth-child(3) {
                transform: rotate(-45deg) translate(7px, -6px);
            }

            .nav-actions {
                gap: 15px;
            }

            .search-bar {
                display: none;
            }

            .user-actions {
                gap: 10px;
            }

            .btn {
                padding: 8px 15px;
                font-size: 14px;
            }

            .cart-item {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }

            .item-actions {
                width: 100%;
                justify-content: center;
            }

            .cart-items {
                padding: 1.5rem;
            }

            .footer-content {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .search-bar input {
                width: 150px;
            }
        }
    </style>
</head>

<body>
    <!-- Header -->
    <?php include '../navbar.php'; ?>

    <!-- Page Header -->
    <section class="page-header">
        <div class="container">
            <h1><i class="fas fa-shopping-cart"></i> Shopping Cart</h1>
            <p>Review your items and proceed to checkout</p>
        </div>
    </section>

    <div class="container">
        <?php if (isset($_SESSION['checkout_success']) && $_SESSION['checkout_success']): ?>
            <div class="success-message">
                <div class="success-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h3>Order Placed Successfully!</h3>
                <p>Thank you for your order. Your food will be delivered soon.</p>
                <?php if (isset($_SESSION['last_order_id'])): ?>
                    <p><strong>Order ID:</strong> #<?php echo str_pad($_SESSION['last_order_id'], 6, '0', STR_PAD_LEFT); ?></p>
                <?php endif; ?>
                <p><strong>Total Amount:</strong> ₱<?php echo number_format($_SESSION['order_total'], 2); ?></p>
                <p><strong>Payment Method:</strong> Cash on Delivery</p>
                <a href="Menu.php" class="btn-browse" style="margin-top: 15px;">
                    <i class="fas fa-utensils"></i> Continue Shopping
                </a>
            </div>
            <?php
            // Clear cart after successful checkout
            $_SESSION['cart'] = [];
            unset($_SESSION['checkout_success']);
            unset($_SESSION['last_order_id']);
            unset($_SESSION['order_total']);
            unset($_SESSION['order_items']);
            ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['checkout_error'])): ?>
            <div class="error-message">
                <div class="error-icon">
                    <i class="fas fa-exclamation-circle"></i>
                </div>
                <h3>Checkout Failed</h3>
                <p><?php echo $_SESSION['checkout_error']; ?></p>
            </div>
            <?php unset($_SESSION['checkout_error']); ?>
        <?php endif; ?>

        <div class="cart-content">
            <!-- Cart Items Section -->
            <div class="cart-items">
                <div class="cart-header">
                    <h2 class="cart-title">Your Cart Items</h2>
                    <?php if (!empty($_SESSION['cart'])): ?>
                        <form method="POST">
                            <input type="hidden" name="action" value="clear_cart">
                            <button type="submit" class="clear-cart-btn">
                                <i class="fas fa-trash"></i> Clear Cart
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if (empty($_SESSION['cart'])): ?>
                    <div class="empty-cart">
                        <div class="empty-cart-icon">
                            <i class="fas fa-shopping-cart"></i>
                        </div>
                        <h3>Your cart is empty</h3>
                        <p>Looks like you haven't added any items to your cart yet.</p>
                        <a href="Menu.php" class="btn-browse">
                            <i class="fas fa-utensils"></i> Browse Menu
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($_SESSION['cart'] as $item): ?>
                        <div class="cart-item">
                            <img src="<?php echo getItemImage($pdo, $item['name'], $item); ?>" alt="<?php echo $item['name']; ?>"
                                class="item-image" onerror="this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=400&h=300&fit=crop'">
                            <div class="item-details">
                                <h3 class="item-name"><?php echo $item['name']; ?></h3>
                                <div class="item-price">₱<?php echo number_format($item['price'], 2); ?></div>
                            </div>
                            <div class="item-actions">
                                <form method="POST" class="quantity-controls">
                                    <input type="hidden" name="action" value="update_quantity">
                                    <input type="hidden" name="itemName" value="<?php echo $item['name']; ?>">
                                    <button type="submit" name="quantity" value="<?php echo $item['quantity'] - 1; ?>"
                                        class="quantity-btn" <?php echo $item['quantity'] <= 1 ? 'disabled' : ''; ?>>
                                        <i class="fas fa-minus"></i>
                                    </button>
                                    <input type="text" class="quantity-input" value="<?php echo $item['quantity']; ?>" readonly>
                                    <button type="submit" name="quantity" value="<?php echo $item['quantity'] + 1; ?>"
                                        class="quantity-btn">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </form>
                                <form method="POST">
                                    <input type="hidden" name="action" value="remove_item">
                                    <input type="hidden" name="itemName" value="<?php echo $item['name']; ?>">
                                    <button type="submit" class="remove-btn" title="Remove item">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <!-- Checkout Section in Cart Items -->
                    <div class="cart-checkout-section">
                        <form method="POST">
                            <input type="hidden" name="action" value="checkout">
                            <button type="submit" class="checkout-btn" <?php echo empty($_SESSION['cart']) || empty($_SESSION['currentUser']) ? 'disabled' : ''; ?>>
                                <i class="fas fa-shopping-bag"></i>
                                <?php
                                if (empty($_SESSION['cart'])) {
                                    echo 'Cart is Empty';
                                } elseif (empty($_SESSION['currentUser'])) {
                                    echo 'Login Required';
                                } else {
                                    echo 'Proceed to Checkout';
                                }
                                ?>
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3>FOOD-2-GO</h3>
                    <p>Authentic Filipino cuisine delivered right to your doorstep. Taste the flavors of the Philippines
                        with our carefully crafted dishes.</p>
                    <div class="social-icons">
                        <a href="#"><i class="fab fa-facebook"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-tiktok"></i></a>
                    </div>
                </div>
                <div class="footer-section">
                    <h3>Quick Links</h3>
                    <ul class="footer-links">
                        <li><a href="Menu.php">Home</a></li>
                        <li><a href="Menu.php">Menu</a></li>
                        <li><a href="CountOrder.php">Order Analytics</a></li>
                        <li><a href="about.php">About Us</a></li>
                        <li><a href="contact.php">Contact</a></li>
                        <li><a href="offers.php">Offers</a></li>
                    </ul>
                </div>
                <div class="footer-section">
                    <h3>Contact Info</h3>
                    <p><i class="fas fa-map-marker-alt"></i> 123 Filipino Street, Manila</p>
                    <p><i class="fas fa-phone"></i> (632) 1234-5678</p>
                    <p><i class="fas fa-envelope"></i> info@food2go.com</p>
                    <p><i class="fas fa-clock"></i> Open daily 10AM-10PM</p>
                </div>
            </div>
            <div class="footer-bottom">
                <p>© 2023 FOOD-2-GO - All rights reserved</p>
            </div>
        </div>
    </footer>

    <script>
        // Profile dropdown functionality
        function setupProfileDropdown() {
            const profileBtn = document.getElementById('profileBtn');
            const dropdownContent = document.getElementById('dropdownContent');

            if (profileBtn && dropdownContent) {
                profileBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    const profileDropdown = profileBtn.closest('.profile-dropdown');
                    profileDropdown.classList.toggle('active');
                });

                // Close dropdown when clicking outside
                document.addEventListener('click', function () {
                    const profileDropdown = document.querySelector('.profile-dropdown');
                    if (profileDropdown) {
                        profileDropdown.classList.remove('active');
                    }
                });

                // Prevent dropdown from closing when clicking inside
                dropdownContent.addEventListener('click', function (e) {
                    e.stopPropagation();
                });
            }
        }

        // Mobile menu toggle
        const hamburger = document.getElementById('hamburger');
        const navMenu = document.getElementById('navMenu');

        if (hamburger && navMenu) {
            hamburger.addEventListener('click', () => {
                navMenu.classList.toggle('active');
                hamburger.classList.toggle('active');
            });

            // Close menu when clicking outside
            document.addEventListener('click', (e) => {
                if (!hamburger.contains(e.target) && !navMenu.contains(e.target)) {
                    navMenu.classList.remove('active');
                    hamburger.classList.remove('active');
                }
            });
        }

        // View cart function
        function viewCart() {
            window.location.href = 'Addtocart.php';
        }

        // Initialize the application
        document.addEventListener('DOMContentLoaded', function () {
            setupProfileDropdown();

            // Auto-submit quantity forms when buttons are clicked
            const quantityButtons = document.querySelectorAll('.quantity-btn');
            quantityButtons.forEach(button => {
                button.addEventListener('click', function () {
                    this.closest('form').submit();
                });
            });
        });
    </script>
    <?php include 'modals.php'; ?>
</body>
</html>