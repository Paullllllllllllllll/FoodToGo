<?php
// start_conversation.php - API endpoint for starting a new conversation (Customer)
session_start();
include("conn.php");
header('Content-Type: application/json');

if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser'] === null) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$customer_id = $_SESSION['currentUser']['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

$order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
$rider_id = isset($_POST['rider_id']) ? intval($_POST['rider_id']) : 0;

if (!$order_id || !$rider_id) {
    echo json_encode(['success' => false, 'error' => 'Missing required parameters']);
    exit;
}

// Verify that the order belongs to the customer
$check_order = $conn->prepare("SELECT id FROM orders WHERE id = ? AND user_id = ?");
$check_order->bind_param("ii", $order_id, $customer_id);
$check_order->execute();
$order_result = $check_order->get_result();

if ($order_result->num_rows === 0) {
    echo json_encode(['success' => false, 'error' => 'Order not found or you do not have permission']);
    $check_order->close();
    exit;
}
$check_order->close();

// Verify that the rider is assigned to this delivery
$check_delivery = $conn->prepare("SELECT id FROM deliveries WHERE order_id = ? AND rider_id = ?");
$check_delivery->bind_param("ii", $order_id, $rider_id);
$check_delivery->execute();
$delivery_result = $check_delivery->get_result();

if ($delivery_result->num_rows === 0) {
    echo json_encode(['success' => false, 'error' => 'Rider is not assigned to this delivery']);
    $check_delivery->close();
    exit;
}
$check_delivery->close();

// Check if conversation already exists between this customer and rider (any order)
$check_conv = $conn->prepare("SELECT id FROM conversations WHERE customer_id = ? AND rider_id = ? ORDER BY updated_at DESC LIMIT 1");
$check_conv->bind_param("ii", $customer_id, $rider_id);
$check_conv->execute();
$conv_result = $check_conv->get_result();

if ($conv_result->num_rows > 0) {
    $existing_conv = $conv_result->fetch_assoc();
    $conv_id = $existing_conv['id'];
    
    // Update the existing conversation with the current order_id if it's different
    $update_conv = $conn->prepare("UPDATE conversations SET order_id = ?, updated_at = NOW() WHERE id = ?");
    $update_conv->bind_param("ii", $order_id, $conv_id);
    $update_conv->execute();
    $update_conv->close();
    
    echo json_encode([
        'success' => true,
        'conversation_id' => $conv_id,
        'message' => 'Using existing conversation'
    ]);
    $check_conv->close();
    exit;
}
$check_conv->close();

// Create new conversation
$create_conv = $conn->prepare("INSERT INTO conversations (customer_id, rider_id, order_id) VALUES (?, ?, ?)");
$create_conv->bind_param("iii", $customer_id, $rider_id, $order_id);

if ($create_conv->execute()) {
    $conv_id = $conn->insert_id;
    
    // Get customer name
    $customer_query = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
    $customer_query->bind_param("i", $customer_id);
    $customer_query->execute();
    $customer_result = $customer_query->get_result();
    $customer_name = $customer_result->num_rows > 0 ? $customer_result->fetch_assoc()['fullname'] : 'Customer';
    $customer_query->close();
    
    // Send initial greeting message from customer
    $initial_message = "Hello! I'm {$customer_name}, the customer for Order #{$order_id}. I'd like to get in touch about my delivery.";
    $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
    $insert_msg->bind_param("iis", $conv_id, $customer_id, $initial_message);
    $insert_msg->execute();
    $insert_msg->close();
    
    $create_conv->close();
    
    echo json_encode([
        'success' => true,
        'conversation_id' => $conv_id,
        'message' => 'Conversation started successfully'
    ]);
} else {
    echo json_encode(['success' => false, 'error' => 'Failed to create conversation: ' . $conn->error]);
    $create_conv->close();
}
?>

