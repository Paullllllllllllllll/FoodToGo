<?php
// Offers.php - Food Ordering System Offers Page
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

// Sample offers data
$offers = [
    [
        'id' => 1,
        'title' => '50% Off First Order',
        'description' => 'Get 50% off on your first order with FOOD-2-GO! Taste the authentic flavors of the Philippines at half the price.',
        'discount' => '50%',
        'code' => 'WELCOME50',
        'valid_until' => '2024-12-31',
        'image' => 'PictureProd/Adobo.jpg',
        'type' => 'discount',
        'bg_color' => 'linear-gradient(135deg, #FF6B35, #FF8E6B)'
    ],
    [
        'id' => 2,
        'title' => 'Free Delivery',
        'description' => 'Enjoy free delivery on all orders above ₱300. No minimum order required for pickup!',
        'discount' => 'FREE',
        'code' => 'FREESHIP',
        'valid_until' => '2024-12-31',
        'image' => 'PictureProd/Lechon.jpg',
        'type' => 'delivery',
        'bg_color' => 'linear-gradient(135deg, #2EC4B6, #4FD1C7)'
    ],
    [
        'id' => 3,
        'title' => 'Buy 1 Get 1 Free',
        'description' => 'Buy any main course and get another one FREE! Perfect for sharing with family and friends.',
        'discount' => 'B1G1',
        'code' => 'BOGO',
        'valid_until' => '2024-11-30',
        'image' => 'PictureProd/Sisig.jpg',
        'type' => 'bogo',
        'bg_color' => 'linear-gradient(135deg, #FF9F1C, #FFB74D)'
    ],
    [
        'id' => 4,
        'title' => 'Family Bundle Deal',
        'description' => 'Special family bundle: 4 main courses, 2 sides, and 4 drinks for only ₱999. Save ₱300!',
        'discount' => '₱300 OFF',
        'code' => 'FAMILY999',
        'valid_until' => '2024-10-31',
        'image' => 'PictureProd/Laing.jpg',
        'type' => 'bundle',
        'bg_color' => 'linear-gradient(135deg, #E53E3E, #FC8181)'
    ],
    [
        'id' => 5,
        'title' => 'Weekend Special',
        'description' => 'Weekend exclusive: 20% off on all orders every Saturday and Sunday. Perfect for family gatherings!',
        'discount' => '20%',
        'code' => 'WEEKEND20',
        'valid_until' => '2024-12-31',
        'image' => 'PictureProd/Sinigang.jpg',
        'type' => 'weekend',
        'bg_color' => 'linear-gradient(135deg, #805AD5, #9F7AEA)'
    ],
    [
        'id' => 6,
        'title' => 'Student Discount',
        'description' => 'Special 15% discount for students! Just present your valid school ID upon delivery or pickup.',
        'discount' => '15%',
        'code' => 'STUDENT15',
        'valid_until' => '2024-12-31',
        'image' => 'PictureProd/KareKare.jpg',
        'type' => 'student',
        'bg_color' => 'linear-gradient(135deg, #3182CE, #63B3ED)'
    ]
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Special Offers - FOOD-2-GO - Authentic Filipino Cuisine</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    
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

        /* Offers Page Specific Styles */
        .offers-hero {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 100px 0;
            text-align: center;
            margin-bottom: 60px;
            position: relative;
            overflow: hidden;
        }

        .offers-hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 100" fill="%23ffffff" opacity="0.1"><polygon points="0,0 1000,50 1000,100 0,100"></polygon></svg>');
            background-size: cover;
        }

        .offers-hero-content {
            position: relative;
            z-index: 1;
        }

        .offers-hero h1 {
            font-size: 3.5em;
            margin-bottom: 20px;
            font-weight: 700;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .offers-hero p {
            font-size: 1.3em;
            opacity: 0.9;
            max-width: 600px;
            margin: 0 auto;
            font-weight: 400;
        }

        .offers-section {
            padding: 80px 0;
            background: white;
            margin: 40px 0;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
        }

        .offers-container {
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

        .offers-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 30px;
            margin-bottom: 60px;
        }

        .offer-card {
            background: white;
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            transition: var(--transition);
            position: relative;
            border: 1px solid var(--gray-light);
        }

        .offer-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        .offer-badge {
            position: absolute;
            top: 20px;
            right: 20px;
            background: var(--danger);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: 600;
            z-index: 2;
        }

        .offer-image {
            height: 200px;
            overflow: hidden;
            position: relative;
        }

        .offer-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s ease;
        }

        .offer-card:hover .offer-image img {
            transform: scale(1.1);
        }

        .offer-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(0,0,0,0.3), rgba(0,0,0,0.1));
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: var(--transition);
        }

        .offer-card:hover .offer-overlay {
            opacity: 1;
        }

        .offer-discount {
            background: rgba(255, 255, 255, 0.9);
            color: var(--dark);
            padding: 15px 25px;
            border-radius: var(--radius);
            font-size: 1.5em;
            font-weight: 700;
            transform: translateY(20px);
            transition: var(--transition);
        }

        .offer-card:hover .offer-discount {
            transform: translateY(0);
        }

        .offer-content {
            padding: 25px;
        }

        .offer-content h3 {
            font-size: 1.4em;
            color: var(--dark);
            margin-bottom: 10px;
            font-weight: 600;
        }

        .offer-content p {
            color: var(--gray);
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .offer-code {
            background: var(--light);
            padding: 15px;
            border-radius: var(--radius);
            margin-bottom: 20px;
            border: 2px dashed var(--primary-light);
        }

        .code-label {
            font-size: 0.9em;
            color: var(--gray);
            margin-bottom: 5px;
        }

        .code-value {
            font-size: 1.2em;
            font-weight: 700;
            color: var(--primary);
            font-family: 'Courier New', monospace;
        }

        .copy-btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: var(--radius);
            cursor: pointer;
            font-size: 0.9em;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .copy-btn:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        .offer-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid var(--gray-light);
        }

        .offer-expiry {
            font-size: 0.9em;
            color: var(--gray);
        }

        .use-offer-btn {
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: var(--radius);
            cursor: pointer;
            font-weight: 600;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .use-offer-btn:hover {
            background: linear-gradient(135deg, var(--primary-dark), var(--accent));
            transform: translateY(-2px);
        }

        .special-deals {
            background: linear-gradient(135deg, var(--light) 0%, var(--white) 100%);
            padding: 80px 0;
            border-radius: var(--radius-lg);
            margin: 60px 0;
        }

        .deals-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
        }

        .deal-card {
            background: white;
            padding: 30px;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
            text-align: center;
            transition: var(--transition);
            border: 2px solid transparent;
        }

        .deal-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-light);
        }

        .deal-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }

        .deal-icon i {
            font-size: 2em;
            color: white;
        }

        .deal-card h3 {
            font-size: 1.3em;
            color: var(--dark);
            margin-bottom: 15px;
            font-weight: 600;
        }

        .deal-card p {
            color: var(--gray);
            line-height: 1.6;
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

        /* Toast Notification */
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: var(--success);
            color: white;
            padding: 15px 25px;
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            z-index: 1000;
            display: none;
            align-items: center;
            gap: 10px;
            animation: slideInRight 0.3s ease;
        }

        .toast.show {
            display: flex;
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

        /* Responsive Design */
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

            /* Offers Responsive */
            .offers-hero h1 {
                font-size: 2.5em;
            }
            
            .offers-hero p {
                font-size: 1.1em;
            }
            
            .section-title h2 {
                font-size: 2.2em;
            }
            
            .offers-grid {
                grid-template-columns: 1fr;
            }
            
            .deals-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .offers-hero {
                padding: 60px 0;
            }
            
            .offers-section {
                padding: 50px 0;
            }
            
            .offer-content {
                padding: 20px;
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

    <!-- Offers Hero Section -->
    <section class="offers-hero">
        <div class="container">
            <div class="offers-hero-content">
                <h1>Special Offers & Deals</h1>
                <p>Exclusive discounts and promotions just for you! Save more on your favorite Filipino dishes.</p>
            </div>
        </div>
    </section>

    <!-- Offers Section -->
    <section class="offers-section">
        <div class="offers-container">
            <div class="section-title">
                <h2>Current Promotions</h2>
                <p>Don't miss out on these amazing deals! Limited time offers available.</p>
            </div>

            <div class="offers-grid">
                <?php foreach ($offers as $offer): ?>
                <div class="offer-card">
                    <div class="offer-badge">
                        <?php 
                        $badge_text = '';
                        switch($offer['type']) {
                            case 'discount': $badge_text = 'HOT'; break;
                            case 'delivery': $badge_text = 'FREE'; break;
                            case 'bogo': $badge_text = 'B1G1'; break;
                            case 'bundle': $badge_text = 'BUNDLE'; break;
                            case 'weekend': $badge_text = 'WEEKEND'; break;
                            case 'student': $badge_text = 'STUDENT'; break;
                        }
                        echo $badge_text;
                        ?>
                    </div>
                    <div class="offer-image">
                        <img src="<?php echo $offer['image']; ?>" alt="<?php echo $offer['title']; ?>" onerror="this.src='PictureProd/default.jpg'">
                        <div class="offer-overlay">
                            <div class="offer-discount"><?php echo $offer['discount']; ?> OFF</div>
                        </div>
                    </div>
                    <div class="offer-content">
                        <h3><?php echo $offer['title']; ?></h3>
                        <p><?php echo $offer['description']; ?></p>
                        
                        <div class="offer-code">
                            <div class="code-label">Use Promo Code:</div>
                            <div class="code-value"><?php echo $offer['code']; ?></div>
                        </div>

                        <button class="copy-btn" onclick="copyToClipboard('<?php echo $offer['code']; ?>')">
                            <i class="fas fa-copy"></i> Copy Code
                        </button>

                        <div class="offer-meta">
                            <div class="offer-expiry">
                                <i class="fas fa-clock"></i> Valid until <?php echo date('M d, Y', strtotime($offer['valid_until'])); ?>
                            </div>
                            <button class="use-offer-btn" onclick="useOffer('<?php echo $offer['code']; ?>')">
                                <i class="fas fa-shopping-cart"></i> Use Offer
                            </button>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Special Deals Section -->
    <section class="special-deals">
        <div class="offers-container">
            <div class="section-title">
                <h2>Always Available Deals</h2>
                <p>These special deals are available every day for your convenience</p>
            </div>

            <div class="deals-grid">
                <div class="deal-card">
                    <div class="deal-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <h3>Group Discount</h3>
                    <p>Get 10% off on orders above ₱1,500. Perfect for family gatherings and office parties!</p>
                </div>

                <div class="deal-card">
                    <div class="deal-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <h3>Birthday Special</h3>
                    <p>Celebrate your birthday with us! Get a free dessert with any order on your special day.</p>
                </div>

                <div class="deal-card">
                    <div class="deal-icon">
                        <i class="fas fa-mobile-alt"></i>
                    </div>
                    <h3>App Exclusive</h3>
                    <p>Download our mobile app and get exclusive offers and faster ordering experience.</p>
                </div>

                <div class="deal-card">
                    <div class="deal-icon">
                        <i class="fas fa-star"></i>
                    </div>
                    <h3>Loyalty Program</h3>
                    <p>Earn points with every order and redeem them for free food and exclusive discounts.</p>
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

    <!-- Toast Notification -->
    <div class="toast" id="toast">
        <i class="fas fa-check-circle"></i>
        <span id="toastMessage">Copied to clipboard!</span>
    </div>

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

        // Copy to clipboard function
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(() => {
                showToast('Promo code copied to clipboard!');
            }).catch(err => {
                console.error('Failed to copy: ', err);
                showToast('Failed to copy promo code');
            });
        }

        // Use offer function
        function useOffer(code) {
            showToast(`Redirecting to menu with promo code: ${code}`);
            // In a real application, you would redirect to menu with the promo code applied
            setTimeout(() => {
                window.location.href = 'menu.php?promo=' + code;
            }, 1500);
        }

        // Toast notification function
        function showToast(message) {
            const toast = document.getElementById('toast');
            const toastMessage = document.getElementById('toastMessage');
            
            toastMessage.textContent = message;
            toast.classList.add('show');
            
            setTimeout(() => {
                toast.classList.remove('show');
            }, 3000);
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
            window.location.href = "logout.php";
        }
    </script>
    <?php include 'modals.php'; ?>
</body>
</html>