<?php
// Checkout.php - Checkout Page with Customer Information, Shipping, and Payment
session_start();

// Database configuration
$host = 'localhost';
$dbname = 'foodtogo';
$username = 'root';
$password = '';

// PayMongo configuration
$PAYMONGO_SECRET_KEY = 'YOUR_API_KEY';

// Create database connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Ensure items_sold column exists in menu_items table
    try {
        $checkColumn = $pdo->query("SELECT items_sold FROM menu_items LIMIT 1");
    } catch (PDOException $e) {
        // Column doesn't exist, add it
        $pdo->exec("ALTER TABLE menu_items ADD COLUMN items_sold INT(11) DEFAULT 0 AFTER stocks");
    }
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
            case 'place_order':
                processOrder($pdo);
                break;
            case 'logout':
                logout();
                break;
        }
    }
}

function processOrder($pdo) {
    global $PAYMONGO_SECRET_KEY;
    
    // Validate required fields
    $requiredFields = ['first_name', 'last_name', 'email', 'phone', 'address'];
    
    foreach ($requiredFields as $field) {
        if (empty($_POST[$field])) {
            $_SESSION['checkout_error'] = "Please fill in all required fields.";
            return;
        }
    }
    
    // Validate email format
    if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
        $_SESSION['checkout_error'] = "Please enter a valid email address.";
        return;
    }
    
    // Validate phone number
    $phone = preg_replace('/\D/', '', $_POST['phone']);
    if (strlen($phone) < 10 || strlen($phone) > 11) {
        $_SESSION['checkout_error'] = "Please enter a valid Philippine phone number (10-11 digits).";
        return;
    }
    
    // Check if cart is empty
    if (empty($_SESSION['cart'])) {
        $_SESSION['checkout_error'] = "Your cart is empty. Please add items before checking out.";
        return;
    }
    
    $paymentMethod = strtolower(trim($_POST['payment_method'] ?? ''));
    
    if ($paymentMethod === 'cod') {
        processCODOrder($pdo);
        return;
    }
    
    if ($paymentMethod === 'paymongo') {
        processPayMongoOrder($pdo, $PAYMONGO_SECRET_KEY);
        return;
    }
}

function processCODOrder($pdo) {
    try {
        $pdo->beginTransaction();
        
        // Calculate order total
        $subtotal = 0;
        foreach ($_SESSION['cart'] as $item) {
            $subtotal += $item['price'] * $item['quantity'];
        }
        
        $deliveryFee = 0;
        $totalAmount = $subtotal + $deliveryFee;
        
        // Prepare order data
        $userId = $_SESSION['currentUser']['id'] ?? null;
        $firstName = $_POST['first_name'];
        $lastName = $_POST['last_name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $address = $_POST['address'];
        $latitude = isset($_POST['latitude']) && !empty($_POST['latitude']) ? $_POST['latitude'] : null;
        $longitude = isset($_POST['longitude']) && !empty($_POST['longitude']) ? $_POST['longitude'] : null;
        $paymentMethod = 'cod';
        $customerNotes = $_POST['customer_notes'] ?? '';
        
        // Append coordinates to address if available
        if ($latitude && $longitude) {
            $address .= " (Coordinates: {$latitude}, {$longitude})";
        }
        
        // Create order items string
        $orderItemsDetails = [];
        foreach ($_SESSION['cart'] as $item) {
            $orderItemsDetails[] = $item['name'] . ' x' . $item['quantity'] . ' ₱' . number_format($item['price'] * $item['quantity'], 2);
        }
        $orderItemsString = implode(', ', $orderItemsDetails);
        
        // Insert order into database
        $sql = "INSERT INTO orders (user_id, first_name, last_name, email, phone, delivery_address, total_amount, status, order_date, payment_method, payment_status, customer_notes, order_items) 
                VALUES (:user_id, :first_name, :last_name, :email, :phone, :delivery_address, :total_amount, :status, NOW(), :payment_method, :payment_status, :customer_notes, :order_items)";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':first_name' => $firstName,
            ':last_name' => $lastName,
            ':email' => $email,
            ':phone' => $phone,
            ':delivery_address' => $address,
            ':total_amount' => $totalAmount,
            ':status' => 'pending',
            ':payment_method' => $paymentMethod,
            ':payment_status' => 'pending',
            ':customer_notes' => $customerNotes,
            ':order_items' => $orderItemsString
        ]);

        $orderId = $pdo->lastInsertId();
        
        // Create delivery record
        $delivery_sql = "INSERT INTO deliveries (order_id, delivery_address, status) VALUES (:order_id, :delivery_address, 'Pending')";
        $delivery_stmt = $pdo->prepare($delivery_sql);
        $delivery_stmt->execute([':order_id' => $orderId, ':delivery_address' => $address]);

        // Update stock quantities and items_sold
        // Debug: Log cart contents
        error_log("DEBUG: Cart contents: " . print_r($_SESSION['cart'], true));
        
        foreach ($_SESSION['cart'] as $item) {
            // Handle different cart structures (from Menu.php vs PreviewMenu.php)
            $itemName = isset($item['name']) ? trim($item['name']) : '';
            $quantity = isset($item['quantity']) ? intval($item['quantity']) : 0;
            
            // If name is empty, try to get from database using ID
            if (empty($itemName) && isset($item['id'])) {
                $getIdQuery = $pdo->prepare("SELECT name FROM menu_items WHERE id = ? LIMIT 1");
                $getIdQuery->execute([$item['id']]);
                $idResult = $getIdQuery->fetch(PDO::FETCH_ASSOC);
                if ($idResult) {
                    $itemName = trim($idResult['name']);
                }
            }
            
            if (empty($itemName) || $quantity <= 0) {
                error_log("ERROR: Invalid cart item - " . print_r($item, true));
                continue;
            }
            
            error_log("DEBUG: Processing item: name='$itemName', quantity=$quantity");
            
            // First verify the item exists in database - try exact match first
            $checkItem = $pdo->prepare("SELECT id, name, stocks, items_sold FROM menu_items WHERE name = ? LIMIT 1");
            $checkItem->execute([$itemName]);
            $itemData = $checkItem->fetch(PDO::FETCH_ASSOC);
            
            // If not found, try case-insensitive search
            if (!$itemData) {
                $checkItem2 = $pdo->prepare("SELECT id, name, stocks, items_sold FROM menu_items WHERE LOWER(name) = LOWER(?) LIMIT 1");
                $checkItem2->execute([$itemName]);
                $itemData = $checkItem2->fetch(PDO::FETCH_ASSOC);
            }
            
            if (!$itemData) {
                error_log("ERROR: Item '$itemName' not found in database. Available items check...");
                // Debug: List some items to see what's in database
                $debugQuery = $pdo->query("SELECT name FROM menu_items LIMIT 5");
                $debugItems = $debugQuery->fetchAll(PDO::FETCH_COLUMN);
                error_log("DEBUG: Sample items in database: " . implode(", ", $debugItems));
                continue;
            }
            
            // Use the actual database name (in case of case mismatch)
            $dbItemName = $itemData['name'];
            $currentStock = intval($itemData['stocks']);
            $currentSold = intval($itemData['items_sold'] ?? 0);
            
            error_log("DEBUG: Found item in DB - name='$dbItemName', stock=$currentStock, sold=$currentSold");
            
            // Check if stock is sufficient
            if ($currentStock < $quantity) {
                error_log("ERROR: Insufficient stock for '$dbItemName'. Available: $currentStock, Requested: $quantity");
                throw new Exception("Insufficient stock for {$dbItemName}. Available: {$currentStock}, Requested: {$quantity}");
            }
            
            // Update stock (decrease) - bumababa ang stock kapag nag-checkout
            $update_stock = $pdo->prepare("UPDATE menu_items SET stocks = stocks - ? WHERE id = ?");
            $update_stock->execute([$quantity, $itemData['id']]);
            $stockAffected = $update_stock->rowCount();
            
            if ($stockAffected === 0) {
                error_log("ERROR: Failed to update stock for '$dbItemName' (ID: {$itemData['id']})");
                throw new Exception("Failed to update stock for {$dbItemName}");
            }
            
            // Update items_sold (increase) - automatically increase sold count by quantity purchased
            $update_sold = $pdo->prepare("UPDATE menu_items SET items_sold = COALESCE(items_sold, 0) + ? WHERE id = ?");
            $update_sold->execute([$quantity, $itemData['id']]);
            $soldAffected = $update_sold->rowCount();
            
            if ($soldAffected === 0) {
                error_log("ERROR: Failed to update items_sold for '$dbItemName' (ID: {$itemData['id']})");
                throw new Exception("Failed to update items_sold for {$dbItemName}");
            }
            
            // Verify the update was successful
            $verifyQuery = $pdo->prepare("SELECT stocks, items_sold FROM menu_items WHERE id = ? LIMIT 1");
            $verifyQuery->execute([$itemData['id']]);
            $verifyData = $verifyQuery->fetch(PDO::FETCH_ASSOC);
            $newStock = intval($verifyData['stocks']);
            $newSoldCount = intval($verifyData['items_sold']);
            
            // Verify stock actually decreased
            if ($newStock >= $currentStock) {
                error_log("ERROR: Stock did not decrease for '$dbItemName'. Expected: " . ($currentStock - $quantity) . ", Got: $newStock");
                throw new Exception("Stock update verification failed for {$dbItemName}");
            }
            
            // Log success with verification
            error_log("SUCCESS: Updated '$dbItemName' (ID: {$itemData['id']}) - Stock: $currentStock -> $newStock (-$quantity), Sold: $currentSold -> $newSoldCount (+$quantity)");
        }

        $pdo->commit();
        
        // Clear cart after successful order
        $_SESSION['cart'] = [];
        
        // Store order info for success page
        $_SESSION['last_order_id'] = $orderId;
        $_SESSION['order_total'] = $totalAmount;
        $_SESSION['order_success_message'] = true; // Set success flag
        
        // Redirect to success page
        header("Location: order_success.php");
        exit();
        
    } catch (Exception $e) {
        $pdo->rollback();
        $_SESSION['checkout_error'] = "Failed to process order: " . $e->getMessage();
        error_log("COD Order Processing Error: " . $e->getMessage());
    }
}

function processPayMongoOrder($pdo, $secretKey) {
    try {
        $pdo->beginTransaction();
        
        // Calculate order total (same as order summary)
        $subtotal = 0;
        foreach ($_SESSION['cart'] as $item) {
            $subtotal += $item['price'] * $item['quantity'];
        }

        $deliveryFee = 0; // Free delivery
        $totalAmount = $subtotal + $deliveryFee; // Match order summary total
        $totalAmountCentavos = (int) round($totalAmount * 100);

        // Prepare order data
        $userId = $_SESSION['currentUser']['id'] ?? null;
        $firstName = $_POST['first_name'];
        $lastName = $_POST['last_name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $address = $_POST['address'];
        $latitude = isset($_POST['latitude']) && !empty($_POST['latitude']) ? $_POST['latitude'] : null;
        $longitude = isset($_POST['longitude']) && !empty($_POST['longitude']) ? $_POST['longitude'] : null;
        $paymentMethod = 'paymongo'; // Ensure lowercase for consistency
        $customerNotes = $_POST['customer_notes'] ?? '';
        
        // Append coordinates to address if available
        if ($latitude && $longitude) {
            $address .= " (Coordinates: {$latitude}, {$longitude})";
        }

        // Create order items string
        $orderItemsDetails = [];
        foreach ($_SESSION['cart'] as $item) {
            $orderItemsDetails[] = $item['name'] . ' x' . $item['quantity'] . ' ₱' . number_format($item['price'] * $item['quantity'], 2);
        }
        $orderItemsString = implode(', ', $orderItemsDetails);

        // Insert order into database with 'pending' status and 'paymongo' payment method
        $sql = "INSERT INTO orders (user_id, first_name, last_name, email, phone, delivery_address, total_amount, status, order_date, payment_method, payment_status, customer_notes, order_items) 
                VALUES (:user_id, :first_name, :last_name, :email, :phone, :delivery_address, :total_amount, :status, NOW(), :payment_method, :payment_status, :customer_notes, :order_items)";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':first_name' => $firstName,
            ':last_name' => $lastName,
            ':email' => $email,
            ':phone' => $phone,
            ':delivery_address' => $address,
            ':total_amount' => $totalAmount,
            ':status' => 'pending', // Set status to 'pending' for PayMongo orders
            ':payment_method' => 'paymongo', // Ensure payment method is exactly 'paymongo'
            ':payment_status' => 'paid',
            ':customer_notes' => $customerNotes,
            ':order_items' => $orderItemsString
        ]);

        $orderId = $pdo->lastInsertId();

        // Create delivery record
        $delivery_sql = "INSERT INTO deliveries (order_id, delivery_address, status) VALUES (:order_id, :delivery_address, 'Pending')";
        $delivery_stmt = $pdo->prepare($delivery_sql);
        $delivery_stmt->execute([':order_id' => $orderId, ':delivery_address' => $address]);

        // Update stock quantities and items_sold (count products bought)
        error_log("DEBUG: PayMongo Cart contents: " . print_r($_SESSION['cart'], true));
        
        foreach ($_SESSION['cart'] as $item) {
            // Handle different cart structures (from Menu.php vs PreviewMenu.php)
            $itemName = isset($item['name']) ? trim($item['name']) : '';
            $quantity = isset($item['quantity']) ? intval($item['quantity']) : 0;
            
            // If name is empty, try to get from database using ID
            if (empty($itemName) && isset($item['id'])) {
                $getIdQuery = $pdo->prepare("SELECT name FROM menu_items WHERE id = ? LIMIT 1");
                $getIdQuery->execute([$item['id']]);
                $idResult = $getIdQuery->fetch(PDO::FETCH_ASSOC);
                if ($idResult) {
                    $itemName = trim($idResult['name']);
                }
            }
            
            if (empty($itemName) || $quantity <= 0) {
                error_log("ERROR: Invalid cart item - " . print_r($item, true));
                continue;
            }
            
            error_log("DEBUG: Processing PayMongo item: name='$itemName', quantity=$quantity");
            
            // First verify the item exists in database - try exact match first
            $checkItem = $pdo->prepare("SELECT id, name, stocks, items_sold FROM menu_items WHERE name = ? LIMIT 1");
            $checkItem->execute([$itemName]);
            $itemData = $checkItem->fetch(PDO::FETCH_ASSOC);
            
            // If not found, try case-insensitive search
            if (!$itemData) {
                $checkItem2 = $pdo->prepare("SELECT id, name, stocks, items_sold FROM menu_items WHERE LOWER(name) = LOWER(?) LIMIT 1");
                $checkItem2->execute([$itemName]);
                $itemData = $checkItem2->fetch(PDO::FETCH_ASSOC);
            }
            
            if (!$itemData) {
                error_log("ERROR: Item '$itemName' not found in database. Available items check...");
                // Debug: List some items to see what's in database
                $debugQuery = $pdo->query("SELECT name FROM menu_items LIMIT 5");
                $debugItems = $debugQuery->fetchAll(PDO::FETCH_COLUMN);
                error_log("DEBUG: Sample items in database: " . implode(", ", $debugItems));
                continue;
            }
            
            // Use the actual database name (in case of case mismatch)
            $dbItemName = $itemData['name'];
            $currentStock = intval($itemData['stocks']);
            $currentSold = intval($itemData['items_sold'] ?? 0);
            
            error_log("DEBUG: Found PayMongo item in DB - name='$dbItemName', stock=$currentStock, sold=$currentSold");
            
            // Check if stock is sufficient
            if ($currentStock < $quantity) {
                error_log("ERROR: Insufficient stock for '$dbItemName'. Available: $currentStock, Requested: $quantity");
                throw new Exception("Insufficient stock for {$dbItemName}. Available: {$currentStock}, Requested: {$quantity}");
            }
            
            // Update stock (decrease) - bumababa ang stock kapag nag-checkout
            $update_stock = $pdo->prepare("UPDATE menu_items SET stocks = stocks - ? WHERE id = ?");
            $update_stock->execute([$quantity, $itemData['id']]);
            $stockAffected = $update_stock->rowCount();
            
            if ($stockAffected === 0) {
                error_log("ERROR: Failed to update stock for '$dbItemName' (ID: {$itemData['id']})");
                throw new Exception("Failed to update stock for {$dbItemName}");
            }
            
            // Update items_sold (increase) - automatically increase sold count by quantity purchased
            $update_sold = $pdo->prepare("UPDATE menu_items SET items_sold = COALESCE(items_sold, 0) + ? WHERE id = ?");
            $update_sold->execute([$quantity, $itemData['id']]);
            $soldAffected = $update_sold->rowCount();
            
            if ($soldAffected === 0) {
                error_log("ERROR: Failed to update items_sold for '$dbItemName' (ID: {$itemData['id']})");
                throw new Exception("Failed to update items_sold for {$dbItemName}");
            }
            
            // Verify the update was successful
            $verifyQuery = $pdo->prepare("SELECT stocks, items_sold FROM menu_items WHERE id = ? LIMIT 1");
            $verifyQuery->execute([$itemData['id']]);
            $verifyData = $verifyQuery->fetch(PDO::FETCH_ASSOC);
            $newStock = intval($verifyData['stocks']);
            $newSoldCount = intval($verifyData['items_sold']);
            
            // Verify stock actually decreased
            if ($newStock >= $currentStock) {
                error_log("ERROR: Stock did not decrease for PayMongo '$dbItemName'. Expected: " . ($currentStock - $quantity) . ", Got: $newStock");
                throw new Exception("Stock update verification failed for {$dbItemName}");
            }
            
            // Log success with verification
            error_log("SUCCESS: Updated PayMongo '$dbItemName' (ID: {$itemData['id']}) - Stock: $currentStock -> $newStock (-$quantity), Sold: $currentSold -> $newSoldCount (+$quantity)");
        }

        $pdo->commit();

        // Create PayMongo Checkout Session
        $description = "Order #{$orderId} - FOOD-2-GO";
        
        // Build line items from cart with individual product quantities
        $lineItems = [];
        foreach ($_SESSION['cart'] as $item) {
            $itemName = isset($item['name']) ? trim($item['name']) : 'Unknown Item';
            $itemPrice = isset($item['price']) ? floatval($item['price']) : 0;
            $itemQuantity = isset($item['quantity']) ? intval($item['quantity']) : 1;
            
            // Price per unit in centavos
            $itemPriceCentavos = (int) round($itemPrice * 100);
            
            $lineItems[] = [
                'amount' => $itemPriceCentavos,
                'currency' => 'PHP',
                'name' => $itemName,
                'quantity' => $itemQuantity
            ];
        }
        
        $data = [
            'data' => [
                'attributes' => [
                    'send_email_receipt' => false,
                    'show_description' => true,
                    'show_line_items' => true,
                    'cancel_url' => 'http://localhost/Project%20Po/Customer/Addtocart.php',
                    'success_url' => 'http://localhost/Project%20Po/Customer/order_success.php',
                    'payment_method_types' => ['gcash', 'grab_pay', 'card'],
                    'description' => $description,
                    'line_items' => $lineItems,
                    'metadata' => [
                        'order_id' => $orderId,
                        'customer_email' => $email
                    ]
                ]
            ]
        ];

        $ch = curl_init('https://api.paymongo.com/v1/checkout_sessions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Basic ' . base64_encode($secretKey . ':'),
                'Content-Type: application/json',
            ],
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_TIMEOUT => 30,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new Exception("Payment gateway error: " . $curlErr);
        }

        $result = json_decode($response, true);

        if (isset($result['errors'])) {
            $errorDetails = $result['errors'][0]['detail'] ?? 'Unknown error';
            throw new Exception("PayMongo Error: " . $errorDetails);
        }

        if (isset($result['data']['attributes']['checkout_url'])) {
            $checkoutUrl = $result['data']['attributes']['checkout_url'];

            // Store order info in session BEFORE clearing cart
            $_SESSION['pending_paymongo_order'] = $orderId;
            // Save cart to session for order_success.php (before it gets cleared)
            $_SESSION['pending_paymongo_cart'] = $_SESSION['cart'];
            // Also store order total
            $_SESSION['order_total'] = $totalAmount;

            // DO NOT clear cart yet - wait until payment is confirmed in order_success.php
            // The cart will be cleared in order_success.php after payment confirmation

            // Redirect to PayMongo checkout
            header("Location: " . $checkoutUrl);
            exit();
        } else {
            throw new Exception("Failed to create payment session.");
        }

    } catch (Exception $e) {
        $pdo->rollback();
        $_SESSION['checkout_error'] = "Failed to process payment: " . $e->getMessage();
        error_log("PayMongo Order Processing Error: " . $e->getMessage());
    }
}

function logout() {
    $_SESSION['currentUser'] = null;
    header('Location: Menu.php');
    exit;
}

// Calculate cart totals
$cartCount = 0;
$subtotal = 0;
$deliveryFee = 0; // Free delivery

if (isset($_SESSION['cart']) && !empty($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cartCount += $item['quantity'];
        $subtotal += $item['price'] * $item['quantity'];
    }
}

$total = $subtotal + $deliveryFee;

// Initialize user data variables
$userFirstName = isset($_SESSION['currentUser']['first_name']) ? $_SESSION['currentUser']['first_name'] : '';
$userLastName = isset($_SESSION['currentUser']['last_name']) ? $_SESSION['currentUser']['last_name'] : '';
$userEmail = isset($_SESSION['currentUser']['email']) ? $_SESSION['currentUser']['email'] : '';
$userAddress = isset($_SESSION['currentUser']['address']) ? $_SESSION['currentUser']['address'] : '';
$userPhone = isset($_SESSION['currentUser']['phone']) ? $_SESSION['currentUser']['phone'] : '';
$userFullname = isset($_SESSION['currentUser']['fullname']) ? $_SESSION['currentUser']['fullname'] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - FOOD-2-GO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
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
            font-family: 'Poppins', sans-serif;
            background-color: #f5f7fa;
            color: var(--dark);
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header Styles */
        .header {
            background: white;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem 0;
        }

        .logo {
            display: flex;
            align-items: center;
            text-decoration: none;
            color: var(--dark);
            font-weight: 600;
            font-size: 1.5rem;
        }

        .logo-icon {
            color: var(--primary);
            margin-right: 0.5rem;
            font-size: 1.8rem;
        }

        .logo-text span {
            color: var(--primary);
        }

        .nav-menu {
            display: flex;
            list-style: none;
            gap: 2rem;
        }

        .nav-link {
            text-decoration: none;
            color: var(--dark);
            font-weight: 500;
            transition: var(--transition);
        }

        .nav-link:hover {
            color: var(--primary);
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .cart-icon {
            position: relative;
            cursor: pointer;
            font-size: 1.3rem;
            color: var(--dark);
        }

        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .user-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn {
            padding: 0.5rem 1rem;
            border-radius: var(--radius);
            border: none;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            font-family: inherit;
        }

        .btn-login {
            background: transparent;
            color: var(--dark);
            border: 1px solid var(--gray-light);
        }

        .btn-signup {
            background: var(--primary);
            color: white;
        }

        .profile-dropdown {
            position: relative;
        }

        .profile-btn {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: none;
            border: none;
            cursor: pointer;
            font-family: inherit;
            color: var(--dark);
            font-weight: 500;
        }

        .dropdown-content {
            display: none;
            position: absolute;
            right: 0;
            top: 100%;
            background: white;
            min-width: 200px;
            box-shadow: var(--shadow-lg);
            border-radius: var(--radius);
            padding: 0.5rem 0;
            z-index: 1000;
        }

        .profile-dropdown.active .dropdown-content {
            display: block;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1rem;
            text-decoration: none;
            color: var(--dark);
            transition: var(--transition);
        }

        .dropdown-item:hover {
            background: var(--gray-light);
        }

        .dropdown-divider {
            height: 1px;
            background: var(--gray-light);
            margin: 0.5rem 0;
        }

        .hamburger {
            display: none;
            flex-direction: column;
            cursor: pointer;
            gap: 4px;
        }

        .hamburger span {
            width: 25px;
            height: 3px;
            background: var(--dark);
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

        /* Checkout Layout */
        .checkout-content {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 2rem;
            margin-bottom: 3rem;
        }

        @media (max-width: 768px) {
            .checkout-content {
                grid-template-columns: 1fr;
            }
        }

        /* Checkout Form */
        .checkout-form {
            background: white;
            border-radius: var(--radius-lg);
            padding: 2rem;
            box-shadow: var(--shadow);
        }

        .form-section {
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 1px solid var(--gray-light);
        }

        .form-section:last-child {
            border-bottom: none;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1.3rem;
            margin-bottom: 1.5rem;
            color: var(--dark);
        }

        .section-title i {
            color: var(--primary);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        @media (max-width: 576px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: var(--dark);
        }

        .required::after {
            content: " *";
            color: var(--danger);
        }

        .form-input {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--gray-light);
            border-radius: var(--radius);
            font-family: inherit;
            font-size: 1rem;
            transition: var(--transition);
        }

        .form-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(255, 107, 53, 0.1);
        }

        .payment-options {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .payment-option {
            flex: 1;
            position: relative;
        }

        .payment-input {
            position: absolute;
            opacity: 0;
        }

        .payment-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 1rem;
            border: 2px solid var(--gray-light);
            border-radius: var(--radius);
            cursor: pointer;
            transition: var(--transition);
            text-align: center;
            font-weight: 500;
        }

        .payment-input:checked + .payment-label {
            border-color: var(--primary);
            background: rgba(255, 107, 53, 0.05);
        }

        .payment-icon {
            font-size: 1.2rem;
        }

        .cod-icon {
            color: var(--primary);
        }

        .paymongo-icon {
            color: #3C5B9A;
        }

        .text-area {
            min-height: 100px;
            resize: vertical;
        }

        /* Order Summary */
        .order-summary {
            background: white;
            border-radius: var(--radius-lg);
            padding: 2rem;
            box-shadow: var(--shadow);
            height: fit-content;
            position: sticky;
            top: 100px;
        }

        .summary-title {
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .summary-title i {
            color: var(--primary);
        }

        /* Order Items Styles */
        .order-items {
            margin-bottom: 1.5rem;
            max-height: 300px;
            overflow-y: auto;
            padding-right: 5px;
        }

        .order-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem 0;
            border-bottom: 1px solid var(--gray-light);
        }

        .order-item:last-child {
            border-bottom: none;
        }

        .item-image {
            width: 60px;
            height: 60px;
            border-radius: var(--radius);
            object-fit: cover;
            flex-shrink: 0;
        }

        .item-details {
            flex: 1;
        }

        .item-name {
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--dark);
        }

        .item-calculation {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }

        .item-quantity {
            font-weight: 600;
            color: var(--primary);
        }

        .item-multiply {
            color: var(--gray);
        }

        .item-price {
            font-weight: 500;
            color: var(--dark);
        }

        .item-equals {
            color: var(--gray);
            margin-left: 0.25rem;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--gray-light);
        }

        .summary-total {
            border-bottom: none;
            font-weight: 600;
            font-size: 1.2rem;
            color: var(--dark);
        }

        .total-value {
            color: var(--primary);
        }

        .checkout-btn {
            width: 100%;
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
            margin-top: 1.5rem;
        }

        .checkout-btn:hover:not(:disabled) {
            background: var(--primary-dark);
        }

        .checkout-btn:disabled {
            background: var(--gray);
            cursor: not-allowed;
        }

        .secure-note {
            text-align: center;
            margin-top: 1rem;
            color: var(--gray);
            font-size: 0.9rem;
        }

        .secure-note i {
            margin-right: 0.25rem;
        }

        /* Payment Note */
        .payment-note {
            background: rgba(59, 130, 246, 0.05);
            border: 1px solid rgba(59, 130, 246, 0.2);
            border-radius: var(--radius);
            padding: 1rem;
            margin: 1rem 0;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .payment-note .payment-icon {
            font-size: 1.5rem;
            color: #3C5B9A;
        }

        .payment-info {
            flex: 1;
        }

        .payment-name {
            font-weight: 600;
            color: var(--dark);
        }

        .payment-description {
            font-size: 0.9rem;
            color: var(--gray);
            margin-top: 0.25rem;
        }

        /* Messages */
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

        .success-message {
            background: rgba(40, 167, 69, 0.1);
            border-left: 4px solid var(--success);
            padding: 1rem;
            margin-bottom: 2rem;
            border-radius: 4px;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .success-icon {
            color: var(--success);
            font-size: 1.5rem;
        }

        /* Loading Spinner */
        .loading-spinner {
            display: none;
            text-align: center;
            padding: 1rem;
        }

        .spinner {
            border: 3px solid #f3f3f3;
            border-top: 3px solid var(--primary);
            border-radius: 50%;
            width: 30px;
            height: 30px;
            animation: spin 1s linear infinite;
            margin: 0 auto;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Empty Cart Message */
        .empty-cart {
            text-align: center;
            padding: 2rem;
            color: var(--gray);
        }

        .empty-cart i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: var(--gray-light);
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

        @media (max-width: 768px) {
            .footer-content {
                grid-template-columns: 1fr;
            }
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

        /* Map Styles */
        .map-controls {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
            flex-wrap: wrap;
        }

        .map-controls .btn {
            padding: 0.75rem 1.5rem;
            border-radius: var(--radius);
            border: none;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            font-family: inherit;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .map-controls .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        #mapContainer {
            width: 100%;
            height: 400px;
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            margin-bottom: 15px;
        }

        #leafletMap {
            width: 100%;
            height: 100%;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .nav-menu {
                position: fixed;
                top: 70px;
                left: -100%;
                flex-direction: column;
                background: white;
                width: 100%;
                text-align: center;
                transition: var(--transition);
                box-shadow: var(--shadow);
                padding: 2rem 0;
                z-index: 999;
            }

            .nav-menu.active {
                left: 0;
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

            .payment-options {
                flex-direction: column;
            }

            #mapContainer {
                height: 300px;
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
            <h1><i class="fas fa-shopping-bag"></i> Checkout</h1>
            <p>Complete your order with delivery information</p>
        </div>
    </section>

    <div class="container">
        <?php if (isset($_SESSION['checkout_error'])): ?>
            <div class="error-message">
                <div class="error-icon">
                    <i class="fas fa-exclamation-circle"></i>
                </div>
                <div>
                    <h3>Checkout Failed</h3>
                    <p><?php echo $_SESSION['checkout_error']; ?></p>
                </div>
            </div>
            <?php unset($_SESSION['checkout_error']); ?>
        <?php endif; ?>

        <div class="checkout-content">
            <!-- Checkout Form -->
            <div class="checkout-form">
                <form method="POST" id="checkoutForm">
                    <input type="hidden" name="action" value="place_order">
                    
                    <!-- Customer Information -->
                    <div class="form-section">
                        <h2 class="section-title">
                            <i class="fas fa-user"></i> Customer Information
                        </h2>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="first_name" class="form-label required">First Name</label>
                                <input type="text" id="first_name" name="first_name" class="form-input" 
                                       value="<?php echo $userFirstName; ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="last_name" class="form-label required">Last Name</label>
                                <input type="text" id="last_name" name="last_name" class="form-input" 
                                       value="<?php echo $userLastName; ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="email" class="form-label required">Email Address</label>
                            <input type="email" id="email" name="email" class="form-input" 
                                   value="<?php echo $userEmail; ?>" required>
                        </div>
                    </div>
                    
                    <!-- Shipping Address -->
                    <div class="form-section">
                        <h2 class="section-title">
                            <i class="fas fa-map-marker-alt"></i> Shipping Address
                        </h2>
                        
                        <div class="form-group">
                            <label for="address" class="form-label required">Address</label>
                            <textarea id="address" name="address" class="form-input text-area" 
                                      placeholder="Enter your complete delivery address or select from map" required><?php echo $userAddress; ?></textarea>
                            <input type="hidden" id="latitude" name="latitude" value="">
                            <input type="hidden" id="longitude" name="longitude" value="">
                        </div>
                        
                        <!-- Map Controls -->
                        <div class="map-controls" style="display: flex; gap: 10px; margin-bottom: 15px; flex-wrap: wrap;">
                            <button type="button" id="showMapBtn" class="btn" style="background: var(--primary); color: white;">
                                <i class="fas fa-map"></i> Show Map
                            </button>
                            <button type="button" id="currentLocationBtn" class="btn" style="background: var(--secondary); color: white;">
                                <i class="fas fa-location-arrow"></i> Use My Location
                            </button>
                            <button type="button" id="hideMapBtn" class="btn" style="background: var(--gray); color: white; display: none;">
                                <i class="fas fa-times"></i> Hide Map
                            </button>
                        </div>
                        
                        <!-- Map Container -->
                        <div id="mapContainer" style="width: 100%; height: 400px; border-radius: var(--radius); overflow: hidden; box-shadow: var(--shadow); display: none; margin-bottom: 15px;">
                            <div id="leafletMap" style="width: 100%; height: 100%;"></div>
                        </div>
                        
                        <div id="mapInstructions" style="background: rgba(59, 130, 246, 0.05); border: 1px solid rgba(59, 130, 246, 0.2); border-radius: var(--radius); padding: 1rem; margin-top: 10px; display: none;">
                            <p style="margin: 0; color: var(--dark); font-size: 0.9rem;">
                                <i class="fas fa-info-circle" style="color: #3C5B9A; margin-right: 0.5rem;"></i>
                                Click on the map to pin your delivery location. The address will be automatically updated.
                            </p>
                        </div>
                    </div>
                    
                    <!-- Contact Information -->
                    <div class="form-section">
                        <h2 class="section-title">
                            <i class="fas fa-phone"></i> Contact Information
                        </h2>
                        
                        <div class="form-group">
                            <label for="phone" class="form-label required">Phone Number</label>
                            <input type="tel" id="phone" name="phone" class="form-input" 
                                   pattern="[0-9]{10,11}" 
                                   placeholder="e.g., 09171234567" 
                                   value="<?php echo $userPhone; ?>" 
                                   maxlength="11" required>
                            <small style="color: var(--gray); margin-top: 0.25rem; display: block;">
                                Enter 10-11 digit Philippine phone number
                            </small>
                        </div>
                    </div>
                    
                    <!-- Payment Method -->
                    <div class="form-section">
                        <h2 class="section-title">
                            <i class="fas fa-credit-card"></i> Payment Method
                        </h2>
                        
                        <div class="payment-options">
                            <div class="payment-option">
                                <input type="radio" id="cod" name="payment_method" value="cod" class="payment-input" checked>
                                <label for="cod" class="payment-label">
                                    <i class="fas fa-money-bill-wave cod-icon"></i>
                                    <span>Cash on Delivery</span>
                                </label>
                            </div>
                            <div class="payment-option">
                                <input type="radio" id="paymongo" name="payment_method" value="paymongo" class="payment-input">
                                <label for="paymongo" class="payment-label">
                                    <i class="fas fa-mobile-alt paymongo-icon"></i>
                                    <span>Online Payment</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Order Notes -->
                    <div class="form-section">
                        <h2 class="section-title">
                            <i class="fas fa-sticky-note"></i> Order Notes
                        </h2>
                        
                        <div class="form-group">
                            <label for="customer_notes" class="form-label">Special Instructions (Optional)</label>
                            <textarea id="customer_notes" name="customer_notes" 
                                      class="form-input text-area" 
                                      placeholder="Any special delivery instructions or notes about your order..."></textarea>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Order Summary -->
            <div class="order-summary">
                <h2 class="summary-title">
                    <i class="fas fa-receipt"></i> Order Summary
                </h2>
                
                <?php if (!empty($_SESSION['cart'])): ?>
                    <div class="order-items">
                        <?php foreach ($_SESSION['cart'] as $item): 
                            $itemTotal = $item['price'] * $item['quantity'];
                            // Handle both 'image' and 'image_url' field names for compatibility
                            $itemImage = isset($item['image']) ? $item['image'] : (isset($item['image_url']) ? $item['image_url'] : 'PictureProd/default.jpg');
                        ?>
                            <div class="order-item">
                                <img src="<?php echo $itemImage; ?>" alt="<?php echo $item['name']; ?>" class="item-image">
                                <div class="item-details">
                                    <div class="item-name"><?php echo $item['name']; ?></div>
                                    <div class="item-calculation">
                                        <span class="item-quantity"><?php echo $item['quantity']; ?></span>
                                        <span class="item-multiply">×</span>
                                        <span class="item-price">₱<?php echo number_format($item['price'], 2); ?></span>
                                        <span class="item-equals">=</span>
                                    </div>
                                </div>
                                <div class="item-total">
                                    ₱<?php echo number_format($itemTotal, 2); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="summary-row">
                        <span class="summary-label">Subtotal (<?php echo $cartCount; ?> <?php echo $cartCount == 1 ? 'item' : 'items'; ?>)</span>
                        <span class="summary-value">₱<?php echo number_format($subtotal, 2); ?></span>
                    </div>
                    
                    <div class="summary-row">
                        <span class="summary-label">Delivery Fee</span>
                        <span class="summary-value">
                            <?php if ($deliveryFee > 0): ?>
                                ₱<?php echo number_format($deliveryFee, 2); ?>
                            <?php else: ?>
                                <span style="color: var(--success); font-weight: 600;">Free</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    
                    <div class="summary-row summary-total">
                        <span class="summary-label">Total</span>
                        <span class="summary-value total-value">₱<?php echo number_format($total, 2); ?></span>
                    </div>

                    <!-- Payment Method Note -->
                    <div class="payment-note" id="paymentNote" style="display: none;">
                        <div class="payment-icon">
                            <i class="fas fa-credit-card"></i>
                        </div>
                        <div class="payment-info">
                            <div class="payment-name">Online Payment</div>
                            <div class="payment-description">You will be redirected to PayMongo to complete your payment</div>
                        </div>
                    </div>
                    
                    <button type="submit" form="checkoutForm" class="checkout-btn">
                        <i class="fas fa-shopping-bag"></i>
                        Place Order
                    </button>
                <?php else: ?>
                    <div class="empty-cart">
                        <i class="fas fa-shopping-cart"></i>
                        <h3>Your cart is empty</h3>
                        <p>Add some delicious items to your cart first!</p>
                    </div>
                <?php endif; ?>
                
                <div class="secure-note">
                    <i class="fas fa-lock"></i> Secure checkout
                </div>
            </div>
        </div>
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
                        <li><a href="CountOrder.php">Order Analytics</a></li>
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

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const hamburger = document.getElementById('hamburger');
            const navMenu = document.getElementById('navMenu');
            const profileBtn = document.getElementById('profileBtn');
            const dropdownContent = document.getElementById('dropdownContent');

            // Mobile menu functionality
            if (hamburger) {
                hamburger.addEventListener('click', () => {
                    navMenu.classList.toggle('active');
                    hamburger.classList.toggle('active');
                });
            }

            // Profile dropdown functionality
            if (profileBtn && dropdownContent) {
                profileBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    const profileDropdown = profileBtn.closest('.profile-dropdown');
                    profileDropdown.classList.toggle('active');
                });

                document.addEventListener('click', function () {
                    const profileDropdown = document.querySelector('.profile-dropdown');
                    if (profileDropdown) {
                        profileDropdown.classList.remove('active');
                    }
                });

                dropdownContent.addEventListener('click', function (e) {
                    e.stopPropagation();
                });
            }

            // Payment method toggle
            const paymentInputs = document.querySelectorAll('input[name="payment_method"]');
            const paymentNote = document.getElementById('paymentNote');
            
            paymentInputs.forEach(input => {
                input.addEventListener('change', function() {
                    if (this.value === 'paymongo') {
                        paymentNote.style.display = 'flex';
                    } else {
                        paymentNote.style.display = 'none';
                    }
                });
            });

            // Initialize payment note visibility
            const paymongoInput = document.getElementById('paymongo');
            if (paymongoInput && paymongoInput.checked) {
                paymentNote.style.display = 'flex';
            }

            // Leaflet Map Functionality
            let leafletMap = null;
            let leafletMarker = null;
            let currentLat = 18.1978; // Default: Laoag City Center
            let currentLng = 120.5957;
            
            const mapContainer = document.getElementById('mapContainer');
            const showMapBtn = document.getElementById('showMapBtn');
            const hideMapBtn = document.getElementById('hideMapBtn');
            const currentLocationBtn = document.getElementById('currentLocationBtn');
            const addressField = document.getElementById('address');
            const latitudeField = document.getElementById('latitude');
            const longitudeField = document.getElementById('longitude');
            const mapInstructions = document.getElementById('mapInstructions');

            // Function to initialize and show the map
            function showMap() {
                mapContainer.style.display = 'block';
                mapInstructions.style.display = 'block';
                showMapBtn.style.display = 'none';
                hideMapBtn.style.display = 'flex';
                
                // Initialize Leaflet map if not already created
                if (!leafletMap) {
                    leafletMap = L.map('leafletMap');
                    const tiles = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        maxZoom: 19,
                        attribution: '&copy; OpenStreetMap contributors'
                    });
                    tiles.addTo(leafletMap);
                }
                
                // Set view and marker
                leafletMap.setView([currentLat, currentLng], 15);
                
                if (!leafletMarker) {
                    leafletMarker = L.marker([currentLat, currentLng], { draggable: true }).addTo(leafletMap);
                    
                    // Add popup to marker
                    leafletMarker.bindPopup('Delivery Location<br>Drag to adjust').openPopup();
                    
                    // Handle marker drag end
                    leafletMarker.on('dragend', function(e) {
                        const position = e.target.getLatLng();
                        updateLocation(position.lat, position.lng);
                    });
                } else {
                    leafletMarker.setLatLng([currentLat, currentLng]);
                }
                
                // Handle map click to add/update marker
                leafletMap.on('click', function(e) {
                    const lat = e.latlng.lat;
                    const lng = e.latlng.lng;
                    
                    if (leafletMarker) {
                        leafletMarker.setLatLng([lat, lng]);
                    } else {
                        leafletMarker = L.marker([lat, lng], { draggable: true }).addTo(leafletMap);
                        leafletMarker.bindPopup('Delivery Location<br>Drag to adjust').openPopup();
                        leafletMarker.on('dragend', function(e) {
                            const position = e.target.getLatLng();
                            updateLocation(position.lat, position.lng);
                        });
                    }
                    
                    updateLocation(lat, lng);
                });
                
                // Ensure map renders correctly
                setTimeout(() => {
                    if (leafletMap) {
                        leafletMap.invalidateSize();
                    }
                }, 100);
            }

            // Function to hide the map
            function hideMap() {
                mapContainer.style.display = 'none';
                mapInstructions.style.display = 'none';
                showMapBtn.style.display = 'flex';
                hideMapBtn.style.display = 'none';
            }

            // Function to update location and address
            function updateLocation(lat, lng) {
                currentLat = lat;
                currentLng = lng;
                latitudeField.value = lat;
                longitudeField.value = lng;
                
                // Reverse geocoding to get address
                fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=18&addressdetails=1`)
                    .then(response => response.json())
                    .then(data => {
                        if (data && data.address) {
                            const addr = data.address;
                            // Build address format: Municipality Province
                            let addressParts = [];
                            
                            // Get municipality (city/town/municipality)
                            if (addr.municipality) {
                                addressParts.push(addr.municipality);
                            } else if (addr.city) {
                                addressParts.push(addr.city);
                            } else if (addr.town) {
                                addressParts.push(addr.town);
                            } else if (addr.village) {
                                addressParts.push(addr.village);
                            }
                            
                            // Add province/state
                            if (addr.province) {
                                addressParts.push(addr.province);
                            } else if (addr.state) {
                                addressParts.push(addr.state);
                            }
                            
                            // If we have both municipality and province, use them
                            if (addressParts.length >= 2) {
                                addressField.value = addressParts.join(' ');
                            } else if (addressParts.length === 1) {
                                // If only one part, try to get the other from display_name
                                let displayName = data.display_name || '';
                                displayName = displayName.replace(/, Philippines$/, '');
                                const parts = displayName.split(',').map(p => p.trim());
                                if (parts.length >= 2) {
                                    // Try to find the missing part
                                    const lastTwo = parts.slice(-2);
                                    if (!addressParts[0] || lastTwo.includes(addressParts[0])) {
                                        addressField.value = lastTwo.join(' ');
                                    } else {
                                        addressField.value = addressParts[0] + ' ' + (lastTwo[1] || lastTwo[0]);
                                    }
                                } else {
                                    addressField.value = addressParts.join(' ');
                                }
                            } else if (data.display_name) {
                                // Fallback: try to extract from display_name
                                let displayName = data.display_name;
                                displayName = displayName.replace(/, Philippines$/, '');
                                const parts = displayName.split(',').map(p => p.trim());
                                if (parts.length >= 2) {
                                    // Take last two parts (usually municipality and province)
                                    addressField.value = parts.slice(-2).join(' ');
                                } else {
                                    addressField.value = displayName;
                                }
                            } else {
                                addressField.value = 'Laoag Ilocos Norte';
                            }
                        } else if (data && data.display_name) {
                            // Fallback to display_name if address object not available
                            let displayName = data.display_name;
                            displayName = displayName.replace(/, Philippines$/, '');
                            const parts = displayName.split(',').map(p => p.trim());
                            if (parts.length >= 2) {
                                // Take last two parts (usually municipality and province)
                                addressField.value = parts.slice(-2).join(' ');
                            } else {
                                addressField.value = displayName;
                            }
                        } else {
                            addressField.value = 'Laoag Ilocos Norte';
                        }
                    })
                    .catch(error => {
                        console.error('Geocoding error:', error);
                        addressField.value = 'Laoag Ilocos Norte';
                    });
            }

            // Show map button
            if (showMapBtn) {
                showMapBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    showMap();
                });
            }

            // Hide map button
            if (hideMapBtn) {
                hideMapBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    hideMap();
                });
            }

            // Get current location button
            if (currentLocationBtn) {
                currentLocationBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    
                    if (navigator.geolocation) {
                        currentLocationBtn.disabled = true;
                        currentLocationBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Detecting Location...';
                        
                        // Geolocation options for better accuracy
                        const geoOptions = {
                            enableHighAccuracy: true,  // Use GPS if available
                            timeout: 10000,            // 10 second timeout
                            maximumAge: 0              // Don't use cached position
                        };
                        
                        navigator.geolocation.getCurrentPosition(
                            position => {
                                const lat = position.coords.latitude;
                                const lng = position.coords.longitude;
                                const accuracy = position.coords.accuracy; // Accuracy in meters
                                
                                currentLat = lat;
                                currentLng = lng;
                                
                                // Show map if not visible
                                if (mapContainer.style.display === 'none') {
                                    showMap();
                                }
                                
                                // Wait a bit for map to initialize if it was just shown
                                setTimeout(() => {
                                    // Update map view and marker
                                    if (leafletMap) {
                                        // Zoom level based on accuracy (better accuracy = closer zoom)
                                        let zoomLevel = 15;
                                        if (accuracy < 50) {
                                            zoomLevel = 18; // Very accurate, zoom in close
                                        } else if (accuracy < 100) {
                                            zoomLevel = 16; // Good accuracy
                                        } else if (accuracy < 500) {
                                            zoomLevel = 15; // Moderate accuracy
                                        } else {
                                            zoomLevel = 14; // Less accurate, zoom out
                                        }
                                        
                                        leafletMap.setView([lat, lng], zoomLevel);
                                        
                                        if (leafletMarker) {
                                            leafletMarker.setLatLng([lat, lng]);
                                            leafletMarker.setPopupContent('Your Current Location<br>Drag to adjust').openPopup();
                                        } else {
                                            leafletMarker = L.marker([lat, lng], { draggable: true }).addTo(leafletMap);
                                            leafletMarker.bindPopup('Your Current Location<br>Drag to adjust').openPopup();
                                            leafletMarker.on('dragend', function(e) {
                                                const position = e.target.getLatLng();
                                                updateLocation(position.lat, position.lng);
                                            });
                                        }
                                        
                                        // Add a circle to show accuracy radius
                                        if (leafletMap.accuracyCircle) {
                                            leafletMap.removeLayer(leafletMap.accuracyCircle);
                                        }
                                        leafletMap.accuracyCircle = L.circle([lat, lng], {
                                            radius: accuracy,
                                            color: '#3388ff',
                                            fillColor: '#3388ff',
                                            fillOpacity: 0.1,
                                            weight: 1,
                                            dashArray: '5, 5'
                                        }).addTo(leafletMap);
                                    }
                                    
                                    // Update address field with detected location
                                    updateLocation(lat, lng);
                                    
                                    currentLocationBtn.disabled = false;
                                    currentLocationBtn.innerHTML = '<i class="fas fa-location-arrow"></i> Use My Location';
                                    
                                    // Show success message
                                    if (accuracy < 100) {
                                        console.log('Location detected with high accuracy:', accuracy, 'meters');
                                    } else {
                                        console.log('Location detected with accuracy:', accuracy, 'meters');
                                    }
                                }, 300);
                            },
                            error => {
                                let errorMessage = 'Unable to retrieve your location. ';
                                
                                switch(error.code) {
                                    case error.PERMISSION_DENIED:
                                        errorMessage += 'Please allow location access in your browser settings.';
                                        break;
                                    case error.POSITION_UNAVAILABLE:
                                        errorMessage += 'Location information is unavailable.';
                                        break;
                                    case error.TIMEOUT:
                                        errorMessage += 'Location request timed out. Please try again.';
                                        break;
                                    default:
                                        errorMessage += 'An unknown error occurred.';
                                        break;
                                }
                                
                                alert(errorMessage + '\n\nYou can still select a location by clicking on the map.');
                                console.error('Geolocation error:', error);
                                currentLocationBtn.disabled = false;
                                currentLocationBtn.innerHTML = '<i class="fas fa-location-arrow"></i> Use My Location';
                            },
                            geoOptions
                        );
                    } else {
                        alert('Geolocation is not supported by this browser. Please select a location on the map instead.');
                    }
                });
            }
        });
    </script>
    <?php include 'modals.php'; ?>
</body>
</html>