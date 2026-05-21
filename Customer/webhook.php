<?php
// paymongo_webhook.php
session_start();
include("conn.php");

// Verify webhook signature (recommended for security)
$payload = @file_get_contents('php://input');
$signature = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';

// Process the webhook
$event = json_decode($payload, true);

if (isset($event['data']['attributes']['type'])) {
    $eventType = $event['data']['attributes']['type'];
    
    if ($eventType === 'checkout_session.payment.paid') {
        $checkoutSessionId = $event['data']['attributes']['data']['id'];
        $orderId = $event['data']['attributes']['data']['attributes']['metadata']['order_id'] ?? null;
        
        if ($orderId) {
            // Update order status to 'paid' or 'accepted'
            $update_sql = "UPDATE orders SET status = 'accepted' WHERE id = ?";
            $stmt = $conn->prepare($update_sql);
            $stmt->bind_param("i", $orderId);
            $stmt->execute();
            
            http_response_code(200);
            echo "Webhook processed successfully";
            exit;
        }
    }
}

http_response_code(400);
echo "Invalid webhook";
?>