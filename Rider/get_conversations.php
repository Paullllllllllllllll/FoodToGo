<?php
// get_conversations.php - API endpoint for retrieving conversations list (Rider)
session_start();

// Check if user is logged in and is a rider
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser']['type'] !== 'rider') {
    echo json_encode(['error' => 'Not authenticated']);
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
        echo json_encode(['error' => 'Database connection failed']);
        exit;
    }
}

header('Content-Type: application/json');

$rider_id = $_SESSION['currentUser']['id'];

$conversations_query = "
    SELECT c.*, 
           u.fullname as customer_name,
           u.id as customer_id,
           (SELECT message FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) as last_message,
           (SELECT attachment_path FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) as last_attachment,
           (SELECT created_at FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) as last_message_time,
           (SELECT COUNT(*) FROM messages WHERE conversation_id = c.id AND sender_id != ? AND (read_at IS NULL OR read_at = '')) as unread_count,
           o.id as order_number,
           o.status as order_status
    FROM conversations c
    LEFT JOIN users u ON c.customer_id = u.id
    LEFT JOIN orders o ON c.order_id = o.id
    WHERE c.rider_id = ?
    ORDER BY c.updated_at DESC
";

$stmt = $conn->prepare($conversations_query);
$stmt->bind_param("ii", $rider_id, $rider_id);
$stmt->execute();
$conversations_result = $stmt->get_result();
$conversations = [];

while ($row = $conversations_result->fetch_assoc()) {
    $conversations[] = $row;
}

$stmt->close();

echo json_encode(['conversations' => $conversations]);
?>

