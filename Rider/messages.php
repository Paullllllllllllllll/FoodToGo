<?php
// messages.php - Messaging System for Riders
session_start();

// Check if user is logged in and is a rider
if (!isset($_SESSION['currentUser']) || $_SESSION['currentUser']['type'] !== 'rider') {
    header('Location: ../Customer/Menu.php');
    exit();
}

// Try to include conn.php from different possible locations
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
        die("Connection failed: " . $conn->connect_error);
    }
}

$rider = $_SESSION['currentUser'];
$rider_id = $rider['id'];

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

// Migration code to add missing columns
try {
    $table_check = $conn->query("SHOW TABLES LIKE 'conversations'");
    if ($table_check && $table_check->num_rows > 0) {
        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'customer_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE conversations ADD COLUMN customer_id INT NOT NULL");
            $index_check = $conn->query("SHOW INDEX FROM conversations WHERE Key_name = 'idx_customer'");
            if ($index_check && $index_check->num_rows == 0) {
                $conn->query("ALTER TABLE conversations ADD INDEX idx_customer (customer_id)");
            }
            if ($index_check) $index_check->close();
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'rider_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE conversations ADD COLUMN rider_id INT NULL");
            $index_check = $conn->query("SHOW INDEX FROM conversations WHERE Key_name = 'idx_rider'");
            if ($index_check && $index_check->num_rows == 0) {
                $conn->query("ALTER TABLE conversations ADD INDEX idx_rider (rider_id)");
            }
            if ($index_check) $index_check->close();
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'admin_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE conversations ADD COLUMN admin_id INT NULL");
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM conversations LIKE 'order_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE conversations ADD COLUMN order_id INT NULL");
            $index_check = $conn->query("SHOW INDEX FROM conversations WHERE Key_name = 'idx_order'");
            if ($index_check && $index_check->num_rows == 0) {
                $conn->query("ALTER TABLE conversations ADD INDEX idx_order (order_id)");
            }
            if ($index_check) $index_check->close();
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

    $table_check = $conn->query("SHOW TABLES LIKE 'messages'");
    if ($table_check && $table_check->num_rows > 0) {
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'conversation_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN conversation_id INT NOT NULL");
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'sender_id'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN sender_id INT NOT NULL");
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'message'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN message TEXT NOT NULL");
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'created_at'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        }
        if ($check_columns) $check_columns->close();
        
        $check_columns = $conn->query("SHOW COLUMNS FROM messages LIKE 'read_at'");
        if ($check_columns && $check_columns->num_rows == 0) {
            $conn->query("ALTER TABLE messages ADD COLUMN read_at TIMESTAMP NULL");
        }
        if ($check_columns) $check_columns->close();
    }
    if ($table_check) $table_check->close();
} catch (Exception $e) {
    error_log("Migration error: " . $e->getMessage());
}

// Get rider's conversations
$has_customer_id = false;
$has_message_column = false;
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
    }
    if ($table_exists) $table_exists->close();
} catch (Exception $e) {
    error_log("Error checking tables: " . $e->getMessage());
}

// Get rider's conversations
if (!$has_customer_id) {
    $conversations = [];
    $current_conversation_id = null;
    $current_conversation = null;
} else {
    $conversations_query = "
        SELECT c.*, 
               u.fullname as customer_name,
               u.id as customer_id,
               " . ($has_message_column ? "(SELECT message FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1)" : "NULL") . " as last_message,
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

    // Calculate total unread messages
    $total_unread = 0;
    foreach ($conversations as $conv) {
        $total_unread += intval($conv['unread_count'] ?? 0);
    }

    // Get deliveries without conversations (for starting new conversations)
    $deliveries_query = "
        SELECT DISTINCT d.order_id, o.user_id as customer_id, u.fullname as customer_name, o.status as order_status
        FROM deliveries d
        INNER JOIN orders o ON d.order_id = o.id
        INNER JOIN users u ON o.user_id = u.id
        LEFT JOIN conversations c ON c.order_id = d.order_id AND c.rider_id = ?
        WHERE d.rider_id = ? AND c.id IS NULL
        ORDER BY d.delivery_date DESC
        LIMIT 10
    ";
    
    $stmt = $conn->prepare($deliveries_query);
    $stmt->bind_param("ii", $rider_id, $rider_id);
    $stmt->execute();
    $deliveries_result = $stmt->get_result();
    $available_deliveries = [];
    while ($row = $deliveries_result->fetch_assoc()) {
        $available_deliveries[] = $row;
    }
    $stmt->close();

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
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - Rider Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #3a86ff;
            --primary-dark: #2667cc;
            --primary-light: rgba(58, 134, 255, 0.1);
            --secondary: #ff006e;
            --secondary-light: rgba(255, 0, 110, 0.1);
            --success: #06d6a0;
            --success-light: rgba(6, 214, 160, 0.1);
            --warning: #ffd166;
            --warning-light: rgba(255, 209, 102, 0.1);
            --danger: #ef476f;
            --danger-light: rgba(239, 71, 111, 0.1);
            --dark: #1a1a2e;
            --dark-light: #2d3047;
            --light: #f8f9fa;
            --gray:rgb(0, 0, 0);
            --gray-light: #e9ecef;
            --border: #e0e0e0;
            --shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            --shadow-lg: 0 10px 25px rgba(0, 0, 0, 0.1);
            --radius: 12px;
            --radius-sm: 8px;
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f5f7fb 0%, #f0f2f5 100%);
            color: var(--dark);
            line-height: 1.6;
            min-height: 100vh;
            padding: 0;
        }

        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 280px;
            background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 25px 0;
            box-shadow: var(--shadow-lg);
            z-index: 100;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: var(--transition);
        }

        .sidebar-header {
            padding: 0 25px 25px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.15);
            margin-bottom: 25px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.6rem;
            font-weight: 800;
            font-family: 'Poppins', sans-serif;
        }

        .logo-icon {
            font-size: 2rem;
            background: rgba(255, 255, 255, 0.2);
            width: 45px;
            height: 45px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .logo-text span {
            color: var(--warning);
        }

        .sidebar-menu {
            list-style: none;
        }   

        .menu-section {
            margin-bottom: 30px;
        }

        .menu-title {
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 0 25px;
            margin-bottom: 12px;
            color: rgba(255, 255, 255, 0.6);
            font-weight: 600;
        }

        .menu-item {
            padding: 14px 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            cursor: pointer;
            transition: var(--transition);
            border-left: 4px solid transparent;
            margin: 4px 0;
            border-radius: 0 8px 8px 0;
        }

        .menu-item:hover {
            background-color: rgba(255, 255, 255, 0.12);
            transform: translateX(4px);
        }

        .sidebar-unread-badge {
            margin-left: auto;
            background: var(--warning);
            color: #1a1a2e;
            font-weight: 700;
            padding: 2px 10px;
            border-radius: 999px;
            font-size: 0.85rem;
            min-width: 26px;
            text-align: center;
            box-shadow: var(--shadow);
        }

        .menu-item.active {
            background-color: rgba(255, 255, 255, 0.18);
            border-left-color: var(--warning);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .menu-item i {
            width: 20px;
            text-align: center;
            font-size: 1.1rem;
        }

        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 20px;
            transition: var(--transition);
        }

        .messages-container {
            width: 100%;
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            display: flex;
            height: calc(100vh - 40px);
            overflow: hidden;
        }

        .conversations-sidebar {
            width: 350px;
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            background: var(--light);
        }

        .conversations-header {
            padding: 25px;
            border-bottom: 1px solid var(--border);
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }

        .conversations-header h2 {
            font-size: 22px;
            font-weight: 700;
            color: white;
            margin-bottom: 5px;
            font-family: 'Poppins', sans-serif;
        }

        .conversations-header p {
            font-size: 14px;
            color: rgba(255, 255, 255, 0.8);
        }

        .unread-badge-header {
            display: inline-block;
            background: linear-gradient(135deg, var(--secondary) 0%, var(--danger) 100%);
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
            margin: 15px 20px;
            padding: 12px 18px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            border: none;
            border-radius: var(--radius-sm);
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: var(--transition);
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .start-conversation-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(58, 134, 255, 0.3);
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
            margin: 8px 10px;
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: var(--transition);
            background: white;
            border: 1px solid var(--border);
            box-shadow: var(--shadow);
        }

        .conversation-item:hover {
            background: var(--primary-light);
            transform: translateX(4px);
            border-color: var(--primary);
        }

        .conversation-item.active {
            background: linear-gradient(135deg, var(--primary-light) 0%, var(--secondary-light) 100%);
            border-color: var(--primary);
            box-shadow: 0 4px 12px rgba(58, 134, 255, 0.2);
        }

        .conversation-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 18px;
            margin-right: 12px;
            flex-shrink: 0;
            box-shadow: var(--shadow);
        }

        .conversation-info {
            flex: 1;
            min-width: 0;
        }

        .conversation-name {
            font-weight: 600;
            font-size: 15px;
            color: var(--dark);
            margin-bottom: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .conversation-last-message {
            font-size: 13px;
            color: var(--gray);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .conversation-time {
            font-size: 12px;
            color: var(--gray);
            margin-top: 4px;
        }

        .conversation-unread {
            background: linear-gradient(135deg, var(--secondary) 0%, var(--danger) 100%);
            color: white;
            border-radius: 12px;
            padding: 4px 10px;
            font-size: 11px;
            font-weight: 700;
            margin-left: auto;
            box-shadow: var(--shadow);
        }

        .chat-window {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: white;
        }

        .chat-header {
            padding: 20px 25px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: white;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .chat-header-info {
            display: flex;
            align-items: center;
        }

        .chat-header-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 16px;
            margin-right: 12px;
            box-shadow: var(--shadow);
        }

        .chat-header-details h3 {
            font-size: 18px;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 2px;
            font-family: 'Poppins', sans-serif;
        }

        .chat-header-details p {
            font-size: 13px;
            color: var(--gray);
        }

        .chat-header-actions {
            display: flex;
            gap: 15px;
        }

        .chat-header-actions i {
            color: var(--primary);
            font-size: 18px;
            cursor: pointer;
            transition: var(--transition);
            padding: 8px;
            border-radius: 50%;
        }

        .chat-header-actions i:hover {
            background: var(--primary-light);
            color: var(--primary-dark);
        }

        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
            background: linear-gradient(135deg, #f8f9fa 0%, #f0f2f5 100%);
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
            background: var(--gray-light);
            color: var(--gray);
        }

        .message.sent .message-avatar {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
        }

        .message-content {
            max-width: 60%;
            padding: 12px 16px;
            border-radius: 18px;
            position: relative;
        }

        .message.received .message-content {
            background: white;
            color: var(--dark);
            border-bottom-left-radius: 4px;
            box-shadow: var(--shadow);
        }

        .message.sent .message-content {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            border-bottom-right-radius: 4px;
            box-shadow: var(--shadow);
        }

        .message-time {
            font-size: 11px;
            color: var(--gray);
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
            padding: 20px 25px;
            border-top: 1px solid var(--border);
            background: white;
            box-shadow: 0 -2px 8px rgba(0, 0, 0, 0.05);
        }

        .chat-input-form {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .chat-input-actions {
            display: flex;
            align-items: center;
        }

        .upload-button {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            border: 2px dashed var(--border);
            background: transparent;
            color: var(--primary);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
            font-size: 18px;
        }

        .upload-button:hover {
            border-color: var(--primary);
            color: var(--primary-dark);
            background: var(--primary-light);
        }

        .chat-input {
            flex: 1;
            padding: 14px 20px;
            border: 2px solid var(--border);
            border-radius: 25px;
            font-size: 14px;
            outline: none;
            transition: var(--transition);
            font-family: 'Inter', sans-serif;
        }

        .chat-input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-light);
        }

        .send-button {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
            box-shadow: var(--shadow);
        }

        .send-button:hover {
            transform: scale(1.05);
            box-shadow: 0 6px 16px rgba(58, 134, 255, 0.3);
        }

        .photo-preview {
            margin-top: 12px;
            padding: 10px 14px;
            border: 1px solid var(--border);
            border-radius: var(--radius-sm);
            display: none;
            align-items: center;
            gap: 10px;
            background: var(--light);
            font-size: 13px;
            color: var(--gray);
        }

        .photo-preview.show {
            display: flex;
        }

        .photo-preview i {
            color: var(--primary);
        }

        .photo-preview button {
            margin-left: auto;
            border: none;
            background: none;
            color: var(--danger);
            font-size: 18px;
            cursor: pointer;
        }

        .message-attachment {
            margin-bottom: 10px;
            border-radius: var(--radius-sm);
            overflow: hidden;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }

        .message-attachment img {
            max-width: 280px;
            width: 100%;
            display: block;
            cursor: pointer;
            border-radius: inherit;
        }

        .image-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 2000;
        }

        .image-modal.show {
            display: flex;
        }

        .image-modal-content {
            position: relative;
            max-width: 90%;
            max-height: 90%;
        }

        .image-modal-content img {
            max-width: 100%;
            max-height: 100%;
            border-radius: var(--radius);
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.5);
        }

        .close-image-modal {
            position: absolute;
            top: -15px;
            right: -15px;
            background: var(--danger);
            color: white;
            border: none;
            border-radius: 50%;
            width: 35px;
            height: 35px;
            font-size: 20px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: var(--shadow);
        }

        .send-button:disabled {
            background: #ccc;
            cursor: not-allowed;
        }

        .empty-state {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: var(--gray);
            padding: 40px;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
            color: var(--primary);
        }

        .loading-messages {
            text-align: center;
            padding: 20px;
            color: var(--gray);
            font-size: 14px;
        }

        .scroll-to-bottom {
            position: absolute;
            bottom: 80px;
            right: 20px;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            border: none;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: var(--shadow-lg);
            transition: var(--transition);
        }

        .scroll-to-bottom:hover {
            transform: scale(1.1);
        }

        .scroll-to-bottom.show {
            display: flex;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
        }

        .modal-content {
            background: white;
            margin: 5% auto;
            padding: 20px;
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .modal-header h3 {
            margin: 0;
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #999;
        }

        .delivery-item {
            padding: 18px;
            border: 2px solid var(--border);
            border-radius: var(--radius-sm);
            margin-bottom: 12px;
            cursor: pointer;
            transition: var(--transition);
            background: white;
            box-shadow: var(--shadow);
        }

        .delivery-item:hover {
            background: var(--primary-light);
            border-color: var(--primary);
            transform: translateX(4px);
            box-shadow: var(--shadow-lg);
        }

        .delivery-item h4 {
            margin-bottom: 8px;
            color: var(--dark);
            font-weight: 700;
            font-family: 'Poppins', sans-serif;
        }

        .delivery-item p {
            font-size: 13px;
            color: var(--gray);
            margin: 4px 0;
        }

        @media (max-width: 768px) {
            .messages-container {
                flex-direction: column;
                height: calc(100vh - 40px);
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
        @media (max-width: 1024px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <i class="fas fa-motorcycle logo-icon"></i>
                    <div class="logo-text">FOOD<span>-2-GO</span></div>
                </div>
            </div>
            
            <ul class="sidebar-menu">
                <div class="menu-section">
                    <div class="menu-title">Delivery Management</div>
                    <li class="menu-item" onclick="window.location.href='rider_dashboard.php'">
                        <i class="fas fa-tachometer-alt"></i>
                        <span>Dashboard</span>
                    </li>
                </div>
                
                <div class="menu-section">
                    <div class="menu-title">My Deliveries</div>
                    <li class="menu-item" onclick="window.location.href='my_deliveries.php'">
                        <i class="fas fa-clipboard-list"></i>
                        <span>My Deliveries</span>
                    </li>
                    <li class="menu-item" onclick="window.location.href='delivery_history.php'">
                        <i class="fas fa-history"></i>
                        <span>Delivery History</span>
                    </li>
                </div>
                
                <div class="menu-section">
                    <div class="menu-title">Communication</div>
                    <li class="menu-item active" data-menu="messages">
                        <i class="fas fa-envelope"></i>
                        <span>Messages</span>
                        <?php if ($total_unread > 0): ?>
                            <span class="sidebar-unread-badge"><?php echo $total_unread; ?></span>
                        <?php endif; ?>
                    </li>
                </div>
                
                <div class="menu-section">
                    <div class="menu-title">Profile</div>
                    <li class="menu-item" onclick="window.location.href='profiles.php'">
                        <i class="fas fa-user-circle"></i>
                        <span>Profile</span>
                    </li>
                    <li class="menu-item" onclick="logout()">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </li>
                </div>
            </ul>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
    <div class="messages-container">
        <!-- Conversations Sidebar -->
        <div class="conversations-sidebar">
            <div class="conversations-header">
                <h2>Messages<?php if ($total_unread > 0): ?> <span class="unread-badge-header"><?php echo $total_unread; ?></span><?php endif; ?></h2>
                <p><?php echo count($conversations); ?> conversations</p>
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
                                <?php echo strtoupper(substr($conv['customer_name'] ?? 'C', 0, 1)); ?>
                            </div>
                            <div class="conversation-info">
                                <div class="conversation-name"><?php echo htmlspecialchars($conv['customer_name'] ?? 'Customer'); ?></div>
                                <div class="conversation-last-message">
                                    <?php 
                                    if ($conv['last_message']) {
                                        echo htmlspecialchars(mb_substr($conv['last_message'], 0, 30)) . (mb_strlen($conv['last_message']) > 30 ? '...' : '');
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
                        <p style="font-size: 12px; margin-top: 10px;">Start a conversation with a customer from your deliveries</p>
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
                            <?php echo strtoupper(substr($current_conversation['customer_name'] ?? 'C', 0, 1)); ?>
                        </div>
                        <div class="chat-header-details">
                            <h3><?php echo htmlspecialchars($current_conversation['customer_name'] ?? 'Customer'); ?></h3>
                            <p>Customer</p>
                        </div>
                    </div>
                    <div class="chat-header-actions">
                        <i class="fas fa-phone"></i>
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
    <div class="modal" id="startConversationModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Start New Conversation</h3>
                <button class="close-modal" onclick="closeStartConversationModal()">&times;</button>
            </div>
            <div id="deliveriesList">
                <?php if (count($available_deliveries) > 0): ?>
                    <?php foreach ($available_deliveries as $delivery): ?>
                        <div class="delivery-item" onclick="startConversation(<?php echo $delivery['order_id']; ?>, <?php echo $delivery['customer_id']; ?>)">
                            <h4><?php echo htmlspecialchars($delivery['customer_name']); ?></h4>
                            <p><strong>Order #<?php echo $delivery['order_id']; ?></strong></p>
                            <p>Status: <?php echo htmlspecialchars($delivery['order_status']); ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>No available deliveries to start conversations with.</p>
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
        </div>
    </div>

    <script>
        let currentConversationId = <?php echo $current_conversation_id ? $current_conversation_id : 'null'; ?>;
        let lastMessageId = 0;
        let isLoadingMessages = false;
        let hasMoreMessages = true;
        let messagePollInterval = null;
        let selectedPhotoFile = null;

        // Load conversation when page loads
        if (currentConversationId) {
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
        setupUploadControls();

        function showStartConversationModal() {
            document.getElementById('startConversationModal').style.display = 'block';
        }

        function closeStartConversationModal() {
            document.getElementById('startConversationModal').style.display = 'none';
        }

        function startConversation(orderId, customerId) {
            fetch('start_conversation.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `order_id=${orderId}&customer_id=${customerId}`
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
            
            window.history.pushState({}, '', 'messages.php?t_id=' + conversationId);
            
            document.querySelectorAll('.conversation-item').forEach(item => {
                item.classList.remove('active');
            });
            if (element) {
                element.classList.add('active');
                
                const name = element.querySelector('.conversation-name').textContent;
                const avatar = element.querySelector('.conversation-avatar').textContent;
                
                const chatWindow = document.querySelector('.chat-window');
                if (chatWindow) {
                    const emptyState = chatWindow.querySelector('.empty-state');
                    if (emptyState) {
                        chatWindow.innerHTML = `
                            <div class="chat-header">
                                <div class="chat-header-info">
                                    <div class="chat-header-avatar">${avatar}</div>
                                    <div class="chat-header-details">
                                        <h3>${name}</h3>
                                        <p>Customer</p>
                                    </div>
                                </div>
                                <div class="chat-header-actions">
                                    <i class="fas fa-phone"></i>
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
                        const headerAvatar = chatWindow.querySelector('.chat-header-avatar');
                        const headerName = chatWindow.querySelector('.chat-header-details h3');
                        if (headerAvatar) headerAvatar.textContent = avatar;
                        if (headerName) headerName.textContent = name;
                    }
                }
            }
            
            loadMessages();
            startMessagePolling();
            clearPhotoSelection();
            setupUploadControls();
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
                    
                    if (loadOlder && data.messages.length > 0) {
                        const oldScrollHeight = chatMessages.scrollHeight;
                        const messagesHTML = data.messages.map(msg => createMessageHTML(msg)).reverse().join('');
                        const loadingDiv = chatMessages.querySelector('.loading-messages');
                        if (loadingDiv) loadingDiv.remove();
                        chatMessages.insertAdjacentHTML('afterbegin', messagesHTML);
                        const newScrollHeight = chatMessages.scrollHeight;
                        chatMessages.scrollTop = newScrollHeight - oldScrollHeight;
                    } else {
                        chatMessages.innerHTML = data.messages.map(msg => createMessageHTML(msg)).join('');
                        scrollToBottom();
                    }
                    
                    if (data.messages.length > 0) {
                        lastMessageId = data.messages[data.messages.length - 1].id;
                    }
                    
                    hasMoreMessages = data.has_more;
                    isLoadingMessages = false;
                    updateUnreadCounts();
                })
                .catch(error => {
                    console.error('Error:', error);
                    chatMessages.innerHTML = '<div class="empty-state"><p>Error loading messages</p></div>';
                    isLoadingMessages = false;
                });
        }

        function createMessageHTML(message) {
            const isSent = message.sender_id == <?php echo $rider_id; ?>;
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

        function showImagePreview(imageUrl) {
            const modal = document.getElementById('imagePreviewModal');
            const imageElement = document.getElementById('imagePreviewElement');
            if (modal && imageElement) {
                imageElement.src = imageUrl;
                modal.classList.add('show');
            }
        }

        function closeImagePreview() {
            const modal = document.getElementById('imagePreviewModal');
            const imageElement = document.getElementById('imagePreviewElement');
            if (modal && imageElement) {
                modal.classList.remove('show');
                imageElement.src = '';
            }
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
            }, 2000);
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

        document.getElementById('chatMessages').addEventListener('scroll', function() {
            const chatMessages = this;
            
            if (isScrolledToBottom()) {
                document.getElementById('scrollToBottom').classList.remove('show');
            } else {
                document.getElementById('scrollToBottom').classList.add('show');
            }
            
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

                        const sidebarMessagesItem = document.querySelector('.menu-item[data-menu="messages"]');
                        if (sidebarMessagesItem) {
                            let sidebarBadge = sidebarMessagesItem.querySelector('.sidebar-unread-badge');
                            if (totalUnread > 0) {
                                if (!sidebarBadge) {
                                    sidebarBadge = document.createElement('span');
                                    sidebarBadge.className = 'sidebar-unread-badge';
                                    sidebarMessagesItem.appendChild(sidebarBadge);
                                }
                                sidebarBadge.textContent = totalUnread;
                            } else if (sidebarBadge) {
                                sidebarBadge.remove();
                            }
                        }
                    }
                })
                .catch(error => console.error('Error updating unread counts:', error));
        }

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

        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
    </script>
</body>
</html>

