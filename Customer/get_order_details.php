<?php
session_start();
include("conn.php");

// Check if user is logged in
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser'] === null) {
    header('HTTP/1.1 401 Unauthorized');
    exit('Unauthorized');
}

if (!isset($_GET['order_id']) || empty($_GET['order_id'])) {
    header('HTTP/1.1 400 Bad Request');
    exit('Order ID is required');
}

$order_id = intval($_GET['order_id']);
$user_id = $_SESSION['currentUser']['id'];

try {
    // Fetch order details, ensuring the order belongs to the current user
    $order_sql = "SELECT o.*, u.fullname as customer_name, u.email as customer_email
                 FROM orders o 
                 LEFT JOIN users u ON o.user_id = u.id 
                 WHERE o.id = ? AND o.user_id = ?";
    $order_stmt = $conn->prepare($order_sql);
    $order_stmt->bind_param("ii", $order_id, $user_id);
    $order_stmt->execute();
    $order_result = $order_stmt->get_result();
    $order = $order_result->fetch_assoc();

    if (!$order) {
        header('HTTP/1.1 404 Not Found');
        exit('Order not found or you do not have permission to view it.');
    }

    // Fetch order items with quantity
    $items_sql = "SELECT oi.*, mi.name, mi.description, mi.category, mi.image_url, mi.price as menu_price
                 FROM order_items oi
                 LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id
                 WHERE oi.order_id = ?";
    $items_stmt = $conn->prepare($items_sql);
    $items_stmt->bind_param("i", $order_id);
    $items_stmt->execute();
    $items_result = $items_stmt->get_result();
    $items = [];

    while ($item = $items_result->fetch_assoc()) {
        $items[] = $item;
    }

    // Combine order data with items
    $order['items'] = $items;

    // Calculate total quantity
    $total_quantity = 0;
    foreach ($items as $item) {
        $total_quantity += intval($item['quantity']);
    }
    $order['total_quantity'] = $total_quantity;

    header('Content-Type: application/json');
    echo json_encode($order);

} catch (Exception $e) {
    header('HTTP/1.1 500 Internal Server Error');
    echo json_encode(['error' => $e->getMessage()]);
}
?>