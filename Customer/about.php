<?php
// About.php - Food Ordering System About Us Page
include 'conn.php';
session_start();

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

// Initialize session variables if they don't exist
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if (!isset($_SESSION['currentUser'])) {
    $_SESSION['currentUser'] = null;
}

if (!isset($_SESSION['selectedAddress'])) {
    $_SESSION['selectedAddress'] = null;
}

if (!isset($_SESSION['orderCount'])) {
    $_SESSION['orderCount'] = 0;
}

if (!isset($_SESSION['loggedin'])) {
    $_SESSION['loggedin'] = false;
}

// Cart functions
function getCartCount() {
    if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
        return 0;
    }
    
    $count = 0;
    foreach ($_SESSION['cart'] as $item) {
        $count += $item['quantity'];
    }
    return $count;
}

// Get current cart count for display
$cartCount = getCartCount();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_to_cart':
                $itemId = $_POST['itemId'];
                $itemName = $_POST['itemName'];
                $itemPrice = $_POST['itemPrice'];
                addToCart($itemId, $itemName, $itemPrice);
                break;
            case 'login':
                $email = $_POST['email'];
                $password = $_POST['password'];
                login($email, $password);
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
                firebaseLogin($email, $fullname);
                break;
        }
    }
}

function addToCart($itemId, $itemName, $itemPrice) {
    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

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
            'quantity' => 1
        ];
    }

    $_SESSION['cart'] = $cart;
}

function login($email, $password) {
    include 'conn.php';
    
    $check_columns = $conn->query("SHOW COLUMNS FROM users LIKE 'fullname'");
    if ($check_columns->num_rows === 0) {
        $sql = "SELECT id, email, role FROM users WHERE email = ? AND password = ?";
    } else {
        $sql = "SELECT id, fullname, email, role FROM users WHERE email = ? AND password = ?";
    }
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $email, $password);
    $stmt->execute();
    $result = $stmt->get_result();

    if (!$result || $result->num_rows !== 1) {
        $stmt->close();
        return false;
    }

    $user = $result->fetch_assoc();

    if ($user['role'] == 'admin') {
        $_SESSION['currentUser'] = [
            'id' => $user['id'],
            'fullname' => isset($user['fullname']) ? $user['fullname'] : 'Administrator',
            'email' => $email,
            'type' => 'admin'
        ];
        $_SESSION['loggedin'] = true;
        header('Location: ../Admin/Dashboard.php');
        exit();
    } else if ($user['role'] == 'customer') {
        $_SESSION['currentUser'] = [
            'id' => $user['id'],
            'fullname' => isset($user['fullname']) ? $user['fullname'] : explode('@', $email)[0],
            'email' => $email,
            'type' => 'customer'
        ];
        $_SESSION['loggedin'] = true;
    } else if ($user['role'] == 'rider') {
        $_SESSION['currentUser'] = [
            'id' => $user['id'],
            'fullname' => isset($user['fullname']) ? $user['fullname'] : explode('@', $email)[0],
            'email' => $email,
            'type' => 'rider'
        ];
        $_SESSION['loggedin'] = true;
        header('Location: rider_dashboard.php');
        exit();
    }

    $stmt->close();
    return true;
}

function firebaseLogin($email, $fullname) {
    include 'conn.php';
    
    $sql = "SELECT id, fullname, email, role FROM users WHERE email = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        $_SESSION['currentUser'] = [
            'id' => $user['id'],
            'fullname' => $user['fullname'],
            'email' => $user['email'],
            'type' => $user['role']
        ];
        
        if ($user['role'] == 'admin') {
            header('Location: ../Admin/Dashboard.php');
            exit();
        } else if ($user['role'] == 'rider') {
            header('Location: rider_dashboard.php');
            exit();
        }
    } else {
        $role = 'customer';
        $defaultPassword = '';
        
        $insert_sql = "INSERT INTO users (fullname, email, password, role) VALUES (?, ?, ?, ?)";
        $insert_stmt = $conn->prepare($insert_sql);
        $insert_stmt->bind_param("ssss", $fullname, $email, $defaultPassword, $role);
        
        if ($insert_stmt->execute()) {
            $userId = $insert_stmt->insert_id;
            $_SESSION['currentUser'] = [
                'id' => $userId,
                'fullname' => $fullname,
                'email' => $email,
                'type' => $role
            ];
        }
        $insert_stmt->close();
    }

    $_SESSION['loggedin'] = true;
    $stmt->close();
    return true;
}

function signup($fullname, $email, $phone, $password, $userType, $vehicle) {
    include 'conn.php';
    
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
        
        if ($role == 'rider') {
            header('Location: rider_dashboard.php');
            exit();
        }
        
        $stmt->close();
        return true;
    } else {
        $stmt->close();
        return false;
    }
}

function logout() {
    $_SESSION['currentUser'] = null;
    $_SESSION['loggedin'] = false;
    $_SESSION['cart'] = [];
    $_SESSION['selectedAddress'] = null;
}

function saveAddress($address) {
    $_SESSION['selectedAddress'] = $address;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us - FOOD-2-GO - Authentic Filipino Cuisine</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    
    <!-- Firebase SDK -->
    <script src="https://www.gstatic.com/firebasejs/10.12.0/firebase-app-compat.js"></script>
    <script src="https://www.gstatic.com/firebasejs/10.12.0/firebase-auth-compat.js"></script>
    
    <script>
        // Firebase configuration
        const firebaseConfig = {
            apiKey: "",
            authDomain: "",
            projectId: "",
            storageBucket: "",
            messagingSenderId: "",
            appId: ""
        };

        // Initialize Firebase
        firebase.initializeApp(firebaseConfig);
        const auth = firebase.auth();
    </script>
    
    <style>
        /* Your exact CSS styles */
        /* Reset and Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: hwb(16 21% 0%);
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

        body {
            font-family: 'Inter', sans-serif;
            background-color: #fefefe;
            color: var(--dark);
            line-height: 1.6;
            overflow-x: hidden;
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

        /* About Us Specific Styles */
        .about-hero {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 100px 0;
            text-align: center;
            margin-bottom: 60px;
            position: relative;
            overflow: hidden;
        }

        .about-hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 100" fill="%23ffffff" opacity="0.1"><polygon points="0,0 1000,50 1000,100 0,100"></polygon></svg>');
            background-size: cover;
        }

        .about-hero-content {
            position: relative;
            z-index: 1;
        }

        .about-hero h1 {
            font-size: 3.5em;
            margin-bottom: 20px;
            font-weight: 700;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .about-hero p {
            font-size: 1.3em;
            opacity: 0.9;
            max-width: 600px;
            margin: 0 auto;
            font-weight: 400;
        }

        .about-section {
            padding: 80px 0;
            background: white;
            margin: 40px 0;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
        }

        .about-section:nth-child(even) {
            background: linear-gradient(135deg, var(--light) 0%, var(--white) 100%);
        }

        .about-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        .section-title {
            text-align: center;
            margin-bottom: 60px;
        }

        .section-title h2 {
            font-size: 2.8em;
            color: var(--dark);
            margin-bottom: 15px;
            position: relative;
            display: inline-block;
        }

        .section-title h2::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 80px;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
            border-radius: 2px;
        }

        .section-title p {
            color: var(--gray);
            font-size: 1.2em;
            max-width: 600px;
            margin: 25px auto 0;
            line-height: 1.6;
        }

        .story-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 80px;
            align-items: center;
            margin-bottom: 80px;
        }

        .story-content h3 {
            font-size: 2.2em;
            color: var(--dark);
            margin-bottom: 25px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .story-content p {
            color: var(--gray);
            line-height: 1.8;
            margin-bottom: 25px;
            font-size: 1.1em;
        }

        .story-image {
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            transition: var(--transition);
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            padding: 10px;
        }

        .story-image:hover {
            transform: translateY(-10px);
        }

        .story-image img {
            width: 100%;
            height: auto;
            display: block;
            border-radius: var(--radius);
            transition: transform 0.3s ease;
        }

        .story-image:hover img {
            transform: scale(1.05);
        }

        .values-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 40px;
            margin-bottom: 80px;
        }

        .value-card {
            background: linear-gradient(135deg, var(--white) 0%, var(--light) 100%);
            padding: 50px 30px;
            border-radius: var(--radius-lg);
            text-align: center;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            border: 1px solid var(--gray-light);
            position: relative;
            overflow: hidden;
        }

        .value-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
        }

        .value-card:hover {
            transform: translateY(-15px);
            box-shadow: var(--shadow-lg);
        }

        .value-icon {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 30px;
            box-shadow: 0 10px 25px rgba(255, 107, 53, 0.3);
        }

        .value-icon i {
            font-size: 2.5em;
            color: white;
        }

        .value-card h4 {
            font-size: 1.6em;
            color: var(--dark);
            margin-bottom: 20px;
            font-weight: 600;
        }

        .value-card p {
            color: var(--gray);
            line-height: 1.7;
            font-size: 1.05em;
        }

        .team-section {
            background: linear-gradient(135deg, var(--dark) 0%, #1a365d 100%);
            padding: 100px 0;
            border-radius: var(--radius-lg);
            margin: 60px 0;
            color: white;
        }

        .team-section .section-title h2 {
            color: white;
        }

        .team-section .section-title p {
            color: rgba(255,255,255,0.8);
        }

        .team-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 40px;
        }

        .team-member {
            background: rgba(255,255,255,0.1);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            text-align: center;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.1);
        }

        .team-member:hover {
            transform: translateY(-10px);
            background: rgba(255,255,255,0.15);
        }

        .member-image {
            height: 300px;
            overflow: hidden;
            position: relative;
        }

        .member-image::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 50%;
            background: linear-gradient(transparent, rgba(0,0,0,0.7));
        }

        .member-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }

        .team-member:hover .member-image img {
            transform: scale(1.1);
        }

        .member-info {
            padding: 30px 25px;
            position: relative;
        }

        .member-info h4 {
            font-size: 1.4em;
            color: white;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .member-info .role {
            color: var(--secondary);
            font-weight: 600;
            margin-bottom: 15px;
            font-size: 1.1em;
        }

        .member-info p {
            color: rgba(255,255,255,0.8);
            font-size: 0.95em;
            line-height: 1.6;
        }

        .stats-section {
            padding: 80px 0;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border-radius: var(--radius-lg);
            margin: 60px 0;
            color: white;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 50px;
            text-align: center;
        }

        .stat-item {
            padding: 40px 20px;
        }

        .stat-number {
            font-size: 4em;
            font-weight: 700;
            color: white;
            margin-bottom: 15px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }

        .stat-label {
            color: rgba(255,255,255,0.9);
            font-size: 1.3em;
            font-weight: 500;
        }

        .mission-vision {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 50px;
            margin-bottom: 80px;
        }

        .mission-card, .vision-card {
            background: linear-gradient(135deg, var(--white) 0%, var(--light) 100%);
            padding: 50px 40px;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
            border: 1px solid var(--gray-light);
        }

        .mission-card::before, .vision-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
        }

        .mission-card::before {
            background: linear-gradient(90deg, var(--primary), var(--accent));
        }

        .vision-card::before {
            background: linear-gradient(90deg, var(--secondary), var(--accent));
        }

        .mission-card h3, .vision-card h3 {
            font-size: 2em;
            color: var(--dark);
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .mission-card h3 i {
            color: var(--primary);
            font-size: 1.5em;
        }

        .vision-card h3 i {
            color: var(--secondary);
            font-size: 1.5em;
        }

        .mission-card p, .vision-card p {
            color: var(--gray);
            line-height: 1.8;
            font-size: 1.1em;
        }

        /* Footer */
        footer {
            background: var(--dark);
            color: white;
            padding: 50px 0 30px;
            margin-top: 40px;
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
            background: rgba(255, 255, 255, 0.1);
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
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            opacity: 0.7;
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

            /* About Us Responsive */
            .about-hero h1 {
                font-size: 2.5em;
            }
            
            .about-hero p {
                font-size: 1.1em;
            }
            
            .section-title h2 {
                font-size: 2.2em;
            }
            
            .story-grid,
            .mission-vision {
                grid-template-columns: 1fr;
                gap: 40px;
            }
            
            .values-grid {
                grid-template-columns: 1fr;
                gap: 30px;
            }
            
            .team-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 30px;
            }
            
            .stat-number {
                font-size: 3em;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .about-hero {
                padding: 60px 0;
            }
            
            .about-section {
                padding: 50px 0;
            }
            
            .search-bar input {
                width: 150px;
            }
        }
    </style>
</head>

<body>
    <!-- Header -->
    <?php include '../navbar.php'; ?>

    <!-- About Hero Section -->
    <section class="about-hero">
        <div class="container">
            <div class="about-hero-content">
                <h1>About FOOD-2-GO</h1>
                <p>Bringing authentic Filipino flavors to your doorstep since 2023</p>
            </div>
        </div>
    </section>

    <!-- Our Story Section -->
    <section class="about-section">
        <div class="about-container">
            <div class="section-title">
                <h2>Our Story</h2>
                <p>From a small family kitchen to your favorite food delivery service</p>
            </div>

            <div class="story-grid">
                <div class="story-content">
                    <h3>Taste the Flavors of the Philippines</h3>
                    <p>FOOD-2-GO was born from a simple idea: to make authentic Filipino cuisine accessible to everyone, anywhere. Founded in 2023 by a group of food enthusiasts with deep roots in Filipino culinary traditions, we set out to share the rich, diverse flavors of the Philippines with our community.</p>
                    <p>What started as a small family kitchen serving traditional dishes to friends and neighbors has grown into a full-fledged food delivery service. Our commitment remains the same: to deliver the authentic taste of home-cooked Filipino meals, prepared with love and the finest ingredients.</p>
                    <p>Today, we're proud to serve thousands of customers across the region, bringing the comfort and joy of Filipino food right to their doorsteps.</p>
                </div>
                <div class="story-image">
                    <img src="PictureProd/Adobo.jpg" alt="Our Story - Filipino Cuisine" onerror="this.src='PictureProd/default.jpg'">
                </div>
            </div>
        </div>
    </section>

    <!-- Mission & Vision Section -->
    <section class="about-section">
        <div class="about-container">
            <div class="mission-vision">
                <div class="mission-card">
                    <h3><i class="fas fa-bullseye"></i> Our Mission</h3>
                    <p>To deliver authentic Filipino culinary experiences that celebrate our rich heritage while embracing modern convenience. We strive to make traditional Filipino dishes accessible to everyone, preserving family recipes and cooking techniques while adapting to contemporary lifestyles.</p>
                </div>
                <div class="vision-card">
                    <h3><i class="fas fa-eye"></i> Our Vision</h3>
                    <p>To become the leading platform for Filipino food delivery worldwide, connecting people with the authentic tastes of the Philippines. We envision a future where anyone, anywhere can experience the warmth and hospitality of Filipino culture through our carefully crafted dishes.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Our Values Section -->
    <section class="about-section">
        <div class="about-container">
            <div class="section-title">
                <h2>Our Values</h2>
                <p>The principles that guide everything we do</p>
            </div>

            <div class="values-grid">
                <div class="value-card">
                    <div class="value-icon">
                        <i class="fas fa-heart"></i>
                    </div>
                    <h4>Authenticity</h4>
                    <p>We stay true to traditional Filipino recipes and cooking methods, ensuring every dish delivers an authentic taste of the Philippines.</p>
                </div>
                <div class="value-card">
                    <div class="value-icon">
                        <i class="fas fa-leaf"></i>
                    </div>
                    <h4>Quality</h4>
                    <p>We source the freshest ingredients and maintain the highest standards in food preparation and delivery.</p>
                </div>
                <div class="value-card">
                    <div class="value-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <h4>Community</h4>
                    <p>We believe in building strong relationships with our customers, partners, and the communities we serve.</p>
                </div>
                <div class="value-card">
                    <div class="value-icon">
                        <i class="fas fa-rocket"></i>
                    </div>
                    <h4>Innovation</h4>
                    <p>We continuously improve our services and explore new ways to enhance the customer experience.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Team Section -->
    <section class="team-section">
        <div class="about-container">
            <div class="section-title">
                <h2>Meet Our Team</h2>
                <p>The passionate people behind FOOD-2-GO</p>
            </div>

            <div class="team-grid">
                <div class="team-member">
                    <div class="member-image">
                        <img src="PictureProd/Lechon.jpg" alt="Maria Santos" onerror="this.src='PictureProd/default.jpg'">
                    </div>
                    <div class="member-info">
                        <h4>Maria Santos</h4>
                        <div class="role">Founder & Head Chef</div>
                        <p>With over 20 years of experience in Filipino cuisine, Maria ensures every dish meets our high standards of authenticity and flavor.</p>
                    </div>
                </div>
                <div class="team-member">
                    <div class="member-image">
                        <img src="PictureProd/Laing.jpg" alt="Juan Dela Cruz" onerror="this.src='PictureProd/default.jpg'">
                    </div>
                    <div class="member-info">
                        <h4>Juan Dela Cruz</h4>
                        <div class="role">Operations Manager</div>
                        <p>Juan oversees our daily operations, ensuring smooth delivery and excellent customer service across all touchpoints.</p>
                    </div>
                </div>
                <div class="team-member">
                    <div class="member-image">
                        <img src="PictureProd/Sisig.jpg" alt="Ana Reyes" onerror="this.src='PictureProd/default.jpg'">
                    </div>
                    <div class="member-info">
                        <h4>Ana Reyes</h4>
                        <div class="role">Marketing Director</div>
                        <p>Ana connects FOOD-2-GO with our community through creative campaigns and partnerships that celebrate Filipino culture.</p>
                    </div>
                </div>
                <div class="team-member">
                    <div class="member-image">
                        <img src="PictureProd/Sinigang.jpg" alt="Carlos Lim" onerror="this.src='PictureProd/default.jpg'">
                    </div>
                    <div class="member-info">
                        <h4>Carlos Lim</h4>
                        <div class="role">Technology Lead</div>
                        <p>Carlos leads our tech team in developing the platforms that make ordering from FOOD-2-GO seamless and enjoyable.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Stats Section -->
    <section class="stats-section">
        <div class="about-container">
            <div class="section-title">
                <h2>By The Numbers</h2>
                <p>Our impact in the community</p>
            </div>

            <div class="stats-grid">
                <div class="stat-item">
                    <div class="stat-number">10,000+</div>
                    <div class="stat-label">Happy Customers</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number">50+</div>
                    <div class="stat-label">Filipino Dishes</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number">25+</div>
                    <div class="stat-label">Delivery Riders</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number">98%</div>
                    <div class="stat-label">Customer Satisfaction</div>
                </div>
            </div>
        </div>
    </section>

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
                        <li><a href="menu.php">Home</a></li>
                        <li><a href="menu.php">Menu</a></li>
                        <li><a href="CountOrder.php">Order Count</a></li>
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
        });

        // Modal functionality (if needed)
        function openModal(modalId) {
            // Add your modal opening logic here
            console.log('Open modal: ' + modalId);
        }

        function logout() {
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
    </script>
    <?php include 'modals.php'; ?>
</body>
</html>