<?php
// get_delivery_info.php
session_start();
include("conn.php");

if (!isset($_SESSION['currentUser'])) {
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

if (isset($_GET['order_id'])) {
    $order_id = intval($_GET['order_id']);
    $user_id = $_SESSION['currentUser']['id'];
    
    // Verify the order belongs to the user
    $check_sql = "SELECT id FROM orders WHERE id = ? AND user_id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("ii", $order_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        // Fetch delivery information
        $delivery_sql = "SELECT d.delivery_status, r.fullname as rider_name, r.phone as rider_phone 
                        FROM deliveries d 
                        LEFT JOIN users r ON d.rider_id = r.id 
                        WHERE d.order_id = ?";
        $delivery_stmt = $conn->prepare($delivery_sql);
        $delivery_stmt->bind_param("i", $order_id);
        $delivery_stmt->execute();
        $delivery_result = $delivery_stmt->get_result();
        
        if ($delivery_result->num_rows > 0) {
            $delivery_info = $delivery_result->fetch_assoc();
            echo json_encode($delivery_info);
        } else {
            echo json_encode([
                'rider_name' => null,
                'rider_phone' => null,
                'delivery_status' => null
            ]);
        }
        $delivery_stmt->close();
    } else {
        echo json_encode(['error' => 'Order not found']);
    }
    $check_stmt->close();
} else {
    echo json_encode(['error' => 'No order ID provided']);
}
?>