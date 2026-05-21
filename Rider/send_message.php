<?php
// send_message.php - API endpoint for sending messages (Rider)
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

$conversation_id = isset($_POST['conversation_id']) ? intval($_POST['conversation_id']) : 0;
$message = isset($_POST['message']) ? trim($_POST['message']) : '';
$attachment_path = null;

if (!$conversation_id) {
    echo json_encode(['success' => false, 'error' => 'Missing conversation ID']);
    exit;
}

if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'error' => 'Failed to upload photo']);
        exit;
    }

    $max_size = 5 * 1024 * 1024; // 5MB
    if ($_FILES['photo']['size'] > $max_size) {
        echo json_encode(['success' => false, 'error' => 'Photo must be less than 5MB']);
        exit;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $_FILES['photo']['tmp_name']);
    finfo_close($finfo);

    $allowed_types = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp'
    ];

    if (!array_key_exists($mime_type, $allowed_types)) {
        echo json_encode(['success' => false, 'error' => 'Invalid photo format']);
        exit;
    }

    $uploads_root = realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'messages';
    if (!is_dir($uploads_root)) {
        if (!mkdir($uploads_root, 0777, true) && !is_dir($uploads_root)) {
            echo json_encode(['success' => false, 'error' => 'Unable to create upload directory']);
            exit;
        }
    }

    try {
        $random_hex = bin2hex(random_bytes(4));
    } catch (Exception $e) {
        if (function_exists('openssl_random_pseudo_bytes')) {
            $random_hex = bin2hex(openssl_random_pseudo_bytes(4));
        } else {
            $random_hex = substr(str_shuffle('0123456789abcdef'), 0, 8);
        }
    }

    $filename = 'msg_' . time() . '_' . $random_hex . '.' . $allowed_types[$mime_type];
    $target_path = $uploads_root . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($_FILES['photo']['tmp_name'], $target_path)) {
        echo json_encode(['success' => false, 'error' => 'Failed to save uploaded photo']);
        exit;
    }

    // Store relative path accessible from Rider/Customer directories
    $attachment_path = '../uploads/messages/' . $filename;
}

if ($message === '' && !$attachment_path) {
    echo json_encode(['success' => false, 'error' => 'Message or photo is required']);
    exit;
}

// Verify conversation exists and rider is part of it
$check_stmt = $conn->prepare("SELECT id FROM conversations WHERE id = ? AND rider_id = ?");
$check_stmt->bind_param("ii", $conversation_id, $rider_id);
$check_stmt->execute();
$check_result = $check_stmt->get_result();

if ($check_result->num_rows === 0) {
    echo json_encode(['success' => false, 'error' => 'Conversation not found']);
    $check_stmt->close();
    exit;
}
$check_stmt->close();

// Insert message
$insert_stmt = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message, attachment_path) VALUES (?, ?, ?, ?)");
$insert_stmt->bind_param("iiss", $conversation_id, $rider_id, $message, $attachment_path);

if ($insert_stmt->execute()) {
    $message_id = $conn->insert_id;
    
    // Update conversation updated_at
    $update_stmt = $conn->prepare("UPDATE conversations SET updated_at = NOW() WHERE id = ?");
    $update_stmt->bind_param("i", $conversation_id);
    $update_stmt->execute();
    $update_stmt->close();
    
    // Get sender name
    $sender_stmt = $conn->prepare("SELECT fullname FROM users WHERE id = ?");
    $sender_stmt->bind_param("i", $rider_id);
    $sender_stmt->execute();
    $sender_result = $sender_stmt->get_result();
    $sender_name = $sender_result->fetch_assoc()['fullname'] ?? 'You';
    $sender_stmt->close();
    
    // Get created message
    $get_msg_stmt = $conn->prepare("SELECT id, conversation_id, sender_id, message, attachment_path, created_at FROM messages WHERE id = ?");
    $get_msg_stmt->bind_param("i", $message_id);
    $get_msg_stmt->execute();
    $msg_result = $get_msg_stmt->get_result();
    $message_data = $msg_result->fetch_assoc();
    $message_data['sender_name'] = $sender_name;
    $get_msg_stmt->close();
    
    $insert_stmt->close();
    
    echo json_encode([
        'success' => true,
        'message' => $message_data
    ]);
} else {
    echo json_encode(['success' => false, 'error' => 'Failed to send message: ' . $conn->error]);
    $insert_stmt->close();
}
?>

