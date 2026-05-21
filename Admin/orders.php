<?php
session_start();
include("conn.php");

// Check if user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// DEBUG: Check database connection
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// DEBUG: Log connection status
error_log("DEBUG: Database connection - " . ($conn ? "SUCCESS" : "FAILED"));

// Function to restore stock when order is cancelled
function restoreOrderStock($conn, $order_items_string) {
    if (empty($order_items_string)) {
        return;
    }
    
    // Parse order items string (format: "Item Name x2 ₱150.00, Another Item x1 ₱200.00")
    $parts = explode(',', $order_items_string);
    
    foreach ($parts as $part) {
        $part = trim($part);
        // Match pattern: "Item Name x2 ₱150.00"
        if (preg_match('/(.+?) x(\d+) ₱([\d.]+)/', $part, $matches)) {
            $item_name = trim($matches[1]);
            $quantity = (int)$matches[2];
            
            // Find the menu item by name
            $item_query = $conn->prepare("SELECT id, name, stocks FROM menu_items WHERE name = ? LIMIT 1");
            $item_query->bind_param("s", $item_name);
            $item_query->execute();
            $item_result = $item_query->get_result();
            
            if ($item_result && $item_result->num_rows > 0) {
                $item_data = $item_result->fetch_assoc();
                $item_id = $item_data['id'];
                
                // Restore stock (increase by quantity)
                $update_stock = $conn->prepare("UPDATE menu_items SET stocks = stocks + ? WHERE id = ?");
                $update_stock->bind_param("ii", $quantity, $item_id);
                
                if ($update_stock->execute()) {
                    error_log("Stock restored: {$item_name} (+{$quantity})");
                } else {
                    error_log("Failed to restore stock for {$item_name}: " . $update_stock->error);
                }
                $update_stock->close();

                // Decrease items_sold to reflect cancellation
                $update_sold = $conn->prepare("UPDATE menu_items SET items_sold = GREATEST(COALESCE(items_sold, 0) - ?, 0) WHERE id = ?");
                $update_sold->bind_param("ii", $quantity, $item_id);
                
                if ($update_sold->execute()) {
                    error_log("Items sold adjusted: {$item_name} (-{$quantity})");
                } else {
                    error_log("Failed to adjust items_sold for {$item_name}: " . $update_sold->error);
                }
                $update_sold->close();
            } else {
                error_log("Item not found for stock restoration: {$item_name}");
            }
            
            $item_query->close();
        }
    }
}

// Helper function to convert URL status parameters to database ENUM values
function convertStatusToDB($status)
{
    $status_map = [
        'pending' => 'Pending',
        'accepted' => 'Accepted',
        'preparing' => 'Preparing',
        'ready_for_pickup' => 'Ready for Pickup',
        'out_for_delivery' => 'Out for Delivery',
        'picked' => 'picked',
        'cancelled' => 'cancelled',
        'completed' => 'Completed'
    ];

    return isset($status_map[$status]) ? $status_map[$status] : $status;
}

// Handle status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $orderId = intval($_POST['order_id']);
    $newStatus = $_POST['status'];

    error_log("DEBUG: Updating order #$orderId to status: $newStatus");

    try {
        // First, check if order exists
        $check_sql = "SELECT id, status FROM orders WHERE id = ?";
        $check_stmt = $conn->prepare($check_sql);

        if (!$check_stmt) {
            throw new Exception("Prepare check failed: " . $conn->error);
        }

        $check_stmt->bind_param("i", $orderId);

        if (!$check_stmt->execute()) {
            throw new Exception("Execute check failed: " . $check_stmt->error);
        }

        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows === 0) {
            $_SESSION['error_message'] = "Order #{$orderId} not found!";
            $check_stmt->close();
            header("Location: orders.php");
            exit;
        }

        $current_order = $check_result->fetch_assoc();
        error_log("DEBUG: Current order status: " . $current_order['status']);
        $check_stmt->close();

        // Update order status in database
        try {
            // First update: orders table
            $sql1 = "UPDATE orders SET status = ? WHERE id = ?";
            $stmt1 = $conn->prepare($sql1);
            if (!$stmt1) {
                throw new Exception("Prepare failed for orders update: " . $conn->error);
            }
            $stmt1->bind_param("si", $newStatus, $orderId);

            // Second update: deliveries table  
            $sql2 = "UPDATE deliveries SET rider_id = 0 WHERE order_id = ?";
            $stmt2 = $conn->prepare($sql2);
            if (!$stmt2) {
                throw new Exception("Prepare failed for deliveries update: " . $conn->error);
            }
            $stmt2->bind_param("i", $orderId);

            // Execute both statements
            $ordersSuccess = $stmt1->execute();
            $deliveriesSuccess = $stmt2->execute();

            if ($ordersSuccess && $deliveriesSuccess) {
                $conn->commit();

                $ordersAffected = $stmt1->affected_rows;
                $deliveriesAffected = $stmt2->affected_rows;

                error_log("DEBUG: Updates executed. Orders affected: $ordersAffected, Deliveries affected: $deliveriesAffected");

                if ($ordersAffected > 0 || $deliveriesAffected > 0) {
                    $_SESSION['success_message'] = "Order #{$orderId} status updated to " . htmlspecialchars($newStatus);
                    error_log("DEBUG: SUCCESS - Order status and delivery updated");

                    // Create message for customer if status is "Out for Delivery"
                    if ($newStatus === 'Out for Delivery') {
                        // Get order details
                        $order_query = $conn->prepare("SELECT user_id FROM orders WHERE id = ?");
                        $order_query->bind_param("i", $orderId);
                        $order_query->execute();
                        $order_result = $order_query->get_result();
                        
                        if ($order_result->num_rows > 0) {
                            $order_data = $order_result->fetch_assoc();
                            $customer_id = $order_data['user_id'];
                            
                            // Get rider_id from deliveries if exists
                            $delivery_query = $conn->prepare("SELECT rider_id FROM deliveries WHERE order_id = ? AND rider_id IS NOT NULL LIMIT 1");
                            $delivery_query->bind_param("i", $orderId);
                            $delivery_query->execute();
                            $delivery_result = $delivery_query->get_result();
                            $rider_id = null;
                            if ($delivery_result->num_rows > 0) {
                                $delivery_data = $delivery_result->fetch_assoc();
                                $rider_id = $delivery_data['rider_id'];
                            }
                            $delivery_query->close();
                            
                            // Ensure conversations and messages tables exist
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
                            
                            // Check if conversation exists for this order
                            $check_conv = $conn->prepare("SELECT id FROM conversations WHERE order_id = ? AND customer_id = ? LIMIT 1");
                            $check_conv->bind_param("ii", $orderId, $customer_id);
                            $check_conv->execute();
                            $conv_result = $check_conv->get_result();
                            
                            if ($conv_result->num_rows > 0) {
                                // Conversation exists, update it and send message
                                $conv_data = $conv_result->fetch_assoc();
                                $conv_id = $conv_data['id'];
                                
                                if ($rider_id) {
                                    $update_conv = $conn->prepare("UPDATE conversations SET rider_id = ?, updated_at = NOW() WHERE id = ?");
                                    $update_conv->bind_param("ii", $rider_id, $conv_id);
                                    $update_conv->execute();
                                    $update_conv->close();
                                    
                                    // Send message from rider
                                    $out_for_delivery_message = "Your Order #{$orderId} is now out for delivery! I'm on my way to deliver your order. Please ensure someone is available to receive it.";
                                    $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                                    $insert_msg->bind_param("iis", $conv_id, $rider_id, $out_for_delivery_message);
                                    $insert_msg->execute();
                                    $insert_msg->close();
                                } else {
                                    // No rider assigned, send from admin/system
                                    $admin_id = isset($_SESSION['currentUser']['id']) ? $_SESSION['currentUser']['id'] : 0;
                                    if ($admin_id > 0) {
                                        $update_conv = $conn->prepare("UPDATE conversations SET admin_id = ?, updated_at = NOW() WHERE id = ?");
                                        $update_conv->bind_param("ii", $admin_id, $conv_id);
                                        $update_conv->execute();
                                        $update_conv->close();
                                        
                                        $out_for_delivery_message = "Your Order #{$orderId} is now out for delivery! Your order is on its way. Please ensure someone is available to receive it.";
                                        $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                                        $insert_msg->bind_param("iis", $conv_id, $admin_id, $out_for_delivery_message);
                                        $insert_msg->execute();
                                        $insert_msg->close();
                                    }
                                }
                            } else {
                                // Create new conversation for this order
                                $admin_id = isset($_SESSION['currentUser']['id']) ? $_SESSION['currentUser']['id'] : 0;
                                $create_conv = $conn->prepare("INSERT INTO conversations (customer_id, rider_id, admin_id, order_id) VALUES (?, ?, ?, ?)");
                                $create_conv->bind_param("iiii", $customer_id, $rider_id, $admin_id, $orderId);
                                $create_conv->execute();
                                $conv_id = $conn->insert_id;
                                $create_conv->close();
                                
                                // Send message
                                if ($rider_id) {
                                    $out_for_delivery_message = "Your Order #{$orderId} is now out for delivery! I'm on my way to deliver your order. Please ensure someone is available to receive it.";
                                    $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                                    $insert_msg->bind_param("iis", $conv_id, $rider_id, $out_for_delivery_message);
                                    $insert_msg->execute();
                                    $insert_msg->close();
                                } else if ($admin_id > 0) {
                                    $out_for_delivery_message = "Your Order #{$orderId} is now out for delivery! Your order is on its way. Please ensure someone is available to receive it.";
                                    $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                                    $insert_msg->bind_param("iis", $conv_id, $admin_id, $out_for_delivery_message);
                                    $insert_msg->execute();
                                    $insert_msg->close();
                                }
                            }
                            
                            $check_conv->close();
                        }
                        $order_query->close();
                    }

                    // Redirect to Manage Delivery if status is "Ready for Pickup"
                    if ($newStatus === 'Ready for Pickup') {
                        header("Location: ManageDelivery.php?order_id=" . urlencode($orderId));
                        exit;
                    }
                } else {
                    $_SESSION['error_message'] = "No changes made to order #{$orderId}";
                    error_log("DEBUG: No rows affected in either table");
                }
            } else {
                $conn->rollback();
                throw new Exception("Execute failed: Orders - " . ($stmt1->error ?? 'No error') . " | Deliveries - " . ($stmt2->error ?? 'No error'));
            }

            $stmt1->close();
            $stmt2->close();

        } catch (Exception $e) {
            if (isset($conn) && $conn) {
                $conn->rollback();
            }
            throw $e;
        }


        // Redirect back to refresh data
        header("Location: orders.php" . (isset($_GET['status']) ? "?status=" . $_GET['status'] : ""));
        exit;

    } catch (Exception $e) {
        error_log("Database error: " . $e->getMessage());
        $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
        header("Location: orders.php");
        exit;
    }
}

// Handle order acceptance
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept_order'])) {
    $orderId = intval($_POST['order_id']);

    error_log("DEBUG: Accepting order #$orderId");

    try {
        // Update order status to 'Accepted' (note the capital A)
        $sql = "UPDATE orders SET status = 'Accepted' WHERE id = ?";
        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }

        $stmt->bind_param("i", $orderId);

        if ($stmt->execute()) {
            $affected_rows = $stmt->affected_rows;
            error_log("DEBUG: Accept order executed. Affected rows: $affected_rows");

            if ($affected_rows > 0) {
                $_SESSION['success_message'] = 'Order accepted successfully!';
                error_log("DEBUG: SUCCESS - Order accepted");
            } else {
                $_SESSION['error_message'] = 'No changes made to order';
                error_log("DEBUG: No rows affected");
            }
        } else {
            throw new Exception("Execute failed: " . $stmt->error);
        }

        $stmt->close();

        // Redirect back to orders page to refresh data
        header("Location: orders.php" . (isset($_GET['status']) ? "?status=" . $_GET['status'] : ""));
        exit;

    } catch (Exception $e) {
        error_log("Database error: " . $e->getMessage());
        $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
        header("Location: orders.php");
        exit;
    }
}

// Handle ready for pickup
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ready_for_pickup'])) {
    $orderId = intval($_POST['order_id']);

    error_log("DEBUG: Marking order #$orderId as ready for pickup");

    try {
        // Update order status to 'Ready for Pickup'
        $sql = "UPDATE orders SET status = 'Ready for Pickup' WHERE id = ?";
        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }

        $stmt->bind_param("i", $orderId);

        if ($stmt->execute()) {
            $affected_rows = $stmt->affected_rows;
            error_log("DEBUG: Ready pickup executed. Affected rows: $affected_rows");

            if ($affected_rows > 0) {
                $_SESSION['success_message'] = 'Order marked as Ready for Pickup!';
                error_log("DEBUG: SUCCESS - Order ready for pickup");

                // Redirect to Manage Delivery page to assign rider
                header("Location: ManageDelivery.php?order_id={$orderId}");
                exit;
            } else {
                $_SESSION['error_message'] = 'No changes made to order';
                error_log("DEBUG: No rows affected");
            }
        } else {
            throw new Exception("Execute failed: " . $stmt->error);
        }

        $stmt->close();

        header("Location: orders.php" . (isset($_GET['status']) ? "?status=" . $_GET['status'] : ""));
        exit;

    } catch (Exception $e) {
        error_log("Database error: " . $e->getMessage());
        $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
        header("Location: orders.php");
        exit;
    }
}

// Handle Out for Delivery
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['out_for_delivery'])) {
    $orderId = intval($_POST['order_id']);

    error_log("DEBUG: Marking order #$orderId as Out for Delivery");

    try {
        // Update order status to 'Out for Delivery'
        $sql = "UPDATE orders SET status = 'Out for Delivery' WHERE id = ?";
        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }

        $stmt->bind_param("i", $orderId);

        if ($stmt->execute()) {
            $affected_rows = $stmt->affected_rows;
            error_log("DEBUG: Out delivery executed. Affected rows: $affected_rows");

            if ($affected_rows > 0) {
                // Create message for customer about Out for Delivery status
                // Get order details
                $order_query = $conn->prepare("SELECT user_id FROM orders WHERE id = ?");
                $order_query->bind_param("i", $orderId);
                $order_query->execute();
                $order_result = $order_query->get_result();
                
                if ($order_result->num_rows > 0) {
                    $order_data = $order_result->fetch_assoc();
                    $customer_id = $order_data['user_id'];
                    
                    // Get rider_id from deliveries if exists
                    $delivery_query = $conn->prepare("SELECT rider_id FROM deliveries WHERE order_id = ? AND rider_id IS NOT NULL LIMIT 1");
                    $delivery_query->bind_param("i", $orderId);
                    $delivery_query->execute();
                    $delivery_result = $delivery_query->get_result();
                    $rider_id = null;
                    if ($delivery_result->num_rows > 0) {
                        $delivery_data = $delivery_result->fetch_assoc();
                        $rider_id = $delivery_data['rider_id'];
                    }
                    $delivery_query->close();
                    
                    // Ensure conversations and messages tables exist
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
                    
                    // Check if conversation exists for this order
                    $check_conv = $conn->prepare("SELECT id FROM conversations WHERE order_id = ? AND customer_id = ? LIMIT 1");
                    $check_conv->bind_param("ii", $orderId, $customer_id);
                    $check_conv->execute();
                    $conv_result = $check_conv->get_result();
                    
                    if ($conv_result->num_rows > 0) {
                        // Conversation exists, update it and send message
                        $conv_data = $conv_result->fetch_assoc();
                        $conv_id = $conv_data['id'];
                        
                        if ($rider_id) {
                            $update_conv = $conn->prepare("UPDATE conversations SET rider_id = ?, updated_at = NOW() WHERE id = ?");
                            $update_conv->bind_param("ii", $rider_id, $conv_id);
                            $update_conv->execute();
                            $update_conv->close();
                            
                            // Send message from rider
                            $out_for_delivery_message = "Your Order #{$orderId} is now out for delivery! I'm on my way to deliver your order. Please ensure someone is available to receive it.";
                            $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                            $insert_msg->bind_param("iis", $conv_id, $rider_id, $out_for_delivery_message);
                            $insert_msg->execute();
                            $insert_msg->close();
                        } else {
                            // No rider assigned, send from admin/system
                            $admin_id = isset($_SESSION['currentUser']['id']) ? $_SESSION['currentUser']['id'] : 0;
                            if ($admin_id > 0) {
                                $update_conv = $conn->prepare("UPDATE conversations SET admin_id = ?, updated_at = NOW() WHERE id = ?");
                                $update_conv->bind_param("ii", $admin_id, $conv_id);
                                $update_conv->execute();
                                $update_conv->close();
                                
                                $out_for_delivery_message = "Your Order #{$orderId} is now out for delivery! Your order is on its way. Please ensure someone is available to receive it.";
                                $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                                $insert_msg->bind_param("iis", $conv_id, $admin_id, $out_for_delivery_message);
                                $insert_msg->execute();
                                $insert_msg->close();
                            }
                        }
                    } else {
                        // Create new conversation for this order
                        $admin_id = isset($_SESSION['currentUser']['id']) ? $_SESSION['currentUser']['id'] : 0;
                        $create_conv = $conn->prepare("INSERT INTO conversations (customer_id, rider_id, admin_id, order_id) VALUES (?, ?, ?, ?)");
                        $create_conv->bind_param("iiii", $customer_id, $rider_id, $admin_id, $orderId);
                        $create_conv->execute();
                        $conv_id = $conn->insert_id;
                        $create_conv->close();
                        
                        // Send message
                        if ($rider_id) {
                            $out_for_delivery_message = "Your Order #{$orderId} is now out for delivery! I'm on my way to deliver your order. Please ensure someone is available to receive it.";
                            $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                            $insert_msg->bind_param("iis", $conv_id, $rider_id, $out_for_delivery_message);
                            $insert_msg->execute();
                            $insert_msg->close();
                        } else if ($admin_id > 0) {
                            $out_for_delivery_message = "Your Order #{$orderId} is now out for delivery! Your order is on its way. Please ensure someone is available to receive it.";
                            $insert_msg = $conn->prepare("INSERT INTO messages (conversation_id, sender_id, message) VALUES (?, ?, ?)");
                            $insert_msg->bind_param("iis", $conv_id, $admin_id, $out_for_delivery_message);
                            $insert_msg->execute();
                            $insert_msg->close();
                        }
                    }
                    
                    $check_conv->close();
                }
                $order_query->close();
                
                $_SESSION['success_message'] = 'Order marked as Out for Delivery!';
                error_log("DEBUG: SUCCESS - Order Out for Delivery");
            } else {
                $_SESSION['error_message'] = 'No changes made to order';
                error_log("DEBUG: No rows affected");
            }
        } else {
            throw new Exception("Execute failed: " . $stmt->error);
        }

        $stmt->close();

        header("Location: orders.php" . (isset($_GET['status']) ? "?status=" . $_GET['status'] : ""));
        exit;

    } catch (Exception $e) {
        error_log("Database error: " . $e->getMessage());
        $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
        header("Location: orders.php");
        exit;
    }
}

// Handle order cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_order'])) {
    $orderId = intval($_POST['order_id']);

    error_log("DEBUG: Cancelling order #$orderId");

    try {
        $admin_id = isset($_SESSION['currentUser']['id']) ? $_SESSION['currentUser']['id'] : 0;
        
        // Start transaction to ensure both updates happen
        $conn->begin_transaction();
        
        // Check if cancellation record already exists
        $check_cancel_sql = "SELECT id FROM order_cancellations WHERE order_id = ?";
        $check_cancel_stmt = $conn->prepare($check_cancel_sql);
        $check_cancel_stmt->bind_param("i", $orderId);
        $check_cancel_stmt->execute();
        $check_cancel_result = $check_cancel_stmt->get_result();
        $check_cancel_stmt->close();
        
        // Create or update cancellation record
        if ($check_cancel_result->num_rows > 0) {
            // Update existing cancellation record (approve it since admin is cancelling)
            $cancel_update_sql = "UPDATE order_cancellations SET status = 'approved', approved_by = ?, approved_at = NOW(), admin_notes = 'Cancelled by admin' WHERE order_id = ?";
            $cancel_update_stmt = $conn->prepare($cancel_update_sql);
            $cancel_update_stmt->bind_param("ii", $admin_id, $orderId);
            $cancel_update_stmt->execute();
            $cancel_update_stmt->close();
        } else {
            // Create new cancellation record (admin cancelling directly)
            $cancel_insert_sql = "INSERT INTO order_cancellations (order_id, reason, status, approved_by, approved_at, admin_notes, requested_at) VALUES (?, 'Cancelled by admin', 'approved', ?, NOW(), 'Order cancelled directly by administrator', NOW())";
            $cancel_insert_stmt = $conn->prepare($cancel_insert_sql);
            $cancel_insert_stmt->bind_param("ii", $orderId, $admin_id);
            $cancel_insert_stmt->execute();
            $cancel_insert_stmt->close();
        }
        
        // Get order items to restore stock
        $order_items_query = $conn->prepare("SELECT order_items FROM orders WHERE id = ?");
        $order_items_query->bind_param("i", $orderId);
        $order_items_query->execute();
        $order_items_result = $order_items_query->get_result();
        
        if ($order_items_result && $order_items_result->num_rows > 0) {
            $order_data = $order_items_result->fetch_assoc();
            $order_items_string = $order_data['order_items'];
            
            // Restore stock for all items in the order
            restoreOrderStock($conn, $order_items_string);
        }
        $order_items_query->close();
        
        // Update order status to 'cancelled' (matching database enum)
        $sql = "UPDATE orders SET status = 'cancelled' WHERE id = ?";
        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }

        $stmt->bind_param("i", $orderId);

        if ($stmt->execute()) {
            $affected_rows = $stmt->affected_rows;
            error_log("DEBUG: Cancel order executed. Affected rows: $affected_rows");

            if ($affected_rows > 0) {
                // Commit transaction
                $conn->commit();
                $_SESSION['success_message'] = 'Order cancelled successfully! Stock has been restored.';
                error_log("DEBUG: SUCCESS - Order cancelled and stock restored");
            } else {
                $conn->rollback();
                $_SESSION['error_message'] = 'No changes made to order';
                error_log("DEBUG: No rows affected");
            }
        } else {
            $conn->rollback();
            throw new Exception("Execute failed: " . $stmt->error);
        }

        $stmt->close();

        // Redirect back to orders page to refresh data
        header("Location: orders.php" . (isset($_GET['status']) ? "?status=" . $_GET['status'] : ""));
        exit;

    } catch (Exception $e) {
        error_log("Database error: " . $e->getMessage());
        $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
        header("Location: orders.php");
        exit;
    }
}

// Initialize variables
$orders = [];
$filtered_orders = [];

try {
    // Fetch all orders with customer information
    $order_sql = "SELECT o.*, u.fullname as customer_name, u.email as customer_email 
                 FROM orders o 
                 LEFT JOIN users u ON o.user_id = u.id 
                 ORDER BY o.order_date DESC";
    $order_result = $conn->query($order_sql);

    if ($order_result && $order_result->num_rows > 0) {
        while ($order = $order_result->fetch_assoc()) {
            // Get order items for each order
            $order_items = [];
            $items_text = [];
            
            // First try to get from order_items table
            try {
                $items_sql = "SELECT oi.*, mi.name, mi.price, mi.description, mi.image_url 
                             FROM order_items oi 
                             LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id 
                             WHERE oi.order_id = ?";
                $stmt = $conn->prepare($items_sql);
                $stmt->bind_param("i", $order['id']);
                $stmt->execute();
                $items_result = $stmt->get_result();

                if ($items_result && $items_result->num_rows > 0) {
                    while ($item = $items_result->fetch_assoc()) {
                        $order_items[] = $item;
                        $items_text[] = $item['name'] . " (x" . $item['quantity'] . ")";
                    }
                }
                $stmt->close();
            } catch (Exception $e) {
                // Continue to parse from string
            }
            
            // If no items from order_items table, parse from order_items string column
            if (empty($order_items) && !empty($order['order_items'])) {
                $parsedItems = parseOrderItemsStringForTable($order['order_items'], $conn);
                $order_items = $parsedItems;
                foreach ($parsedItems as $item) {
                    $items_text[] = $item['name'] . " (x" . $item['quantity'] . ")";
                }
            }

            // Calculate subtotal from items (to match order details calculation)
            $calculated_subtotal = 0;
            foreach ($order_items as $item) {
                if (isset($item['total_price'])) {
                    $calculated_subtotal += floatval($item['total_price']);
                } elseif (isset($item['price']) && isset($item['quantity'])) {
                    $calculated_subtotal += floatval($item['price']) * intval($item['quantity']);
                } elseif (isset($item['menu_price']) && isset($item['quantity'])) {
                    $calculated_subtotal += floatval($item['menu_price']) * intval($item['quantity']);
                }
            }
            
            // Use calculated subtotal if available, otherwise use database total_amount
            // This ensures consistency with order details dialog
            if ($calculated_subtotal > 0) {
                $order['display_total'] = $calculated_subtotal;
            } else {
                $order['display_total'] = floatval($order['total_amount']);
            }
            
            // Add items information to order
            $order['items_list'] = $order_items;
            $order['items_text'] = !empty($items_text) ? implode(", ", $items_text) : "";
            $orders[] = $order;
        }
    }

    // Filter orders based on status
    $status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

    if ($status_filter !== 'all') {
        // Convert URL parameter to match database ENUM values
        $db_status_filter = convertStatusToDB($status_filter);
        $filtered_orders = array_filter($orders, function ($order) use ($db_status_filter) {
            // Compare case-insensitively to handle both 'cancelled' and 'Cancelled'
            return strtolower(trim($order['status'])) === strtolower(trim($db_status_filter));
        });
    } else {
        $filtered_orders = $orders;
    }

    // Count orders by status (handle both lowercase and capitalized statuses)
    $order_counts = [
        'all' => count($orders),
        'pending' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'pending';
        })),
        'preparing' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'preparing';
        })),
        'accepted' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'accepted';
        })),
        'ready_for_pickup' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'ready for pickup';
        })),
        'out_for_delivery' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'out for delivery';
        })),
        'picked' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'picked';
        })),
        'completed' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'completed';
        })),
        'cancelled' => count(array_filter($orders, function ($order) {
            return strtolower($order['status']) === 'cancelled';
        }))
    ];

} catch (Exception $e) {
    error_log("Database query error: " . $e->getMessage());
    $_SESSION['error_message'] = "Error loading orders: " . $e->getMessage();
}

// Function to parse order items string from database for table display
// Format: "Item Name x2 ₱100.00, Item2 x1 ₱50.00"
function parseOrderItemsStringForTable($orderItemsString, $conn) {
    $items = [];
    if (empty($orderItemsString)) {
        return $items;
    }
    
    // Split by comma to get individual items
    $itemStrings = explode(',', $orderItemsString);
    
    foreach ($itemStrings as $itemString) {
        $itemString = trim($itemString);
        if (empty($itemString)) continue;
        
        // Pattern: "Item Name x2 ₱100.00" or "Item Name x2 ₱100.00" (with or without spaces)
        // Try multiple patterns to handle variations
        $patterns = [
            '/^(.+?)\s+x(\d+)\s+₱([\d,]+\.?\d*)$/',  // Standard: "Item x2 ₱100.00"
            '/^(.+?)\s+x\s*(\d+)\s+₱\s*([\d,]+\.?\d*)$/',  // With extra spaces
            '/^(.+?)\s+x(\d+)\s+P([\d,]+\.?\d*)$/i',  // With P instead of ₱
            '/^(.+?)\s+x(\d+)\s+PHP([\d,]+\.?\d*)$/i',  // With PHP
        ];
        
        $matched = false;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $itemString, $matches)) {
                $totalPrice = (float)str_replace(',', '', $matches[3]);
                $quantity = (int)$matches[2];
                $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                
                $itemName = trim($matches[1]);
                
                // Fetch product image, description, and PRICE from menu_items table
                // Get the actual price from menu_items to ensure accuracy
                $image_url = '';
                $description = '';
                $menu_price = 0; // Price from menu_items table
                if ($conn) {
                    $menu_query = "SELECT image_url, description, price FROM menu_items WHERE name = ? LIMIT 1";
                    $menu_stmt = $conn->prepare($menu_query);
                    if ($menu_stmt) {
                        $menu_stmt->bind_param("s", $itemName);
                        $menu_stmt->execute();
                        $menu_result = $menu_stmt->get_result();
                        
                        if ($menu_result && $menu_result->num_rows > 0) {
                            $menu_data = $menu_result->fetch_assoc();
                            $image_url = $menu_data['image_url'] ?? '';
                            $description = $menu_data['description'] ?? '';
                            $menu_price = floatval($menu_data['price'] ?? 0);
                        }
                        $menu_stmt->close();
                    }
                }
                
                // Use price from menu_items table if available, otherwise fallback to parsed price
                // This ensures we get the correct current price from the menu
                if ($menu_price > 0) {
                    $unitPrice = $menu_price;
                    $totalPrice = $menu_price * $quantity;
                } else {
                    // Keep the parsed values if menu price not found
                    // $unitPrice and $totalPrice already calculated above
                }
                
                $items[] = [
                    'name' => $itemName,
                    'quantity' => $quantity,
                    'price' => $unitPrice,
                    'total_price' => $totalPrice,
                    'image_url' => $image_url,
                    'description' => $description
                ];
                $matched = true;
                break;
            }
        }
        
        // If no pattern matched, try to extract manually
        if (!$matched) {
            // Try to find quantity (x followed by number)
            if (preg_match('/x\s*(\d+)/i', $itemString, $qtyMatch)) {
                $quantity = (int)$qtyMatch[1];
                // Try to find price (₱ or P followed by number)
                if (preg_match('/[₱P]\s*([\d,]+\.?\d*)/i', $itemString, $priceMatch)) {
                    $totalPrice = (float)str_replace(',', '', $priceMatch[1]);
                    $unitPrice = $quantity > 0 ? $totalPrice / $quantity : $totalPrice;
                    // Extract name (everything before "x")
                    $name = trim(preg_replace('/\s+x\s*\d+.*$/i', '', $itemString));
                    
                    if (!empty($name)) {
                        // Fetch product image, description, and PRICE from menu_items table
                        // Get the actual price from menu_items to ensure accuracy
                        $image_url = '';
                        $description = '';
                        $menu_price = 0; // Price from menu_items table
                        if ($conn) {
                            $menu_query = "SELECT image_url, description, price FROM menu_items WHERE name = ? LIMIT 1";
                            $menu_stmt = $conn->prepare($menu_query);
                            if ($menu_stmt) {
                                $menu_stmt->bind_param("s", $name);
                                $menu_stmt->execute();
                                $menu_result = $menu_stmt->get_result();
                                
                                if ($menu_result && $menu_result->num_rows > 0) {
                                    $menu_data = $menu_result->fetch_assoc();
                                    $image_url = $menu_data['image_url'] ?? '';
                                    $description = $menu_data['description'] ?? '';
                                    $menu_price = floatval($menu_data['price'] ?? 0);
                                }
                                $menu_stmt->close();
                            }
                        }
                        
                        // Use price from menu_items table if available, otherwise fallback to parsed price
                        // This ensures we get the correct current price from the menu
                        if ($menu_price > 0) {
                            $unitPrice = $menu_price;
                            $totalPrice = $menu_price * $quantity;
                        } else {
                            // Keep the parsed values if menu price not found
                            // $unitPrice and $totalPrice already calculated above
                        }
                        
                        $items[] = [
                            'name' => $name,
                            'quantity' => $quantity,
                            'price' => $unitPrice,
                            'total_price' => $totalPrice,
                            'image_url' => $image_url,
                            'description' => $description
                        ];
                    }
                }
            }
        }
    }
    
    return $items;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FoodTogo - Orders Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #F25912;
            --primary-light: #FEA405;
            --primary-dark: #D94B0B;
            --primary-bg: linear-gradient(135deg, #FFF5EB 0%, #FEF9F3 50%, #FFF5EB 100%);
            --secondary: #2D3748;
            --accent: #FF9F4D;
            --success: #10B981;
            --warning: #F59E0B;
            --danger: #EF4444;
            --dark: #1F2937;
            --light: #FDF6E3;
            --gray: #6B7280;
            --gray-light: #E5E7EB;
            --border: #E5E7EB;
            --card-shadow: 0 1px 3px rgba(0, 0, 0, 0.05), 0 10px 30px rgba(0, 0, 0, 0.08);
            --card-shadow-hover: 0 4px 6px rgba(0, 0, 0, 0.07), 0 20px 40px rgba(0, 0, 0, 0.12);
            --sidebar-width: 280px;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', 'Segoe UI', -apple-system, BlinkMacSystemFont, 'Roboto', 'Oxygen', 'Ubuntu', 'Cantarell', sans-serif;
        }
        
        body {
            background: var(--primary-bg);
            background-attachment: fixed;
            color: var(--dark);
            display: flex;
            min-height: 100vh;
            overflow-x: hidden;
            position: relative;
        }
        
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: 
                radial-gradient(circle at 20% 50%, rgba(242, 89, 18, 0.05) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(254, 164, 5, 0.05) 0%, transparent 50%);
            pointer-events: none;
            z-index: 0;
        }
        
        /* Sidebar Styles */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 4px 0 20px rgba(0, 0, 0, 0.15);
            z-index: 100;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            backdrop-filter: blur(10px);
        }
        
        .sidebar::-webkit-scrollbar {
            width: 6px;
        }
        
        .sidebar::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.1);
        }
        
        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.3);
            border-radius: 3px;
        }
        
        .sidebar-header {
            padding: 30px 25px;
            background: rgba(0, 0, 0, 0.12);
            border-bottom: 1px solid rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
        }
        
        .sidebar-header h2 {
            font-size: 26px;
            color: white;
            display: flex;
            align-items: center;
            gap: 14px;
            font-weight: 800;
            letter-spacing: -0.5px;
        }
        
        .sidebar-header h2 i {
            color: white;
            background: rgba(255, 255, 255, 0.25);
            width: 45px;
            height: 45px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            transition: all 0.3s ease;
        }
        
        .sidebar-header h2:hover i {
            transform: scale(1.05) rotate(5deg);
            background: rgba(255, 255, 255, 0.35);
        }
        
        .sidebar-menu {
            padding: 25px 0;
        }
        
        .sidebar-menu ul {
            list-style: none;
        }
        
        .sidebar-menu li {
            margin-bottom: 8px;
            padding: 0 15px;
        }
        
        .sidebar-menu a {
            display: flex;
            align-items: center;
            padding: 16px 20px;
            color: rgba(255, 255, 255, 0.95);
            text-decoration: none;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            gap: 16px;
            font-weight: 600;
            border-left: 4px solid transparent;
            border-radius: 12px;
            margin: 0 5px;
            position: relative;
            overflow: hidden;
        }
        
        .sidebar-menu a::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 0;
            height: 100%;
            background: rgba(255, 255, 255, 0.1);
            transition: width 0.3s ease;
            z-index: 0;
        }
        
        .sidebar-menu a:hover::before,
        .sidebar-menu a.active::before {
            width: 100%;
        }
        
        .sidebar-menu a:hover, .sidebar-menu a.active {
            background: rgba(255, 255, 255, 0.18);
            color: white;
            border-left: 4px solid white;
            transform: translateX(5px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .sidebar-menu a span,
        .sidebar-menu a i {
            position: relative;
            z-index: 1;
        }
        
        .sidebar-menu a i {
            width: 22px;
            text-align: center;
            font-size: 19px;
        }
        
        /* Main Content Styles */
        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            margin-left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
        }
        
        .header {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            padding: 25px 35px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 99;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .header-left h1 {
            font-size: 28px;
            color: var(--dark);
            margin-bottom: 6px;
            font-weight: 800;
            letter-spacing: -0.5px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .header-left p {
            color: var(--gray);
            font-size: 14px;
            font-weight: 500;
        }
        
        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 8px 16px;
            background: rgba(242, 89, 18, 0.08);
            border-radius: 50px;
            transition: all 0.3s ease;
        }
        
        .user-info:hover {
            background: rgba(242, 89, 18, 0.12);
            transform: translateY(-2px);
        }
        
        .user-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 19px;
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
            transition: all 0.3s ease;
        }
        
        .user-info:hover .user-avatar {
            transform: scale(1.1) rotate(5deg);
            box-shadow: 0 6px 20px rgba(242, 89, 18, 0.45);
        }
        
        .logout-btn {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border: none;
            padding: 12px 22px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
            position: relative;
            overflow: hidden;
        }
        
        .logout-btn::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }
        
        .logout-btn:hover::before {
            width: 300px;
            height: 300px;
        }
        
        .logout-btn:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(242, 89, 18, 0.45);
        }
        
        .logout-btn span,
        .logout-btn i {
            position: relative;
            z-index: 1;
        }
        
        .content {
            padding: 30px;
            flex: 1;
        }
        
        .dashboard-title {
            margin-bottom: 30px;
            color: var(--dark);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .dashboard-title h1 {
            font-size: 36px;
            font-weight: 800;
            letter-spacing: -1px;
            background: linear-gradient(135deg, var(--dark) 0%, var(--gray) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .order-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 28px;
            box-shadow: var(--card-shadow);
            text-align: center;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-left: 5px solid var(--primary);
            position: relative;
            overflow: hidden;
            animation: fadeInUp 0.6s ease forwards;
            opacity: 0;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .stat-card:nth-child(1) { animation-delay: 0.1s; }
        .stat-card:nth-child(2) { animation-delay: 0.2s; }
        .stat-card:nth-child(3) { animation-delay: 0.3s; }
        .stat-card:nth-child(4) { animation-delay: 0.4s; }
        .stat-card:nth-child(5) { animation-delay: 0.5s; }
        .stat-card:nth-child(6) { animation-delay: 0.6s; }
        .stat-card:nth-child(7) { animation-delay: 0.7s; }
        .stat-card:nth-child(8) { animation-delay: 0.8s; }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
            background: linear-gradient(90deg, var(--primary) 0%, var(--primary-light) 100%);
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 0.4s ease;
        }
        
        .stat-card:hover::before {
            transform: scaleX(1);
        }
        
        .stat-card::after {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(242, 89, 18, 0.05) 0%, transparent 70%);
            opacity: 0;
            transition: opacity 0.4s ease;
        }
        
        .stat-card:hover::after {
            opacity: 1;
        }
        
        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--card-shadow-hover);
            border-color: rgba(242, 89, 18, 0.2);
        }
        
        .stat-card.all { border-left-color: var(--primary); }
        .stat-card.pending { border-left-color: var(--warning); }
        .stat-card.preparing { border-left-color: var(--accent); }
        .stat-card.ready_for_pickup { border-left-color: #28a745; }
        .stat-card.out_for_delivery { border-left-color: #17a2b8; }
        .stat-card.picked { border-left-color: #6B21A8; }
        .stat-card.accepted { border-left-color: #17a2b8; }
        .stat-card.cancelled { border-left-color: var(--danger); }
        .stat-card.completed { border-left-color: var(--success); }
        
        .stat-card.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
        }
        
        .stat-card.active .stat-value,
        .stat-card.active .stat-label {
            color: white;
        }
        
        .stat-value {
            font-size: 36px;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 8px;
        }
        
        .stat-label {
            font-size: 14px;
            color: var(--gray);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .order-filters {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        
        .filter-btn {
            padding: 12px 20px;
            border: 2px solid var(--border);
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            font-size: 14px;
            font-weight: 600;
            position: relative;
            overflow: hidden;
        }
        
        .filter-btn::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(242, 89, 18, 0.1);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }
        
        .filter-btn:hover::before {
            width: 300px;
            height: 300px;
        }
        
        .filter-btn.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border-color: var(--primary);
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
        }
        
        .filter-btn:hover:not(.active) {
            background: rgba(255, 255, 255, 1);
            border-color: rgba(242, 89, 18, 0.3);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }
        
        .filter-btn span,
        .filter-btn i {
            position: relative;
            z-index: 1;
        }
        
        .orders-table {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: var(--card-shadow);
            margin-bottom: 28px;
            border: 1px solid rgba(255, 255, 255, 0.5);
        }
        
        .table-header {
            display: grid;
            grid-template-columns: 1fr 2fr 1fr 1fr 1fr;
            padding: 20px;
            background: linear-gradient(135deg, #f8f9fa 0%, #f1f3f5 100%);
            border-bottom: 2px solid var(--border);
            font-weight: 700;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--dark);
        }
        
        .order-row {
            display: grid;
            grid-template-columns: 1fr 2fr 1fr 1fr 1fr;
            padding: 20px;
            border-bottom: 1px solid var(--border);
            align-items: center;
            transition: all 0.2s ease;
            cursor: pointer;
        }
        
        .order-row:last-child {
            border-bottom: none;
        }
        
        .order-row:hover {
            background: linear-gradient(90deg, rgba(242, 89, 18, 0.05) 0%, transparent 100%);
            transform: scale(1.01);
        }
        
        .order-id {
            font-weight: 600;
            color: var(--primary);
        }
        
        .order-customer {
            font-weight: 600;
        }
        
        .order-items {
            color: var(--gray);
            font-size: 14px;
        }
        
        .order-total {
            font-weight: 700;
            color: var(--dark);
        }
        
        .order-status {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: capitalize;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            letter-spacing: 0.3px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        
        .order-status:hover {
            transform: scale(1.05);
        }
        
        .status-pending {
            background: linear-gradient(135deg, #FEF3C7 0%, #FDE68A 100%);
            color: #92400E;
            border: 1px solid rgba(146, 64, 14, 0.2);
        }
        
        .status-picked {
            background: linear-gradient(135deg, #E9D5FF 0%, #DDD6FE 100%);
            color: #6B21A8;
            border: 1px solid rgba(107, 33, 168, 0.2);
            font-weight: 700;
        }
        
        .status-preparing {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
            border: 1px solid rgba(30, 64, 175, 0.2);
        }
        
        .status-ready_for_pickup {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 1px solid rgba(6, 95, 70, 0.2);
        }
        
        .status-out_for_delivery {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
            border: 1px solid rgba(30, 64, 175, 0.2);
        }
        
        .status-accepted {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
            border: 1px solid rgba(30, 64, 175, 0.2);
        }
        
        .status-cancelled {
            background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
            color: #991B1B;
            border: 1px solid rgba(153, 27, 27, 0.2);
        }
        
        .status-completed {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 1px solid rgba(6, 95, 70, 0.2);
        }
        
        .order-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 14px 24px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: none;
            cursor: pointer;
            font-size: 14px;
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
            position: relative;
            overflow: hidden;
        }
        
        .btn::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }
        
        .btn:hover::before {
            width: 300px;
            height: 300px;
        }
        
        .btn:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(242, 89, 18, 0.45);
        }
        
        .btn span,
        .btn i {
            position: relative;
            z-index: 1;
        }
        
        .btn-sm {
            padding: 10px 16px;
            font-size: 13px;
        }
        
        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
            box-shadow: none;
        }
        
        .btn-outline:hover {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.35);
        }
        
        .btn-accept {
            background: linear-gradient(135deg, var(--success) 0%, #059669 100%);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.35);
        }
        
        .btn-accept:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.45);
        }
        
        .btn-complete {
            background: linear-gradient(135deg, var(--success) 0%, #059669 100%);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.35);
        }
        
        .btn-complete:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.45);
        }
        
        .btn-cancel {
            background: linear-gradient(135deg, var(--danger) 0%, #DC2626 100%);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.35);
        }
        
        .btn-cancel:hover {
            background: linear-gradient(135deg, #DC2626 0%, #B91C1C 100%);
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.45);
        }
        
        .btn-disabled {
            background: var(--gray-light);
            color: var(--gray);
            cursor: not-allowed;
            box-shadow: none;
        }
        
        .btn-disabled:hover {
            transform: none;
            box-shadow: none;
        }
        
        .btn-secondary {
            background: linear-gradient(135deg, #6B7280 0%, #4B5563 100%);
            box-shadow: 0 4px 12px rgba(107, 114, 128, 0.35);
        }
        
        .btn-secondary:hover {
            background: linear-gradient(135deg, #4B5563 0%, #374151 100%);
            box-shadow: 0 6px 20px rgba(107, 114, 128, 0.45);
        }
        
        .btn-success {
            background: var(--success);
        }
        
        .btn-success:hover {
            background: #05b388;
        }
        
        .btn-warning {
            background: var(--warning);
            color: var(--dark);
        }
        
        .btn-warning:hover {
            background: #ffc44d;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }
        
        .alert {
            padding: 18px 24px;
            margin: 20px 0;
            border-radius: 14px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            animation: slideDown 0.4s ease;
        }
        
        @keyframes slideDown {
            from {
                transform: translateY(-10px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .alert-success {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
            border: 2px solid rgba(6, 95, 70, 0.2);
        }
        
        .alert-error {
            background: linear-gradient(135deg, #FEE2E2 0%, #FECACA 100%);
            color: #991B1B;
            border: 2px solid rgba(153, 27, 27, 0.2);
        }
        
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: var(--gray);
        }
        
        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            color: var(--gray-light);
        }
        
        .empty-state h3 {
            margin-bottom: 10px;
            color: var(--dark);
            font-size: 24px;
        }
        
        .empty-state p {
            font-size: 16px;
        }
        
        /* Updated Modal Styles for Delivery Status */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
        }
        
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            border-radius: 16px 16px 0 0;
        }
        
        .modal-header h3 {
            color: white;
            font-size: 20px;
            font-weight: 600;
        }
        
        .close-modal {
            background: none;
            border: none;
            font-size: 20px;
            cursor: pointer;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            transition: background 0.3s;
        }
        
        .close-modal:hover {
            background: rgba(255, 255, 255, 0.2);
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
        }
        
        .form-control {
            width: 100%;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .modal-footer {
            padding: 20px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        /* Delivery Status Buttons - New UI */
        .status-buttons-container {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-top: 20px;
        }
        
        .status-button {
            display: flex;
            align-items: center;
            padding: 18px 22px;
            border: 2px solid var(--border);
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-align: left;
            width: 100%;
        }
        
        .status-button:hover {
            border-color: var(--primary);
            background: rgba(255, 255, 255, 1);
            transform: translateY(-3px);
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.2);
        }
        
        .status-button.active {
            border-color: var(--primary);
            background: rgba(242, 89, 18, 0.08);
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.15);
        }
        
        .status-icon {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 18px;
            flex-shrink: 0;
            transition: all 0.3s ease;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .status-button:hover .status-icon {
            transform: scale(1.1) rotate(5deg);
        }
        
        .status-pending .status-icon {
            background: linear-gradient(135deg, #FEF3C7 0%, #FDE68A 100%);
            color: #92400E;
        }
        
        .status-accepted .status-icon {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
        }
        
        .status-preparing .status-icon {
            background: linear-gradient(135deg, #D1FAE5 0%, #A7F3D0 100%);
            color: #065F46;
        }
        
        .status-ready_for_pickup .status-icon {
            background: linear-gradient(135deg, #DBEAFE 0%, #BFDBFE 100%);
            color: #1E40AF;
        }
        
        .status-content {
            flex: 1;
        }
        
        .status-title {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 4px;
            font-size: 16px;
        }
        
        .status-description {
            color: var(--gray);
            font-size: 14px;
            line-height: 1.4;
        }
        
        .status-radio {
            margin-left: 10px;
            width: 20px;
            height: 20px;
            border: 2px solid #dee2e6;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        
        .status-button.active .status-radio {
            border-color: var(--primary);
            background: var(--primary);
        }
        
        .status-button.active .status-radio::after {
            content: '';
            width: 10px;
            height: 10px;
            background: white;
            border-radius: 50%;
        }

        /* Dialog Styles */
        .dialog-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .dialog-content {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 24px;
            width: 90%;
            max-width: 900px;
            max-height: 90vh;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.5);
            display: flex;
            flex-direction: column;
            animation: slideUp 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .dialog-content::-webkit-scrollbar {
            width: 8px;
        }
        
        .dialog-content::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.05);
            border-radius: 4px;
        }
        
        .dialog-content::-webkit-scrollbar-thumb {
            background: rgba(242, 89, 18, 0.3);
            border-radius: 4px;
        }

        @keyframes slideUp {
            from {
                transform: translateY(30px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .dialog-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 28px 32px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            position: relative;
            overflow: hidden;
        }

        .dialog-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: pulse 3s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.8; }
        }

        .header-content {
            display: flex;
            align-items: center;
            gap: 16px;
            position: relative;
            z-index: 1;
        }

        .header-icon {
            width: 56px;
            height: 56px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            backdrop-filter: blur(10px);
        }

        .dialog-header h3 {
            margin: 0;
            font-size: 24px;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .header-subtitle {
            margin: 4px 0 0 0;
            font-size: 14px;
            opacity: 0.9;
            font-weight: 400;
        }

        .dialog-close {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: white;
            padding: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            transition: all 0.3s ease;
            position: relative;
            z-index: 1;
            backdrop-filter: blur(10px);
        }

        .dialog-close:hover {
            background: rgba(255, 255, 255, 0.35);
            transform: rotate(90deg) scale(1.1);
        }

        .dialog-body {
            padding: 32px;
            overflow-y: auto;
            flex: 1;
            background: rgba(248, 249, 250, 0.5);
            backdrop-filter: blur(10px);
        }
        
        .dialog-body::-webkit-scrollbar {
            width: 8px;
        }
        
        .dialog-body::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.05);
            border-radius: 4px;
        }
        
        .dialog-body::-webkit-scrollbar-thumb {
            background: rgba(242, 89, 18, 0.3);
            border-radius: 4px;
        }

        .dialog-footer {
            padding: 24px 32px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            background: white;
        }
        
        .dialog-footer > button,
        .dialog-footer > form {
            flex: 0 0 150px;
        }
        
        .dialog-footer form {
            margin: 0;
            display: flex;
        }
        
        .dialog-footer .btn {
            width: 100%;
            justify-content: center;
            text-align: center;
            white-space: nowrap;
        }

        /* Detail Cards */
        .detail-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 20px;
            margin-bottom: 20px;
            box-shadow: var(--card-shadow);
            overflow: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid rgba(255, 255, 255, 0.5);
        }

        .detail-card:hover {
            box-shadow: var(--card-shadow-hover);
            transform: translateY(-4px);
            border-color: rgba(242, 89, 18, 0.2);
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 20px 24px;
            background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
            border-bottom: 2px solid var(--border);
        }

        .card-header i {
            color: var(--primary);
            font-size: 20px;
            width: 24px;
        }

        .card-header h4 {
            margin: 0;
            font-size: 18px;
            font-weight: 700;
            letter-spacing: -0.3px;
            color: var(--dark);
        }

        .card-content {
            padding: 24px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 16px;
            padding: 18px;
            background: rgba(248, 249, 250, 0.6);
            backdrop-filter: blur(10px);
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, 0.5);
            transition: all 0.3s ease;
        }

        .info-item:hover {
            background: rgba(255, 255, 255, 0.8);
            transform: translateX(4px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .info-item.full-width {
            grid-column: 1 / -1;
        }

        .info-item.highlight {
            background: linear-gradient(135deg, #fff5eb 0%, #ffe8d6 100%);
            border: 2px solid var(--primary-light);
        }

        .info-item.status-item {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
        }

        .info-icon {
            width: 40px;
            height: 40px;
            background: white;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
            font-size: 18px;
            flex-shrink: 0;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .info-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .info-content label {
            font-size: 12px;
            font-weight: 600;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-value {
            font-size: 16px;
            font-weight: 600;
            color: var(--dark);
            word-break: break-word;
        }

        .amount-value {
            font-size: 20px;
            color: var(--primary);
            font-weight: 700;
        }

        .payment-badge {
            display: inline-block;
            padding: 6px 12px;
            background: var(--primary-light);
            color: var(--primary-dark);
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
        }

        /* Order Items Display with Images */
        .order-items-container {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .loading-items {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 40px;
            color: var(--gray);
        }

        .loading-items i {
            font-size: 20px;
        }

        .order-item-row {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 20px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            border: 2px solid var(--border);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .order-item-row:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            transform: translateX(4px);
            border-color: var(--primary);
            background: rgba(255, 255, 255, 0.95);
        }

        .order-item-image {
            width: 70px;
            height: 70px;
            object-fit: cover;
            border-radius: 12px;
            border: 2px solid var(--border);
            flex-shrink: 0;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease;
        }
        
        .order-item-image:hover {
            transform: scale(1.1);
        }

        .order-item-image-placeholder {
            width: 70px;
            height: 70px;
            background: linear-gradient(135deg, #e9ecef 0%, #dee2e6 100%);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--gray);
            font-size: 28px;
            flex-shrink: 0;
            border: 2px solid #e9ecef;
        }

        .order-item-details {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .order-item-name {
            font-weight: 600;
            color: var(--dark);
            font-size: 16px;
            line-height: 1.4;
        }

        .order-item-quantity {
            color: var(--gray);
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .order-item-quantity::before {
            content: '×';
            color: var(--primary);
            font-weight: 700;
        }

        .order-item-price {
            font-weight: 700;
            color: var(--primary);
            font-size: 18px;
            white-space: nowrap;
        }

        .order-items-total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            margin-top: 16px;
            background: linear-gradient(135deg, rgba(255, 245, 235, 0.8) 0%, rgba(255, 232, 214, 0.8) 100%);
            backdrop-filter: blur(10px);
            border-radius: 16px;
            border: 2px solid rgba(254, 164, 5, 0.3);
            transition: all 0.3s ease;
        }
        
        .order-items-total-row:hover {
            border-color: var(--primary);
            box-shadow: 0 4px 12px rgba(242, 89, 18, 0.15);
        }

        .order-items-total-label {
            font-size: 16px;
            font-weight: 600;
            color: var(--dark);
        }

        .order-items-total-value {
            font-size: 20px;
            font-weight: 700;
            color: var(--primary);
        }

        /* Notes Card */
        .notes-card .notes-content {
            position: relative;
            padding: 20px;
            background: linear-gradient(135deg, #fff9e6 0%, #fff5d6 100%);
            border-radius: 12px;
            border-left: 4px solid var(--warning);
        }

        .notes-content i.fa-quote-left {
            position: absolute;
            top: 12px;
            left: 16px;
            font-size: 24px;
            color: var(--warning);
            opacity: 0.3;
        }

        .notes-content p {
            margin: 0;
            padding-left: 32px;
            color: var(--dark);
            font-size: 15px;
            line-height: 1.6;
            font-style: italic;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .info-grid {
                grid-template-columns: 1fr;
            }

            .dialog-content {
                width: 95%;
                max-height: 95vh;
            }

            .dialog-header {
                padding: 20px;
            }

            .dialog-body {
                padding: 20px;
            }

            .order-item-row {
                flex-wrap: wrap;
            }

            .order-item-image,
            .order-item-image-placeholder {
                width: 60px;
                height: 60px;
            }
        }

        .order-items {
            flex: 1;
        }

        .order-item {
            padding: 8px 0;
            border-bottom: 1px solid var(--border);
        }

        .order-item:last-child {
            border-bottom: none;
        }

        .btn-secondary {
            background-color: var(--gray);
        }

        .btn-secondary:hover {
            background-color: #5a6268;
        }

        .btn-accept {
            background-color: var(--success);
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: background-color 0.3s;
            font-weight: 500;
        }

        .btn-accept:hover {
            background-color: #219653;
        }

        .btn-cancel {
            background-color: var(--danger);
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: background-color 0.3s;
            font-weight: 500;
        }

        .btn-cancel:hover {
            background-color: #c82333;
        }

        .btn-ready-pickup {
            background-color: #28a745;
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: background-color 0.3s;
            font-weight: 500;
        }

        .btn-ready-pickup:hover {
            background-color: #218838;
        }

        .btn-out-delivery {
            background-color: #17a2b8;
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: background-color 0.3s;
            font-weight: 500;
        }

        .btn-out-delivery:hover {
            background-color: #138496;
        }
        
        /* Responsive Styles */
        @media (max-width: 1200px) {
            .order-stats {
                grid-template-columns: repeat(4, 1fr);
            }
        }
        
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
            }
            
            .sidebar-header span, .sidebar-menu a span {
                display: none;
            }
            
            .sidebar-header h2 {
                justify-content: center;
            }
            
            .sidebar-menu a {
                justify-content: center;
                padding: 15px;
            }
            
            .main-content {
                margin-left: 70px;
                width: calc(100% - 70px);
            }
            
            .order-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 768px) {
            .table-header, .order-row {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }
            
            .table-header div:nth-child(3),
            .table-header div:nth-child(4),
            .order-row div:nth-child(3),
            .order-row div:nth-child(4) {
                display: none;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .dashboard-title {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .order-filters {
                overflow-x: auto;
                padding-bottom: 10px;
            }
        }
        
        @media (max-width: 576px) {
            .sidebar {
                width: 0;
                overflow: hidden;
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
            }
            
            .content {
                padding: 20px;
            }
            
            .order-stats {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .order-actions {
                flex-direction: column;
                gap: 8px;
            }
        }
    </style>
</head>
<body>
    
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2><i class="fas fa-utensils"></i> <span>FOOD-2-GO!</span></h2>
        </div>
        <div class="sidebar-menu">
            <ul>
                <li><a href="dashboard.php"><i class="fas fa-home"></i> <span>Dashboard</span></a></li>
                <li><a href="orders.php" class="active"><i class="fas fa-shopping-cart"></i> <span>Orders</span></a></li>
                <li><a href="orderhistory.php"><i class="fas fa-history"></i> <span>Order History</span></a></li>
                <li><a href="MenuManage.php"><i class="fas fa-utensils"></i> <span>Menu</span></a></li>
                <li><a href="ManageUsers.php"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
                <li><a href="ManageDelivery.php"><i class="fas fa-truck"></i> <span>Manage Delivery</span></a></li>
                <li><a href="manage_cancellation.php"><i class="fas fa-ban"></i> <span>Manage Cancellations</span></a></li>
            </ul>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <h1>Orders Management</h1>
                <p>Manage and track all customer orders</p>
            </div>
            <div class="header-right">
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['currentUser']['email'], 0, 1)); ?></div>
                    <span><?php echo htmlspecialchars($_SESSION['currentUser']['email']); ?></span>
                </div>
                <a href="logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
        
        <div class="content">
            <?php if (isset($_SESSION['success_message'])): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success_message']; ?>
                        <?php unset($_SESSION['success_message']); ?>
                    </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error_message'])): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error_message']; ?>
                        <?php unset($_SESSION['error_message']); ?>
                    </div>
            <?php endif; ?>
            
            <div class="dashboard-title">
                <h1>Order Overview</h1>
                <button class="btn" id="refreshOrdersBtn"><i class="fas fa-sync"></i> Refresh</button>
            </div>
            
            <div class="order-stats">
                <div class="stat-card all <?php echo $status_filter === 'all' ? 'active' : ''; ?>" onclick="filterOrders('all')">
                    <div class="stat-value"><?php echo $order_counts['all']; ?></div>
                    <div class="stat-label">Total Orders</div>
                </div>
                <div class="stat-card pending <?php echo $status_filter === 'pending' ? 'active' : ''; ?>" onclick="filterOrders('pending')">
                    <div class="stat-value"><?php echo $order_counts['pending']; ?></div>
                    <div class="stat-label">Pending</div>
                </div>
                <div class="stat-card accepted <?php echo $status_filter === 'accepted' ? 'active' : ''; ?>" onclick="filterOrders('accepted')">
                    <div class="stat-value"><?php echo $order_counts['accepted']; ?></div>
                    <div class="stat-label">Accepted</div>
                </div>
                <div class="stat-card preparing <?php echo $status_filter === 'preparing' ? 'active' : ''; ?>" onclick="filterOrders('preparing')">
                    <div class="stat-value"><?php echo $order_counts['preparing']; ?></div>
                    <div class="stat-label">Preparing</div>
                </div>
                <div class="stat-card ready_for_pickup <?php echo $status_filter === 'ready_for_pickup' ? 'active' : ''; ?>" onclick="filterOrders('ready_for_pickup')">
                    <div class="stat-value"><?php echo $order_counts['ready_for_pickup']; ?></div>
                    <div class="stat-label">Ready for Pickup</div>
                </div>
                <div class="stat-card out_for_delivery <?php echo $status_filter === 'out_for_delivery' ? 'active' : ''; ?>" onclick="filterOrders('out_for_delivery')">
                    <div class="stat-value"><?php echo $order_counts['out_for_delivery']; ?></div>
                    <div class="stat-label">Out for Delivery</div>
                </div>
                <div class="stat-card picked <?php echo $status_filter === 'picked' ? 'active' : ''; ?>" onclick="filterOrders('picked')">
                    <div class="stat-value"><?php echo $order_counts['picked']; ?></div>
                    <div class="stat-label">Picked</div>
                </div>
                <div class="stat-card completed <?php echo $status_filter === 'completed' ? 'active' : ''; ?>" onclick="filterOrders('completed')">
                    <div class="stat-value"><?php echo $order_counts['completed']; ?></div>
                    <div class="stat-label">Completed</div>
                </div>
                <div class="stat-card cancelled <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>" onclick="filterOrders('cancelled')">
                    <div class="stat-value"><?php echo $order_counts['cancelled']; ?></div>
                    <div class="stat-label">Cancelled</div>
                </div>
            </div>
            
            <div class="order-filters">
                <button class="filter-btn <?php echo $status_filter === 'all' ? 'active' : ''; ?>" onclick="filterOrders('all')">All Orders</button>
                <button class="filter-btn <?php echo $status_filter === 'pending' ? 'active' : ''; ?>" onclick="filterOrders('pending')">Pending</button>
                <button class="filter-btn <?php echo $status_filter === 'accepted' ? 'active' : ''; ?>" onclick="filterOrders('accepted')">Accepted</button>
                <button class="filter-btn <?php echo $status_filter === 'preparing' ? 'active' : ''; ?>" onclick="filterOrders('preparing')">Preparing</button>
                <button class="filter-btn <?php echo $status_filter === 'ready_for_pickup' ? 'active' : ''; ?>" onclick="filterOrders('ready_for_pickup')">Ready for Pickup</button>
                <button class="filter-btn <?php echo $status_filter === 'out_for_delivery' ? 'active' : ''; ?>" onclick="filterOrders('out_for_delivery')">Out for Delivery</button>
                <button class="filter-btn <?php echo $status_filter === 'picked' ? 'active' : ''; ?>" onclick="filterOrders('picked')">Picked</button>
                <button class="filter-btn <?php echo $status_filter === 'completed' ? 'active' : ''; ?>" onclick="filterOrders('completed')">Completed</button>
                <button class="filter-btn <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>" onclick="filterOrders('cancelled')">Cancelled</button>
            </div>
            
            <div class="orders-table">
                <div class="table-header">
                    <div>Order ID</div>
                    <div>Customer</div>
                    <div>Total</div>
                    <div>Status</div>
                    <div>Actions</div>
                </div>
                
            <?php if (empty($filtered_orders)): ?>
                    <div class="empty-state">
                        <i class="fas fa-shopping-cart"></i>
                        <h3>No orders found</h3>
                        <p>There are no orders to display. New orders will appear here.</p>
                    </div>
                <?php else: ?>
                    <?php 
                        $locked_update_statuses = ['out_for_delivery', 'picked', 'completed', 'cancel', 'cancelled'];
                        foreach ($filtered_orders as $order): 
                            $order_status = (isset($order['status']) && $order['status'] !== null && trim($order['status']) !== '') 
                                ? trim($order['status']) 
                                : 'pending';
                            $normalized_status = strtolower(str_replace(' ', '_', $order_status));
                            $is_update_locked = in_array($normalized_status, $locked_update_statuses, true);
                    ?>
                            <div class="order-row">
                                <div class="order-id">#<?php echo $order['id']; ?></div>
                                <div>
                                    <div class="order-customer"><?php echo $order['customer_name'] ? htmlspecialchars($order['customer_name']) : 'Customer'; ?></div>
                                    <div class="order-items"><?php echo htmlspecialchars($order['items_text']); ?></div>
                                </div>
                                <div class="order-total">₱<?php echo number_format($order['display_total'] ?? $order['total_amount'], 2); ?></div>
                                <div>
                                <?php
                                $status_class = strtolower(str_replace(' ', '_', $order_status));
                                // Capitalize first letter of each word for display
                                $status_text = ucwords(strtolower(str_replace('_', ' ', $order_status)));
                                ?>
                                    <span class="order-status status-<?php echo htmlspecialchars($status_class); ?>">
                                        <?php echo htmlspecialchars($status_text); ?>
                                    </span>
                                </div>
                                <div class="order-actions">
                                    <button class="btn btn-sm btn-outline" onclick="showOrderDetails(<?php echo $order['id']; ?>)">
                                        <i class="fas fa-eye"></i> View
                                    </button>
                                <button 
                                    class="btn btn-sm <?php echo $is_update_locked ? 'btn-disabled' : ''; ?>" 
                                    <?php if (!$is_update_locked): ?>
                                        onclick="updateStatus('<?php echo $order['id']; ?>')"
                                    <?php else: ?>
                                        disabled
                                        title="Updates locked for this status"
                                    <?php endif; ?>
                                >
                                        <i class="fas fa-edit"></i> Update
                                    </button>
                                </div>
                            </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div class="action-buttons">
                <button class="btn" id="printOrdersBtn"><i class="fas fa-print"></i> Print Orders</button>
                <button class="btn btn-outline" id="exportOrdersBtn"><i class="fas fa-download"></i> Export to CSV</button>
            </div>
        </div>
    </div>
    
    <!-- Updated Status Modal with New UI -->
    <div class="modal" id="statusModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Update Order Status</h3>
                <button class="close-modal">&times;</button>
            </div>
            <form method="POST" id="statusForm">
                <div class="modal-body">
                    <input type="hidden" name="order_id" id="orderId">
                    <input type="hidden" name="status" id="selectedStatus">
                    
                    <div class="status-buttons-container">
                        <div class="status-button status-pending" data-status="Pending">
                            <div class="status-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="status-content">
                                <div class="status-title">Pending</div>
                                <div class="status-description">Order has been received and is waiting for acceptance</div>
                            </div>
                            <div class="status-radio"></div>
                        </div>
                        
                        <div class="status-button status-accepted" data-status="Accepted">
                            <div class="status-icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="status-content">
                                <div class="status-title">Accepted</div>
                                <div class="status-description">Order has been accepted and is being processed</div>
                            </div>
                            <div class="status-radio"></div>
                        </div>
                        
                        <div class="status-button status-preparing" data-status="Preparing">
                            <div class="status-icon">
                                <i class="fas fa-utensils"></i>
                            </div>
                            <div class="status-content">
                                <div class="status-title">Preparing</div>
                                <div class="status-description">Order is currently being prepared in the kitchen</div>
                            </div>
                            <div class="status-radio"></div>
                        </div>
                        
                        <div class="status-button status-ready_for_pickup" data-status="Ready for Pickup">
                            <div class="status-icon">
                                <i class="fas fa-box"></i>
                            </div>
                            <div class="status-content">
                                <div class="status-title">Ready for Pickup</div>
                                <div class="status-description">Order is ready and waiting for pickup or delivery</div>
                            </div>
                            <div class="status-radio"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline close-modal">Cancel</button>
                    <button type="submit" name="update_status" class="btn">Update Status</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Order Details Dialog -->
    <div id="orderDialog" class="dialog-overlay">
        <div class="dialog-content">
            <div class="dialog-header">
                <div class="header-content">
                    <div class="header-icon">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <div>
                        <h3>Order Details</h3>
                        <p class="header-subtitle">Complete order information</p>
                    </div>
                </div>
                <button class="dialog-close" onclick="closeOrderDialog()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="dialog-body">
                <!-- Order Overview Card -->
                <div class="detail-card overview-card">
                    <div class="card-header">
                        <i class="fas fa-info-circle"></i>
                        <h4>Order Overview</h4>
                    </div>
                    <div class="card-content">
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="fas fa-hashtag"></i>
                                </div>
                                <div class="info-content">
                                    <label>Order ID</label>
                                    <span id="dialogOrderId" class="info-value">-</span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="fas fa-calendar-alt"></i>
                                </div>
                                <div class="info-content">
                                    <label>Order Date</label>
                                    <span id="dialogDate" class="info-value">-</span>
                                </div>
                            </div>
                            <div class="info-item highlight">
                                <div class="info-icon">
                                    <i class="fas fa-money-bill-wave"></i>
                                </div>
                                <div class="info-content">
                                    <label>Total Amount (Subtotal Only)</label>
                                    <span id="dialogAmount" class="info-value amount-value">-</span>
                                    <small style="display: block; color: var(--gray); font-size: 11px; margin-top: 4px; font-weight: 400;">
                                        No delivery or service fees included
                                    </small>
                                </div>
                            </div>
                            <div class="info-item status-item">
                                <div class="info-icon">
                                    <i class="fas fa-tag"></i>
                                </div>
                                <div class="info-content">
                                    <label>Status</label>
                                    <span id="dialogStatus" class="info-value">-</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Customer Information Card -->
                <div class="detail-card">
                    <div class="card-header">
                        <i class="fas fa-user"></i>
                        <h4>Customer Information</h4>
                    </div>
                    <div class="card-content">
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="fas fa-user-circle"></i>
                                </div>
                                <div class="info-content">
                                    <label>Customer Name</label>
                                    <span id="dialogCustomer" class="info-value">-</span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="fas fa-phone"></i>
                                </div>
                                <div class="info-content">
                                    <label>Phone Number</label>
                                    <span id="dialogPhone" class="info-value">-</span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="fas fa-envelope"></i>
                                </div>
                                <div class="info-content">
                                    <label>Email Address</label>
                                    <span id="dialogEmail" class="info-value">-</span>
                                </div>
                            </div>
                            <div class="info-item full-width">
                                <div class="info-icon">
                                    <i class="fas fa-map-marker-alt"></i>
                                </div>
                                <div class="info-content">
                                    <label>Delivery Address</label>
                                    <span id="dialogAddress" class="info-value">-</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Payment Information Card -->
                <div class="detail-card">
                    <div class="card-header">
                        <i class="fas fa-credit-card"></i>
                        <h4>Payment Information</h4>
                    </div>
                    <div class="card-content">
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-icon">
                                    <i class="fas fa-wallet"></i>
                                </div>
                                <div class="info-content">
                                    <label>Payment Method</label>
                                    <span id="dialogPayment" class="info-value payment-badge">-</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Order Items Card -->
                <div class="detail-card items-card">
                    <div class="card-header">
                        <i class="fas fa-shopping-bag"></i>
                        <h4>Order Items</h4>
                    </div>
                    <div class="card-content">
                        <div id="orderItemsTxt" class="order-items-container">
                            <div class="loading-items">
                                <i class="fas fa-spinner fa-spin"></i>
                                <span>Loading items...</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Customer Notes Card -->
                <div class="detail-card notes-card" id="notesCard" style="display: none;">
                    <div class="card-header">
                        <i class="fas fa-sticky-note"></i>
                        <h4>Customer Notes</h4>
                    </div>
                    <div class="card-content">
                        <div class="notes-content">
                            <i class="fas fa-quote-left"></i>
                            <p id="dialogNotes">-</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="dialog-footer">
                <button class="btn btn-secondary" onclick="closeOrderDialog()">
                    <i class="fas fa-times"></i> Close
                </button>
                <!-- Show Cancel button only for pending orders -->
                <form id="cancelOrderForm" method="POST" style="display: none;">
                    <input type="hidden" name="cancel_order" value="1">
                    <input type="hidden" name="order_id" id="cancelOrderId">
                    <button type="submit" class="btn btn-cancel" id="cancelOrderBtn">
                        <i class="fas fa-times"></i> Cancel Order
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Modal functionality
        const statusModal = document.getElementById('statusModal');
        const closeModalButtons = document.querySelectorAll('.close-modal');
        
        function updateStatus(orderId) {
            document.getElementById('orderId').value = orderId;
            
            // Reset all status buttons
            document.querySelectorAll('.status-button').forEach(button => {
                button.classList.remove('active');
            });
            
            // Reset hidden status field
            document.getElementById('selectedStatus').value = '';
            
            statusModal.style.display = 'flex';
        }
        
        // Status button selection
        document.querySelectorAll('.status-button').forEach(button => {
            button.addEventListener('click', function() {
                // Remove active class from all buttons
                document.querySelectorAll('.status-button').forEach(btn => {
                    btn.classList.remove('active');
                });
                
                // Add active class to clicked button
                this.classList.add('active');
                
                // Set the hidden input value
                const status = this.getAttribute('data-status');
                document.getElementById('selectedStatus').value = status;
            });
        });
        
        // Form validation
        document.getElementById('statusForm').addEventListener('submit', function(e) {
            const selectedStatus = document.getElementById('selectedStatus').value;
            if (!selectedStatus) {
                e.preventDefault();
                alert('Please select a status');
                return false;
            }
        });
        
        function filterOrders(status) {
            window.location.href = `orders.php?status=${status}`;
        }
        
        // Close modals when clicking close button or outside
        closeModalButtons.forEach(button => {
            button.addEventListener('click', function() {
                statusModal.style.display = 'none';
            });
        });
        
        window.addEventListener('click', function(event) {
            if (event.target === statusModal) {
                statusModal.style.display = 'none';
            }
        });
        
        // Refresh button functionality
        document.getElementById('refreshOrdersBtn').addEventListener('click', function() {
            window.location.reload();
        });
        
        // Print and Export buttons
        document.getElementById('printOrdersBtn').addEventListener('click', function() {
            window.print();
        });
        
        document.getElementById('exportOrdersBtn').addEventListener('click', function() {
            alert('Export to CSV functionality would be implemented here.');
        });

        // Order Details Dialog Functions
        function showOrderDetails(orderId) {
            // Create AJAX request to fetch order details
            const xhr = new XMLHttpRequest();
            xhr.open('GET', `get_order_details.php?order_id=${orderId}`, true);
            xhr.onload = function() {
                if (xhr.status === 200) {
                    const order = JSON.parse(xhr.responseText);
                    
                    // Populate dialog with order data
                    document.getElementById('dialogOrderId').textContent = `#${String(order.id).padStart(6, '0')}`;
                    document.getElementById('dialogCustomer').textContent = order.customer_name || 'Customer';
                    document.getElementById('dialogPhone').textContent = order.phone || 'Not provided';
                    document.getElementById('dialogEmail').textContent = order.email || 'Not provided';
                    document.getElementById('dialogDate').textContent = new Date(order.order_date).toLocaleString('en-US', {
                        month: 'short',
                        day: 'numeric',
                        year: 'numeric',
                        hour: 'numeric',
                        minute: 'numeric',
                        hour12: true
                    });
                    document.getElementById('dialogAddress').textContent = order.delivery_address || 'Not specified';
                    // Format payment method for display
                    let paymentMethod = order.payment_method || 'Not specified';
                    if (paymentMethod.toLowerCase() === 'paymongo') {
                        paymentMethod = 'PayMongo';
                    } else if (paymentMethod.toUpperCase() === 'COD' || paymentMethod.toLowerCase() === 'cash on delivery') {
                        paymentMethod = 'COD';
                    }
                    document.getElementById('dialogPayment').textContent = paymentMethod;
                    
                    // Handle customer notes
                    const notesCard = document.getElementById('notesCard');
                    const notesContent = document.getElementById('dialogNotes');
                    let customerNotes = order.customer_notes || '';
                    // Remove "Cancellation Reason: " prefix if it exists
                    if (customerNotes.startsWith('Cancellation Reason: ')) {
                        customerNotes = customerNotes.replace(/^Cancellation Reason: /i, '');
                    }
                    if (customerNotes && customerNotes.trim() !== '') {
                        notesContent.textContent = customerNotes;
                        notesCard.style.display = 'block';
                    } else {
                        notesCard.style.display = 'none';
                    }
                    
                    // Set status with appropriate styling
                    const statusElement = document.getElementById('dialogStatus');
                    const statusText = order.status;
                    statusElement.textContent = statusText;
                    const statusClass = order.status.toLowerCase().replace(/ /g, '_');
                    statusElement.className = `order-status status-${statusClass}`;

                    // Set the order ID in the cancel form
                    document.getElementById('cancelOrderId').value = order.id;

                    // Show/hide cancel button based on order status
                    const cancelForm = document.getElementById('cancelOrderForm');
                    const cancelBtn = document.getElementById('cancelOrderBtn');
                    
                    // Reset button state
                    cancelBtn.innerHTML = '<i class="fas fa-times"></i> Cancel Order';
                    cancelBtn.disabled = false;
                    
                    // Show cancel button only for pending orders
                    if (order.status === 'Pending') {
                        cancelForm.style.display = 'inline';
                    } else {
                        cancelForm.style.display = 'none';
                    }

                    // Populate order items with images and calculate total
                    const orderItemsElement = document.getElementById('orderItemsTxt');
                    let calculatedSubtotal = 0;
                    
                    if (order.items && order.items.length > 0) {
                        let itemsHTML = '';
                        
                        order.items.forEach(function(item) {
                            const itemName = item.name || 'Unknown Item';
                            const quantity = parseInt(item.quantity || 1);
                            
                            // Get unit price - prefer price, then menu_price, then calculate from total_price
                            let unitPrice = 0;
                            if (item.price || item.menu_price) {
                                unitPrice = parseFloat(item.price || item.menu_price || 0);
                            } else if (item.total_price && quantity > 0) {
                                // If only total_price is available, calculate unit price
                                unitPrice = parseFloat(item.total_price) / quantity;
                            }
                            
                            // Calculate total price for this item
                            const totalPrice = unitPrice * quantity;
                            calculatedSubtotal += totalPrice;
                            
                            let imageHTML = '';
                            if (item.image_url) {
                                // Handle relative paths - if path starts with ../, keep it; otherwise prepend ../
                                let imagePath = item.image_url;
                                if (!imagePath.startsWith('http://') && !imagePath.startsWith('https://') && !imagePath.startsWith('../') && !imagePath.startsWith('/')) {
                                    imagePath = '../' + imagePath;
                                }
                                imageHTML = `<img src="${imagePath}" alt="${itemName}" class="order-item-image" onerror="this.style.display='none'; this.parentElement.querySelector('.order-item-image-placeholder').style.display='flex';">`;
                                imageHTML += `<div class="order-item-image-placeholder" style="display:none;"><i class="fas fa-utensils"></i></div>`;
                            } else {
                                imageHTML = `<div class="order-item-image-placeholder"><i class="fas fa-utensils"></i></div>`;
                            }
                            
                            itemsHTML += `
                                <div class="order-item-row">
                                    ${imageHTML}
                                    <div class="order-item-details">
                                        <div class="order-item-name">${itemName}</div>
                                        <div class="order-item-quantity">${quantity} × ₱${unitPrice.toFixed(2)}</div>
                                    </div>
                                    <div class="order-item-price">₱${totalPrice.toFixed(2)}</div>
                                </div>
                            `;
                        });
                        
                        // Add a summary row showing the total
                        itemsHTML += `
                            <div class="order-items-total-row">
                                <div class="order-items-total-label">Subtotal:</div>
                                <div class="order-items-total-value">₱${calculatedSubtotal.toFixed(2)}</div>
                            </div>
                        `;
                        
                        orderItemsElement.innerHTML = itemsHTML;
                        
                        // Update the Total Amount to match the calculated subtotal from items
                        document.getElementById('dialogAmount').textContent = `₱${calculatedSubtotal.toFixed(2)}`;
                    } else {
                        // Fallback to text if items array is not available
                        // Try to calculate from order_items string or use database total_amount
                        if (order.order_items) {
                            orderItemsElement.innerHTML = `<div class="order-item-row"><div class="order-item-details"><div class="order-item-name">${order.order_items.replace(/\n/g, '<br>')}</div></div></div>`;
                            // Use database total_amount as fallback
                            calculatedSubtotal = parseFloat(order.total_amount || 0);
                            document.getElementById('dialogAmount').textContent = `₱${calculatedSubtotal.toFixed(2)}`;
                        } else {
                            orderItemsElement.innerHTML = '<div class="order-item-row"><div class="order-item-details"><div class="order-item-name" style="color: var(--gray);">No items found</div></div></div>';
                            // Use database total_amount as fallback
                            calculatedSubtotal = parseFloat(order.total_amount || 0);
                            document.getElementById('dialogAmount').textContent = `₱${calculatedSubtotal.toFixed(2)}`;
                        }
                    }

                    // Show the dialog
                    document.getElementById('orderDialog').style.display = 'flex';
                } else {
                    alert('Error fetching order details: ' + xhr.statusText);
                }
            };
            xhr.onerror = function() {
                alert('Error fetching order details. Please try again.');
            };
            xhr.send();
        }

        function closeOrderDialog() {
            document.getElementById('orderDialog').style.display = 'none';
        }

        // Close dialog when clicking outside
        document.getElementById('orderDialog').addEventListener('click', function(e) {
            if (e.target === this) {
                closeOrderDialog();
            }
        });

        // Close dialog with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeOrderDialog();
            }
        });

        // Handle cancel order form submission
        document.getElementById('cancelOrderForm').addEventListener('submit', function(e) {
            const cancelBtn = document.getElementById('cancelOrderBtn');
            cancelBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Cancelling...';
            cancelBtn.disabled = true;
        });
    </script>
</body>
</html>