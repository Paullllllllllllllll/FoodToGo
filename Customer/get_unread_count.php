<?php
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser'] === null) {
    echo json_encode(['total_unread' => 0]);
    exit;
}

$currentUser = $_SESSION['currentUser'];
$customerId = $currentUser['id'] ?? null;
$userType = $currentUser['type'] ?? $currentUser['role'] ?? null;

if (!$customerId || $userType !== 'customer') {
    echo json_encode(['total_unread' => 0]);
    exit;
}

require_once __DIR__ . '/conn.php';

if (!$conn || $conn->connect_errno) {
    $conn = @new mysqli("localhost", "root", "", "foodtogo");
    if ($conn->connect_errno) {
        echo json_encode(['total_unread' => 0]);
        exit;
    }
}

$sql = "
    SELECT COUNT(*) AS total_unread
    FROM messages m
    INNER JOIN conversations c ON m.conversation_id = c.id
    WHERE c.customer_id = ?
      AND m.sender_id != ?
      AND (m.read_at IS NULL OR m.read_at = '')
";

$totalUnread = 0;

if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param('ii', $customerId, $customerId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && ($row = $result->fetch_assoc())) {
        $totalUnread = intval($row['total_unread'] ?? 0);
    }
    $stmt->close();
}

echo json_encode(['total_unread' => $totalUnread]);

if ($conn) {
    $conn->close();
}

