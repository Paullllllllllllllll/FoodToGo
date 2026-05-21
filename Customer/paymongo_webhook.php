<?php
require __DIR__ . 'http://localhost/Project%20Po/Customer/Addtocart.php';
require __DIR__ . '/db_connection.php'; // your database connection file

// Read raw PayMongo webhook payload
$payload = file_get_contents('php://input');
$event = json_decode($payload, true);

// Optional: verify signature header here for extra security

if (isset($event['data']['attributes']['type']) && $event['data']['attributes']['type'] === 'link.paid') {
    $linkId = $event['data']['attributes']['data']['attributes']['reference_number'] ?? null;

    if ($linkId) {
        $sql = "UPDATE orders SET payment_status = 'paid' WHERE payment_link_id = :link_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':link_id' => $linkId]);
    }
}

// Respond OK so PayMongo stops retrying
http_response_code(200);
echo json_encode(['status' => 'success']);
