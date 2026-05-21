<?php
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser']['type'] !== 'rider') {
    echo json_encode(['total_unread' => 0]);
    exit;
}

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
    $conn = @new mysqli("localhost", "root", "", "foodtogo");
    if ($conn->connect_error) {
        echo json_encode(['total_unread' => 0]);
        exit;
    }
}

require_once __DIR__ . '/message_helpers.php';
$riderId = $_SESSION['currentUser']['id'];
$totalUnread = getRiderUnreadMessages($conn, $riderId);

echo json_encode(['total_unread' => $totalUnread]);

if ($conn) {
    $conn->close();
}



