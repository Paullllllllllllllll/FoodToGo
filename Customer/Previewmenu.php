<?php
// PreviewMenu.php - Food Item Preview Page
session_start();

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "foodtogo";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Function to validate customer session and check for blocked status
function validateCustomerSession() {
    global $conn;
    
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
        
        // Check if customer is blocked
        $check_sql = "SELECT status, role FROM users WHERE id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $userId);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result && $check_result->num_rows > 0) {
            $user_data = $check_result->fetch_assoc();
            
            // If customer is blocked, log them out and redirect
            if (isset($user_data['status']) && $user_data['status'] === 'inactive' && $user_data['role'] === 'customer') {
                // Clear session
                $_SESSION['currentUser'] = null;
                $_SESSION['loggedin'] = false;
                $_SESSION['cart'] = [];
                $_SESSION['selectedAddress'] = null;
                $_SESSION['login_error'] = "❌ Your account has been blocked. Please contact support.";
                $check_stmt->close();
                header('Location: Menu.php');
                exit();
            }
        }
        $check_stmt->close();
    }
}

// Validate customer session
validateCustomerSession();

// Handle logout action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'logout') {
    $_SESSION['currentUser'] = null;
    $_SESSION['loggedin'] = false;
    $_SESSION['cart'] = [];
    $_SESSION['selectedAddress'] = null;
    $_SESSION['login_error'] = null;
    session_destroy();
    header('Location: Menu.php');
    exit;
}

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Handle add to cart from preview page
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_to_cart') {
    // Check if user is logged in
    if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser'] === null) {
        $_SESSION['error_message'] = "Please log in to add items to your cart.";
        $_SESSION['login_error'] = "Please log in to add items to your cart.";
        $_SESSION['show_login_modal'] = true;
        // Redirect back to Menu.php to show login modal
        header("Location: Menu.php#login");
        exit();
    }
    
    $itemName = $_POST['itemName'];
    $itemPrice = $_POST['itemPrice'];
    $itemImage = $_POST['itemImage'] ?? '';
    $quantity = $_POST['quantity'] ?? 1;
    $buyNow = isset($_POST['buy_now']) && $_POST['buy_now'] == '1';
    
    // Check stock availability before adding to cart
    $stockCheckSql = "SELECT stocks FROM menu_items WHERE name = ? AND status = 'active'";
    $stmt = $conn->prepare($stockCheckSql);
    $stmt->bind_param("s", $itemName);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $item = $result->fetch_assoc();
        $availableStock = $item['stocks'];
        
        // Check if requested quantity is available
        if ($availableStock >= $quantity) {
            addToCart($itemName, $itemPrice, $quantity, $itemImage);
            $_SESSION['success_message'] = "Item added to cart successfully!";
            
            // If buy now, redirect to checkout
            if ($buyNow) {
                $stmt->close();
                header("Location: checkout.php");
                exit();
            }
        } else {
            $_SESSION['error_message'] = "Sorry, only $availableStock items available in stock.";
        }
    } else {
        $_SESSION['error_message'] = "Item not found or unavailable.";
    }
    
    $stmt->close();
    
    // Redirect back to preview page to avoid form resubmission
    header("Location: PreviewMenu.php?item=" . urlencode($itemName));
    exit();
}

// Cart functions
function addToCart($itemName, $itemPrice, $quantity = 1, $itemImage = '') {
    $cart = $_SESSION['cart'];
    $found = false;
    
    foreach ($cart as &$item) {
        if ($item['name'] === $itemName) {
            $item['quantity'] += $quantity;
            $found = true;
            break;
        }
    }
    
    if (!$found) {
        $cart[] = [
            'name' => $itemName,
            'price' => $itemPrice,
            'quantity' => $quantity,
            'image' => $itemImage // Add image to cart item
        ];
    }
    
    $_SESSION['cart'] = $cart;
}

function getCartCount() {
    $count = 0;
    foreach ($_SESSION['cart'] as $item) {
        $count += $item['quantity'];
    }
    return $count;
}

// Fetch menu items from database
$menuItems = [];
$sql = "SELECT * FROM menu_items WHERE status = 'active'";
$result = $conn->query($sql);

$itemRatings = [];

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $menuItems[$row['name']] = [
            'name' => $row['name'],
            'price' => $row['price'],
            'image' => $row['image_url'],
            'description' => $row['description'],
            'full_description' => $row['description'], // Using same description for both
            'ingredients' => [], // You might want to add this field to your database
            'category' => $row['category'],
            'prep_time' => '20-25 minutes', // Default value
            'spice_level' => $row['is_spicy'] ? 'Spicy' : 'Mild',
            'rating' => $row['rating'],
            'reviews' => 50, // Default value
            'calories' => 300, // Default value
            'allergens' => [], // You might want to add this field to your database
            'stocks' => $row['stocks'], // Add stock information
            'items_sold' => $row['items_sold'] ?? 0 // Add items sold count
        ];
    }
}

// Get current item from URL parameter
$currentItem = $_GET['item'] ?? '';
$itemData = null;

// If no specific item requested or item not found, get the first available item
if (!empty($currentItem) && isset($menuItems[$currentItem])) {
    $itemData = $menuItems[$currentItem];
} else {
    // Get the first item from database
    $firstItemSql = "SELECT * FROM menu_items WHERE status = 'active' LIMIT 1";
    $firstItemResult = $conn->query($firstItemSql);
    if ($firstItemResult && $firstItemResult->num_rows > 0) {
        $firstItem = $firstItemResult->fetch_assoc();
        $currentItem = $firstItem['name'];
        $itemData = [
            'name' => $firstItem['name'],
            'price' => $firstItem['price'],
            'image' => $firstItem['image_url'],
            'description' => $firstItem['description'],
            'full_description' => $firstItem['description'],
            'ingredients' => [],
            'category' => $firstItem['category'],
            'prep_time' => '20-25 minutes',
            'spice_level' => $firstItem['is_spicy'] ? 'Spicy' : 'Mild',
            'rating' => $firstItem['rating'],
            'reviews' => 50,
            'calories' => 300,
            'allergens' => [],
            'stocks' => $firstItem['stocks']
        ];
    }
}

// If still no item data, use a default fallback
if (!$itemData) {
    $currentItem = 'Chicken Adobo';
    $itemData = [
        'name' => 'Chicken Adobo',
        'price' => 150,
        'image' => 'PictureProd/default.jpg',
        'description' => 'No menu items available.',
        'full_description' => 'Please check back later for our delicious menu items.',
        'ingredients' => [],
        'category' => 'Main Dishes',
        'prep_time' => '20-25 minutes',
        'spice_level' => 'Mild',
        'rating' => 4.0,
        'reviews' => 0,
        'calories' => 0,
        'allergens' => [],
        'stocks' => 0
    ];
}

// Fetch customer ratings for this product
if ($itemData && isset($itemData['name'])) {
    $ratingsSql = "
        SELECT pr.rating, pr.review, pr.created_at, COALESCE(u.fullname, 'Anonymous') AS reviewer
        FROM product_ratings pr
        LEFT JOIN users u ON pr.user_id = u.id
        WHERE pr.product_name = ?
        ORDER BY pr.created_at DESC
        LIMIT 20
    ";

    if ($stmt = $conn->prepare($ratingsSql)) {
        $stmt->bind_param("s", $itemData['name']);
        if ($stmt->execute()) {
            $ratingsResult = $stmt->get_result();
            while ($ratingRow = $ratingsResult->fetch_assoc()) {
                $itemRatings[] = [
                    'rating' => (int)$ratingRow['rating'],
                    'review' => $ratingRow['review'] ?? '',
                    'created_at' => $ratingRow['created_at'],
                    'reviewer' => $ratingRow['reviewer']
                ];
            }
        }
        $stmt->close();
    }
}

$conn->close();
$cartCount = getCartCount();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $itemData['name']; ?> - FOOD-2-GO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Previous CSS styles remain the same, just adding new styles for stock display */
             /* Reset and Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #FF6B35;
            --primary-dark: #E55A2B;
            --secondary: #2EC4B6;
            --dark: #1A1A2E;
            --light: #F8F9FA;
            --gray: #6C757D;
            --gray-light: #E9ECEF;
            --success: #28A745;
            --warning: #FFC107;
            --danger: #DC3545;
            --shadow: 0 4px 20px rgba(0,0,0,0.08);
            --radius: 12px;
            --transition: all 0.3s ease;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: #fefefe;
            color: var(--dark);
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header & Navigation */
        .header {
            background: white;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 1000;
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
        }

        .logo-icon {
            font-size: 28px;
            color: var(--primary);
        }

        .logo-text {
            font-size: 24px;
            font-weight: 700;
            color: var(--dark);
        }

        .logo-text span {
            color: var(--primary);
        }

        .nav-menu {
            display: flex;
            list-style: none;
            gap: 30px;
        }

        .nav-link {
            text-decoration: none;
            color: var(--dark);
            font-weight: 500;
            transition: var(--transition);
            padding: 8px 16px;
            border-radius: 30px;
        }

        .nav-link:hover,
        .nav-link.active {
            color: var(--primary);
            background: rgba(255, 107, 53, 0.1);
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        /* Cart Container with Tooltip */
        .cart-container {
            position: relative;
            cursor: pointer;
        }

        .cart-icon {
            position: relative;
            font-size: 20px;
            color: var(--dark);
            padding: 8px;
            transition: var(--transition);
        }

        .cart-icon:hover {
            color: var(--primary);
        }

        .cart-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

        /* Cart Tooltip */
        .cart-tooltip {
            position: absolute;
            bottom: -40px;
            right: 0;
            background: var(--dark);
            color: white;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 12px;
            white-space: nowrap;
            opacity: 0;
            transform: translateY(10px);
            transition: all 0.3s ease;
            pointer-events: none;
            z-index: 1000;
        }

        .cart-container:hover .cart-tooltip {
            opacity: 1;
            transform: translateY(0);
        }

        .cart-tooltip::after {
            content: '';
            position: absolute;
            top: -5px;
            right: 15px;
            width: 10px;
            height: 10px;
            background: var(--dark);
            transform: rotate(45deg);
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
            font-family: 'Poppins', sans-serif;
        }

        .btn-login {
            background: transparent;
            color: var(--dark);
            border: 2px solid var(--dark);
        }

        .btn-login:hover {
            background: var(--dark);
            color: white;
        }

        .btn-signup {
            background: var(--primary);
            color: white;
        }

        .btn-signup:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        .btn-logout {
            background: var(--gray);
            color: white;
            padding: 8px 16px;
            font-size: 14px;
        }

        .btn-logout:hover {
            background: var(--dark);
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
            font-family: 'Poppins', sans-serif;
            white-space: nowrap;
        }

        .profile-btn:hover {
            background: rgba(255, 107, 53, 0.1);
            border-color: var(--primary);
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
            box-shadow: var(--shadow);
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: var(--transition);
            margin-top: 10px;
            border: 1px solid #e0e0e0;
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
            border-bottom: 1px solid #e0e0e0;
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
            background: #e0e0e0;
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

        /* Product Preview Section */
        .product-preview {
            padding: 40px 0;
        }

        .preview-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 50px;
            align-items: start;
        }

        .product-image {
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
        }

        .product-image img {
            width: 100%;
            height: 400px;
            object-fit: cover;
            transition: var(--transition);
        }

        .product-image:hover img {
            transform: scale(1.05);
        }

        .product-info {
            padding: 20px 0;
        }

        .product-category {
            color: var(--primary);
            font-weight: 600;
            text-transform: uppercase;
            font-size: 14px;
            margin-bottom: 10px;
            letter-spacing: 1px;
        }

        .product-title {
            font-size: 2.5em;
            font-weight: 700;
            margin-bottom: 15px;
            color: var(--dark);
        }

        .product-rating {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        .stars {
            color: var(--warning);
        }

        .rating-text {
            color: var(--gray);
            font-weight: 500;
        }

        .reviews-section {
            margin-top: 40px;
        }

        .reviews-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .reviews-title {
            font-size: 1.6em;
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .reviews-title i {
            color: var(--primary);
        }

        .reviews-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .review-card {
            background: #ffffff;
            border-radius: var(--radius);
            border: 1px solid #e9ecef;
            padding: 18px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .review-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .review-author {
            font-weight: 600;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .review-date {
            font-size: 0.85em;
            color: var(--gray);
        }

        .review-body {
            color: var(--gray);
            font-size: 0.95em;
            line-height: 1.5;
            white-space: pre-wrap;
        }

        .review-rating {
            color: var(--warning);
            display: flex;
            align-items: center;
            gap: 4px;
            font-size: 0.9em;
        }

        .empty-reviews {
            text-align: center;
            padding: 30px 20px;
            color: var(--gray);
            border: 1px dashed #dcdcdc;
            border-radius: var(--radius);
            background: rgba(248, 249, 250, 0.6);
        }

        .empty-reviews i {
            font-size: 2em;
            margin-bottom: 10px;
            display: block;
            color: #ced4da;
        }

        .product-description {
            font-size: 1.1em;
            line-height: 1.8;
            color: var(--gray);
            margin-bottom: 25px;
        }

        .product-price {
            font-size: 2em;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 25px;
        }

        .product-details {
            margin: 30px 0;
        }

        .detail-item {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
            padding: 10px 0;
        }

        .detail-icon {
            width: 40px;
            height: 40px;
            background: rgba(255, 107, 53, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
        }

        .detail-content h4 {
            font-weight: 600;
            margin-bottom: 5px;
        }

        .detail-content p {
            color: var(--gray);
            font-size: 0.9em;
        }

        .ingredients-section {
            margin: 30px 0;
        }

        .section-title {
            font-size: 1.3em;
            font-weight: 600;
            margin-bottom: 15px;
            color: var(--dark);
        }

        .ingredients-list {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .ingredient-tag {
            background: var(--light);
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.9em;
            color: var(--dark);
            border: 1px solid #e0e0e0;
        }

        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 30px;
            flex-wrap: wrap;
            align-items: center;
        }

        .quantity-selector {
            display: flex;
            align-items: center;
            gap: 15px;
            background: var(--light);
            padding: 10px 20px;
            border-radius: 30px;
        }

        .quantity-btn {
            background: none;
            border: none;
            font-size: 1.2em;
            cursor: pointer;
            color: var(--gray);
            transition: var(--transition);
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .quantity-btn:hover {
            background: var(--primary);
            color: white;
        }

        .quantity {
            font-weight: 600;
            font-size: 1.1em;
            min-width: 30px;
            text-align: center;
        }

        .btn-add-to-cart {
            background: var(--primary);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1em;
        }

        .btn-add-to-cart:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        .btn-buy-now {
            background: var(--dark);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
        }

        .btn-buy-now:hover {
            background: #2a2a3e;
            transform: translateY(-2px);
        }

        .btn-view-cart {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 15px 20px;
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-view-cart:hover {
            background: #25a99a;
            transform: translateY(-2px);
        }

        /* Quick Cart Summary Section */
        .cart-summary {
            background: var(--light);
            padding: 20px;
            border-radius: var(--radius);
            margin: 20px 0;
            border-left: 4px solid var(--primary);
        }

        /* Related Products */
        .related-products {
            margin-top: 60px;
            padding-top: 40px;
            border-top: 1px solid #e0e0e0;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .section-title {
            font-size: 1.8em;
            font-weight: 700;
            color: var(--dark);
        }

        .view-all {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition);
        }

        .view-all:hover {
            color: var(--primary-dark);
        }

        .related-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
        }

        .related-item {
            background: white;
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: var(--transition);
            cursor: pointer;
        }

        .related-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        }

        .related-item img {
            width: 100%;
            height: 160px;
            object-fit: cover;
        }

        .related-content {
            padding: 15px;
        }

        .related-content h4 {
            margin-bottom: 8px;
            font-size: 1.1em;
        }

        .related-price {
            color: var(--primary);
            font-weight: 600;
            font-size: 1.1em;
        }

        /* Footer */
        footer {
            background: var(--dark);
            color: white;
            padding: 50px 0 30px;
            margin-top: 60px;
        }

        .footer-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 40px;
            margin-bottom: 30px;
        }

        .footer-section h3 {
            margin-bottom: 20px;
            font-size: 1.3em;
            position: relative;
            padding-bottom: 10px;
        }

        .footer-section h3::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 50px;
            height: 3px;
            background: var(--primary);
        }

        .footer-section p {
            margin-bottom: 15px;
            opacity: 0.8;
        }

        .footer-links {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 10px;
        }

        .footer-links a {
            color: white;
            text-decoration: none;
            opacity: 0.8;
            transition: var(--transition);
        }

        .footer-links a:hover {
            opacity: 1;
            color: var(--primary);
            padding-left: 5px;
        }

        .social-icons {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }

        .social-icons a {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
            color: white;
            transition: var(--transition);
        }

        .social-icons a:hover {
            background: var(--primary);
            transform: translateY(-3px);
        }

        .footer-bottom {
            text-align: center;
            padding-top: 30px;
            border-top: 1px solid rgba(255,255,255,0.1);
            opacity: 0.7;
        }

        /* Notifications */
        .cart-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: var(--success);
            color: white;
            padding: 15px 25px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            z-index: 1000;
            display: none;
            animation: slideInRight 0.3s ease;
        }

        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        /* Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--gray);
            text-decoration: none;
            margin-bottom: 20px;
            transition: var(--transition);
            font-weight: 500;
        }

        .back-button:hover {
            color: var(--primary);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .preview-container {
                grid-template-columns: 1fr;
                gap: 30px;
            }

            .product-title {
                font-size: 2em;
            }

            .action-buttons {
                flex-direction: column;
            }

            .quantity-selector {
                justify-content: center;
            }

            .nav-menu {
                display: none;
            }

            .cart-tooltip {
                display: none;
            }
        }

        @media (max-width: 480px) {
            .container {
                padding: 0 15px;
            }

            .product-title {
                font-size: 1.8em;
            }

            .product-price {
                font-size: 1.6em;
            }

            .related-grid {
                grid-template-columns: 1fr;
            }
        }
        /* Stock Status Styles */
        .stock-status {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 15px 0;
            padding: 10px 15px;
            border-radius: 8px;
            font-weight: 500;
        }

        .in-stock {
            background: rgba(40, 167, 69, 0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .low-stock {
            background: rgba(255, 193, 7, 0.1);
            color: var(--warning);
            border-left: 4px solid var(--warning);
        }

        .out-of-stock {
            background: rgba(220, 53, 69, 0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        .stock-icon {
            font-size: 1.2em;
        }

        .stock-quantity {
            font-weight: 600;
        }

        /* Disabled button styles */
        .btn-disabled {
            background: var(--gray) !important;
            cursor: not-allowed !important;
            opacity: 0.6 !important;
        }

        .btn-disabled:hover {
            transform: none !important;
            background: var(--gray) !important;
        }

        /* Notification styles */
        .error-notification {
            background: var(--danger) !important;
        }

        .success-notification {
            background: var(--success) !important;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <?php include '../navbar.php'; ?>

    <!-- Product Preview Section -->
    <section class="product-preview">
        <div class="container">
            <a href="Menu.php" class="back-button">
                <i class="fas fa-arrow-left"></i> Back to Menu
            </a>

            <!-- Quick Cart Summary Section -->
            <div class="cart-summary">
                <h3 style="margin-bottom: 15px; color: var(--dark); display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-shopping-cart"></i> Your Cart Summary
                </h3>
                
                <?php if (!empty($_SESSION['cart'])): ?>
                    <div style="max-height: 200px; overflow-y: auto; margin-bottom: 15px;">
                        <?php 
                        $totalAmount = 0;
                        foreach ($_SESSION['cart'] as $item): 
                            $itemTotal = $item['price'] * $item['quantity'];
                            $totalAmount += $itemTotal;
                        ?>
                        <div style="display: flex; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid #eee;">
                            <img src="<?php echo $item['image'] ?? 'PictureProd/default.jpg'; ?>" 
                                 alt="<?php echo $item['name']; ?>" 
                                 style="width: 40px; height: 40px; object-fit: cover; border-radius: 6px;"
                                 onerror="this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=100&h=100&fit=crop'">
                            <div style="flex: 1;">
                                <div style="font-size: 0.9em; font-weight: 500;"><?php echo $item['name']; ?></div>
                                <div style="font-size: 0.8em; color: var(--gray);">x<?php echo $item['quantity']; ?> @ ₱<?php echo $item['price']; ?></div>
                            </div>
                            <div style="font-weight: 600; color: var(--primary);">₱<?php echo $itemTotal; ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 15px; border-top: 1px solid #ddd;">
                        <strong>Total: <?php echo $cartCount; ?> items</strong>
                        <strong style="color: var(--primary); font-size: 1.2em;">₱<?php echo $totalAmount; ?></strong>
                    </div>
                    
                    <button onclick="viewCart()" style="width: 100%; margin-top: 15px; background: var(--primary); color: white; border: none; padding: 12px; border-radius: 30px; font-weight: 600; cursor: pointer; transition: var(--transition);">
                        <i class="fas fa-external-link-alt"></i> Go to Cart Page
                    </button>
                <?php else: ?>
                    <p style="color: var(--gray); text-align: center; padding: 20px 0;">
                        <i class="fas fa-shopping-cart" style="font-size: 2em; margin-bottom: 10px; display: block; opacity: 0.5;"></i>
                        Your cart is empty
                    </p>
                <?php endif; ?>
            </div>

            <div class="preview-container">
                <div class="product-image">
                    <img src="<?php echo $itemData['image']; ?>" alt="<?php echo $itemData['name']; ?>" 
                         onerror="this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=500&h=400&fit=crop'">
                </div>

                <div class="product-info">
                    <div class="product-category"><?php echo $itemData['category']; ?></div>
                    <h1 class="product-title"><?php echo $itemData['name']; ?></h1>
                    
                    <!-- Stock Status Display -->
                    <div class="stock-status <?php 
                        echo $itemData['stocks'] > 10 ? 'in-stock' : 
                             ($itemData['stocks'] > 0 ? 'low-stock' : 'out-of-stock'); 
                    ?>">
                        <i class="fas <?php 
                            echo $itemData['stocks'] > 10 ? 'fa-check-circle' : 
                                 ($itemData['stocks'] > 0 ? 'fa-exclamation-triangle' : 'fa-times-circle'); 
                        ?> stock-icon"></i>
                        <span>
                            <?php if ($itemData['stocks'] > 10): ?>
                                In Stock 
                            <?php elseif ($itemData['stocks'] > 0): ?>
                                Low Stock - Only 
                            <?php else: ?>
                                Out of Stock
                            <?php endif; ?>
                            
                            <?php if ($itemData['stocks'] > 0): ?>
                                <span class="stock-quantity"><?php echo $itemData['stocks']; ?></span> items available
                            <?php endif; ?>
                        </span>
                    </div>
                    
                    <div class="product-rating">
                        <div class="stars">
                            <?php
                            $rating = $itemData['rating'];
                            $fullStars = floor($rating);
                            $hasHalfStar = $rating - $fullStars >= 0.5;
                            
                            for ($i = 0; $i < $fullStars; $i++) {
                                echo '<i class="fas fa-star"></i>';
                            }
                            if ($hasHalfStar) {
                                echo '<i class="fas fa-star-half-alt"></i>';
                            }
                            for ($i = $fullStars + ($hasHalfStar ? 1 : 0); $i < 5; $i++) {
                                echo '<i class="far fa-star"></i>';
                            }
                            ?>
                        </div>
                        <span class="rating-text"><?php echo $rating; ?> (<?php echo $itemData['reviews']; ?> reviews)</span>
                    </div>
                    
                    <!-- Items Sold Display -->
                    <?php if (isset($itemData['items_sold']) && $itemData['items_sold'] > 0): ?>
                    <div class="items-sold" style="margin-top: 10px; padding: 8px; background: #f0f8ff; border-radius: 5px; display: inline-block;">
                        <i class="fas fa-shopping-bag" style="color: #28a745; margin-right: 5px;"></i>
                        <span style="color: #333; font-weight: 500;"><?php echo number_format($itemData['items_sold']); ?> sold</span>
                    </div>
                    <?php endif; ?>

                    <p class="product-description"><?php echo $itemData['full_description']; ?></p>

                    <div class="product-price">₱<?php echo $itemData['price']; ?></div>

                    <div class="product-details">
                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="detail-content">
                                <h4>Preparation Time</h4>
                                <p><?php echo $itemData['prep_time']; ?></p>
                            </div>
                        </div>

                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-fire"></i>
                            </div>
                            <div class="detail-content">
                                <h4>Spice Level</h4>
                                <p><?php echo $itemData['spice_level']; ?></p>
                            </div>
                        </div>

                        <div class="detail-item">
                            <div class="detail-icon">
                                <i class="fas fa-burn"></i>
                            </div>
                            <div class="detail-content">
                                <h4>Calories</h4>
                                <p><?php echo $itemData['calories']; ?> kcal per serving</p>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($itemData['ingredients'])): ?>
                    <div class="ingredients-section">
                        <h3 class="section-title">Ingredients</h3>
                        <div class="ingredients-list">
                            <?php foreach ($itemData['ingredients'] as $ingredient): ?>
                                <span class="ingredient-tag"><?php echo $ingredient; ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($itemData['allergens'])): ?>
                    <div class="allergens-section">
                        <h3 class="section-title">Allergens</h3>
                        <div class="ingredients-list">
                            <?php foreach ($itemData['allergens'] as $allergen): ?>
                                <span class="ingredient-tag" style="background: #fff3cd; color: #856404;"><?php echo $allergen; ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <form method="POST" class="action-buttons" id="addToCartForm">
                        <input type="hidden" name="action" value="add_to_cart">
                        <input type="hidden" name="itemName" value="<?php echo $itemData['name']; ?>">
                        <input type="hidden" name="itemPrice" value="<?php echo $itemData['price']; ?>">
                        <input type="hidden" name="itemImage" value="<?php echo $itemData['image']; ?>">
                        <input type="hidden" name="quantity" id="quantityValue" value="1">
                        
                        <div class="quantity-selector">
                            <button type="button" class="quantity-btn" onclick="decreaseQuantity()" <?php echo $itemData['stocks'] <= 0 ? 'disabled' : ''; ?>>-</button>
                            <span class="quantity" id="quantityDisplay">1</span>
                            <button type="button" class="quantity-btn" onclick="increaseQuantity()" <?php echo $itemData['stocks'] <= 0 ? 'disabled' : ''; ?>>+</button>
                        </div>

                        <button type="submit" class="btn-add-to-cart <?php echo $itemData['stocks'] <= 0 ? 'btn-disabled' : ''; ?>" 
                                <?php echo $itemData['stocks'] <= 0 ? 'disabled' : ''; ?>>
                            <i class="fas fa-shopping-cart"></i> 
                            <?php echo $itemData['stocks'] <= 0 ? 'Out of Stock' : 'Add to Cart'; ?>
                        </button>

                        <button type="button" class="btn-buy-now <?php echo $itemData['stocks'] <= 0 ? 'btn-disabled' : ''; ?>" 
                                onclick="buyNow()" <?php echo $itemData['stocks'] <= 0 ? 'disabled' : ''; ?>>
                            <?php echo $itemData['stocks'] <= 0 ? 'Unavailable' : 'Buy Now'; ?>
                        </button>
                    </form>
                </div>
            </div>

            <div class="reviews-section">
                <div class="reviews-header">
                    <h3 class="reviews-title">
                        <i class="fas fa-comments"></i> Customer Reviews
                    </h3>
                    <?php if (!empty($itemRatings)): ?>
                        <div class="review-rating">
                            <i class="fas fa-star"></i>
                            <?php echo number_format($itemData['rating'], 1); ?> average rating
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($itemRatings)): ?>
                    <div class="reviews-list">
                        <?php foreach ($itemRatings as $review): ?>
                            <div class="review-card">
                                <div class="review-header">
                                    <div class="review-author">
                                        <i class="fas fa-user-circle"></i>
                                        <?php echo htmlspecialchars($review['reviewer']); ?>
                                    </div>
                                    <div class="review-rating">
                                        <?php
                                        $stars = (int)$review['rating'];
                                        for ($i = 0; $i < $stars; $i++) {
                                            echo '<i class="fas fa-star"></i>';
                                        }
                                        for ($i = $stars; $i < 5; $i++) {
                                            echo '<i class="far fa-star"></i>';
                                        }
                                        ?>
                                    </div>
                                </div>
                                <div class="review-date">
                                    <?php echo date('F j, Y g:i A', strtotime($review['created_at'])); ?>
                                </div>
                                <?php if (!empty($review['review'])): ?>
                                    <div class="review-body">
                                        <?php echo nl2br(htmlspecialchars($review['review'])); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-reviews">
                        <i class="fas fa-star-half-alt"></i>
                        <p>No reviews yet. Be the first to rate this dish after your next order!</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Related Products -->
            <div class="related-products">
                <div class="section-header">
                    <h2 class="section-title">You Might Also Like</h2>
                    <a href="Menu.php" class="view-all">View All</a>
                </div>

                <div class="related-grid">
                    <?php
                    $relatedItems = array_filter($menuItems, function($item) use ($currentItem, $itemData) {
                        return $item['name'] !== $currentItem && $item['category'] === $itemData['category'];
                    });
                    
                    // If not enough items in same category, get random items
                    if (count($relatedItems) < 3) {
                        $relatedItems = array_filter($menuItems, function($item) use ($currentItem) {
                            return $item['name'] !== $currentItem;
                        });
                    }
                    
                    $relatedItems = array_slice($relatedItems, 0, 4);
                    
                    foreach ($relatedItems as $relatedItem):
                    ?>
                    <div class="related-item" onclick="viewProduct('<?php echo $relatedItem['name']; ?>')">
                        <img src="<?php echo $relatedItem['image']; ?>" alt="<?php echo $relatedItem['name']; ?>"
                             onerror="this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=300&h=200&fit=crop'">
                        <div class="related-content">
                            <h4><?php echo $relatedItem['name']; ?></h4>
                            <div class="related-price">₱<?php echo $relatedItem['price']; ?></div>
                            <?php if ($relatedItem['stocks'] <= 0): ?>
                                <div style="color: var(--danger); font-size: 0.8em; margin-top: 5px;">
                                    <i class="fas fa-times-circle"></i> Out of Stock
                                </div>
                            <?php elseif ($relatedItem['stocks'] <= 5): ?>
                                <div style="color: var(--warning); font-size: 0.8em; margin-top: 5px;">
                                    <i class="fas fa-exclamation-triangle"></i> Only <?php echo $relatedItem['stocks']; ?> left
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3>FOOD-2-GO</h3>
                    <p>Authentic Filipino cuisine delivered right to your doorstep. Taste the flavors of the Philippines with our carefully crafted dishes.</p>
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
                        <li><a href="PreviewMenu.php">Preview</a></li>
                        <li><a href="Addtocart.php">View Cart</a></li>
                        <li><a href="#">About Us</a></li>
                        <li><a href="#">Contact</a></li>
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

    <div class="cart-notification <?php 
        echo isset($_SESSION['error_message']) ? 'error-notification' : 'success-notification'; 
    ?>" id="cartNotification" style="<?php 
        echo (isset($_SESSION['success_message']) || isset($_SESSION['error_message'])) ? 'display: block;' : 'display: none;'; 
    ?>">
        <?php 
        if (isset($_SESSION['success_message'])) {
            echo $_SESSION['success_message'];
            unset($_SESSION['success_message']);
        } elseif (isset($_SESSION['error_message'])) {
            echo $_SESSION['error_message'];
            unset($_SESSION['error_message']);
        } else {
            echo 'Item added to cart successfully!';
        }
        ?>
    </div>

    <script>
        let quantity = 1;
        const maxStock = <?php echo $itemData['stocks']; ?>;

        function increaseQuantity() {
            if (quantity < maxStock) {
                quantity += 1; // Increase by 1
                updateQuantityDisplay();
            } else {
                alert('Cannot add more than available stock.');
            }
        }

        function decreaseQuantity() {
            if (quantity > 1) {
                quantity -= 1; // Decrease by 1
                updateQuantityDisplay();
            }
        }

        function updateQuantityDisplay() {
            document.getElementById('quantityDisplay').textContent = quantity;
            document.getElementById('quantityValue').value = quantity;
        }

        function viewProduct(itemName) {
            window.location.href = 'PreviewMenu.php?item=' + encodeURIComponent(itemName);
        }

        // View cart function - Connect to view cart orders
        function viewCart() {
            window.location.href = 'Addtocart.php';
        }

        function buyNow() {
            <?php if (!isset($_SESSION['currentUser'])): ?>
                // Redirect to Menu.php with parameter to show login modal
                window.location.href = 'Menu.php?login_required=1';
                return;
            <?php endif; ?>

            <?php if ($itemData['stocks'] <= 0): ?>
                alert('Sorry, this item is currently out of stock.');
                return;
            <?php endif; ?>

            // Add hidden input to indicate buy now action
            let form = document.getElementById('addToCartForm');
            // Remove existing buy_now input if any
            let existingBuyNow = form.querySelector('input[name="buy_now"]');
            if (existingBuyNow) {
                existingBuyNow.remove();
            }
            // Add new buy_now input
            let buyNowInput = document.createElement('input');
            buyNowInput.type = 'hidden';
            buyNowInput.name = 'buy_now';
            buyNowInput.value = '1';
            form.appendChild(buyNowInput);
            
            // Submit the form - PHP will redirect to checkout
            form.submit();
        }

        function logout() {
            // Check if Firebase is available
            if (typeof firebase !== 'undefined' && firebase.auth) {
                firebase.auth().signOut().then(() => {
                    // Submit form to handle logout
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.style.display = 'none';

                    const actionInput = document.createElement('input');
                    actionInput.type = 'hidden';
                    actionInput.name = 'action';
                    actionInput.value = 'logout';
                    form.appendChild(actionInput);

                    document.body.appendChild(form);
                    form.submit();
                }).catch((error) => {
                    console.error('Firebase sign-out error:', error);
                    // Still proceed with local logout
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.style.display = 'none';

                    const actionInput = document.createElement('input');
                    actionInput.type = 'hidden';
                    actionInput.name = 'action';
                    actionInput.value = 'logout';
                    form.appendChild(actionInput);

                    document.body.appendChild(form);
                    form.submit();
                });
            } else {
                // If Firebase is not loaded, submit form directly
                const form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';

                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'action';
                actionInput.value = 'logout';
                form.appendChild(actionInput);

                document.body.appendChild(form);
                form.submit();
            }
        }

        // Handle form submission
        document.getElementById('addToCartForm').addEventListener('submit', function(e) {
            <?php if ($itemData['stocks'] <= 0): ?>
                e.preventDefault();
                alert('Sorry, this item is currently out of stock.');
                return;
            <?php endif; ?>

            <?php if (!isset($_SESSION['currentUser'])): ?>
                e.preventDefault();
                // Redirect to Menu.php with parameter to show login modal
                window.location.href = 'Menu.php?login_required=1';
                return;
            <?php endif; ?>
            
            // If this is regular add to cart (not buy now), remove buy_now flag
            // Check if the submit was triggered by the buy now button
            let form = e.target;
            let buyNowInput = form.querySelector('input[name="buy_now"]');
            // If buy_now input doesn't exist, this is regular add to cart
            // If it exists, it means buyNow() function added it, so keep it
            // No action needed here - the buyNow() function handles adding the flag

            // Show notification
            const notification = document.getElementById('cartNotification');
            notification.style.display = 'block';
            
            setTimeout(() => {
                notification.style.display = 'none';
            }, 3000);
        });

        // Auto-hide notification after 3 seconds
        setTimeout(() => {
            const notification = document.getElementById('cartNotification');
            if (notification) {
                notification.style.display = 'none';
            }
        }, 3000);

        // Quick view cart items in console
        function viewCartItems() {
            <?php if (!empty($_SESSION['cart'])): ?>
                console.log('Current Cart Items:', <?php echo json_encode($_SESSION['cart']); ?>);
                const totalItems = <?php echo $cartCount; ?>;
                const totalAmount = <?php 
                    $total = 0;
                    foreach ($_SESSION['cart'] as $item) {
                        $total += $item['price'] * $item['quantity'];
                    }
                    echo $total;
                ?>;
                console.log(`Total: ${totalItems} items, ₱${totalAmount}`);
            <?php else: ?>
                console.log('Cart is empty');
            <?php endif; ?>
        }

        // Call this to see current cart whenever needed
        viewCartItems();

        // Setup profile dropdown
        function setupProfileDropdown() {
            const profileBtn = document.getElementById('profileBtn');
            const dropdownContent = document.getElementById('dropdownContent');
            const hamburger = document.getElementById('hamburger');
            const navMenu = document.getElementById('navMenu');

            if (profileBtn && dropdownContent) {
                profileBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    const profileDropdown = profileBtn.closest('.profile-dropdown');
                    if (profileDropdown) {
                        profileDropdown.classList.toggle('active');
                    }
                });

                // Close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    const profileDropdown = document.querySelector('.profile-dropdown');
                    if (profileDropdown && !profileDropdown.contains(e.target)) {
                        profileDropdown.classList.remove('active');
                    }
                });

                // Prevent dropdown from closing when clicking inside
                if (dropdownContent) {
                    dropdownContent.addEventListener('click', function(e) {
                        e.stopPropagation();
                    });
                }
            }

            if (hamburger && navMenu) {
                hamburger.addEventListener('click', () => {
                    navMenu.classList.toggle('active');
                    hamburger.classList.toggle('active');
                });

                document.addEventListener('click', (e) => {
                    if (!hamburger.contains(e.target) && !navMenu.contains(e.target)) {
                        navMenu.classList.remove('active');
                        hamburger.classList.remove('active');
                    }
                });
            }
        }

        document.addEventListener('DOMContentLoaded', setupProfileDropdown);
    </script>
    <?php include 'modals.php'; ?>
</body>
</html>