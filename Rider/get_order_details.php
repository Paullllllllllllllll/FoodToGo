<?php
session_start();

// Check if user is logged in and is a rider
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser']['type'] !== 'rider') {
    header('HTTP/1.1 401 Unauthorized');
    exit('Unauthorized');
}

if (!isset($_GET['order_id']) || empty($_GET['order_id'])) {
    header('HTTP/1.1 400 Bad Request');
    exit('Order ID is required');
}

$order_id = intval($_GET['order_id']);
$rider_id = $_SESSION['currentUser']['id'];

// Initialize database connection
$conn = null;
$db_connected = false;

// Try to include conn.php from different possible locations
$conn_paths = [
    '../conn.php',
    '../../conn.php',
    'conn.php'
];

foreach ($conn_paths as $path) {
    if (file_exists($path)) {
        try {
            include $path;
            if ($conn && $conn->ping()) {
                $db_connected = true;
                break;
            }
        } catch (Exception $e) {
            continue;
        }
    }
}

// If conn.php doesn't exist or connection failed, try direct connection
if (!$db_connected) {
    try {
        $databases = ['foodtogo'];
        $db_host = 'localhost';
        $db_user = 'root';
        $db_pass = '';
        
        foreach ($databases as $db_name) {
            $test_conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
            if (!$test_conn->connect_error) {
                $conn = $test_conn;
                $db_connected = true;
                break;
            }
        }
    } catch (Exception $e) {
        header('HTTP/1.1 500 Internal Server Error');
        echo json_encode(['error' => 'Database connection failed']);
        exit();
    }
}

if (!$db_connected || !$conn) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

try {
    // Fetch order details with customer info and delivery info
    $order_sql = "SELECT o.*, u.fullname as customer_name, u.email as customer_email, u.phone as customer_phone,
                         d.delivery_address as delivery_delivery_address, d.delivery_status,
                         COALESCE(d.delivery_address, o.delivery_address) as delivery_address
                 FROM orders o 
                 LEFT JOIN users u ON o.user_id = u.id 
                 LEFT JOIN deliveries d ON d.order_id = o.id AND d.rider_id = ?
                 WHERE o.id = ?";
    $order_stmt = $conn->prepare($order_sql);
    $order_stmt->bind_param("ii", $rider_id, $order_id);
    $order_stmt->execute();
    $order_result = $order_stmt->get_result();
    $order = $order_result->fetch_assoc();

    if (!$order) {
        header('HTTP/1.1 404 Not Found');
        echo json_encode(['error' => 'Order not found or you do not have permission to view it']);
        exit();
    }

    // Ensure delivery_address is set (COALESCE in query should handle this, but just in case)
    if (empty($order['delivery_address'])) {
        $order['delivery_address'] = 'N/A';
    }

    // Fetch order items - using the same approach as order_success.php
    $items = [];
    
    // First try to get order items from order_items table
    try {
        $items_sql = "SELECT oi.*, mi.name, mi.description, mi.category, mi.image_url, mi.price as menu_price
                     FROM order_items oi
                     LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id
                     WHERE oi.order_id = ?";
        $items_stmt = $conn->prepare($items_sql);
        $items_stmt->bind_param("i", $order_id);
        $items_stmt->execute();
        $items_result = $items_stmt->get_result();
        
        while ($item = $items_result->fetch_assoc()) {
            $items[] = $item;
        }
        $items_stmt->close();
    } catch (Exception $e) {
        // If order_items table doesn't exist or query fails, try alternative
        try {
            $items_sql = "SELECT * FROM order_items WHERE order_id = ?";
            $items_stmt = $conn->prepare($items_sql);
            $items_stmt->bind_param("i", $order_id);
            $items_stmt->execute();
            $items_result = $items_stmt->get_result();
            
            while ($item = $items_result->fetch_assoc()) {
                $items[] = $item;
            }
            $items_stmt->close();
        } catch (Exception $e2) {
            // Continue to parse from string
        }
    }
    
    // If no items from order_items table, parse from order_items string column
    // This is the primary method for COD and PayMongo orders
    if (empty($items) && !empty($order['order_items'])) {
        $parsedItems = parseOrderItemsString($order['order_items'], $conn);
        $items = $parsedItems;
    }

    // Combine order data with items
    $order['items'] = $items;

    // Calculate total quantity
    $total_quantity = 0;
    foreach ($items as $item) {
        $total_quantity += intval($item['quantity'] ?? 1);
    }
    $order['total_quantity'] = $total_quantity;

    // Calculate subtotal from items (no delivery or service fees)
    $calculated_subtotal = 0;
    foreach ($items as $item) {
        if (isset($item['total_price'])) {
            $calculated_subtotal += floatval($item['total_price']);
        } elseif (isset($item['price']) && isset($item['quantity'])) {
            $calculated_subtotal += floatval($item['price']) * intval($item['quantity']);
        } elseif (isset($item['menu_price']) && isset($item['quantity'])) {
            $calculated_subtotal += floatval($item['menu_price']) * intval($item['quantity']);
        }
    }
    
    // Update total_amount to be subtotal only (no delivery or service fees)
    $order['total_amount'] = $calculated_subtotal;
    $order['subtotal'] = $calculated_subtotal;

    header('Content-Type: application/json');
    echo json_encode($order);

} catch (Exception $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['error' => $e->getMessage()]);
} finally {
    if ($conn) {
        $conn->close();
    }
}

// Function to parse order items string from database
// Format: "Item Name x2 ₱100.00, Item2 x1 ₱50.00"
function parseOrderItemsString($orderItemsString, $conn) {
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
                $totalPrice = (float)str_replace(',', '', $matches[3]);
                $quantity = (int)$matches[2];
                $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                
                $itemName = trim($matches[1]);
                
                // Fetch product image, description, and PRICE from menu_items table
                // Get the actual price from menu_items to ensure accuracy
                $image_url = '';
                $description = '';
                $menu_price = 0; // Price from menu_items table
                if ($conn) {
                    $menu_query = "SELECT image_url, description, price FROM menu_items WHERE name = ? LIMIT 1";
                    $menu_stmt = $conn->prepare($menu_query);
                    if ($menu_stmt) {
                        $menu_stmt->bind_param("s", $itemName);
                        $menu_stmt->execute();
                        $menu_result = $menu_stmt->get_result();
                        
                        if ($menu_result && $menu_result->num_rows > 0) {
                            $menu_data = $menu_result->fetch_assoc();
                            $image_url = $menu_data['image_url'] ?? '';
                            $description = $menu_data['description'] ?? '';
                            $menu_price = floatval($menu_data['price'] ?? 0);
                        }
                        $menu_stmt->close();
                    }
                }
                
                // Use price from menu_items table if available, otherwise fallback to parsed price
                // This ensures we get the correct current price from the menu
                if ($menu_price > 0) {
                    $unitPrice = $menu_price;
                    $totalPrice = $menu_price * $quantity;
                } else {
                    // Keep the parsed values if menu price not found
                    // $unitPrice and $totalPrice already calculated above
                }
                
                $items[] = [
                    'name' => $itemName,
                    'quantity' => $quantity,
                    'price' => $unitPrice, // Price per unit
                    'menu_price' => $unitPrice,
                    'total_price' => $totalPrice,
                    'image_url' => $image_url,
                    'description' => $description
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
                    $totalPrice = (float)str_replace(',', '', $priceMatch[1]);
                    $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                    // Extract name (everything before "x")
                    $name = trim(preg_replace('/\s+x\s*\d+.*$/i', '', $itemString));
                    
                    if (!empty($name)) {
                        // Fetch product image, description, and PRICE from menu_items table
                        // Get the actual price from menu_items to ensure accuracy
                        $image_url = '';
                        $description = '';
                        $menu_price = 0; // Price from menu_items table
                        if ($conn) {
                            $menu_query = "SELECT image_url, description, price FROM menu_items WHERE name = ? LIMIT 1";
                            $menu_stmt = $conn->prepare($menu_query);
                            if ($menu_stmt) {
                                $menu_stmt->bind_param("s", $name);
                                $menu_stmt->execute();
                                $menu_result = $menu_stmt->get_result();
                                
                                if ($menu_result && $menu_result->num_rows > 0) {
                                    $menu_data = $menu_result->fetch_assoc();
                                    $image_url = $menu_data['image_url'] ?? '';
                                    $description = $menu_data['description'] ?? '';
                                    $menu_price = floatval($menu_data['price'] ?? 0);
                                }
                                $menu_stmt->close();
                            }
                        }
                        
                        // Use price from menu_items table if available, otherwise fallback to parsed price
                        // This ensures we get the correct current price from the menu
                        if ($menu_price > 0) {
                            $unitPrice = $menu_price;
                            $totalPrice = $menu_price * $quantity;
                        } else {
                            // Keep the parsed values if menu price not found
                            // $unitPrice and $totalPrice already calculated above
                        }
                        
                        $items[] = [
                            'name' => $name,
                            'quantity' => $quantity,
                            'price' => $unitPrice,
                            'menu_price' => $unitPrice,
                            'total_price' => $totalPrice,
                            'image_url' => $image_url,
                            'description' => $description
                        ];
                    }
                }
            }
        }
    }
    
    return $items;
}
?>

