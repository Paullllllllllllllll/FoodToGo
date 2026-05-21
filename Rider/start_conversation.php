<?php
// start_conversation.php - API endpoint for starting a new conversation (Rider)
session_start();

// Check if user is logged in and is a rider
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser']['type'] !== 'rider') {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

// Try to include conn.php
$conn_paths = [
    '../Customer/conn.php',
    '../conn.php',
    '../../conn.php',
    'conn.php'
];

$conn = null;
foreach ($conn_paths as $path) {
    if (file_exists($path)) {
        try {
            include $path;
            if ($conn && $conn->ping()) {
                break;
            }
        } catch (Exception $e) {
            continue;
        }
    }
}

if (!$conn) {
    $conn = new mysqli("localhost", "root", "", "foodtogo");
    if ($conn->connect_error) {
        echo json_encode(['success' => false, 'error' => 'Database connection failed']);
        exit;
    }
}

header('Content-Type: application/json');

$rider_id = $_SESSION['currentUser']['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

$order_id = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
$customer_id = isset($_POST['customer_id']) ? intval($_POST['customer_id']) : 0;

if (!$order_id || !$customer_id) {
    echo json_encode(['success' => false, 'error' => 'Missing required parameters']);
    exit;
}

// Verify that the rider is assigned to this delivery
$check_delivery = $conn->prepare("SELECT id FROM deliveries WHERE order_id = ? AND rider_id = ?");
$check_delivery->bind_param("ii", $order_id, $rider_id);
$check_delivery->execute();
$delivery_result = $check_delivery->get_result();

if ($delivery_result->num_rows === 0) {
    echo json_encode(['success' => false, 'error' => 'You are not assigned to this delivery']);
    $check_delivery->close();
    exit;
}
$check_delivery->close();

// Check if conversation already exists between this customer and rider (any order)
$check_conv = $conn->prepare("SELECT id FROM conversations WHERE rider_id = ? AND customer_id = ? ORDER BY updated_at DESC LIMIT 1");
$check_conv->bind_param("ii", $rider_id, $customer_id);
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
    
    // Get rider name
    $rider_query = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
    $rider_query->bind_param("i", $rider_id);
    $rider_query->execute();
    $rider_result = $rider_query->get_result();
    $rider_name = $rider_result->num_rows > 0 ? $rider_result->fetch_assoc()['fullname'] : 'Delivery Rider';
    $rider_query->close();
    
    // Send initial greeting message from rider
    $initial_message = "Hello! I'm {$rider_name}, your delivery rider. I'll be handling your order delivery. Feel free to contact me if you have any questions!";
    $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
    $insert_msg->bind_param("iis", $conv_id, $rider_id, $initial_message);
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

