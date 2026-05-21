<?php
// Menu.php - Food Ordering System with Firebase + Local Authentication
include 'conn.php';
session_start();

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

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Initialize user if not exists
if (!isset($_SESSION['currentUser'])) {
    $_SESSION['currentUser'] = null;
}

// Initialize selected address if not exists
if (!isset($_SESSION['selectedAddress'])) {
    $_SESSION['selectedAddress'] = null;
}

// Initialize order count if not exists
if (!isset($_SESSION['orderCount'])) {
    $_SESSION['orderCount'] = 0;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_to_cart':
                $itemId = $_POST['itemId'];
                $itemName = $_POST['itemName'];
                $itemPrice = $_POST['itemPrice'];
                $itemImage = $_POST['itemImage'] ?? '';
                addToCart($itemId, $itemName, $itemPrice, $itemImage);
                break;
            case 'login':
                $email = $_POST['email'];
                $password = $_POST['password'];
                $loginResult = login($email, $password);
                // If login failed, redirect back to show error message
                if (!$loginResult) {
                    header('Location: Menu.php');
                    exit();
                }
                // If login succeeded, the login function will handle redirects
                break;
            case 'signup':
                $fullname = $_POST['fullname'];
                $email = $_POST['email'];
                $phone = $_POST['phone'];
                $password = $_POST['password'];
                $userType = $_POST['userType'];
                $vehicle = $_POST['vehicle'] ?? '';
                signup($fullname, $email, $phone, $password, $userType, $vehicle);
                break;
            case 'logout':
                logout();
                break;
            case 'save_address':
                $address = $_POST['address'];
                saveAddress($address);
                break;
            case 'firebase_login':
                $email = $_POST['email'];
                $fullname = $_POST['fullname'];
                $firebaseResult = firebaseLogin($email, $fullname);
                // If Firebase login failed (blocked account), redirect back to show error
                if ($firebaseResult === false) {
                    header('Location: Menu.php');
                    exit();
                }
                // If login succeeded, the firebaseLogin function will handle redirects
                break;
        }
    }
}

// Cart functions
function addToCart($itemId, $itemName, $itemPrice, $itemImage = '')
{
    $cart = $_SESSION['cart'];
    $found = false;

    foreach ($cart as &$item) {
        if ($item['id'] === $itemId) {
            $item['quantity'] += 1;
            $found = true;
            break;
        }
    }

    if (!$found) {
        $cart[] = [
            'id' => $itemId,
            'name' => $itemName,
            'price' => $itemPrice,
            'quantity' => 1,
            'image' => $itemImage // Include image URL in cart item
        ];
    }

    $_SESSION['cart'] = $cart;
}

function getCartCount()
{
    $count = 0;
    foreach ($_SESSION['cart'] as $item) {
        $count += $item['quantity'];
    }
    return $count;
}

// User functions
function login($email, $password)
{
    include 'conn.php';
    
    // First check if user exists with this email
    $check_email_sql = "SELECT * FROM users WHERE email = ?";
    $check_stmt = $conn->prepare($check_email_sql);
    $check_stmt->bind_param("s", $email);
    $check_stmt->execute();
    $email_result = $check_stmt->get_result();
    
    if ($email_result->num_rows === 0) {
        // User doesn't exist
        $_SESSION['login_error'] = "❌ Invalid email or password.";
        $check_stmt->close();
        return false;
    }
    
    $user = $email_result->fetch_assoc();
    $check_stmt->close();
    
    // Check if user is blocked/inactive BEFORE checking password
    if (isset($user['status']) && $user['status'] === 'inactive') {
        $_SESSION['login_error'] = "❌ Your account has been blocked. Please contact support.";
        return false;
    }
    
    // Now verify password
    $sql = "SELECT * FROM users WHERE email = ? AND password = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $email, $password);
    $stmt->execute();
    $result = $stmt->get_result();

    if (!$result || $result->num_rows !== 1) {
        $_SESSION['login_error'] = "❌ Invalid email or password.";
        $stmt->close();
        return false;
    }

    $user = $result->fetch_assoc();

    // Handle user session based on role - store all user data from database
    if ($user['role'] == 'admin') {
        $_SESSION['currentUser'] = [
            'id' => $user['id'],
            'fullname' => isset($user['fullname']) ? $user['fullname'] : 'Administrator',
            'email' => $user['email'],
            'phone' => isset($user['phone']) ? $user['phone'] : '',
            'role' => $user['role'],
            'type' => 'admin'
        ];

        $_SESSION['loggedin'] = true;
        $_SESSION['login_error'] = null;
        header('Location: ../Admin/Dashboard.php');
        exit();
    } else if ($user['role'] == 'customer') {
        // Store all user data from database to ensure profile information persists
        $_SESSION['currentUser'] = [
            'id' => $user['id'],
            'fullname' => isset($user['fullname']) ? $user['fullname'] : explode('@', $user['email'])[0],
            'email' => $user['email'],
            'phone' => isset($user['phone']) ? $user['phone'] : '',
            'role' => $user['role'],
            'type' => 'customer'
        ];
        $_SESSION['loggedin'] = true;
        $_SESSION['login_error'] = null;
    } else if ($user['role'] == 'rider') {
        // Check if rider is inactive
        if (isset($user['status']) && $user['status'] === 'inactive') {
            $_SESSION['login_error'] = "❌ Your account is currently inactive. Please contact support.";
            $stmt->close();
            return false;
        }

        $_SESSION['currentUser'] = [
            'id' => $user['id'],
            'fullname' => isset($user['fullname']) ? $user['fullname'] : explode('@', $user['email'])[0],
            'email' => $user['email'],
            'phone' => isset($user['phone']) ? $user['phone'] : '',
            'role' => $user['role'],
            'type' => 'rider'
        ];
        $_SESSION['loggedin'] = true;
        $_SESSION['login_error'] = null;
        header('Location: ../Rider/rider_dashboard.php');
        exit();
    }

    $stmt->close();
    return true;
}

function firebaseLogin($email, $fullname)
{
    include 'conn.php';
    
    // Fetch all user data from database to ensure profile information persists
    $sql = "SELECT * FROM users WHERE email = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        // User exists, log them in - store all user data from database
        $user = $result->fetch_assoc();
        
        // Check if user is inactive/blocked
        if (isset($user['status']) && $user['status'] === 'inactive') {
            $_SESSION['login_error'] = "❌ Your account has been blocked. Please contact support.";
            $stmt->close();
            return false;
        }
        
        $_SESSION['currentUser'] = [
            'id' => $user['id'],
            'fullname' => isset($user['fullname']) ? $user['fullname'] : $fullname,
            'email' => $user['email'],
            'phone' => isset($user['phone']) ? $user['phone'] : '',
            'role' => $user['role'],
            'type' => $user['role']
        ];
        
        // Redirect based on role
        if ($user['role'] == 'admin') {
            header('Location: ../Admin/Dashboard.php');
            exit();
        } else if ($user['role'] == 'rider') {
            header('Location: ../Rider/rider_dashboard.php');
            exit();
        }
        // Customer stays on menu page
    } else {
        // User doesn't exist, create new customer account
        $role = 'customer';
        $defaultPassword = ''; // Firebase users don't need local password
        
        $insert_sql = "INSERT INTO users (fullname, email, password, role, status) VALUES (?, ?, ?, ?, 'active')";
        $insert_stmt = $conn->prepare($insert_sql);
        $insert_stmt->bind_param("ssss", $fullname, $email, $defaultPassword, $role);
        
        if ($insert_stmt->execute()) {
            $userId = $insert_stmt->insert_id;
            // Fetch the newly created user to get all fields
            $new_user_sql = "SELECT * FROM users WHERE id = ?";
            $new_user_stmt = $conn->prepare($new_user_sql);
            $new_user_stmt->bind_param("i", $userId);
            $new_user_stmt->execute();
            $new_user_result = $new_user_stmt->get_result();
            $new_user = $new_user_result->fetch_assoc();
            $new_user_stmt->close();
            
            $_SESSION['currentUser'] = [
                'id' => $new_user['id'],
                'fullname' => $new_user['fullname'],
                'email' => $new_user['email'],
                'phone' => isset($new_user['phone']) ? $new_user['phone'] : '',
                'role' => $new_user['role'],
                'type' => $role
            ];
        }
        $insert_stmt->close();
    }

    $_SESSION['loggedin'] = true;
    $_SESSION['login_error'] = null;
    $stmt->close();
    return true;
}

function signup($fullname, $email, $phone, $password, $userType, $vehicle)
{
    include 'conn.php';
    
    // Map userType to role
    $role = $userType === 'rider' ? 'rider' : 'customer';
    
    $sql = "INSERT INTO users (fullname, email, phone, password, role, vehicle) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssssss", $fullname, $email, $phone, $password, $role, $vehicle);
    
    if ($stmt->execute()) {
        $userId = $stmt->insert_id;
        
        $_SESSION['currentUser'] = [
            'id' => $userId,
            'fullname' => $fullname,
            'email' => $email,
            'phone' => $phone,
            'type' => $role,
            'vehicle' => $vehicle
        ];
        $_SESSION['loggedin'] = true;
        $_SESSION['login_error'] = null;
        
        // Redirect based on role
        if ($role == 'rider') {
            header('Location: ../Rider/rider_dashboard.php');
            exit();
        }
        // Customer stays on menu page
        
        $stmt->close();
        return true;
    } else {
        $_SESSION['login_error'] = "❌ Error creating account. Please try again.";
        $stmt->close();
        return false;
    }
}

function logout()
{
    $_SESSION['currentUser'] = null;
    $_SESSION['loggedin'] = false;
    $_SESSION['cart'] = [];
    $_SESSION['selectedAddress'] = null;
    $_SESSION['login_error'] = null;
}

function saveAddress($address)
{
    $_SESSION['selectedAddress'] = $address;
}

// Get current cart count for display
$cartCount = getCartCount();

// Fetch menu categories for tabs
$categories_sql = "SELECT DISTINCT category FROM menu_items WHERE status = 'active' ORDER BY category";
$categories_result = $conn->query($categories_sql);
$categories = [];
while ($row = $categories_result->fetch_assoc()) {
    $categories[] = $row['category'];
}

// Check if we should show login modal (only when redirected from PreviewMenu, not on normal page load)
$show_login_modal = false;

// Check if login_required parameter is in URL (from PreviewMenu redirect)
if (isset($_GET['login_required']) && $_GET['login_required'] == '1') {
    $_SESSION['show_login_modal'] = true;
    $_SESSION['login_error'] = "Please log in to add items to your cart.";
    // Redirect to remove the parameter from URL
    header("Location: Menu.php");
    exit();
}

// Only show login modal if show_login_modal session variable is set (from PreviewMenu redirect)
// Don't auto-show on page refresh or normal page load
if (isset($_SESSION['show_login_modal']) && $_SESSION['show_login_modal']) {
    $show_login_modal = true;
    unset($_SESSION['show_login_modal']); // Clear the flag after using it
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FOOD-2-GO - Authentic Filipino Cuisine</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="menu.css">
    
    <!-- Firebase SDK -->
    <script src="https://www.gstatic.com/firebasejs/10.12.0/firebase-app-compat.js"></script>
    <script src="https://www.gstatic.com/firebasejs/10.12.0/firebase-auth-compat.js"></script>
    
    <script>
        // Firebase configuration
        const firebaseConfig = {
            apiKey: "AIzaSyB4oWF4ObptCC2F0QMhBWFOpkzDXFw_qeQ",
            authDomain: "food-delivery-59831.firebaseapp.com",
            projectId: "food-delivery-59831",
            storageBucket: "food-delivery-59831.appspot.com",
            messagingSenderId: "1065028122784",
            appId: "1:1065028122784:web:6c8d6d0d6d5a8b5b5b5b5b"
        };

        // Initialize Firebase
        firebase.initializeApp(firebaseConfig);
        const auth = firebase.auth();
    </script>
    
    <style>
        .stock-info {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 0.85em;
            margin: 5px 0;
        }
        
        .stock-high {
            color: #06d6a0;
        }
        
        .stock-medium {
            color: #ffd166;
        }
        
        .stock-low {
            color: #ef476f;
        }
        
        .stock-out {
            color: #6c757d;
        }
        
        .out-of-stock-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.2em;
            z-index: 2;
            border-radius: 12px;
        }
        
        .buy-btn:disabled {
            background: #6c757d !important;
            cursor: not-allowed;
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 8px;
            margin: 15px 0;
            border: 1px solid #f5c6cb;
            text-align: center;
            font-weight: 500;
        }
        
        .success-message {
            background: #d1edff;
            color: #0c5460;
            padding: 12px;
            border-radius: 8px;
            margin: 15px 0;
            border: 1px solid #bee5eb;
            text-align: center;
            font-weight: 500;
        }
        
        .login-error {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 8px;
            margin: 15px 0;
            border: 1px solid #f5c6cb;
            text-align: center;
            font-weight: 500;
            transition: opacity 0.3s ease;
            animation: shake 0.5s ease;
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-10px); }
            75% { transform: translateX(10px); }
        }
    </style>
</head>

<body>
    <!-- Header -->
    <?php include '../navbar.php'; ?>

    <!-- Hero Slider Section -->
    <section class="hero-slider">
        <div class="slider-container">
            <!-- Slide 1 -->
            <div class="hero-slide active">
                <div class="slide-background" style="background-image: linear-gradient(135deg, rgba(255, 107, 53, 0.9), rgba(255, 159, 28, 0.9)), url('https://images.unsplash.com/photo-1555939594-58d7cb561ad1?w=1600&q=80');"></div>
                <div class="container">
                    <div class="hero-content">
                        <span class="hero-badge">🔥 Limited Time Offer</span>
                        <h1>Authentic Filipino Cuisine</h1>
                        <p>Experience the rich flavors of the Philippines delivered right to your doorstep</p>
                        <div class="hero-actions">
                            <button class="hero-btn primary" onclick="document.querySelector('.menu-container').scrollIntoView({behavior: 'smooth'})">
                                <i class="fas fa-utensils"></i> Order Now
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Slide 2 -->
            <div class="hero-slide">
                <div class="slide-background" style="background-image: linear-gradient(135deg, rgba(46, 196, 182, 0.9), rgba(26, 26, 46, 0.9)), url('https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=1600&q=80');"></div>
                <div class="container">
                    <div class="hero-content">
                        <span class="hero-badge">⚡ Fast Delivery</span>
                        <h1>Fresh & Delicious Daily</h1>
                        <p>Prepared with love using the finest ingredients and traditional recipes</p>
                        <div class="hero-actions">
                            <button class="hero-btn primary" onclick="document.querySelector('.menu-container').scrollIntoView({behavior: 'smooth'})">
                                <i class="fas fa-shopping-bag"></i> Browse Menu
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Slide 3 -->
            <div class="hero-slide">
                <div class="slide-background" style="background-image: linear-gradient(135deg, rgba(255, 159, 28, 0.9), rgba(229, 90, 43, 0.9)), url('https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=1600&q=80');"></div>
                <div class="container">
                    <div class="hero-content">
                        <span class="hero-badge">⭐ Customer Favorite</span>
                        <h1>Savor Every Bite</h1>
                        <p>From classic adobo to sizzling sisig - discover your new favorite dish</p>
                        <div class="hero-actions">
                            <button class="hero-btn primary" onclick="document.querySelector('.menu-container').scrollIntoView({behavior: 'smooth'})">
                                <i class="fas fa-fire"></i> View Specials
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Slide 4 -->
            <div class="hero-slide">
                <div class="slide-background" style="background-image: linear-gradient(135deg, rgba(220, 53, 69, 0.9), rgba(255, 107, 53, 0.9)), url('https://images.unsplash.com/photo-1565299624946-b28f40a0ae38?w=1600&q=80');"></div>
                <div class="container">
                    <div class="hero-content">
                        <span class="hero-badge">🎉 Weekend Special</span>
                        <h1>Family Feast Combos</h1>
                        <p>Perfect portions for sharing with your loved ones - now with special discounts</p>
                        <div class="hero-actions">
                            <button class="hero-btn primary" onclick="document.querySelector('.menu-container').scrollIntoView({behavior: 'smooth'})">
                                <i class="fas fa-tags"></i> See Combos
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Slide 5 -->
            <div class="hero-slide">
                <div class="slide-background" style="background-image: linear-gradient(135deg, rgba(40, 167, 69, 0.9), rgba(46, 196, 182, 0.9)), url('https://images.unsplash.com/photo-1574071318508-1cdbab80d002?w=1600&q=80');"></div>
                <div class="container">
                    <div class="hero-content">
                        <span class="hero-badge">🌟 New Arrivals</span>
                        <h1>Taste Tradition</h1>
                        <p>Bringing the authentic taste of Filipino home cooking to your table</p>
                        <div class="hero-actions">
                            <button class="hero-btn primary" onclick="document.querySelector('.menu-container').scrollIntoView({behavior: 'smooth'})">
                                <i class="fas fa-heart"></i> Explore Menu
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Slider Navigation -->
        <button class="slider-nav prev" onclick="changeHeroSlide(-1)">
            <i class="fas fa-chevron-left"></i>
        </button>
        <button class="slider-nav next" onclick="changeHeroSlide(1)">
            <i class="fas fa-chevron-right"></i>
        </button>

        <!-- Slider Indicators -->
        <div class="slider-indicators">
            <span class="indicator active" onclick="goToHeroSlide(0)"></span>
            <span class="indicator" onclick="goToHeroSlide(1)"></span>
            <span class="indicator" onclick="goToHeroSlide(2)"></span>
            <span class="indicator" onclick="goToHeroSlide(3)"></span>
            <span class="indicator" onclick="goToHeroSlide(4)"></span>
        </div>
    </section>

    <div class="container">
        <!-- Display login error/success messages -->
        <?php if (isset($_SESSION['login_error']) && $_SESSION['login_error']): ?>
            <div class="login-error" id="loginError">
                <?php echo $_SESSION['login_error']; ?>
            </div>
        <?php endif; ?>

        <!-- Dynamic Menu Tabs -->
        <div class="menu-tabs">
            <div class="tab active" onclick="filterMenu('All')">All</div>
            <?php
            foreach ($categories as $category) {
                echo '<div class="tab" onclick="filterMenu(\'' . htmlspecialchars($category) . '\')">' . htmlspecialchars($category) . '</div>';
            }
            ?>
        </div>

        <!-- Menu Container -->
        <div class="menu-container">
            <?php
            // Fetch menu items from database with stock information
            $sql = "SELECT * FROM menu_items";
            $result = $conn->query($sql);
            
            if ($result->num_rows > 0) {
                while($row = $result->fetch_assoc()) {
                    $itemId = $row['id'];
                    $itemName = htmlspecialchars($row['name']);
                    $itemPrice = $row['price'];
                    $itemImage = $row['image_url'] ?: 'PictureProd/default.jpg';
                    $itemCategory = htmlspecialchars($row['category']);
                    $isBestseller = $row['is_bestseller'];
                    $isPopular = $row['is_popular'];
                    $isSpicy = $row['is_spicy'];
                    $rating = isset($row['rating']) ? (float)$row['rating'] : 0.0;
                    $stocks = $row['stocks'] ?? 0;
                    $itemsSold = $row['items_sold'] ?? 0;
                    
                    // Determine stock status
                    $stock_class = '';
                    $stock_text = '';
                    if ($stocks > 20) {
                        $stock_class = 'stock-high';
                        $stock_text = "$stocks in stock";
                    } elseif ($stocks > 10) {
                        $stock_class = 'stock-medium';
                        $stock_text = "$stocks in stock";
                    } elseif ($stocks > 0) {
                        $stock_class = 'stock-low';
                        $stock_text = "Only $stocks left";
                    } else {
                        $stock_class = 'stock-out';
                        $stock_text = "Out of stock";
                    }
                    
                    // Determine badge
                    $badge = '';
                    if ($isBestseller) $badge = 'Bestseller';
                    elseif ($isPopular) $badge = 'Popular';
                    elseif ($isSpicy) $badge = 'Spicy';
                    
                    // Format price
                    $formattedPrice = number_format($itemPrice, 2);
                    
                    // Check if item is out of stock
                    $isOutOfStock = $stocks <= 0;
            ?>
            <div class="menu-item" 
                data-id="<?php echo $itemId; ?>" 
                data-name="<?php echo $itemName; ?>" 
                data-price="<?php echo $itemPrice; ?>" 
                data-image="<?php echo $itemImage; ?>" 
                data-category="<?php echo $itemCategory; ?>"
                data-stocks="<?php echo $stocks; ?>">
                <?php if ($isOutOfStock): ?>
                <div class="out-of-stock-overlay">
                    <div>Out of Stock</div>
                </div>
                <?php endif; ?>
                <div class="item-overlay" onclick="viewProduct(this.parentElement)"></div>
                <div class="image-wrapper">
                    <img src="<?php echo $itemImage; ?>" alt="<?php echo $itemName; ?>" onerror="this.src='PictureProd/default.jpg'">
                    <?php if ($badge): ?>
                    <div class="badge"><?php echo $badge; ?></div>
                    <?php endif; ?>
                </div>
                <div class="menu-content">
                    <h3><?php echo $itemName; ?></h3>
                    <div class="rating">
                        <?php
                        $fullStars = floor($rating);
                        $hasHalfStar = ($rating - $fullStars) >= 0.5;
                        
                        for ($i = 0; $i < $fullStars; $i++) {
                            echo '<i class="fas fa-star"></i>';
                        }
                        if ($hasHalfStar) {
                            echo '<i class="fas fa-star-half-alt"></i>';
                            $fullStars++;
                        }
                        for ($i = $fullStars; $i < 5; $i++) {
                            echo '<i class="far fa-star"></i>';
                        }
                        echo ' <span style="color: var(--gray); font-size: 0.9em;">(' . number_format($rating, 1) . ')</span>';
                        ?>
                    </div>
                    <div class="stock-info <?php echo $stock_class; ?>">
                        <i class="fas fa-box"></i>
                        <span><?php echo $stock_text; ?></span>
                    </div>
                    <?php if ($itemsSold > 0): ?>
                    <div class="items-sold-info" style="font-size: 0.85em; color: #28a745; margin: 5px 0;">
                        <i class="fas fa-shopping-bag"></i>
                        <span><?php echo number_format($itemsSold); ?> sold</span>
                    </div>
                    <?php endif; ?>
                    <span class="price"><?php echo $formattedPrice; ?></span>
                    <button class="buy-btn" 
                            onclick="handleBuyClick(<?php echo $itemId; ?>, '<?php echo $itemName; ?>', <?php echo $itemPrice; ?>, <?php echo $stocks; ?>, '<?php echo $itemImage; ?>', event)"
                            <?php echo $isOutOfStock ? 'disabled' : ''; ?>>
                        <i class="fas fa-shopping-cart"></i> 
                        <?php echo $isOutOfStock ? 'Out of Stock' : 'Buy Now'; ?>
                    </button>
                </div>
            </div>
            <?php
                }
            } else {
                // Fallback message if no items found
                echo '<div class="no-items" style="grid-column: 1 / -1; text-align: center; padding: 40px; color: var(--gray);">';
                echo '<i class="fas fa-utensils" style="font-size: 3em; margin-bottom: 20px;"></i>';
                echo '<h3>No menu items available</h3>';
                echo '<p>Please check back later or contact the administrator.</p>';
                echo '</div>';
            }
            $conn->close();
            ?>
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
                        <li><a href="#">Home</a></li>
                        <li><a href="#">Menu</a></li>
                        <li><a href="CountOrder.php">Order Count</a></li>
                        <li><a href="#">About Us</a></li>
                        <li><a href="#">Contact</a></li>
                        <li><a href="#">Offers</a></li>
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

    <div class="cart-notification" id="cartNotification">
        Item added to cart!
    </div>

    <div class="login-notification" id="loginNotification" style="display: none;">
        <?php if ($_SESSION['currentUser']): ?>
            <strong>Welcome back, <?php echo htmlspecialchars($_SESSION['currentUser']['fullname']); ?>!</strong><br>
            Email: <?php echo htmlspecialchars($_SESSION['currentUser']['email']); ?> |
            Type: <?php echo htmlspecialchars($_SESSION['currentUser']['type']); ?>
            <?php if (!empty($_SESSION['currentUser']['phone'])): ?>
                | Phone: <?php echo htmlspecialchars($_SESSION['currentUser']['phone']); ?>
            <?php endif; ?>
            <?php if (!empty($_SESSION['currentUser']['vehicle'])): ?>
                | Vehicle: <?php echo htmlspecialchars($_SESSION['currentUser']['vehicle']); ?>
            <?php endif; ?>
        <?php else: ?>
            Please log in to add items to your cart.
        <?php endif; ?>
    </div>

    <!-- Address Selection Modal -->
    <div class="modal address-modal" id="addressModal">
        <div class="modal-content">
            <button class="close-modal" onclick="closeModal('addressModal')">&times;</button>
            <h2 class="modal-title">Select Your Delivery Address</h2>

            <div class="current-address" id="currentAddressDisplay" <?php if (!$_SESSION['selectedAddress'])
                echo 'style="display: none;"'; ?>>
                <div class="current-address-label">Current Selected Address:</div>
                <div id="currentAddressText"><?php echo $_SESSION['selectedAddress']; ?></div>
            </div>

            <form method="POST" class="address-form">
                <input type="hidden" name="action" value="save_address">
                <div class="form-group">
                    <label for="new-address">Enter your address:</label>
                    <input type="text" id="new-address" name="address" placeholder="Enter your complete address"
                        value="<?php echo $_SESSION['selectedAddress']; ?>">
                </div>

                <button type="button" class="modal-btn" onclick="getCurrentLocation()">
                    <i class="fas fa-location-arrow"></i> Use Current Location
                </button>

                <div id="mapContainer">
                    <!-- Map will be inserted here -->
                </div>

                <div class="saved-addresses">
                    <div class="saved-address"
                        onclick="selectAddress(this, 'home', '123 Laoag City Center, Laoag City')">
                        <div class="address-label">Home</div>
                        <div class="address-details">123 Laoag City Center, Laoag City</div>
                    </div>
                    <div class="saved-address" onclick="selectAddress(this, 'work', '456 Rizal Street, Laoag City')">
                        <div class="address-label">Work</div>
                        <div class="address-details">456 Rizal Street, Laoag City</div>
                    </div>
                </div>

                <button type="submit" class="modal-btn">
                    <i class="fas fa-save"></i> Save Address
                </button>
            </form>
        </div>
    </div>

    <!-- Sign Up Modal -->
    <div class="modal signup-modal" id="signupModal">
        <div class="modal-content">
            <button class="close-modal" onclick="closeModal('signupModal')">&times;</button>

            <div class="signup-left">
                <h2 class="create-title">Create Account</h2>
                <p class="create-subtitle">Join our food community today!</p>
                <div class="create-attribute">Attribute: Elfgen. Caelen - Taste the Flames of the Philippines</div>
            </div>

            <div class="signup-right">
                <div class="form-header">
                    <h2>Register</h2>
                    <p>You Don't Have An Account, Create Register</p>
                </div>

                <div class="user-type-selector">
                    <div class="user-type-btn" onclick="selectUserType(this, 'customer')">
                        <i class="fas fa-user"></i>
                        <h3>Customer</h3>
                        <p>Order food from restaurants</p>
                    </div>
                    <div class="user-type-btn" onclick="selectUserType(this, 'rider')">
                        <i class="fas fa-motorcycle"></i>
                        <h3>Delivery Rider</h3>
                        <p>Deliver food to customers</p>
                    </div>
                </div>

                <form method="POST" id="signupForm" class="signup-form">
                    <input type="hidden" name="action" value="signup">
                    <input type="hidden" name="userType" id="userType" value="">

                    <div class="form-group">
                        <label for="fullname">Full Name</label>
                        <div class="input-with-icon">
                            <i class="fas fa-user"></i>
                            <input type="text" id="fullname" name="fullname" class="form-control"
                                placeholder="Enter your full name" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <div class="input-with-icon">
                            <i class="fas fa-envelope"></i>
                            <input type="email" id="email" name="email" class="form-control"
                                placeholder="Enter your email" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <div class="input-with-icon">
                            <i class="fas fa-phone"></i>
                            <input type="tel" id="phone" name="phone" class="form-control"
                                placeholder="Enter your phone number" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="input-with-icon">
                            <i class="fas fa-lock"></i>
                            <input type="password" id="password" name="password" class="form-control"
                                placeholder="Enter your password" required>
                            <button type="button" class="password-toggle" onclick="togglePassword('password')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-group" id="vehicleField" style="display: none;">
                        <label for="vehicle">Vehicle Type</label>
                        <div class="input-with-icon">
                            <i class="fas fa-car"></i>
                            <input type="text" id="vehicle" name="vehicle" class="form-control"
                                placeholder="e.g., Motorcycle, Bicycle, Car">
                        </div>
                    </div>

                    <div class="terms-checkbox">
                        <input type="checkbox" id="terms" name="terms" required>
                        <label for="terms">I agree to the <a href="#">Terms of Service</a> and <a href="#">Privacy
                                Policy</a></label>
                    </div>

                    <button type="submit" class="signup-btn">Create Account</button>

                    <div class="signup-divider">
                        <span>or</span>
                    </div>

                    <button type="button" class="signup-google-btn" onclick="signInWithGoogle()">
                        <i class="fab fa-google"></i> Sign Up with Google
                    </button>
                </form>

                <div class="signup-switch">
                    Already have an account? <a onclick="switchToLogin()">Login here</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Login Modal -->
    <div class="modal login-modal" id="loginModal">
        <div class="modal-content">
            <button class="close-modal" onclick="closeModal('loginModal')">&times;</button>

            <div class="login-left">
                <h2 class="welcome-title">Welcome to FOOD-2-GO!</h2>
                <p class="welcome-subtitle">Taste the Flavors of the Philippines</p>
                <div class="welcome-attribute">Attribute: Elfgen. Caelen - Taste the Flames of the Philippines</div>
            </div>

            <div class="login-right">
                <div class="form-header">
                    <h2>Login</h2>
                    <p>You Are Already A Member, Exely Log in</p>
                </div>

                <!-- Display login error in modal -->
                <?php if (isset($_SESSION['login_error']) && $_SESSION['login_error']): ?>
                    <div class="login-error" id="modalLoginError">
                        <?php echo $_SESSION['login_error']; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" id="loginForm" class="login-form">
                    <input type="hidden" name="action" value="login">

                    <div class="form-group">
                        <label for="loginEmail">Email</label>
                        <div class="input-with-icon">
                            <i class="fas fa-envelope"></i>
                            <input type="email" id="loginEmail" name="email" class="form-control"
                                placeholder="Enter your email" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="loginPassword">Password</label>
                        <div class="input-with-icon">
                            <i class="fas fa-lock"></i>
                            <input type="password" id="loginPassword" name="password" class="form-control"
                                placeholder="Enter your password" required>
                            <button type="button" class="password-toggle" onclick="togglePassword('loginPassword')">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="login-btn">Login</button>

                    <div class="login-divider">
                        <span>or</span>
                    </div>

                    <button type="button" class="google-btn" onclick="signInWithGoogle()">
                        <i class="fab fa-google"></i> Login with Google
                    </button>
                </form>

                <div class="login-switch">
                    You Don't Have An Account, <a onclick="switchToSignup()">Create Register</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Application state
        let selectedUserType = '';
        let pendingCartItem = null;
        let selectedAddress = "<?php echo $_SESSION['selectedAddress'] ?: ''; ?>";
        let currentSlide = 0;
        const totalSlides = 3;
        let currentHeroSlide = 0;
        const totalHeroSlides = 5;
        let heroSlideInterval;

        // Firebase Google Sign-In
        function signInWithGoogle() {
            const provider = new firebase.auth.GoogleAuthProvider();
            
            firebase.auth().signInWithPopup(provider)
                .then((result) => {
                    // This gives you a Google Access Token
                    const user = result.user;
                    const email = user.email;
                    const fullname = user.displayName || email.split('@')[0];
                    
                    // Send user data to server
                    sendFirebaseUserToServer(email, fullname);
                })
                .catch((error) => {
                    console.error('Google sign-in error:', error);
                    alert('Google sign-in failed: ' + error.message);
                });
        }

        function sendFirebaseUserToServer(email, fullname) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';

            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'firebase_login';
            form.appendChild(actionInput);

            const emailInput = document.createElement('input');
            emailInput.type = 'hidden';
            emailInput.name = 'email';
            emailInput.value = email;
            form.appendChild(emailInput);

            const fullnameInput = document.createElement('input');
            fullnameInput.type = 'hidden';
            fullnameInput.name = 'fullname';
            fullnameInput.value = fullname;
            form.appendChild(fullnameInput);

            document.body.appendChild(form);
            form.submit();
        }

        // Initialize the application
        document.addEventListener('DOMContentLoaded', function () {
            updateAddressDisplay();
            startSlideShow();
            setupProfileDropdown();
            startHeroSlider();
            
            // Auto-open login modal only if redirected from PreviewMenu (add to cart/buy now)
            // Don't auto-open on page refresh or normal page load
            <?php if ($show_login_modal): ?>
                openModal('loginModal');
            <?php endif; ?>
        });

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

        // Hero Slider functionality
        function startHeroSlider() {
            // Auto advance every 5 seconds
            heroSlideInterval = setInterval(() => {
                changeHeroSlide(1);
            }, 5000);
        }

        function changeHeroSlide(direction) {
            const slides = document.querySelectorAll('.hero-slide');
            const indicators = document.querySelectorAll('.slider-indicators .indicator');
            
            // Remove active class from current slide
            slides[currentHeroSlide].classList.remove('active');
            indicators[currentHeroSlide].classList.remove('active');
            
            // Update current slide
            currentHeroSlide = (currentHeroSlide + direction + totalHeroSlides) % totalHeroSlides;
            
            // Add active class to new slide
            slides[currentHeroSlide].classList.add('active');
            indicators[currentHeroSlide].classList.add('active');
            
            // Reset interval
            clearInterval(heroSlideInterval);
            startHeroSlider();
        }

        function goToHeroSlide(slideIndex) {
            const slides = document.querySelectorAll('.hero-slide');
            const indicators = document.querySelectorAll('.slider-indicators .indicator');
            
            // Remove active class from current slide
            slides[currentHeroSlide].classList.remove('active');
            indicators[currentHeroSlide].classList.remove('active');
            
            // Update current slide
            currentHeroSlide = slideIndex;
            
            // Add active class to new slide
            slides[currentHeroSlide].classList.add('active');
            indicators[currentHeroSlide].classList.add('active');
            
            // Reset interval
            clearInterval(heroSlideInterval);
            startHeroSlider();
        }

        // Slideshow functionality (for promotional banner)
        function startSlideShow() {
            setInterval(() => {
                currentSlide = (currentSlide + 1) % totalSlides;
                updateSlide();
            }, 5000);
        }

        function goToSlide(slideIndex) {
            currentSlide = slideIndex;
            updateSlide();
        }

        function updateSlide() {
            const slider = document.querySelector('.banner-slider');
            const dots = document.querySelectorAll('.banner-dot');

            slider.style.transform = `translateX(-${currentSlide * 33.333}%)`;

            dots.forEach((dot, index) => {
                dot.classList.toggle('active', index === currentSlide);
            });
        }

        // Update address display - FIXED: Removed reference to non-existent locationBtn
        function updateAddressDisplay() {
            const currentAddressDisplay = document.getElementById('currentAddressDisplay');
            const currentAddressText = document.getElementById('currentAddressText');

            if (selectedAddress) {
                currentAddressDisplay.style.display = 'block';
                currentAddressText.textContent = selectedAddress;
            } else {
                currentAddressDisplay.style.display = 'none';
            }
        }

        // Get current location function
        function getCurrentLocation() {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    function (position) {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;
                        showMap(lat, lng);
                        reverseGeocode(lat, lng);
                    },
                    function (error) {
                        alert('Unable to get your current location. Please enter your address manually.');
                        console.error('Geolocation error:', error);
                    }
                );
            } else {
                alert('Geolocation is not supported by this browser. Please enter your address manually.');
            }
        }

        // Show map with current location
        function showMap(lat, lng) {
            const mapContainer = document.getElementById('mapContainer');
            mapContainer.style.display = 'block';

            // Center the map on Laoag City if coordinates are not available
            if (!lat || !lng) {
                lat = 18.1978;
                lng = 120.5960;
            }

            mapContainer.innerHTML = `
                <iframe
                    width="100%"
                    height="100%"
                    frameborder="0"
                    scrolling="no"
                    marginheight="0"
                    marginwidth="0"
                    src="https://maps.google.com/maps?q=${lat},${lng}&z=15&output=embed"
                    class="rounded-xl">
                </iframe>
            `;
        }

        // Reverse geocode to get address from coordinates
        function reverseGeocode(lat, lng) {
            // Using a simple approach since we don't have a Google Maps API key
            // In a real application, you would use the Google Maps Geocoding API
            const address = `Near ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
            document.getElementById('new-address').value = address;
            selectedAddress = address;
        }

        // Select address function
        function selectAddress(element, addressType, address) {
            document.querySelectorAll('.saved-address').forEach(addr => {
                addr.classList.remove('selected');
            });

            element.classList.add('selected');
            selectedAddress = address;
            document.getElementById('new-address').value = address;

            // Show Laoag City map when selecting saved address
            showMap(18.1978, 120.5960);
        }

        // Mobile menu toggle
        const hamburger = document.getElementById('hamburger');
        const navMenu = document.getElementById('navMenu');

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

        // Tab functionality
        document.querySelectorAll('.tab').forEach(tab => {
            tab.addEventListener('click', () => {
                document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
                tab.classList.add('active');
                filterMenu(tab.textContent);
            });
        });

        // Handle buy button click with stock validation
        function handleBuyClick(itemId, itemName, price, stocks, itemImage, event) {
            event.stopPropagation();

            // Check if item is out of stock
            if (stocks <= 0) {
                alert('Sorry, this item is out of stock!');
                return;
            }

            <?php if (!$_SESSION['currentUser']): ?>
                pendingCartItem = { itemId, itemName, price };

                const notification = document.getElementById('loginNotification');
                notification.textContent = `Please log in to add ${itemName} to your cart.`;
                notification.style.display = 'block';

                setTimeout(() => {
                    notification.style.display = 'none';
                }, 3000);

                openModal('loginModal');
                return;
            <?php endif; ?>

            <?php if (!$_SESSION['selectedAddress']): ?>
                alert('Please select a delivery address before adding items to your cart.');
                openModal('addressModal');
                return;
            <?php endif; ?>

            // Submit form to add to cart
            const form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';

            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'add_to_cart';
            form.appendChild(actionInput);

            const itemIdInput = document.createElement('input');
            itemIdInput.type = 'hidden';
            itemIdInput.name = 'itemId';
            itemIdInput.value = itemId;
            form.appendChild(itemIdInput);

            const itemNameInput = document.createElement('input');
            itemNameInput.type = 'hidden';
            itemNameInput.name = 'itemName';
            itemNameInput.value = itemName;
            form.appendChild(itemNameInput);

            const itemPriceInput = document.createElement('input');
            itemPriceInput.type = 'hidden';
            itemPriceInput.name = 'itemPrice';
            itemPriceInput.value = price;
            form.appendChild(itemPriceInput);

            const itemImageInput = document.createElement('input');
            itemImageInput.type = 'hidden';
            itemImageInput.name = 'itemImage';
            itemImageInput.value = itemImage || '';
            form.appendChild(itemImageInput);

            document.body.appendChild(form);
            form.submit();
        }

        // View cart function - Redirect to Addtocart.php
        function viewCart() {
            window.location.href = 'Addtocart.php';
        }

        // View product functionality - Updated to link to PreviewMenu.php
        function viewProduct(element) {
            const productId = element.getAttribute('data-id');
            const productName = element.getAttribute('data-name');
            window.location.href = 'PreviewMenu.php?item=' + encodeURIComponent(productName) + '&id=' + productId;
        }

        // Filter menu by category
        function filterMenu(category) {
            const menuItems = document.querySelectorAll('.menu-item');
            const tabs = document.querySelectorAll('.tab');

            tabs.forEach(tab => {
                if (tab.textContent === category || (category === 'All' && tab.textContent === 'All')) {
                    tab.classList.add('active');
                } else {
                    tab.classList.remove('active');
                }
            });

            menuItems.forEach(item => {
                if (category === 'All' || item.getAttribute('data-category') === category) {
                    item.style.display = 'flex';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        // Modal functionality
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'flex';

            // Show Laoag City map when opening address modal
            if (modalId === 'addressModal') {
                showMap(18.1978, 120.5960);
            }
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        function switchToLogin() {
            closeModal('signupModal');
            openModal('loginModal');
        }

        function switchToSignup() {
            closeModal('loginModal');
            openModal('signupModal');
        }

        // User type selection
        function selectUserType(element, type) {
            document.querySelectorAll('.user-type-btn').forEach(btn => {
                btn.classList.remove('selected');
            });

            element.classList.add('selected');
            selectedUserType = type;
            document.getElementById('userType').value = type;

            if (type === 'rider') {
                document.getElementById('vehicleField').style.display = 'block';
            } else {
                document.getElementById('vehicleField').style.display = 'none';
            }
        }

        // Password toggle functionality
        function togglePassword(fieldId) {
            const passwordField = document.getElementById(fieldId);
            const toggleIcon = passwordField.nextElementSibling.querySelector('i');

            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        // Logout function - FIXED: Properly handles both Firebase and local logout
        function logout() {
            // Sign out from Firebase first
            firebase.auth().signOut().then(() => {
                // Then submit form to logout from local session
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
        }

        // Close modal when clicking outside
        window.addEventListener('click', function (event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        });

        // Auto-open login modal if there's a login error
        <?php if (isset($_SESSION['login_error']) && $_SESSION['login_error']): ?>
            document.addEventListener('DOMContentLoaded', function() {
                // Open login modal to show error
                openModal('loginModal');
                
                // Clear error message from session after it's displayed (via AJAX or form submission)
                // The error will be cleared on next page load if user doesn't interact
            });
            
            // Clear error when user starts typing in login form
            document.addEventListener('DOMContentLoaded', function() {
                const emailInput = document.getElementById('loginEmail');
                const passwordInput = document.getElementById('loginPassword');
                
                if (emailInput) {
                    emailInput.addEventListener('input', function() {
                        const errorElement = document.getElementById('modalLoginError');
                        if (errorElement) {
                            errorElement.style.opacity = '0';
                            setTimeout(function() {
                                errorElement.style.display = 'none';
                            }, 300);
                        }
                    });
                }
                
                if (passwordInput) {
                    passwordInput.addEventListener('input', function() {
                        const errorElement = document.getElementById('modalLoginError');
                        if (errorElement) {
                            errorElement.style.opacity = '0';
                            setTimeout(function() {
                                errorElement.style.display = 'none';
                            }, 300);
                        }
                    });
                }
            });
        <?php endif; ?>
    </script>
</body>

</html>