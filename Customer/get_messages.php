<?php
// get_messages.php - API endpoint for retrieving messages
session_start();
include("conn.php");
header('Content-Type: application/json');

if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser'] === null) {
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

$user_id = $_SESSION['currentUser']['id'];
$conversation_id = isset($_GET['conversation_id']) ? intval($_GET['conversation_id']) : 0;
$last_message_id = isset($_GET['last_message_id']) ? intval($_GET['last_message_id']) : 0;
$new_only = isset($_GET['new_only']) ? intval($_GET['new_only']) : 0;
$limit = 50;

if (!$conversation_id) {
    echo json_encode(['error' => 'Missing conversation_id']);
    exit;
}

// Verify conversation exists and user is part of it
$check_stmt = $conn->prepare("SELECT id FROM conversations WHERE id = ? AND customer_id = ?");
$check_stmt->bind_param("ii", $conversation_id, $user_id);
$check_stmt->execute();
$check_result = $check_stmt->get_result();

if ($check_result->num_rows === 0) {
    echo json_encode(['error' => 'Conversation not found']);
    $check_stmt->close();
    exit;
}
$check_stmt->close();

// Mark messages as read
$mark_read_stmt = $conn->prepare("UPDATE messages SET read_at = NOW() WHERE conversation_id = ? AND sender_id != ? AND read_at IS NULL");
$mark_read_stmt->bind_param("ii", $conversation_id, $user_id);
$mark_read_stmt->execute();
$mark_read_stmt->close();

if ($new_only) {
    // Get only new messages after last_message_id
    $query = "
        SELECT m.id, m.conversation_id, m.sender_id, m.message, m.attachment_path, m.created_at, u.fullname as sender_name
        FROM messages m
        LEFT JOIN users u ON m.sender_id = u.id
        WHERE m.conversation_id = ? AND m.id > ?
        ORDER BY m.created_at ASC
        LIMIT ?
    ";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iii", $conversation_id, $last_message_id, $limit);
} else if ($last_message_id > 0) {
    // Get older messages (for infinite scroll)
    $query = "
        SELECT m.id, m.conversation_id, m.sender_id, m.message, m.attachment_path, m.created_at, u.fullname as sender_name
        FROM messages m
        LEFT JOIN users u ON m.sender_id = u.id
        WHERE m.conversation_id = ? AND m.id < ?
        ORDER BY m.created_at DESC
        LIMIT ?
    ";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iii", $conversation_id, $last_message_id, $limit);
} else {
    // Get latest messages
    $query = "
        SELECT m.id, m.conversation_id, m.sender_id, m.message, m.attachment_path, m.created_at, u.fullname as sender_name
        FROM messages m
        LEFT JOIN users u ON m.sender_id = u.id
        WHERE m.conversation_id = ?
        ORDER BY m.created_at DESC
        LIMIT ?
    ";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $conversation_id, $limit);
}

$stmt->execute();
$result = $stmt->get_result();
$messages = [];

while ($row = $result->fetch_assoc()) {
    $messages[] = $row;
}

$stmt->close();

// Check if there are more messages
$has_more = false;
if (!$new_only && count($messages) > 0) {
    $oldest_id = min(array_column($messages, 'id'));
    $check_more_stmt = $conn->prepare("SELECT COUNT(*) as count FROM messages WHERE conversation_id = ? AND id < ?");
    $check_more_stmt->bind_param("ii", $conversation_id, $oldest_id);
    $check_more_stmt->execute();
    $check_more_result = $check_more_stmt->get_result();
    $has_more = $check_more_result->fetch_assoc()['count'] > 0;
    $check_more_stmt->close();
}

echo json_encode([
    'messages' => $messages,
    'has_more' => $has_more
]);
?>

