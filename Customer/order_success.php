<?php
// order_success.php - Order Success Page
session_start();

// Check if user came from a successful order (either COD or PayMongo)
if ((!isset($_SESSION['order_success_message']) || !$_SESSION['order_success_message']) 
    && (!isset($_SESSION['pending_paymongo_order']))) {
    header("Location: checkout.php");
    exit();
}

// Database configuration
$host = 'localhost';
$dbname = 'foodtogo';
$username = 'root';
$password = '';

// Create database connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Handle PayMongo payment confirmation and stock update
if (isset($_SESSION['pending_paymongo_order']) && isset($_SESSION['pending_paymongo_cart'])) {
    $pendingOrderId = $_SESSION['pending_paymongo_order'];
    $pendingCart = $_SESSION['pending_paymongo_cart'];
    
    try {
        // Get order details to verify it's a PayMongo order
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND payment_method = 'paymongo'");
        $stmt->execute([$pendingOrderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Update stock and items_sold if order exists and payment is confirmed
        // Only update if order status is still 'pending' to avoid double counting
        if ($order && $order['status'] === 'pending') {
            // Payment was successful (user reached order_success.php from PayMongo)
            // Update stock and items_sold when checkout is completed
            $pdo->beginTransaction();
            
            // Debug: Log cart contents
            error_log("DEBUG PayMongo: Cart contents: " . print_r($pendingCart, true));
            
            foreach ($pendingCart as $item) {
                // Handle different cart structures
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
                    error_log("ERROR PayMongo: Invalid cart item - " . print_r($item, true));
                    continue;
                }
                
                error_log("DEBUG PayMongo: Processing item: name='$itemName', quantity=$quantity");
                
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
                    error_log("ERROR PayMongo: Item '$itemName' not found in database");
                    continue;
                }
                
                // Use the actual database name
                $dbItemName = $itemData['name'];
                $currentStock = intval($itemData['stocks']);
                $currentSold = intval($itemData['items_sold'] ?? 0);
                
                error_log("DEBUG PayMongo: Found item in DB - name='$dbItemName', stock=$currentStock, sold=$currentSold");
                
                // Check if stock is sufficient
                if ($currentStock < $quantity) {
                    error_log("ERROR PayMongo: Insufficient stock for '$dbItemName'. Available: $currentStock, Requested: $quantity");
                    continue; // Skip this item but continue with others
                }
                
                // Update stock (decrease) - bumababa ang stock kapag nag-checkout
                $update_stock = $pdo->prepare("UPDATE menu_items SET stocks = stocks - ? WHERE id = ?");
                $update_stock->execute([$quantity, $itemData['id']]);
                $stockAffected = $update_stock->rowCount();
                
                if ($stockAffected === 0) {
                    error_log("ERROR PayMongo: Failed to update stock for '$dbItemName' (ID: {$itemData['id']})");
                    continue;
                }
                
                // Update items_sold (increase) - automatically increase sold count by quantity purchased
                $update_sold = $pdo->prepare("UPDATE menu_items SET items_sold = COALESCE(items_sold, 0) + ? WHERE id = ?");
                $update_sold->execute([$quantity, $itemData['id']]);
                $soldAffected = $update_sold->rowCount();
                
                if ($soldAffected === 0) {
                    error_log("ERROR PayMongo: Failed to update items_sold for '$dbItemName' (ID: {$itemData['id']})");
                    continue;
                }
                
                // Verify the update was successful
                $verifyQuery = $pdo->prepare("SELECT stocks, items_sold FROM menu_items WHERE id = ? LIMIT 1");
                $verifyQuery->execute([$itemData['id']]);
                $verifyData = $verifyQuery->fetch(PDO::FETCH_ASSOC);
                $newStock = intval($verifyData['stocks']);
                $newSoldCount = intval($verifyData['items_sold']);
                
                // Log success with verification
                error_log("SUCCESS PayMongo: Updated '$dbItemName' (ID: {$itemData['id']}) - Stock: $currentStock -> $newStock (-$quantity), Sold: $currentSold -> $newSoldCount (+$quantity)");
            }
            
            // Update order status to 'Paid' for online payments
            $update_order = $pdo->prepare("UPDATE orders SET status = 'Paid' WHERE id = ?");
            $update_order->execute([$pendingOrderId]);
            
            $pdo->commit();
        }
        
        // Set order ID for display (whether status was updated or already Paid)
        if ($order) {
            // Clear pending PayMongo data from session
            unset($_SESSION['pending_paymongo_order']);
            unset($_SESSION['pending_paymongo_cart']);
            
            // Clear cart after successful payment
            $_SESSION['cart'] = [];
            
            // Set order ID for display
            $_SESSION['last_order_id'] = $pendingOrderId;
            
            // Set success message flag for display
            $_SESSION['order_success_message'] = true;
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollback();
        }
        error_log("PayMongo stock update error: " . $e->getMessage());
    }
}

// Initialize variables with default values
$orderDetails = null;
$orderItems = [];
$userFullname = '';
$orderId = null;

// Get order ID from session - check both last_order_id and pending_paymongo_order
// Also check URL parameters as fallback
if (isset($_SESSION['last_order_id'])) {
    $orderId = $_SESSION['last_order_id'];
} elseif (isset($_SESSION['pending_paymongo_order'])) {
    $orderId = $_SESSION['pending_paymongo_order'];
} elseif (isset($_GET['order_id'])) {
    $orderId = intval($_GET['order_id']);
} elseif (isset($_GET['id'])) {
    $orderId = intval($_GET['id']);
}

// Get order details if available
if ($orderId) {
    // Get order details - using more flexible query
    try {
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
        $stmt->execute([$orderId]);
        $orderDetails = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // If order details found, get order items
        if ($orderDetails) {
            // First try to get order items from order_items table
            try {
                $stmt = $pdo->prepare("
                    SELECT oi.*, m.name, m.price, m.image_url 
                    FROM order_items oi 
                    JOIN menu_items m ON oi.menu_item_id = m.id 
                    WHERE oi.order_id = ?
                ");
                $stmt->execute([$orderId]);
                $orderItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                // Alternative query if table structure is different
                try {
                    $stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
                    $stmt->execute([$orderId]);
                    $orderItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } catch (Exception $e2) {
                    $orderItems = [];
                }
            }
            
            // If no items from order_items table, parse from order_items string column
            // This is the primary method for COD and PayMongo orders
            if (empty($orderItems) && !empty($orderDetails['order_items'])) {
                $orderItems = parseOrderItemsString($orderDetails['order_items'], $pdo);
            }
            
            // If still no items and we have cart in session (for PayMongo), use that as fallback
            if (empty($orderItems) && isset($_SESSION['pending_paymongo_cart']) && !empty($_SESSION['pending_paymongo_cart'])) {
                foreach ($_SESSION['pending_paymongo_cart'] as $item) {
                    // Handle both 'image' and 'image_url' field names
                    $imageUrl = isset($item['image_url']) ? $item['image_url'] : (isset($item['image']) ? $item['image'] : '');
                    $orderItems[] = [
                        'name' => isset($item['name']) ? $item['name'] : 'Unknown Item',
                        'quantity' => isset($item['quantity']) ? intval($item['quantity']) : 1,
                        'price' => isset($item['price']) ? floatval($item['price']) : 0,
                        'total_price' => (isset($item['price']) ? floatval($item['price']) : 0) * (isset($item['quantity']) ? intval($item['quantity']) : 1),
                        'image_url' => $imageUrl
                    ];
                }
            }
            
            // Debug logging
            error_log("Order Success - Order ID: $orderId");
            error_log("Order Success - Order Details: " . ($orderDetails ? 'Found' : 'Not found'));
            error_log("Order Success - Order Items Count: " . count($orderItems));
            if ($orderDetails && isset($orderDetails['order_items'])) {
                error_log("Order Success - Order Items String: " . $orderDetails['order_items']);
            }
        }
    } catch (Exception $e) {
        // Handle database errors gracefully
        error_log("Database error: " . $e->getMessage());
    }
}

// Function to parse order items string from database
// Format: "Item Name x2 ₱100.00, Item2 x1 ₱50.00"
function parseOrderItemsString($orderItemsString, $pdo = null) {
    $items = [];
    if (empty($orderItemsString)) {
        return $items;
    }
    
    // Split by comma to get individual items
    $itemStrings = explode(',', $orderItemsString);
    
    foreach ($itemStrings as $itemString) {
        $itemString = trim($itemString);
        if (empty($itemString)) continue;
        
        // Pattern: "Item Name x2 ₱100.00" or "Item Name x2 ₱100.00" (with or without spaces)
        // Try multiple patterns to handle variations
        $patterns = [
            '/^(.+?)\s+x(\d+)\s+₱([\d,]+\.?\d*)$/',  // Standard: "Item x2 ₱100.00"
            '/^(.+?)\s+x\s*(\d+)\s+₱\s*([\d,]+\.?\d*)$/',  // With extra spaces
            '/^(.+?)\s+x(\d+)\s+P([\d,]+\.?\d*)$/i',  // With P instead of ₱
            '/^(.+?)\s+x(\d+)\s+PHP([\d,]+\.?\d*)$/i',  // With PHP
        ];
        
        $matched = false;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $itemString, $matches)) {
                $quantity = (int)$matches[2];
                $itemName = trim($matches[1]);
                
                // Fetch price from menu_items table to ensure accuracy
                $menu_price = 0;
                $image_url = '';
                if ($pdo) {
                    try {
                        // Try exact match first
                        $menu_query = "SELECT price, image_url FROM menu_items WHERE name = ? LIMIT 1";
                        $menu_stmt = $pdo->prepare($menu_query);
                        $menu_stmt->execute([$itemName]);
                        $menu_data = $menu_stmt->fetch(PDO::FETCH_ASSOC);
                        
                        // If not found, try case-insensitive match
                        if (!$menu_data) {
                            $menu_query = "SELECT price, image_url FROM menu_items WHERE LOWER(name) = LOWER(?) LIMIT 1";
                            $menu_stmt = $pdo->prepare($menu_query);
                            $menu_stmt->execute([$itemName]);
                            $menu_data = $menu_stmt->fetch(PDO::FETCH_ASSOC);
                        }
                        
                        if ($menu_data) {
                            $menu_price = floatval($menu_data['price'] ?? 0);
                            $image_url = $menu_data['image_url'] ?? '';
                        }
                    } catch (Exception $e) {
                        error_log("Error fetching menu price for {$itemName}: " . $e->getMessage());
                    }
                }
                
                // Use price from menu_items table if available, otherwise fallback to parsed price
                if ($menu_price > 0) {
                    $unitPrice = $menu_price;
                    $totalPrice = $menu_price * $quantity;
                } else {
                    // Fallback to parsed price if menu price not found
                    $totalPrice = (float)str_replace(',', '', $matches[3]);
                    $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                }
                
                $items[] = [
                    'name' => $itemName,
                    'quantity' => $quantity,
                    'price' => $unitPrice, // Price per unit
                    'total_price' => $totalPrice,
                    'image_url' => $image_url
                ];
                $matched = true;
                break;
            }
        }
        
        // If no pattern matched, try to extract manually
        if (!$matched) {
            // Try to find quantity (x followed by number)
            if (preg_match('/x\s*(\d+)/i', $itemString, $qtyMatch)) {
                $quantity = (int)$qtyMatch[1];
                // Try to find price (₱ or P followed by number)
                if (preg_match('/[₱P]\s*([\d,]+\.?\d*)/i', $itemString, $priceMatch)) {
                    // Extract name (everything before "x")
                    $name = trim(preg_replace('/\s+x\s*\d+.*$/i', '', $itemString));
                    
                    if (!empty($name)) {
                        // Fetch price from menu_items table to ensure accuracy
                        $menu_price = 0;
                        $image_url = '';
                        if ($pdo) {
                            try {
                                // Try exact match first
                                $menu_query = "SELECT price, image_url FROM menu_items WHERE name = ? LIMIT 1";
                                $menu_stmt = $pdo->prepare($menu_query);
                                $menu_stmt->execute([$name]);
                                $menu_data = $menu_stmt->fetch(PDO::FETCH_ASSOC);
                                
                                // If not found, try case-insensitive match
                                if (!$menu_data) {
                                    $menu_query = "SELECT price, image_url FROM menu_items WHERE LOWER(name) = LOWER(?) LIMIT 1";
                                    $menu_stmt = $pdo->prepare($menu_query);
                                    $menu_stmt->execute([$name]);
                                    $menu_data = $menu_stmt->fetch(PDO::FETCH_ASSOC);
                                }
                                
                                if ($menu_data) {
                                    $menu_price = floatval($menu_data['price'] ?? 0);
                                    $image_url = $menu_data['image_url'] ?? '';
                                }
                            } catch (Exception $e) {
                                error_log("Error fetching menu price for {$name}: " . $e->getMessage());
                            }
                        }
                        
                        // Use price from menu_items table if available, otherwise fallback to parsed price
                        if ($menu_price > 0) {
                            $unitPrice = $menu_price;
                            $totalPrice = $menu_price * $quantity;
                        } else {
                            // Fallback to parsed price if menu price not found
                            $totalPrice = (float)str_replace(',', '', $priceMatch[1]);
                            $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                        }
                        
                        $items[] = [
                            'name' => $name,
                            'quantity' => $quantity,
                            'price' => $unitPrice,
                            'total_price' => $totalPrice,
                            'image_url' => $image_url
                        ];
                    }
                }
            }
        }
    }
    
    return $items;
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'logout':
                $_SESSION['currentUser'] = null;
                header('Location: Menu.php');
                exit;
                break;
        }
    }
}

// Initialize user data
if (isset($_SESSION['currentUser']) && $_SESSION['currentUser']) {
    $userFullname = isset($_SESSION['currentUser']['fullname']) ? $_SESSION['currentUser']['fullname'] : 
                   (isset($_SESSION['currentUser']['name']) ? $_SESSION['currentUser']['name'] : 
                   (isset($_SESSION['currentUser']['username']) ? $_SESSION['currentUser']['username'] : 'User'));
}

// Clear the success message after we've checked it
$showSuccess = isset($_SESSION['order_success_message']) ? $_SESSION['order_success_message'] : false;
if (isset($_SESSION['order_success_message'])) {
    unset($_SESSION['order_success_message']);
}

// Format date and time
$orderDate = $orderDetails ? (isset($orderDetails['order_date']) ? date('M j, Y', strtotime($orderDetails['order_date'])) : date('M j, Y')) : date('M j, Y');
$orderTime = $orderDetails ? (isset($orderDetails['order_date']) ? date('g:i A', strtotime($orderDetails['order_date'])) : date('g:i A')) : date('g:i A');

// Calculate totals from database or order items
$subtotal = 0;
$deliveryFee = 0;
$serviceFee = 0;

if ($orderItems) {
    foreach ($orderItems as $item) {
        if (isset($item['total_price'])) {
            $subtotal += $item['total_price'];
        } else {
            $price = isset($item['price']) ? $item['price'] : 0;
            $quantity = isset($item['quantity']) ? $item['quantity'] : 1;
            $subtotal += $price * $quantity;
        }
    }
}

// Get total amount from database if available, otherwise calculate
$totalAmount = $orderDetails && isset($orderDetails['total_amount']) 
    ? (float)$orderDetails['total_amount'] 
    : ($subtotal + $deliveryFee + $serviceFee);

// Safe data access functions
function getSafeValue($array, $key, $default = 'N/A') {
    return isset($array[$key]) && !empty($array[$key]) ? $array[$key] : $default;
}

function getCustomerName($orderDetails, $sessionUser) {
    // First check if order has first_name and last_name (from checkout.php)
    if (isset($orderDetails['first_name']) || isset($orderDetails['last_name'])) {
        $firstName = isset($orderDetails['first_name']) ? trim($orderDetails['first_name']) : '';
        $lastName = isset($orderDetails['last_name']) ? trim($orderDetails['last_name']) : '';
        $fullName = trim($firstName . ' ' . $lastName);
        if (!empty($fullName)) {
            return $fullName;
        }
    }
    // Fallback to customer_name if exists
    if (isset($orderDetails['customer_name']) && !empty($orderDetails['customer_name'])) {
        return $orderDetails['customer_name'];
    }
    // Check session user
    if (isset($sessionUser['fullname']) && !empty($sessionUser['fullname'])) {
        return $sessionUser['fullname'];
    }
    if (isset($sessionUser['name']) && !empty($sessionUser['name'])) {
        return $sessionUser['name'];
    }
    // Try to build from session first_name and last_name
    if (isset($sessionUser['first_name']) || isset($sessionUser['last_name'])) {
        $firstName = isset($sessionUser['first_name']) ? trim($sessionUser['first_name']) : '';
        $lastName = isset($sessionUser['last_name']) ? trim($sessionUser['last_name']) : '';
        $fullName = trim($firstName . ' ' . $lastName);
        if (!empty($fullName)) {
            return $fullName;
        }
    }
    return 'Customer';
}

function getContactNumber($orderDetails, $sessionUser) {
    // First check order phone field (from checkout.php)
    if (isset($orderDetails['phone']) && !empty($orderDetails['phone'])) {
        return $orderDetails['phone'];
    }
    // Fallback to contact_number
    if (isset($orderDetails['contact_number']) && !empty($orderDetails['contact_number'])) {
        return $orderDetails['contact_number'];
    }
    // Check session user
    if (isset($sessionUser['phone']) && !empty($sessionUser['phone'])) {
        return $sessionUser['phone'];
    }
    if (isset($sessionUser['contact_number']) && !empty($sessionUser['contact_number'])) {
        return $sessionUser['contact_number'];
    }
    return 'N/A';
}

function getDeliveryAddress($orderDetails) {
    if (isset($orderDetails['delivery_address']) && !empty($orderDetails['delivery_address'])) {
        return $orderDetails['delivery_address'];
    }
    if (isset($orderDetails['address']) && !empty($orderDetails['address'])) {
        return $orderDetails['address'];
    }
    return 'Address not specified';
}

function getPaymentMethod($orderDetails) {
    if (isset($orderDetails['payment_method']) && !empty($orderDetails['payment_method'])) {
        $method = strtolower($orderDetails['payment_method']);
        // Format payment method for display
        if ($method === 'paymongo') {
            return 'PayMongo';
        } elseif ($method === 'cod' || $method === 'cash on delivery') {
            return 'COD';
        } elseif ($method === 'online') {
            return 'PayMongo';
        }
        // Return original if it doesn't match known methods
        return ucfirst($orderDetails['payment_method']);
    }
    return 'COD'; // Default payment method
}

function getSpecialInstructions($orderDetails) {
    // Check customer_notes field (from checkout.php)
    if (isset($orderDetails['customer_notes']) && !empty($orderDetails['customer_notes'])) {
        return $orderDetails['customer_notes'];
    }
    // Fallback to special_instructions
    if (isset($orderDetails['special_instructions']) && !empty($orderDetails['special_instructions'])) {
        return $orderDetails['special_instructions'];
    }
    // Fallback to notes
    if (isset($orderDetails['notes']) && !empty($orderDetails['notes'])) {
        return $orderDetails['notes'];
    }
    return 'No special instructions provided.';
}

function getCustomerEmail($orderDetails, $sessionUser) {
    // First check order email field (from checkout.php)
    if (isset($orderDetails['email']) && !empty($orderDetails['email'])) {
        return $orderDetails['email'];
    }
    // Check session user
    if (isset($sessionUser['email']) && !empty($sessionUser['email'])) {
        return $sessionUser['email'];
    }
    return 'N/A';
}

// Get safe values
$customerName = getCustomerName($orderDetails, $_SESSION['currentUser'] ?? []);
$contactNumber = getContactNumber($orderDetails, $_SESSION['currentUser'] ?? []);
$customerEmail = getCustomerEmail($orderDetails, $_SESSION['currentUser'] ?? []);
$deliveryAddress = getDeliveryAddress($orderDetails);
$paymentMethod = getPaymentMethod($orderDetails);
$specialInstructions = getSpecialInstructions($orderDetails);

// Initialize cart count
$cartCount = 0;
if (isset($_SESSION['cart']) && !empty($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $cartCount += isset($item['quantity']) ? $item['quantity'] : 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Success - FOOD-2-GO</title>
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

        /* Order Confirmation Layout */
        .order-confirmation {
            padding: 3rem 0;
        }

        /* Success Icon Area */
        .success-icon-area {
            display: flex;
            justify-content: center;
            margin-bottom: 2rem;
        }

        .success-circle {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background-color: var(--success);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: var(--shadow-lg);
        }

        .success-circle i {
            font-size: 3.5rem;
            color: white;
        }

        /* Title Area */
        .title-area {
            text-align: center;
            margin-bottom: 3rem;
        }

        .main-title {
            font-size: 2.5rem;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 1rem;
        }

        .subtitle {
            font-size: 1.1rem;
            color: var(--gray);
            max-width: 600px;
            margin: 0 auto;
        }

        /* Info Bar */
        .info-bar {
            display: flex;
            justify-content: space-between;
            background: white;
            border-radius: var(--radius);
            padding: 2rem;
            margin-bottom: 3rem;
            box-shadow: var(--shadow);
        }

        .info-box {
            flex: 1;
            text-align: center;
            padding: 0 1.5rem;
        }

        .info-box:not(:last-child) {
            border-right: 1px solid var(--gray-light);
        }

        .info-label {
            font-size: 0.9rem;
            color: var(--gray);
            margin-bottom: 0.5rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-value {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 0.5rem;
        }

        .status-badge {
            display: inline-block;
            padding: 0.3rem 1rem;
            background-color: var(--success);
            color: white;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        /* Two Column Layout */
        .two-column-layout {
            display: flex;
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .left-column {
            flex: 2;
        }

        .right-column {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .card {
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 2rem;
        }

        .card h3 {
            margin-bottom: 1.5rem;
            color: var(--dark);
            border-bottom: 2px solid var(--gray-light);
            padding-bottom: 0.5rem;
        }

        .items-card {
            min-height: 300px;
        }

        .small-card {
            min-height: 150px;
        }

        /* Order Items */
        .order-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid var(--gray-light);
        }

        .order-item:last-child {
            border-bottom: none;
        }

        .item-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .item-details h4 {
            margin-bottom: 0.25rem;
            color: var(--dark);
        }

        .item-details p {
            color: var(--gray);
            font-size: 0.9rem;
        }

        .item-price {
            font-weight: 600;
            color: var(--dark);
        }

        /* Delivery Info */
        .delivery-info p {
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .delivery-info i {
            color: var(--primary);
            width: 20px;
        }

        /* Payment Summary */
        .payment-summary {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 0.25rem 0;
        }

        .summary-row.total {
            border-top: 2px solid var(--gray-light);
            padding-top: 1rem;
            font-weight: 600;
            font-size: 1.1rem;
            color: var(--primary);
        }

        .payment-method-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid var(--gray-light);
            margin-top: 0.5rem;
        }

        .payment-method-label {
            display: flex;
            align-items: center;
            color: var(--dark);
        }

        .payment-method-value {
            color: var(--gray);
            font-weight: 500;
        }

        /* Button Area */
        .button-area {
            display: flex;
            justify-content: center;
            margin-bottom: 3rem;
            gap: 1rem;
        }

        .btn-rounded {
            padding: 1rem 2.5rem;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 50px;
            font-family: inherit;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            font-size: 1.1rem;
            box-shadow: var(--shadow);
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
        }

        .btn-rounded:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }

        /* Debug Info - Remove in production */
        .debug-info {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: var(--radius);
            padding: 1rem;
            margin-bottom: 2rem;
            font-size: 0.9rem;
            color: #856404;
        }

        .debug-info h4 {
            margin-bottom: 0.5rem;
            color: #856404;
        }

        /* Footer */
        footer {
            background: var(--dark);
            color: white;
            padding: 3rem 0 1rem;
            margin-top: 3rem;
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
        }

        .social-icons {
            display: flex;
            gap: 1rem;
            margin-top: 1rem;
            margin-bottom: 1rem;
        }

        .social-icons a {
            color: white;
            font-size: 1.2rem;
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

            .info-bar {
                flex-direction: column;
                gap: 1.5rem;
            }

            .info-box:not(:last-child) {
                border-right: none;
                border-bottom: 1px solid var(--gray-light);
                padding-bottom: 1.5rem;
            }

            .two-column-layout {
                flex-direction: column;
            }

            .main-title {
                font-size: 2rem;
            }

            .footer-content {
                grid-template-columns: 1fr;
            }

            .button-area {
                flex-direction: column;
                align-items: center;
            }

            .btn-rounded {
                width: 100%;
                max-width: 300px;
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

    <!-- Order Confirmation Layout -->
    <div class="container order-confirmation">
        <!-- Success Icon Area -->
        <div class="success-icon-area">
            <div class="success-circle">
                <i class="fas fa-check"></i>
            </div>
        </div>

        <!-- Title Area -->
        <div class="title-area">
            <h1 class="main-title">Order Confirmed</h1>
            <p class="subtitle">Thank you for your order. We're preparing it now and will notify you when it's ready.</p>
        </div>

        <!-- Debug Information - Remove this section in production -->
        <?php if (false): // Set to true to see debug info ?>
        <div class="debug-info">
            <h4>Debug Information:</h4>
            <p>Order ID: <?php echo $orderId ?? 'Not set'; ?></p>
            <p>Order Details: <?php echo $orderDetails ? 'Found' : 'Not found'; ?></p>
            <p>Order Items Count: <?php echo count($orderItems); ?></p>
            <p>Session last_order_id: <?php echo $_SESSION['last_order_id'] ?? 'Not set'; ?></p>
        </div>
        <?php endif; ?>

        <!-- Info Bar -->
        <div class="info-bar">
            <div class="info-box">
                <div class="info-label">Order ID</div>
                <div class="info-value">#<?php echo $orderId ?? 'N/A'; ?></div>
            </div>
            <div class="info-box">
                <div class="info-label">Order Date & Time</div>
                <div class="info-value"><?php echo $orderDate; ?></div>
                <div class="info-value" style="font-size: 1rem;"><?php echo $orderTime; ?></div>
            </div>
            <div class="info-box">
                <div class="info-label">Status</div>
                <div class="info-value">Confirmed</div>
                <div class="status-badge">Processing</div>
            </div>
        </div>

        <!-- Two Column Layout -->
        <div class="two-column-layout">
            <!-- Left Column -->
            <div class="left-column">
                <div class="card items-card">
                    <h3>Order Items</h3>
                    <?php if (!empty($orderItems)): ?>
                        <?php foreach ($orderItems as $item): ?>
                            <div class="order-item">
                                <div class="item-info">
                                    <?php 
                                    // Handle both 'image' and 'image_url' field names
                                    $itemImage = isset($item['image_url']) ? $item['image_url'] : (isset($item['image']) ? $item['image'] : '');
                                    if (!empty($itemImage)): 
                                    ?>
                                        <img src="<?php echo htmlspecialchars($itemImage); ?>" 
                                             alt="<?php echo htmlspecialchars($item['name']); ?>" 
                                             class="item-image" 
                                             style="width: 60px; height: 60px; border-radius: 8px; object-fit: cover; margin-right: 1rem;">
                                    <?php endif; ?>
                                    <div class="item-details">
                                        <h4><?php echo htmlspecialchars(isset($item['name']) ? $item['name'] : 'Item ' . (isset($item['id']) ? $item['id'] : '')); ?></h4>
                                        <p>Quantity: <?php echo isset($item['quantity']) ? $item['quantity'] : 1; ?></p>
                                        <?php if (isset($item['price']) && !isset($item['total_price'])): ?>
                                            <p style="color: var(--gray); font-size: 0.9rem;">₱<?php echo number_format($item['price'], 2); ?> each</p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="item-price">
                                    ₱<?php 
                                    if (isset($item['total_price'])) {
                                        echo number_format($item['total_price'], 2);
                                    } else {
                                        $price = isset($item['price']) ? $item['price'] : 0;
                                        $quantity = isset($item['quantity']) ? $item['quantity'] : 1;
                                        echo number_format($price * $quantity, 2);
                                    }
                                    ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>No order items found. This might be because:</p>
                        <ul style="margin-top: 0.5rem; padding-left: 1.5rem;">
                            <li>The order is still being processed</li>
                            <li>There was an issue retrieving order details</li>
                            <li>Your cart was empty</li>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column -->
            <div class="right-column">
                <div class="card small-card">
                    <h3>Delivery Information</h3>
                    <div class="delivery-info">
                        <p><i class="fas fa-user"></i> <?php echo htmlspecialchars($customerName); ?></p>
                        <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($customerEmail); ?></p>
                        <p><i class="fas fa-phone"></i> <?php echo htmlspecialchars($contactNumber); ?></p>
                        <p><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($deliveryAddress); ?></p>
                        <p><i class="fas fa-clock"></i> Estimated Delivery: 30-45 mins</p>
                    </div>
                </div>
                <div class="card small-card">
                    <h3>Payment Summary</h3>
                    <div class="payment-summary">
                        <?php if (!empty($orderItems) || $orderDetails): ?>
                            <div class="summary-row">
                                <span>Subtotal (<?php echo count($orderItems); ?> items):</span>
                                <span>₱<?php echo number_format($subtotal, 2); ?></span>
                            </div>
                            <div class="summary-row">
                                <span>Delivery Fee:</span>
                                <span>
                                    <?php if ($deliveryFee > 0): ?>
                                        ₱<?php echo number_format($deliveryFee, 2); ?>
                                    <?php else: ?>
                                        <span style="color: var(--success); font-weight: 600;">Free</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="summary-row">
                                <span>Service Fee:</span>
                                <span>
                                    <?php if ($serviceFee > 0): ?>
                                        ₱<?php echo number_format($serviceFee, 2); ?>
                                    <?php else: ?>
                                        <span style="color: var(--success); font-weight: 600;">Free</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="summary-row total">
                                <span>Total:</span>
                                <span>₱<?php echo number_format($totalAmount, 2); ?></span>
                            </div>
                            <div class="payment-method-row">
                                <div class="payment-method-label">
                                    <i class="fas fa-credit-card" style="color: var(--primary); margin-right: 8px;"></i>
                                    <span style="font-weight: 600; color: var(--dark);">Payment Method:</span>
                                </div>
                                <span class="payment-method-value"><?php echo htmlspecialchars($paymentMethod); ?></span>
                            </div>
                        <?php else: ?>
                            <p>Payment information will be available once order items are processed.</p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card small-card">
                    <h3>Order Notes</h3>
                    <p><?php echo htmlspecialchars($specialInstructions); ?></p>
                </div>
            </div>
        </div>

        <!-- Button Area -->
        <div class="button-area">
            <a href="Menu.php" class="btn-rounded">Continue Shopping</a>
        </div>
    </div>

    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3>FOOD-2-GO</h3>
                    <p>Authentic Filipino cuisine delivered right to your doorstep.</p>
                    <div class="social-icons">
                        <a href="#"><i class="fab fa-facebook"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                    </div>
                </div>
                <div class="footer-section">
                    <h3>Quick Links</h3>
                    <ul class="footer-links">
                        <li><a href="Menu.php">Home</a></li>
                        <li><a href="Menu.php">Menu</a></li>
                        <li><a href="order_history.php">Order History</a></li>
                    </ul>
                </div>
                <div class="footer-section">
                    <h3>Contact Info</h3>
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
    </script>
    <?php include 'modals.php'; ?>
</body>
</html>