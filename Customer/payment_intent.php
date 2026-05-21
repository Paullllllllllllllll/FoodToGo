<?php
// create_payment_intent.php
require __DIR__ . 'http://localhost/Project%20Po/Customer/Addtocart.php';
$secret = getenv('PAYMONGO_SECRET'); // from .env or server env

// incoming: amount (in cents/peso-centavos), currency (PHP), description, metadata
$input = json_decode(file_get_contents('php://input'), true);
$amount = intval($input['amount'] ?? 10000);
$description = $input['description'] ?? 'Order payment';

// build payload
$payload = [
  'data' => [
    'attributes' => [
      'amount' => $amount,
      'description' => $description,
      'currency' => 'PHP',
      // optional: 'statement_descriptor', 'metadata' => [...]
    ]
  ]
];

$ch = curl_init('https://api.paymongo.com/v1/payment_intents');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_USERPWD, $secret . ':');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
$result = curl_exec($ch);
$httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpcode >= 200 && $httpcode < 300) {
  header('Content-Type: application/json');
  echo $result; // the client_key is inside response.data.attributes.client_key
} else {
  http_response_code(500);
  echo json_encode(['error' => 'failed_to_create_payment_intent', 'details' => $result]);
}
