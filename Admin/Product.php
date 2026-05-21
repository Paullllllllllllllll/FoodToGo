<?php
// Dashboard.php
session_start();

// Set page title and user data
$page_title = "FOOD-2-GO! Dashboard";
$user_name = "Sarah Johnson";
$user_role = "Admin";
$user_avatar = "https://randomuser.me/api/portraits/women/45.jpg";

// Navigation items
$nav_items = [
    ['icon' => 'fas fa-tachometer-alt', 'label' => 'Dashboard', 'tab' => 'dashboard', 'active' => true],
    ['icon' => 'fas fa-shopping-cart', 'label' => 'Orders', 'tab' => 'orders', 'active' => false],
    ['icon' => 'fas fa-chart-line', 'label' => 'Sales Analytics', 'tab' => 'analytics', 'active' => false],
    ['icon' => 'fas fa-box', 'label' => 'Products', 'tab' => 'products', 'active' => false],
    ['icon' => 'fas fa-users', 'label' => 'Customers', 'tab' => 'customers', 'active' => false],
    ['icon' => 'fas fa-cog', 'label' => 'Settings', 'tab' => 'settings', 'active' => false]
];

// Stats data
$stats = [
    'sales' => ['value' => '$12,426', 'label' => 'Total Sales', 'icon' => 'fas fa-dollar-sign'],
    'orders' => ['value' => '324', 'label' => 'Orders Received', 'icon' => 'fas fa-shopping-bag'],
    'customers' => ['value' => '1,258', 'label' => 'Total Customers', 'icon' => 'fas fa-users'],
    'products' => ['value' => '42', 'label' => 'Products Available', 'icon' => 'fas fa-pizza-slice']
];

// Recent orders data
$recent_orders = [
    ['id' => '#ORD-7841', 'customer' => 'Michael Brown', 'amount' => '$42.50', 'status' => 'completed'],
    ['id' => '#ORD-7840', 'customer' => 'Jessica Wilson', 'amount' => '$38.75', 'status' => 'pending'],
    ['id' => '#ORD-7839', 'customer' => 'Robert Davis', 'amount' => '$56.20', 'status' => 'completed'],
    ['id' => '#ORD-7838', 'customer' => 'Amanda Taylor', 'amount' => '$29.99', 'status' => 'cancelled'],
    ['id' => '#ORD-7837', 'customer' => 'Christopher Lee', 'amount' => '$67.45', 'status' => 'completed']
];

// Top products data
$top_products = [
    ['name' => 'Pepperoni Pizza', 'category' => 'Pizza', 'price' => '$12.99', 'orders' => 142],
    ['name' => 'Chicken Burger', 'category' => 'Burgers', 'price' => '$8.99', 'orders' => 98],
    ['name' => 'Caesar Salad', 'category' => 'Salads', 'price' => '$7.50', 'orders' => 76],
    ['name' => 'French Fries', 'category' => 'Sides', 'price' => '$3.99', 'orders' => 121],
    ['name' => 'Chocolate Shake', 'category' => 'Beverages', 'price' => '$4.50', 'orders' => 89]
];

// Current date and time
$current_date = date('l, F j, Y');
$current_time = date('h:i A');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        :root {
            --primary: #ff6b35;
            --secondary: #f7931e;
            --dark: #2d2d2d;
            --light: #f8f9fa;
            --success: #28a745;
            --info: #17a2b8;
            --warning: #ffc107;
            --danger: #dc3545;
        }

        body {
            background-color: #f5f5f5;
            color: var(--dark);
        }

        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 250px;
            background: linear-gradient(to bottom, var(--primary), var(--secondary));
            color: white;
            padding: 20px 0;
            transition: all 0.3s;
        }

        .logo {
            display: flex;
            align-items: center;
            padding: 0 20px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .logo i {
            font-size: 28px;
            margin-right: 10px;
        }

        .logo h1 {
            font-size: 22px;
            font-weight: 700;
        }

        .nav-links {
            margin-top: 20px;
        }

        .nav-links li {
            list-style: none;
            padding: 15px 20px;
            display: flex;
            align-items: center;
            cursor: pointer;
            transition: all 0.3s;
        }

        .nav-links li:hover, .nav-links li.active {
            background-color: rgba(255, 255, 255, 0.1);
            border-left: 4px solid white;
        }

        .nav-links li i {
            margin-right: 10px;
            font-size: 18px;
        }

        /* Main Content Styles */
        .main-content {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid #ddd;
        }

        .header h2 {
            color: var(--dark);
            font-weight: 600;
        }

        .user-info {
            display: flex;
            align-items: center;
        }

        .user-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: 10px;
            object-fit: cover;
        }

        /* Tab Content */
        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* Stats Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            transition: transform 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 24px;
        }

        .sales .stat-icon {
            background-color: rgba(255, 107, 53, 0.2);
            color: var(--primary);
        }

        .orders .stat-icon {
            background-color: rgba(40, 167, 69, 0.2);
            color: var(--success);
        }

        .customers .stat-icon {
            background-color: rgba(23, 162, 184, 0.2);
            color: var(--info);
        }

        .products .stat-icon {
            background-color: rgba(255, 193, 7, 0.2);
            color: var(--warning);
        }

        .stat-info h3 {
            font-size: 24px;
            margin-bottom: 5px;
        }

        .stat-info p {
            color: #6c757d;
            font-size: 14px;
        }

        /* Charts Section */
        .charts-container {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        .chart-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .chart-header h3 {
            font-size: 18px;
            font-weight: 600;
        }

        .chart-actions select {
            padding: 5px 10px;
            border-radius: 5px;
            border: 1px solid #ddd;
        }

        /* Tables Section */
        .tables-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .table-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .table-header h3 {
            font-size: 18px;
            font-weight: 600;
        }

        .table-header a {
            color: var(--primary);
            text-decoration: none;
            font-size: 14px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        table th, table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }

        table th {
            font-weight: 600;
            color: #6c757d;
            font-size: 14px;
        }

        .status {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status.completed {
            background-color: rgba(40, 167, 69, 0.2);
            color: var(--success);
        }

        .status.pending {
            background-color: rgba(255, 193, 7, 0.2);
            color: var(--warning);
        }

        .status.cancelled {
            background-color: rgba(220, 53, 69, 0.2);
            color: var(--danger);
        }

        /* PRODUCTS TAB STYLES */
        .add-product-btn {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
            transition: background-color 0.3s;
        }

        .add-product-btn:hover {
            background-color: #e55a2b;
        }

        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .product-card {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s;
        }

        .product-card:hover {
            transform: translateY(-5px);
        }

        .product-image {
            height: 140px;
            background-color: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #6c757d;
            font-size: 40px;
        }

        .product-info {
            padding: 15px;
        }

        .product-name {
            font-weight: 600;
            margin-bottom: 5px;
        }

        .product-category {
            color: #6c757d;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .product-price {
            font-weight: 600;
            color: var(--primary);
            font-size: 18px;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            border-radius: 10px;
            width: 500px;
            max-width: 90%;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }

        .modal-header h3 {
            color: var(--dark);
            font-weight: 600;
        }

        .close-btn {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #6c757d;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--dark);
        }

        .form-control {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 500;
            transition: all 0.3s;
        }

        .btn-primary {
            background-color: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background-color: #e55a2b;
        }

        .btn-secondary {
            background-color: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background-color: #5a6268;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .charts-container {
                grid-template-columns: 1fr;
            }
            
            .tables-container {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .dashboard-container {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                height: auto;
            }
            
            .nav-links {
                display: flex;
                overflow-x: auto;
            }
            
            .nav-links li {
                flex: 0 0 auto;
                border-left: none;
                border-bottom: 4px solid transparent;
            }
            
            .nav-links li:hover, .nav-links li.active {
                border-left: none;
                border-bottom: 4px solid white;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="logo">
                <i class="fas fa-utensils"></i>
                <h1>FOOD-2-GO!</h1>
            </div>
            <ul class="nav-links">
                <?php foreach ($nav_items as $item): ?>
                    <li class="<?php echo $item['active'] ? 'active' : ''; ?>" data-tab="<?php echo $item['tab']; ?>">
                        <i class="<?php echo $item['icon']; ?>"></i> 
                        <?php echo htmlspecialchars($item['label']); ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Dashboard Header -->
            <div class="header">
                <div>
                    <h2 id="pageTitle">Dashboard Overview</h2>
                    <div style="color: #6c757d; font-size: 14px; margin-top: 5px;">
                        <?php echo $current_date; ?> | <?php echo $current_time; ?>
                    </div>
                </div>
                <div class="user-info">
                    <img src="<?php echo htmlspecialchars($user_avatar); ?>" alt="User">
                    <div>
                        <h4><?php echo htmlspecialchars($user_name); ?></h4>
                        <p><?php echo htmlspecialchars($user_role); ?></p>
                    </div>
                </div>
            </div>

            <!-- DASHBOARD TAB -->
            <div id="dashboard" class="tab-content active">
                <!-- Stats Cards -->
                <div class="stats-container">
                    <?php foreach ($stats as $key => $stat): ?>
                        <div class="stat-card <?php echo $key; ?>">
                            <div class="stat-icon">
                                <i class="<?php echo $stat['icon']; ?>"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo htmlspecialchars($stat['value']); ?></h3>
                                <p><?php echo htmlspecialchars($stat['label']); ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Charts Section -->
                <div class="charts-container">
                    <div class="chart-card">
                        <div class="chart-header">
                            <h3>Sales Overview</h3>
                            <div class="chart-actions">
                                <select>
                                    <option>Last 7 Days</option>
                                    <option>Last 30 Days</option>
                                    <option>Last 3 Months</option>
                                </select>
                            </div>
                        </div>
                        <canvas id="salesChart"></canvas>
                    </div>
                    <div class="chart-card">
                        <div class="chart-header">
                            <h3>Revenue Sources</h3>
                        </div>
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>

                <!-- Tables Section -->
                <div class="tables-container">
                    <div class="table-card">
                        <div class="table-header">
                            <h3>Recent Orders</h3>
                            <a href="#">View All</a>
                        </div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Order ID</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_orders as $order): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($order['id']); ?></td>
                                        <td><?php echo htmlspecialchars($order['customer']); ?></td>
                                        <td><?php echo htmlspecialchars($order['amount']); ?></td>
                                        <td>
                                            <span class="status <?php echo $order['status']; ?>">
                                                <?php echo ucfirst($order['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="table-card">
                        <div class="table-header">
                            <h3>Top Products</h3>
                            <a href="#">View All</a>
                        </div>
                        <table>
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Category</th>
                                    <th>Price</th>
                                    <th>Orders</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top_products as $product): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($product['name']); ?></td>
                                        <td><?php echo htmlspecialchars($product['category']); ?></td>
                                        <td><?php echo htmlspecialchars($product['price']); ?></td>
                                        <td><?php echo htmlspecialchars($product['orders']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- PRODUCTS TAB -->
            <div id="products" class="tab-content">
                <div class="header">
                    <h2>Product Management</h2>
                </div>

                <!-- Add Product Button -->
                <button class="add-product-btn" id="openModalBtn">
                    <i class="fas fa-plus"></i> Add New Product
                </button>

                <!-- Product Grid -->
                <div class="products-grid">
                    <?php
                    $sample_products = [
                        ['name' => 'Pepperoni Pizza', 'category' => 'Pizza', 'price' => '$12.99', 'icon' => 'fas fa-pizza-slice'],
                        ['name' => 'Chicken Burger', 'category' => 'Burgers', 'price' => '$8.99', 'icon' => 'fas fa-hamburger'],
                        ['name' => 'Caesar Salad', 'category' => 'Salads', 'price' => '$7.50', 'icon' => 'fas fa-leaf'],
                        ['name' => 'Chocolate Shake', 'category' => 'Beverages', 'price' => '$4.50', 'icon' => 'fas fa-wine-glass-alt']
                    ];
                    
                    foreach ($sample_products as $product):
                    ?>
                    <div class="product-card">
                        <div class="product-image">
                            <i class="<?php echo $product['icon']; ?>"></i>
                        </div>
                        <div class="product-info">
                            <div class="product-name"><?php echo htmlspecialchars($product['name']); ?></div>
                            <div class="product-category"><?php echo htmlspecialchars($product['category']); ?></div>
                            <div class="product-price"><?php echo htmlspecialchars($product['price']); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Other Tabs (Orders, Analytics, Customers, Settings) -->
            <div id="orders" class="tab-content">
                <div class="header">
                    <h2>Order Management</h2>
                </div>
                <div class="table-card">
                    <table>
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Customer</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_orders as $order): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($order['id']); ?></td>
                                <td><?php echo htmlspecialchars($order['customer']); ?></td>
                                <td><?php echo htmlspecialchars($order['amount']); ?></td>
                                <td><span class="status <?php echo $order['status']; ?>"><?php echo ucfirst($order['status']); ?></span></td>
                                <td><?php echo date('Y-m-d'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div id="analytics" class="tab-content">
                <div class="header">
                    <h2>Sales Analytics</h2>
                </div>
                <div class="chart-card">
                    <h3>Monthly Performance</h3>
                    <p>Analytics charts and reports will be displayed here.</p>
                </div>
            </div>

            <div id="customers" class="tab-content">
                <div class="header">
                    <h2>Customer Management</h2>
                </div>
                <div class="table-card">
                    <table>
                        <thead>
                            <tr>
                                <th>Customer ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Orders</th>
                                <th>Total Spent</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>#CUST-001</td>
                                <td>Michael Brown</td>
                                <td>michael@email.com</td>
                                <td>15</td>
                                <td>$450.25</td>
                            </tr>
                            <tr>
                                <td>#CUST-002</td>
                                <td>Jessica Wilson</td>
                                <td>jessica@email.com</td>
                                <td>8</td>
                                <td>$289.50</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div id="settings" class="tab-content">
                <div class="header">
                    <h2>Settings</h2>
                </div>
                <div class="table-card">
                    <h3>System Settings</h3>
                    <p>Configuration options and system settings will be displayed here.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Product Modal -->
    <div class="modal" id="addProductModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add New Product</h3>
                <button class="close-btn" id="closeModalBtn">&times;</button>
            </div>
            <form id="productForm">
                <div class="form-group">
                    <label for="productName">Product Name</label>
                    <input type="text" id="productName" class="form-control" placeholder="Enter product name" required>
                </div>
                <div class="form-group">
                    <label for="productCategory">Category</label>
                    <select id="productCategory" class="form-control" required>
                        <option value="">Select a category</option>
                        <option value="Pizza">Pizza</option>
                        <option value="Burgers">Burgers</option>
                        <option value="Salads">Salads</option>
                        <option value="Sides">Sides</option>
                        <option value="Beverages">Beverages</option>
                        <option value="Desserts">Desserts</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="productPrice">Price ($)</label>
                    <input type="number" id="productPrice" class="form-control" placeholder="Enter price" min="0" step="0.01" required>
                </div>
                <div class="form-group">
                    <label for="productDescription">Description</label>
                    <textarea id="productDescription" class="form-control" placeholder="Enter product description" rows="3"></textarea>
                </div>
                <div class="form-group">
                    <label for="productImage">Product Image</label>
                    <input type="file" id="productImage" class="form-control" accept="image/*">
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" id="cancelBtn">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Product</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Tab Navigation
        function switchTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all nav items
            document.querySelectorAll('.nav-links li').forEach(item => {
                item.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById(tabName).classList.add('active');
            
            // Add active class to clicked nav item
            document.querySelector(`[data-tab="${tabName}"]`).classList.add('active');
            
            // Update page title
            const titles = {
                'dashboard': 'Dashboard Overview',
                'orders': 'Order Management',
                'analytics': 'Sales Analytics',
                'products': 'Product Management',
                'customers': 'Customer Management',
                'settings': 'Settings'
            };
            document.getElementById('pageTitle').textContent = titles[tabName];
        }

        // Add event listeners to ALL nav items
        document.querySelectorAll('.nav-links li').forEach(item => {
            item.addEventListener('click', function() {
                const tabName = this.getAttribute('data-tab');
                switchTab(tabName);
            });
        });

        // Sales Chart
        const salesCtx = document.getElementById('salesChart').getContext('2d');
        const salesChart = new Chart(salesCtx, {
            type: 'line',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'Sales ($)',
                    data: [1200, 1900, 1500, 2200, 1800, 2500, 2000],
                    borderColor: '#ff6b35',
                    backgroundColor: 'rgba(255, 107, 53, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            drawBorder: false
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });

        // Revenue Chart
        const revenueCtx = document.getElementById('revenueChart').getContext('2d');
        const revenueChart = new Chart(revenueCtx, {
            type: 'doughnut',
            data: {
                labels: ['Pizza', 'Burgers', 'Salads', 'Sides', 'Beverages'],
                datasets: [{
                    data: [35, 25, 15, 15, 10],
                    backgroundColor: [
                        '#ff6b35',
                        '#f7931e',
                        '#28a745',
                        '#17a2b8',
                        '#ffc107'
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });

        // Modal functionality
        const modal = document.getElementById('addProductModal');
        const openModalBtn = document.getElementById('openModalBtn');
        const closeModalBtn = document.getElementById('closeModalBtn');
        const cancelBtn = document.getElementById('cancelBtn');
        const productForm = document.getElementById('productForm');

        openModalBtn.addEventListener('click', () => {
            modal.style.display = 'flex';
        });

        closeModalBtn.addEventListener('click', () => {
            modal.style.display = 'none';
        });

        cancelBtn.addEventListener('click', () => {
            modal.style.display = 'none';
        });

        window.addEventListener('click', (e) => {
            if (e.target === modal) {
                modal.style.display = 'none';
            }
        });

        // Form submission
        productForm.addEventListener('submit', (e) => {
            e.preventDefault();
            
            // Get form values
            const name = document.getElementById('productName').value;
            const category = document.getElementById('productCategory').value;
            const price = document.getElementById('productPrice').value;
            const description = document.getElementById('productDescription').value;
            
            // Create new product card
            const productsGrid = document.querySelector('.products-grid');
            const newProductCard = document.createElement('div');
            newProductCard.className = 'product-card';
            
            // Determine icon based on category
            let iconClass = 'fas fa-utensils'; // default
            if (category === 'Pizza') iconClass = 'fas fa-pizza-slice';
            else if (category === 'Burgers') iconClass = 'fas fa-hamburger';
            else if (category === 'Salads') iconClass = 'fas fa-leaf';
            else if (category === 'Sides') iconClass = 'fas fa-french-fries';
            else if (category === 'Beverages') iconClass = 'fas fa-wine-glass-alt';
            else if (category === 'Desserts') iconClass = 'fas fa-ice-cream';
            
            newProductCard.innerHTML = `
                <div class="product-image">
                    <i class="${iconClass}"></i>
                </div>
                <div class="product-info">
                    <div class="product-name">${name}</div>
                    <div class="product-category">${category}</div>
                    <div class="product-price">$${parseFloat(price).toFixed(2)}</div>
                </div>
            `;
            
            // Add to the beginning of the grid
            productsGrid.prepend(newProductCard);
            
            // Update product count
            const productCountElement = document.querySelector('.products .stat-info h3');
            productCountElement.textContent = parseInt(productCountElement.textContent) + 1;
            
            // Reset form and close modal
            productForm.reset();
            modal.style.display = 'none';
            
            // Show success message
            alert('Product added successfully to the customer menu!');
        });
    </script>
</body>
</html>