<!-- <?php
// CountOrder.php - Order Count and Analytics
session_start();

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Initialize user if not exists
if (!isset($_SESSION['currentUser'])) {
    $_SESSION['currentUser'] = null;
}

// Initialize order history if not exists
if (!isset($_SESSION['orderHistory'])) {
    $_SESSION['orderHistory'] = [
        [
            'id' => 'ORD001',
            'date' => '2023-10-15',
            'items' => [
                ['name' => 'Chicken Adobo', 'price' => 150, 'quantity' => 2],
                ['name' => 'Halo-Halo', 'price' => 120, 'quantity' => 1]
            ],
            'total' => 420,
            'status' => 'Delivered'
        ],
        [
            'id' => 'ORD002',
            'date' => '2023-10-20',
            'items' => [
                ['name' => 'Sinigang na Baboy', 'price' => 180, 'quantity' => 1],
                ['name' => 'Pancit Canton', 'price' => 140, 'quantity' => 1]
            ],
            'total' => 320,
            'status' => 'Delivered'
        ],
        [
            'id' => 'ORD003',
            'date' => '2023-11-05',
            'items' => [
                ['name' => 'Lechon Kawali', 'price' => 220, 'quantity' => 1],
                ['name' => 'Laing', 'price' => 130, 'quantity' => 1],
                ['name' => 'Halo-Halo', 'price' => 120, 'quantity' => 2]
            ],
            'total' => 590,
            'status' => 'Processing'
        ],
        [
            'id' => 'ORD004',
            'date' => '2023-11-10',
            'items' => [
                ['name' => 'Kare-Kare', 'price' => 200, 'quantity' => 1],
                ['name' => 'Bicol Express', 'price' => 150, 'quantity' => 1]
            ],
            'total' => 350,
            'status' => 'Cancelled'
        ]
    ];
}

// Get current cart count for display
$cartCount = 0;
foreach ($_SESSION['cart'] as $item) {
    $cartCount += $item['quantity'];
}

// Calculate order statistics
$totalOrders = count($_SESSION['orderHistory']);
$totalSpent = 0;
$mostOrderedItems = [];
$orderStatusCount = [
    'Delivered' => 0,
    'Processing' => 0,
    'Cancelled' => 0
];

foreach ($_SESSION['orderHistory'] as $order) {
    $totalSpent += $order['total'];
    $orderStatusCount[$order['status']]++;
    
    foreach ($order['items'] as $item) {
        $itemName = $item['name'];
        if (!isset($mostOrderedItems[$itemName])) {
            $mostOrderedItems[$itemName] = 0;
        }
        $mostOrderedItems[$itemName] += $item['quantity'];
    }
}

// Sort most ordered items
arsort($mostOrderedItems);
$topItems = array_slice($mostOrderedItems, 0, 5, true);

// Calculate average order value
$averageOrderValue = $totalOrders > 0 ? $totalSpent / $totalOrders : 0;

// Calculate monthly spending
$monthlySpending = [
    'January' => 1250,
    'February' => 980,
    'March' => 1560,
    'April' => 1420,
    'May' => 1780,
    'June' => 2100,
    'July' => 1950,
    'August' => 2300,
    'September' => 1870,
    'October' => 1650,
    'November' => 940,
    'December' => 0
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Analytics - FOOD-2-GO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Reset and Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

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
            --shadow: 0 4px 20px rgba(0,0,0,0.08);
            --shadow-lg: 0 10px 30px rgba(0,0,0,0.12);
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

        .user-greeting {
            font-weight: 500;
            color: var(--dark);
            background: var(--light);
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 14px;
            white-space: nowrap;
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

            .user-greeting {
                display: none;
            }
        }

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 80px 0;
            text-align: center;
            margin-bottom: 40px;
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 100" fill="%23ffffff" opacity="0.1"><polygon points="0,0 1000,50 1000,100 0,100"></polygon></svg>');
            background-size: cover;
        }

        .page-header-content {
            position: relative;
            z-index: 1;
        }

        .page-header h1 {
            font-size: 3.5em;
            margin-bottom: 15px;
            font-weight: 700;
            text-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .page-header p {
            font-size: 1.2em;
            opacity: 0.9;
            max-width: 600px;
            margin: 0 auto 30px;
            font-weight: 400;
        }

        /* Stats Section */
        .stats-section {
            margin-bottom: 40px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: white;
            border-radius: var(--radius-lg);
            padding: 30px;
            box-shadow: var(--shadow);
            text-align: center;
            transition: var(--transition);
            border: 1px solid var(--gray-light);
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-icon {
            font-size: 2.5em;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 15px;
        }

        .stat-value {
            font-size: 2.2em;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .stat-label {
            color: var(--gray);
            font-weight: 500;
        }

        /* Charts Section */
        .charts-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .chart-card {
            background: white;
            border-radius: var(--radius-lg);
            padding: 25px;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-light);
            transition: var(--transition);
        }

        .chart-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .chart-title {
            font-size: 1.3em;
            font-weight: 600;
            color: var(--dark);
        }

        .chart-icon {
            color: var(--primary);
            font-size: 1.5em;
        }

        .chart-container {
            height: 250px;
            position: relative;
        }

        .chart-bar {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }

        .chart-bar-label {
            width: 120px;
            font-weight: 500;
            color: var(--dark);
            font-size: 0.9em;
        }

        .chart-bar-value {
            width: 50px;
            text-align: right;
            font-weight: 600;
            color: var(--dark);
        }

        .chart-bar-track {
            flex-grow: 1;
            height: 20px;
            background: #f0f0f0;
            border-radius: 10px;
            margin: 0 15px;
            overflow: hidden;
            position: relative;
        }

        .chart-bar-fill {
            height: 100%;
            border-radius: 10px;
            transition: width 1s ease;
            position: relative;
            overflow: hidden;
        }

        .chart-bar-fill::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            animation: shimmer 2s infinite;
        }

        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }

        .fill-primary {
            background: linear-gradient(135deg, var(--primary), var(--primary-light));
        }

        .fill-success {
            background: linear-gradient(135deg, var(--success), #20c997);
        }

        .fill-warning {
            background: linear-gradient(135deg, var(--warning), #ffda6a);
        }

        .fill-danger {
            background: linear-gradient(135deg, var(--danger), #e35d6a);
        }

        .fill-secondary {
            background: linear-gradient(135deg, var(--secondary), #56d6cc);
        }

        /* Monthly Spending Chart */
        .monthly-chart {
            display: flex;
            align-items: flex-end;
            height: 200px;
            gap: 10px;
            margin-top: 20px;
        }

        .month-bar {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .month-bar-value {
            background: linear-gradient(135deg, var(--primary), var(--accent));
            width: 30px;
            border-radius: 5px 5px 0 0;
            transition: height 1s ease;
            position: relative;
            overflow: hidden;
        }

        .month-bar-value::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(transparent, rgba(255,255,255,0.3), transparent);
            animation: shimmer 2s infinite;
        }

        .month-bar-label {
            margin-top: 8px;
            font-size: 0.8em;
            color: var(--gray);
            font-weight: 500;
        }

        /* Order History */
        .order-history-section {
            margin-bottom: 60px;
        }

        .section-title {
            font-size: 1.8em;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 25px;
            text-align: center;
        }

        .order-table-container {
            background: white;
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow);
            border: 1px solid var(--gray-light);
        }

        .order-table {
            width: 100%;
            border-collapse: collapse;
        }

        .order-table th {
            background: var(--light);
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 1px solid var(--gray-light);
        }

        .order-table td {
            padding: 15px;
            border-bottom: 1px solid var(--gray-light);
        }

        .order-table tr:last-child td {
            border-bottom: none;
        }

        .order-table tr:hover {
            background: rgba(255, 107, 53, 0.03);
        }

        .order-id {
            font-weight: 600;
            color: var(--primary);
        }

        .order-items {
            max-width: 200px;
        }

        .order-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            font-size: 0.9em;
        }

        .order-item:last-child {
            margin-bottom: 0;
        }

        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: 600;
            display: inline-block;
        }

        .status-delivered {
            background: rgba(40, 167, 69, 0.1);
            color: var(--success);
            border: 1px solid rgba(40, 167, 69, 0.2);
        }

        .status-processing {
            background: rgba(255, 193, 7, 0.1);
            color: var(--warning);
            border: 1px solid rgba(255, 193, 7, 0.2);
        }

        .status-cancelled {
            background: rgba(220, 53, 69, 0.1);
            color: var(--danger);
            border: 1px solid rgba(220, 53, 69, 0.2);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--gray);
        }

        .empty-state i {
            font-size: 4em;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 1.5em;
            margin-bottom: 10px;
            color: var(--dark);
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

            .user-actions {
                gap: 10px;
            }

            .btn {
                padding: 8px 15px;
                font-size: 14px;
            }

            .page-header h1 {
                font-size: 2.2em;
            }

            .charts-section {
                grid-template-columns: 1fr;
            }

            .chart-card {
                padding: 20px;
            }

            .order-table {
                display: block;
                overflow-x: auto;
            }

            .monthly-chart {
                height: 150px;
            }

            .month-bar-value {
                width: 20px;
            }

            .month-bar-label {
                font-size: 0.7em;
            }
        }

        @media (max-width: 480px) {
            .container {
                padding: 0 15px;
            }

            .navbar {
                padding: 12px 0;
            }

            .logo-text {
                font-size: 20px;
            }

            .page-header h1 {
                font-size: 1.8em;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .stat-card {
                padding: 20px;
            }

            .chart-bar-label {
                width: 80px;
                font-size: 0.8em;
            }

            .chart-bar-value {
                width: 40px;
                font-size: 0.9em;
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
            <div class="page-header-content">
                <h1><i class="fas fa-chart-bar"></i> Order Analytics</h1>
                <p>Track your orders and spending with detailed analytics</p>
            </div>
        </div>
    </section>

    <div class="container">
        <!-- Stats Section -->
        <section class="stats-section">
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-shopping-bag"></i>
                    </div>
                    <div class="stat-value"><?php echo $totalOrders; ?></div>
                    <div class="stat-label">Total Orders</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-value">₱<?php echo number_format($totalSpent, 0); ?></div>
                    <div class="stat-label">Total Spent</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-utensils"></i>
                    </div>
                    <div class="stat-value"><?php echo array_sum($mostOrderedItems); ?></div>
                    <div class="stat-label">Items Ordered</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-truck"></i>
                    </div>
                    <div class="stat-value"><?php echo $orderStatusCount['Delivered']; ?></div>
                    <div class="stat-label">Delivered Orders</div>
                </div>
            </div>
        </section>

        <!-- Charts Section -->
        <section class="charts-section">
            <div class="chart-card">
                <div class="chart-header">
                    <h3 class="chart-title">Most Ordered Items</h3>
                    <i class="fas fa-utensils chart-icon"></i>
                </div>
                <div class="chart-container">
                    <?php 
                    if (!empty($topItems)) {
                        $maxQuantity = max($topItems);
                        foreach ($topItems as $item => $quantity): 
                            $percentage = ($quantity / $maxQuantity) * 100;
                    ?>
                    <div class="chart-bar">
                        <div class="chart-bar-label"><?php echo $item; ?></div>
                        <div class="chart-bar-track">
                            <div class="chart-bar-fill fill-primary" style="width: 0%" data-width="<?php echo $percentage; ?>%"></div>
                        </div>
                        <div class="chart-bar-value"><?php echo $quantity; ?></div>
                    </div>
                    <?php 
                        endforeach; 
                    } else {
                        echo '<div class="empty-state"><i class="fas fa-chart-pie"></i><h3>No orders yet</h3><p>Start ordering to see your favorite items here</p></div>';
                    }
                    ?>
                </div>
            </div>
            
            <div class="chart-card">
                <div class="chart-header">
                    <h3 class="chart-title">Order Status</h3>
                    <i class="fas fa-clipboard-list chart-icon"></i>
                </div>
                <div class="chart-container">
                    <?php 
                    $totalStatus = array_sum($orderStatusCount);
                    if ($totalStatus > 0) {
                        foreach ($orderStatusCount as $status => $count): 
                            if ($count > 0):
                                $percentage = ($count / $totalStatus) * 100;
                                $fillClass = 'fill-' . strtolower($status);
                    ?>
                    <div class="chart-bar">
                        <div class="chart-bar-label"><?php echo $status; ?></div>
                        <div class="chart-bar-track">
                            <div class="chart-bar-fill <?php echo $fillClass; ?>" style="width: 0%" data-width="<?php echo $percentage; ?>%"></div>
                        </div>
                        <div class="chart-bar-value"><?php echo $count; ?></div>
                    </div>
                    <?php 
                            endif;
                        endforeach; 
                    } else {
                        echo '<div class="empty-state"><i class="fas fa-clipboard-list"></i><h3>No order data</h3><p>Your order status will appear here</p></div>';
                    }
                    ?>
                </div>
            </div>
            
            <div class="chart-card">
                <div class="chart-header">
                    <h3 class="chart-title">Monthly Spending</h3>
                    <i class="fas fa-chart-line chart-icon"></i>
                </div>
                <div class="chart-container">
                    <div class="monthly-chart">
                        <?php
                        $maxSpending = max($monthlySpending);
                        foreach ($monthlySpending as $month => $amount):
                            $height = $maxSpending > 0 ? ($amount / $maxSpending) * 100 : 0;
                        ?>
                        <div class="month-bar">
                            <div class="month-bar-value" style="height: 0%" data-height="<?php echo $height; ?>%"></div>
                            <div class="month-bar-label"><?php echo substr($month, 0, 3); ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <div class="chart-card">
                <div class="chart-header">
                    <h3 class="chart-title">Order Value Analysis</h3>
                    <i class="fas fa-chart-pie chart-icon"></i>
                </div>
                <div class="chart-container">
                    <div class="chart-bar">
                        <div class="chart-bar-label">Average Order Value</div>
                        <div class="chart-bar-track">
                            <div class="chart-bar-fill fill-secondary" style="width: 0%" data-width="<?php echo min(($averageOrderValue / 500) * 100, 100); ?>%"></div>
                        </div>
                        <div class="chart-bar-value">₱<?php echo number_format($averageOrderValue, 0); ?></div>
                    </div>
                    <div class="chart-bar">
                        <div class="chart-bar-label">Highest Order Value</div>
                        <div class="chart-bar-track">
                            <div class="chart-bar-fill fill-primary" style="width: 0%" data-width="100%"></div>
                        </div>
                        <div class="chart-bar-value">₱<?php echo $totalOrders > 0 ? max(array_column($_SESSION['orderHistory'], 'total')) : 0; ?></div>
                    </div>
                    <div class="chart-bar">
                        <div class="chart-bar-label">Lowest Order Value</div>
                        <div class="chart-bar-track">
                            <div class="chart-bar-fill fill-warning" style="width: 0%" data-width="<?php echo $totalOrders > 0 ? (min(array_column($_SESSION['orderHistory'], 'total')) / 500) * 100 : 0; ?>%"></div>
                        </div>
                        <div class="chart-bar-value">₱<?php echo $totalOrders > 0 ? min(array_column($_SESSION['orderHistory'], 'total')) : 0; ?></div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Order History Section -->
        <section class="order-history-section">
            <h2 class="section-title">Order History</h2>
            
            <?php if ($totalOrders > 0): ?>
            <div class="order-table-container">
                <table class="order-table">
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Date</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($_SESSION['orderHistory'] as $order): ?>
                        <tr>
                            <td class="order-id"><?php echo $order['id']; ?></td>
                            <td><?php echo $order['date']; ?></td>
                            <td class="order-items">
                                <?php foreach ($order['items'] as $item): ?>
                                <div class="order-item">
                                    <span><?php echo $item['name']; ?></span>
                                    <span><?php echo $item['quantity']; ?>x</span>
                                </div>
                                <?php endforeach; ?>
                            </td>
                            <td>₱<?php echo $order['total']; ?></td>
                            <td>
                                <span class="status-badge status-<?php echo strtolower($order['status']); ?>">
                                    <?php echo $order['status']; ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-shopping-bag"></i>
                <h3>No orders yet</h3>
                <p>Start ordering to see your order history here</p>
                <button class="btn btn-signup" style="margin-top: 20px;" onclick="window.location.href='Menu.php'">
                    <i class="fas fa-utensils"></i> Browse Menu
                </button>
            </div>
            <?php endif; ?>
        </section>
    </div>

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

    <script>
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

        // View cart function - Redirect to Addtocart.php
        function viewCart() {
            window.location.href = 'Addtocart.php';
        }

        // Logout function
        function logout() {
            // Submit form to logout
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'Menu.php';
            form.style.display = 'none';
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'logout';
            form.appendChild(actionInput);
            
            document.body.appendChild(form);
            form.submit();
        }

        // Animate chart bars on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Animate bar charts
            setTimeout(() => {
                const chartBars = document.querySelectorAll('.chart-bar-fill');
                chartBars.forEach(bar => {
                    const width = bar.getAttribute('data-width');
                    bar.style.width = width;
                });
                
                // Animate monthly chart bars
                const monthBars = document.querySelectorAll('.month-bar-value');
                monthBars.forEach(bar => {
                    const height = bar.getAttribute('data-height');
                    bar.style.height = height;
                });
            }, 300);
        });
    </script>
    <?php include 'modals.php'; ?>
</body>
</html> -->