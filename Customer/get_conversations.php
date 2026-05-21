<?php
// get_conversations.php - API endpoint for retrieving conversations list
session_start();
include("conn.php");
header('Content-Type: application/json');

if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser'] === null) {
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

$user_id = $_SESSION['currentUser']['id'];

$conversations_query = "
    SELECT c.*, 
           CASE 
               WHEN c.rider_id IS NOT NULL THEN r.fullname
               WHEN c.admin_id IS NOT NULL THEN a.fullname
               ELSE 'Support'
           END as other_user_name,
           CASE 
               WHEN c.rider_id IS NOT NULL THEN r.id
               WHEN c.admin_id IS NOT NULL THEN a.id
               ELSE NULL
           END as other_user_id,
           CASE 
               WHEN c.rider_id IS NOT NULL THEN 'rider'
               WHEN c.admin_id IS NOT NULL THEN 'admin'
               ELSE 'support'
           END as other_user_type,
           (SELECT message FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) as last_message,
           (SELECT attachment_path FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) as last_attachment,
           (SELECT created_at FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) as last_message_time,
           (SELECT COUNT(*) FROM messages WHERE conversation_id = c.id AND sender_id != ? AND read_at IS NULL) as unread_count
    FROM conversations c
    LEFT JOIN users r ON c.rider_id = r.id
    LEFT JOIN users a ON c.admin_id = a.id
    WHERE c.customer_id = ?
    ORDER BY c.updated_at DESC
";

$stmt = $conn->prepare($conversations_query);
$stmt->bind_param("ii", $user_id, $user_id);
$stmt->execute();
$conversations_result = $stmt->get_result();
$conversations = [];

while ($row = $conversations_result->fetch_assoc()) {
    $conversations[] = $row;
}

$stmt->close();

echo json_encode(['conversations' => $conversations]);
?>

