<?php
// messages.php - Messaging System
session_start();
include("conn.php");

// Function to validate customer session and check for blocked status
function validateCustomerSession() {
    global $conn;
    
    // If user is logged in, verify their status
    if (isset($_SESSION['currentUser']) && $_SESSION['currentUser'] !== null) {
        $userId = $_SESSION['currentUser']['id'];
        $userType = $_SESSION['currentUser']['type'] ?? $_SESSION['currentUser']['role'] ?? '';
        
        // If rider tries to access customer pages, redirect to rider dashboard
        if ($userType === 'rider') {
            $_SESSION['login_error'] = "❌ Riders cannot access customer pages.";
            header('Location: ../Rider/rider_dashboard.php');
            exit();
        }
        
        // Check if customer is blocked
        $check_sql = "SELECT status, role FROM users WHERE id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $userId);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result && $check_result->num_rows > 0) {
            $user_data = $check_result->fetch_assoc();
            
            // If customer is blocked, log them out and redirect
            if (isset($user_data['status']) && $user_data['status'] === 'inactive' && $user_data['role'] === 'customer') {
                // Clear session
                $_SESSION['currentUser'] = null;
                $_SESSION['loggedin'] = false;
                $_SESSION['cart'] = [];
                $_SESSION['selectedAddress'] = null;
                $_SESSION['login_error'] = "❌ Your account has been blocked. Please contact support.";
                $check_stmt->close();
                header('Location: Menu.php');
                exit();
            }
        }
        $check_stmt->close();
    }
}

// Validate customer session
validateCustomerSession();

// Redirect to login if user is not logged in
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser'] === null) {
    header('Location: Menu.php');
    exit;
}

$user = $_SESSION['currentUser'];
$user_id = $user['id'];

// Create conversations and messages tables if they don't exist
$createConversationsTable = "
    CREATE TABLE IF NOT EXISTS conversations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        customer_id INT NOT NULL,
        rider_id INT NULL,
        admin_id INT NULL,
        order_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_customer (customer_id),
        INDEX idx_rider (rider_id),
        INDEX idx_order (order_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";

$createMessagesTable = "
    CREATE TABLE IF NOT EXISTS messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        conversation_id INT NOT NULL,
        sender_id INT NOT NULL,
        message TEXT NOT NULL,
        attachment_path VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        read_at TIMESTAMP NULL,
        INDEX idx_conversation (conversation_id),
        INDEX idx_sender (sender_id),
        INDEX idx_created (created_at),
        FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";

$conn->query($createConversationsTable);
$conn->query($createMessagesTable);

// Check and add missing columns to conversations table if it already existed
try {
    // Check if conversations table exists
    $table_check = $conn->query("SHOW TABLES LIKE 'conversations'");
    if ($table_check && $table_check->num_rows > 0) {
        // Check if customer_id column exists (most important - must exist first)
        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'customer_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE conversations ADD COLUMN customer_id INT NOT NULL");
            // Add index if it doesn't exist
            $index_check = $conn->query("SHOW INDEX FROM conversations WHERE Key_name = 'idx_customer'");
            if ($index_check && $index_check->num_rows == 0) {
                $conn->query("ALTER TABLE conversations ADD INDEX idx_customer (customer_id)");
            }
            if ($index_check) $index_check->close();
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'rider_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            // Check if customer_id exists to determine position
            $customer_check = $conn->query("SHOW COLUMNS FROM conversations LIKE 'customer_id'");
            if ($customer_check && $customer_check->num_rows > 0) {
                $conn->query("ALTER TABLE conversations ADD COLUMN rider_id INT NULL AFTER customer_id");
            } else {
                $conn->query("ALTER TABLE conversations ADD COLUMN rider_id INT NULL");
            }
            if ($customer_check) $customer_check->close();
            
            // Add index if it doesn't exist
            $index_check = $conn->query("SHOW INDEX FROM conversations WHERE Key_name = 'idx_rider'");
            if ($index_check && $index_check->num_rows == 0) {
                $conn->query("ALTER TABLE conversations ADD INDEX idx_rider (rider_id)");
            }
            if ($index_check) $index_check->close();
        }
        if ($check_columns) $check_columns->close();

        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'admin_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE conversations ADD COLUMN admin_id INT NULL AFTER rider_id");
        }
        if ($check_columns) $check_columns->close();

        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'order_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE conversations ADD COLUMN order_id INT NULL AFTER admin_id");
            $conn->query("ALTER TABLE conversations ADD INDEX idx_order (order_id)");
        }
        if ($check_columns) $check_columns->close();

        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'created_at'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE conversations ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
        if ($check_columns) $check_columns->close();

        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'updated_at'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE conversations ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        }
        if ($check_columns) $check_columns->close();
    }
    if ($table_check) $table_check->close();

    // Check and add missing columns to messages table if it already existed
    $table_check = $conn->query("SHOW TABLES LIKE 'messages'");
    if ($table_check && $table_check->num_rows > 0) {
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'message'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN message TEXT NOT NULL");
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'attachment_path'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN attachment_path VARCHAR(255) NULL");
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'read_at'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN read_at TIMESTAMP NULL");
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'created_at'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
        if ($check_columns) $check_columns->close();
        
        // Check if conversation_id column exists
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'conversation_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN conversation_id INT NOT NULL");
        }
        if ($check_columns) $check_columns->close();
        
        // Check if sender_id column exists
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'sender_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN sender_id INT NOT NULL");
        }
        if ($check_columns) $check_columns->close();
    }
    if ($table_check) $table_check->close();
} catch (Exception $e) {
    // Log error but continue - table creation should handle it
    error_log("Migration error: " . $e->getMessage());
}

// Get user's conversations
// First check if conversations table has required columns
$has_customer_id = false;
$has_message_column = false;
$has_attachment_column = false;
try {
    $table_exists = $conn->query("SHOW TABLES LIKE 'conversations'");
    if ($table_exists && $table_exists->num_rows > 0) {
        $customer_check = $conn->query("SHOW COLUMNS FROM conversations LIKE 'customer_id'");
        $has_customer_id = $customer_check && $customer_check->num_rows > 0;
        if ($customer_check) $customer_check->close();
    }
    if ($table_exists) $table_exists->close();
    
    $table_exists = $conn->query("SHOW TABLES LIKE 'messages'");
    if ($table_exists && $table_exists->num_rows > 0) {
        $messages_table_check = $conn->query("SHOW COLUMNS FROM messages LIKE 'message'");
        $has_message_column = $messages_table_check && $messages_table_check->num_rows > 0;
        if ($messages_table_check) $messages_table_check->close();
        
        $attachments_table_check = $conn->query("SHOW COLUMNS FROM messages LIKE 'attachment_path'");
        $has_attachment_column = $attachments_table_check && $attachments_table_check->num_rows > 0;
        if ($attachments_table_check) $attachments_table_check->close();
    }
    if ($table_exists) $table_exists->close();
} catch (Exception $e) {
    error_log("Error checking tables: " . $e->getMessage());
}

// If customer_id doesn't exist, we can't proceed with the query
if (!$has_customer_id) {
    $conversations = [];
    $current_conversation_id = null;
    $current_conversation = null;
    $available_orders = [];
    $total_unread = 0;
} else {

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
           " . ($has_message_column ? "(SELECT message FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1)" : "NULL") . " as last_message,
           " . ($has_attachment_column ? "(SELECT attachment_path FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1)" : "NULL") . " as last_attachment,
           (SELECT created_at FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) as last_message_time,
           (SELECT COUNT(*) FROM messages WHERE conversation_id = c.id AND sender_id != ? AND (read_at IS NULL OR read_at = '')) as unread_count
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

    // Calculate total unread messages
    $total_unread = 0;
    foreach ($conversations as $conv) {
        $total_unread += intval($conv['unread_count'] ?? 0);
    }

    // Get current conversation ID from URL
    $current_conversation_id = isset($_GET['t_id']) ? intval($_GET['t_id']) : (count($conversations) > 0 ? $conversations[0]['id'] : null);

    // Get current conversation details
    $current_conversation = null;
    if ($current_conversation_id) {
        foreach ($conversations as $conv) {
            if ($conv['id'] == $current_conversation_id) {
                $current_conversation = $conv;
                break;
            }
        }
    }
    
    // Get orders with assigned riders that don't have conversations yet
    $available_orders_query = "
        SELECT DISTINCT o.id as order_id, 
               o.status as order_status,
               d.rider_id,
               r.fullname as rider_name,
               o.order_date
        FROM orders o
        INNER JOIN deliveries d ON o.id = d.order_id
        INNER JOIN users r ON d.rider_id = r.id
        LEFT JOIN conversations c ON c.order_id = o.id AND c.customer_id = ?
        WHERE o.user_id = ? 
          AND d.rider_id IS NOT NULL
          AND c.id IS NULL
          AND (o.status = 'Out for Delivery' OR o.status = 'preparing' OR o.status = 'ready for pickup')
        ORDER BY o.order_date DESC
        LIMIT 10
    ";
    
    $stmt = $conn->prepare($available_orders_query);
    $stmt->bind_param("ii", $user_id, $user_id);
    $stmt->execute();
    $orders_result = $stmt->get_result();
    $available_orders = [];
    while ($row = $orders_result->fetch_assoc()) {
        $available_orders[] = $row;
    }
    $stmt->close();
}

// Include navbar
include '../navbar.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - FOOD-2-GO</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f5f5;
            padding-top: 80px;
        }

        /* Profile Dropdown Styles */
        .profile-dropdown {
            position: relative;
            display: inline-block;
        }

        .profile-btn {
            background: #f8f9fa;
            border: 2px solid #e9ecef;
            border-radius: 30px;
            padding: 10px 20px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 500;
            color: #1A1A2E;
            transition: all 0.3s ease;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            white-space: nowrap;
        }

        .profile-btn:hover {
            background: rgba(255, 107, 53, 0.1);
            border-color: #FF6B35;
            transform: translateY(-2px);
        }

        .profile-btn i:first-child {
            font-size: 18px;
            color: #FF6B35;
        }

        .profile-btn i:last-child {
            font-size: 12px;
            transition: all 0.3s ease;
        }

        .profile-dropdown.active .profile-btn i:last-child {
            transform: rotate(180deg);
        }

        .dropdown-content {
            position: absolute;
            top: 100%;
            right: 0;
            background: white;
            min-width: 200px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.3s ease;
            margin-top: 10px;
            border: 1px solid #e0e0e0;
        }

        .profile-dropdown.active .dropdown-content {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            text-decoration: none;
            color: #1A1A2E;
            transition: all 0.3s ease;
            border-bottom: 1px solid #e0e0e0;
        }

        .dropdown-item:last-child {
            border-bottom: none;
        }

        .dropdown-item:hover {
            background: rgba(255, 107, 53, 0.1);
            color: #FF6B35;
            padding-left: 25px;
        }

        .dropdown-item i {
            width: 16px;
            text-align: center;
            color: #6C757D;
        }

        .dropdown-item:hover i {
            color: #FF6B35;
        }

        .dropdown-divider {
            height: 1px;
            background: #e0e0e0;
            margin: 5px 0;
        }

        .logout-item {
            color: #DC3545;
        }

        .logout-item:hover {
            color: #DC3545;
            background: rgba(220, 53, 69, 0.1);
        }

        .logout-item i {
            color: #DC3545;
        }

        .messages-container {
            max-width: 1400px;
            margin: 20px auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            height: calc(100vh - 120px);
            overflow: hidden;
        }

        .conversations-sidebar {
            width: 350px;
            border-right: 1px solid #e0e0e0;
            display: flex;
            flex-direction: column;
            background: #fafafa;
        }

        .conversations-header {
            padding: 20px;
            border-bottom: 1px solid #e0e0e0;
            background: white;
        }

        .conversations-header h2 {
            font-size: 20px;
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }

        .conversations-header p {
            font-size: 14px;
            color: #666;
        }

        .unread-badge-header {
            display: inline-block;
            background: linear-gradient(135deg, #ff006e 0%, #ef476f 100%);
            color: white;
            border-radius: 12px;
            padding: 4px 12px;
            font-size: 14px;
            font-weight: 700;
            margin-left: 8px;
            box-shadow: 0 2px 8px rgba(255, 0, 110, 0.3);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
        }

        .start-conversation-btn {
            margin: 10px 20px;
            padding: 10px 15px;
            background: #FF6B35;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: background 0.2s;
        }

        .start-conversation-btn:hover {
            background: #e55a2b;
        }

        .conversations-list {
            flex: 1;
            overflow-y: auto;
            padding: 10px;
        }

        .conversation-item {
            display: flex;
            align-items: center;
            padding: 15px;
            margin-bottom: 8px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s;
            background: white;
            border: 1px solid #e0e0e0;
        }

        .conversation-item:hover {
            background: #f5f5f5;
        }

        .conversation-item.active {
            background: #fff5f5;
            border-color: #FF6B35;
        }

        .conversation-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: #FF6B35;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 18px;
            margin-right: 12px;
            flex-shrink: 0;
        }

        .conversation-info {
            flex: 1;
            min-width: 0;
        }

        .conversation-name {
            font-weight: 600;
            font-size: 15px;
            color: #333;
            margin-bottom: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .conversation-last-message {
            font-size: 13px;
            color: #666;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .conversation-time {
            font-size: 12px;
            color: #999;
            margin-top: 4px;
        }

        .conversation-unread {
            background: #FF6B35;
            color: white;
            border-radius: 12px;
            padding: 2px 8px;
            font-size: 11px;
            font-weight: 600;
            margin-left: auto;
        }

        .chat-window {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: white;
        }

        .chat-header {
            padding: 20px;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: white;
        }

        .chat-header-info {
            display: flex;
            align-items: center;
        }

        .chat-header-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: #FF6B35;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 16px;
            margin-right: 12px;
        }

        .chat-header-details h3 {
            font-size: 16px;
            font-weight: 600;
            color: #333;
            margin-bottom: 2px;
        }

        .chat-header-details p {
            font-size: 13px;
            color: #666;
        }

        .chat-header-actions {
            display: flex;
            gap: 15px;
        }

        .chat-header-actions i {
            color: #FF6B35;
            font-size: 18px;
            cursor: pointer;
        }

        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
            background: #f9f9f9;
            display: flex;
            flex-direction: column;
        }

        .message {
            display: flex;
            margin-bottom: 15px;
            align-items: flex-end;
            animation: fadeIn 0.3s;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .message.sent {
            flex-direction: row-reverse;
        }

        .message-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 12px;
            flex-shrink: 0;
            margin: 0 8px;
        }

        .message.received .message-avatar {
            background: #e0e0e0;
            color: #666;
        }

        .message.sent .message-avatar {
            background: #FF6B35;
            color: white;
        }

        .message-content {
            max-width: 60%;
            padding: 12px 16px;
            border-radius: 18px;
            position: relative;
        }

        .message.received .message-content {
            background: #e8e8e8;
            color: #333;
            border-bottom-left-radius: 4px;
        }

        .message.sent .message-content {
            background: #FF6B35;
            color: white;
            border-bottom-right-radius: 4px;
        }

        .message-time {
            font-size: 11px;
            color: #000000;
            margin-top: 4px;
            text-align: right;
        }

        .message.sent .message-time {
            text-align: left;
        }

        .message-status {
            font-size: 10px;
            margin-left: 4px;
        }

        .chat-input-container {
            padding: 20px;
            border-top: 1px solid #e0e0e0;
            background: white;
        }

        .chat-input-form {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .chat-input-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .upload-button {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            border: none;
            background: rgba(255, 107, 53, 0.15);
            color: #FF6B35;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .upload-button:hover {
            background: rgba(255, 107, 53, 0.3);
            transform: scale(1.05);
        }

        .chat-input {
            flex: 1;
            padding: 12px 18px;
            border: 1px solid #e0e0e0;
            border-radius: 25px;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s;
        }

        .chat-input:focus {
            border-color: #FF6B35;
        }

        .send-button {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: #FF6B35;
            color: white;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s;
        }

        .send-button:hover {
            background: #e55a2b;
        }

        .send-button:disabled {
            background: #ccc;
            cursor: not-allowed;
        }

        .photo-preview {
            display: none;
            align-items: center;
            gap: 8px;
            background: rgba(255, 107, 53, 0.12);
            color: #333;
            border-radius: 12px;
            padding: 8px 12px;
            margin-top: 10px;
            font-size: 12px;
        }

        .photo-preview.show {
            display: flex;
        }

        .photo-preview button {
            background: none;
            border: none;
            color: #FF6B35;
            font-size: 18px;
            cursor: pointer;
        }

        .message-attachment {
            margin-top: 12px;
        }

        .message-attachment img {
            max-width: 240px;
            width: 100%;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            cursor: pointer;
        }

        .image-modal {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.8);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            padding: 20px;
        }

        .image-modal.show {
            display: flex;
        }

        .image-modal-content {
            position: relative;
            max-width: 90vw;
            max-height: 90vh;
        }

        .image-modal-content img {
            max-width: 100%;
            max-height: 100%;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }

        .close-image-modal {
            position: absolute;
            top: -15px;
            right: -15px;
            background: white;
            border: none;
            border-radius: 50%;
            width: 32px;
            height: 32px;
            font-size: 18px;
            cursor: pointer;
            color: #333;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
        }

        .empty-state {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: #999;
            padding: 40px;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .loading-messages {
            text-align: center;
            padding: 20px;
            color: #999;
            font-size: 14px;
        }

        .scroll-to-bottom {
            position: absolute;
            bottom: 80px;
            right: 20px;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #FF6B35;
            color: white;
            border: none;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }

        .scroll-to-bottom.show {
            display: flex;
        }

        .order-item:hover {
            background: #f5f5f5;
            border-color: #FF6B35;
        }

        @media (max-width: 768px) {
            .messages-container {
                flex-direction: column;
                height: calc(100vh - 80px);
            }

            .conversations-sidebar {
                width: 100%;
                height: 200px;
                border-right: none;
                border-bottom: 1px solid #e0e0e0;
            }

            .chat-window {
                flex: 1;
            }
        }
    </style>
</head>
<body>
    <div class="messages-container">
        <!-- Conversations Sidebar -->
        <div class="conversations-sidebar">
            <div class="conversations-header">
                <h2>Messages<?php if ($total_unread > 0): ?> <span class="unread-badge-header"><?php echo $total_unread; ?></span><?php endif; ?></h2>
                <p><?php echo count($conversations); ?> clients</p>
            </div>
            <button class="start-conversation-btn" onclick="showStartConversationModal()">
                <i class="fas fa-plus"></i> Start New Conversation
            </button>
            <div class="conversations-list" id="conversationsList">
                <?php if (count($conversations) > 0): ?>
                    <?php foreach ($conversations as $conv): ?>
                        <div class="conversation-item <?php echo ($conv['id'] == $current_conversation_id) ? 'active' : ''; ?>" 
                             onclick="loadConversation(<?php echo $conv['id']; ?>, this)">
                            <div class="conversation-avatar">
                                <?php echo strtoupper(substr($conv['other_user_name'], 0, 1)); ?>
                            </div>
                            <div class="conversation-info">
                                <div class="conversation-name"><?php echo htmlspecialchars($conv['other_user_name']); ?></div>
                                <div class="conversation-last-message">
                                    <?php 
                                    $last_preview = trim($conv['last_message'] ?? '');
                                    if ($last_preview === '' && !empty($conv['last_attachment'])) {
                                        $last_preview = '[Photo]';
                                    }
                                    if ($last_preview !== '') {
                                        $display_preview = mb_substr($last_preview, 0, 30);
                                        echo htmlspecialchars($display_preview) . (mb_strlen($last_preview) > 30 ? '...' : '');
                                    } else {
                                        echo 'No messages yet';
                                    }
                                    ?>
                                </div>
                                <?php if ($conv['last_message_time']): ?>
                                    <div class="conversation-time">
                                        <?php 
                                        $time = strtotime($conv['last_message_time']);
                                        $now = time();
                                        $diff = $now - $time;
                                        if ($diff < 3600) {
                                            echo date('g:i A', $time);
                                        } else if ($diff < 86400) {
                                            echo date('g:i A', $time);
                                        } else {
                                            echo date('M j, g:i A', $time);
                                        }
                                        ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if ($conv['unread_count'] > 0): ?>
                                <div class="conversation-unread"><?php echo $conv['unread_count']; ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-comments"></i>
                        <p>No conversations yet</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Chat Window -->
        <div class="chat-window">
            <?php if ($current_conversation): ?>
                <div class="chat-header">
                    <div class="chat-header-info">
                        <div class="chat-header-avatar">
                            <?php echo strtoupper(substr($current_conversation['other_user_name'], 0, 1)); ?>
                        </div>
                        <div class="chat-header-details">
                            <h3><?php echo htmlspecialchars($current_conversation['other_user_name']); ?></h3>
                            <p><?php echo ucfirst($current_conversation['other_user_type']); ?></p>
                        </div>
                    </div>
                    <div class="chat-header-actions">
                        <i class="fas fa-ellipsis-v"></i>
                    </div>
                </div>

                <div class="chat-messages" id="chatMessages">
                    <div class="loading-messages">Loading messages...</div>
                </div>

                <div class="chat-input-container">
                    <form class="chat-input-form" id="messageForm" onsubmit="sendMessage(event)">
                        <div class="chat-input-actions">
                            <button type="button" class="upload-button" onclick="triggerPhotoUpload()" title="Attach photo">
                                <i class="fas fa-paperclip"></i>
                            </button>
                            <input type="file" id="photoInput" accept="image/*" style="display:none">
                        </div>
                        <input type="text" 
                               class="chat-input" 
                               id="messageInput" 
                               placeholder="Type your message or attach a photo..." 
                               autocomplete="off">
                        <button type="submit" class="send-button" id="sendButton">
                            <i class="fas fa-play"></i>
                        </button>
                    </form>
                    <div class="photo-preview" id="photoPreview">
                        <i class="fas fa-image"></i>
                        <span id="photoPreviewText"></span>
                        <button type="button" id="removePhotoButton" aria-label="Remove photo">&times;</button>
                    </div>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-comments"></i>
                    <p>Select a conversation to start messaging</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Start Conversation Modal -->
    <div class="modal" id="startConversationModal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5);">
        <div class="modal-content" style="background: white; margin: 5% auto; padding: 20px; border-radius: 12px; width: 90%; max-width: 500px; max-height: 80vh; overflow-y: auto;">
            <div class="modal-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="margin: 0;">Start New Conversation</h3>
                <button class="close-modal" onclick="closeStartConversationModal()" style="background: none; border: none; font-size: 24px; cursor: pointer; color: #999;">&times;</button>
            </div>
            <div id="ordersList">
                <?php if (count($available_orders) > 0): ?>
                    <?php foreach ($available_orders as $order): ?>
                        <div class="order-item" onclick="startConversation(<?php echo $order['order_id']; ?>, <?php echo $order['rider_id']; ?>)" style="padding: 15px; border: 1px solid #e0e0e0; border-radius: 8px; margin-bottom: 10px; cursor: pointer; transition: all 0.2s;">
                            <h4 style="margin-bottom: 5px; color: #333;"><?php echo htmlspecialchars($order['rider_name']); ?></h4>
                            <p style="font-size: 13px; color: #666; margin: 2px 0;"><strong>Order #<?php echo $order['order_id']; ?></strong></p>
                            <p style="font-size: 13px; color: #666; margin: 2px 0;">Status: <?php echo htmlspecialchars($order['order_status']); ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>No available orders with assigned riders to start conversations with.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <button class="scroll-to-bottom" id="scrollToBottom" onclick="scrollToBottom()">
        <i class="fas fa-arrow-down"></i>
    </button>
    <div class="image-modal" id="imagePreviewModal">
        <div class="image-modal-content">
            <button class="close-image-modal" onclick="closeImagePreview()">&times;</button>
            <img src="" alt="Shared photo preview" id="imagePreviewElement">
        </div>
    </div>

    <script>
        let currentConversationId = <?php echo $current_conversation_id ? $current_conversation_id : 'null'; ?>;
        let lastMessageId = 0;
        let isLoadingMessages = false;
        let hasMoreMessages = true;
        let messagePollInterval = null;
        let selectedPhotoFile = null;
        let scrollPosition = null;

        // Load conversation when page loads
        if (currentConversationId) {
            loadMessages();
            startMessagePolling();
        }
        setupUploadControls();

        function showStartConversationModal() {
            document.getElementById('startConversationModal').style.display = 'block';
        }

        function closeStartConversationModal() {
            document.getElementById('startConversationModal').style.display = 'none';
        }

        function startConversation(orderId, riderId) {
            fetch('start_conversation.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `order_id=${orderId}&rider_id=${riderId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    closeStartConversationModal();
                    window.location.href = 'messages.php?t_id=' + data.conversation_id;
                } else {
                    alert('Error: ' + (data.error || 'Failed to start conversation'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error starting conversation');
            });
        }

        function loadConversation(conversationId, element) {
            currentConversationId = conversationId;
            lastMessageId = 0;
            hasMoreMessages = true;
            stopMessagePolling();
            
            // Update URL without reload
            window.history.pushState({}, '', 'messages.php?t_id=' + conversationId);
            
            // Update active conversation in sidebar
            document.querySelectorAll('.conversation-item').forEach(item => {
                item.classList.remove('active');
            });
            if (element) {
                element.classList.add('active');
                
                // Get conversation details
                const name = element.querySelector('.conversation-name').textContent;
                const avatar = element.querySelector('.conversation-avatar').textContent;
                const type = element.querySelector('.conversation-name').textContent; // We'll get this from the data
                
                // Update chat header
                const chatWindow = document.querySelector('.chat-window');
                if (chatWindow) {
                    const emptyState = chatWindow.querySelector('.empty-state');
                    if (emptyState) {
                        // Replace empty state with chat interface
                        chatWindow.innerHTML = `
                            <div class="chat-header">
                                <div class="chat-header-info">
                                    <div class="chat-header-avatar">${avatar}</div>
                                    <div class="chat-header-details">
                                        <h3>${name}</h3>
                                        <p>Rider</p>
                                    </div>
                                </div>
                                <div class="chat-header-actions">
                                    <i class="fas fa-ellipsis-v"></i>
                                </div>
                            </div>
                            <div class="chat-messages" id="chatMessages">
                                <div class="loading-messages">Loading messages...</div>
                            </div>
                            <div class="chat-input-container">
                                <form class="chat-input-form" id="messageForm" onsubmit="sendMessage(event)">
                                    <div class="chat-input-actions">
                                        <button type="button" class="upload-button" onclick="triggerPhotoUpload()" title="Attach photo">
                                            <i class="fas fa-paperclip"></i>
                                        </button>
                                        <input type="file" id="photoInput" accept="image/*" style="display:none">
                                    </div>
                                    <input type="text" class="chat-input" id="messageInput" placeholder="Type your message or attach a photo..." autocomplete="off">
                                    <button type="submit" class="send-button" id="sendButton">
                                        <i class="fas fa-play"></i>
                                    </button>
                                </form>
                                <div class="photo-preview" id="photoPreview">
                                    <i class="fas fa-image"></i>
                                    <span id="photoPreviewText"></span>
                                    <button type="button" id="removePhotoButton" aria-label="Remove photo">&times;</button>
                                </div>
                            </div>
                        `;
                    } else {
                        // Update existing chat header
                        const headerAvatar = chatWindow.querySelector('.chat-header-avatar');
                        const headerName = chatWindow.querySelector('.chat-header-details h3');
                        if (headerAvatar) headerAvatar.textContent = avatar;
                        if (headerName) headerName.textContent = name;
                    }
                }
            }
            
            // Load messages
            loadMessages();
            startMessagePolling();
            clearPhotoSelection();
            setupUploadControls();
        }

        function setupUploadControls() {
            const photoInput = document.getElementById('photoInput');
            const removeButton = document.getElementById('removePhotoButton');
            if (photoInput) {
                photoInput.onchange = handlePhotoChange;
            }
            if (removeButton) {
                removeButton.onclick = () => clearPhotoSelection();
            }
            updatePhotoPreview(selectedPhotoFile ? selectedPhotoFile.name : '');
        }

        function triggerPhotoUpload() {
            const photoInput = document.getElementById('photoInput');
            if (photoInput) {
                photoInput.click();
            }
        }

        function handlePhotoChange(event) {
            const file = event.target.files[0];
            if (file) {
                selectedPhotoFile = file;
                updatePhotoPreview(file.name);
            } else {
                clearPhotoSelection(false);
            }
        }

        function updatePhotoPreview(filename) {
            const preview = document.getElementById('photoPreview');
            const previewText = document.getElementById('photoPreviewText');
            if (preview && previewText) {
                if (filename) {
                    preview.classList.add('show');
                    previewText.textContent = filename;
                } else {
                    preview.classList.remove('show');
                    previewText.textContent = '';
                }
            }
        }

        function clearPhotoSelection(resetInput = true) {
            selectedPhotoFile = null;
            if (resetInput) {
                const photoInput = document.getElementById('photoInput');
                if (photoInput) {
                    photoInput.value = '';
                }
            }
            updatePhotoPreview('');
        }

        function loadMessages(loadOlder = false) {
            if (isLoadingMessages || !currentConversationId) return;
            
            isLoadingMessages = true;
            const chatMessages = document.getElementById('chatMessages');
            
            if (!loadOlder) {
                chatMessages.innerHTML = '<div class="loading-messages">Loading messages...</div>';
            }
            
            const url = `get_messages.php?conversation_id=${currentConversationId}&last_message_id=${lastMessageId}`;
            
            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        console.error('Error:', data.error);
                        chatMessages.innerHTML = '<div class="empty-state"><p>Error loading messages</p></div>';
                        return;
                    }
                    
                    const fetchedMessages = Array.isArray(data.messages) ? data.messages : [];
                    
                    if (loadOlder) {
                        if (fetchedMessages.length > 0) {
                            const oldScrollHeight = chatMessages.scrollHeight;
                            const orderedMessages = fetchedMessages.slice().reverse();
                            const messagesHTML = orderedMessages.map(msg => createMessageHTML(msg)).join('');
                            const loadingDiv = chatMessages.querySelector('.loading-messages');
                            if (loadingDiv) loadingDiv.remove();
                            chatMessages.insertAdjacentHTML('afterbegin', messagesHTML);
                            const newScrollHeight = chatMessages.scrollHeight;
                            chatMessages.scrollTop = newScrollHeight - oldScrollHeight;
                        } else {
                            const loadingDiv = chatMessages.querySelector('.loading-messages');
                            if (loadingDiv) loadingDiv.remove();
                        }
                    } else {
                        const orderedMessages = fetchedMessages.slice().reverse();
                        chatMessages.innerHTML = orderedMessages.length > 0
                            ? orderedMessages.map(msg => createMessageHTML(msg)).join('')
                            : '<div class="empty-state"><p>No messages yet</p></div>';
                        if (orderedMessages.length > 0) {
                            scrollToBottom();
                        }
                    }
                    
                    if (fetchedMessages.length > 0) {
                        lastMessageId = fetchedMessages[fetchedMessages.length - 1].id;
                    }
                    
                    hasMoreMessages = data.has_more;
                    isLoadingMessages = false;
                    
                    // Update unread count
                    updateUnreadCounts();
                })
                .catch(error => {
                    console.error('Error:', error);
                    chatMessages.innerHTML = '<div class="empty-state"><p>Error loading messages</p></div>';
                    isLoadingMessages = false;
                });
        }

        function createMessageHTML(message) {
            const isSent = message.sender_id == <?php echo $user_id; ?>;
            const time = new Date(message.created_at).toLocaleTimeString('en-US', { 
                hour: 'numeric', 
                minute: '2-digit',
                hour12: true 
            });
            const senderInitial = message.sender_name ? message.sender_name.charAt(0).toUpperCase() : '?';
            const textContent = message.message ? `<div>${escapeHtml(message.message)}</div>` : '';
            const attachmentRaw = message.attachment_path || '';
            const attachmentSrc = attachmentRaw ? escapeHtml(attachmentRaw) : '';
            const attachmentClickUrl = attachmentRaw ? attachmentRaw.replace(/'/g, "\\'") : '';
            const attachmentContent = attachmentRaw 
                ? `
                    <div class="message-attachment">
                        <img src="${attachmentSrc}" alt="Shared photo" onclick="showImagePreview('${attachmentClickUrl}')">
                    </div>
                `
                : '';
            
            return `
                <div class="message ${isSent ? 'sent' : 'received'}" data-message-id="${message.id}">
                    <div class="message-avatar">${senderInitial}</div>
                    <div class="message-content">
                        ${attachmentContent}
                        ${textContent}
                        <div class="message-time">
                            ${time}
                            ${isSent ? '<span class="message-status">✓✓</span>' : ''}
                        </div>
                    </div>
                </div>
            `;
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function sendMessage(event) {
            event.preventDefault();
            
            const messageInput = document.getElementById('messageInput');
            const message = messageInput ? messageInput.value.trim() : '';
            
            if (!currentConversationId || (message === '' && !selectedPhotoFile)) return;
            
            const sendButton = document.getElementById('sendButton');
            if (sendButton) sendButton.disabled = true;
            
            const formData = new FormData();
            formData.append('conversation_id', currentConversationId);
            formData.append('message', message);
            if (selectedPhotoFile) {
                formData.append('photo', selectedPhotoFile);
            }
            
            fetch('send_message.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (messageInput) {
                        messageInput.value = '';
                    }
                    clearPhotoSelection();
                    // Add message to chat immediately
                    const chatMessages = document.getElementById('chatMessages');
                    const loadingDiv = chatMessages.querySelector('.loading-messages');
                    if (loadingDiv) loadingDiv.remove();
                    chatMessages.insertAdjacentHTML('beforeend', createMessageHTML(data.message));
                    scrollToBottom();
                    lastMessageId = data.message.id;
                } else {
                    alert('Error sending message: ' + (data.error || 'Unknown error'));
                }
                if (sendButton) sendButton.disabled = false;
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error sending message');
                if (sendButton) sendButton.disabled = false;
            });
        }

        function startMessagePolling() {
            stopMessagePolling();
            messagePollInterval = setInterval(() => {
                if (!currentConversationId) return;
                
                fetch(`get_messages.php?conversation_id=${currentConversationId}&last_message_id=${lastMessageId}&new_only=1`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.error || !data.messages || data.messages.length === 0) return;
                        
                        const chatMessages = document.getElementById('chatMessages');
                        const wasAtBottom = isScrolledToBottom();
                        
                        data.messages.forEach(msg => {
                            // Check if message already exists
                            if (!document.querySelector(`[data-message-id="${msg.id}"]`)) {
                                const loadingDiv = chatMessages.querySelector('.loading-messages');
                                if (loadingDiv) loadingDiv.remove();
                                chatMessages.insertAdjacentHTML('beforeend', createMessageHTML(msg));
                                lastMessageId = msg.id;
                            }
                        });
                        
                        if (wasAtBottom) {
                            scrollToBottom();
                        }
                        
                        updateUnreadCounts();
                    })
                    .catch(error => console.error('Polling error:', error));
            }, 2000); // Poll every 2 seconds
        }

        function stopMessagePolling() {
            if (messagePollInterval) {
                clearInterval(messagePollInterval);
                messagePollInterval = null;
            }
        }

        function scrollToBottom() {
            const chatMessages = document.getElementById('chatMessages');
            chatMessages.scrollTop = chatMessages.scrollHeight;
            document.getElementById('scrollToBottom').classList.remove('show');
        }

        function isScrolledToBottom() {
            const chatMessages = document.getElementById('chatMessages');
            return chatMessages.scrollHeight - chatMessages.scrollTop - chatMessages.clientHeight < 50;
        }

        // Infinite scroll for loading older messages
        document.getElementById('chatMessages').addEventListener('scroll', function() {
            const chatMessages = this;
            
            // Show/hide scroll to bottom button
            if (isScrolledToBottom()) {
                document.getElementById('scrollToBottom').classList.remove('show');
            } else {
                document.getElementById('scrollToBottom').classList.add('show');
            }
            
            // Load older messages when scrolling to top
            if (chatMessages.scrollTop < 100 && hasMoreMessages && !isLoadingMessages) {
                chatMessages.insertAdjacentHTML('afterbegin', '<div class="loading-messages">Loading older messages...</div>');
                loadMessages(true);
            }
        });

        function updateUnreadCounts() {
            fetch('get_conversations.php')
                .then(response => response.json())
                .then(data => {
                    if (data.conversations) {
                        let totalUnread = 0;
                        
                        data.conversations.forEach(conv => {
                            totalUnread += parseInt(conv.unread_count || 0);
                            
                            // Find conversation item by data attribute or by checking the onclick attribute
                            const convItems = document.querySelectorAll('.conversation-item');
                            convItems.forEach(convItem => {
                                const onclickAttr = convItem.getAttribute('onclick');
                                if (onclickAttr && onclickAttr.includes(`loadConversation(${conv.id}`)) {
                                    let unreadBadge = convItem.querySelector('.conversation-unread');
                                    if (conv.unread_count > 0) {
                                        if (!unreadBadge) {
                                            unreadBadge = document.createElement('div');
                                            unreadBadge.className = 'conversation-unread';
                                            convItem.appendChild(unreadBadge);
                                        }
                                        unreadBadge.textContent = conv.unread_count;
                                    } else if (unreadBadge) {
                                        unreadBadge.remove();
                                    }
                                    
                                    // Update last message preview
                                    const lastMsgEl = convItem.querySelector('.conversation-last-message');
                                    if (lastMsgEl) {
                                        let previewSource = (conv.last_message || '').trim();
                                        if (!previewSource && conv.last_attachment) {
                                            previewSource = '[Photo]';
                                        }
                                        if (previewSource) {
                                            const preview = previewSource.length > 30 
                                                ? previewSource.substring(0, 30) + '...' 
                                                : previewSource;
                                            lastMsgEl.textContent = preview;
                                        } else {
                                            lastMsgEl.textContent = 'No messages yet';
                                        }
                                    }
                                }
                            });
                        });
                        
                        // Update header badge
                        const headerTitle = document.querySelector('.conversations-header h2');
                        if (headerTitle) {
                            let headerBadge = headerTitle.querySelector('.unread-badge-header');
                            if (totalUnread > 0) {
                                if (!headerBadge) {
                                    headerBadge = document.createElement('span');
                                    headerBadge.className = 'unread-badge-header';
                                    headerTitle.appendChild(headerBadge);
                                }
                                headerBadge.textContent = totalUnread;
                            } else if (headerBadge) {
                                headerBadge.remove();
                            }
                        }

                        const navMessageLink = document.getElementById('navMessagesLink');
                        if (navMessageLink) {
                            let navBadge = navMessageLink.querySelector('.nav-message-badge');
                            if (totalUnread > 0) {
                                if (!navBadge) {
                                    navBadge = document.createElement('span');
                                    navBadge.className = 'nav-message-badge';
                                    navMessageLink.appendChild(navBadge);
                                }
                                navBadge.textContent = totalUnread > 99 ? '99+' : totalUnread;
                            } else if (navBadge) {
                                navBadge.remove();
                            }
                        }
                    }
                })
                .catch(error => console.error('Error updating unread counts:', error));
        }

        // Cleanup on page unload
        window.addEventListener('beforeunload', () => {
            stopMessagePolling();
        });

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('startConversationModal');
            if (event.target == modal) {
                closeStartConversationModal();
            }
        }

        // Setup profile dropdown
        function setupProfileDropdown() {
            const profileBtn = document.getElementById('profileBtn');
            const dropdownContent = document.getElementById('dropdownContent');

            if (profileBtn && dropdownContent) {
                profileBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    const profileDropdown = profileBtn.closest('.profile-dropdown');
                    if (profileDropdown) {
                        profileDropdown.classList.toggle('active');
                    }
                });

                // Close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    const profileDropdown = document.querySelector('.profile-dropdown');
                    if (profileDropdown && !profileDropdown.contains(e.target)) {
                        profileDropdown.classList.remove('active');
                    }
                });

                // Prevent dropdown from closing when clicking inside
                dropdownContent.addEventListener('click', function(e) {
                    e.stopPropagation();
                });
            }
        }

        // Initialize profile dropdown when DOM is ready
        document.addEventListener('DOMContentLoaded', setupProfileDropdown);

        function showImagePreview(url) {
            const modal = document.getElementById('imagePreviewModal');
            const image = document.getElementById('imagePreviewElement');
            if (modal && image) {
                image.src = url;
                modal.classList.add('show');
                document.body.style.overflow = 'hidden';
            }
        }

        function closeImagePreview() {
            const modal = document.getElementById('imagePreviewModal');
            const image = document.getElementById('imagePreviewElement');
            if (modal && image) {
                modal.classList.remove('show');
                image.src = '';
                document.body.style.overflow = '';
            }
        }

        const imagePreviewModal = document.getElementById('imagePreviewModal');
        if (imagePreviewModal) {
            imagePreviewModal.addEventListener('click', (event) => {
                if (event.target.id === 'imagePreviewModal') {
                    closeImagePreview();
                }
            });
        }
    </script>
</body>
</html>

