<?php
session_start();

$secret_key = 'sk_live_wm3BKMRVBLL9KKZjTM4KUShK';

// Example values
$order_id = $_SESSION['last_order_id'] ?? rand(1000,9999);
$order_total = $_SESSION['order_total'] ?? 100.00; // pesos

$data = [
  'data' => [
    'attributes' => [
      'amount' => $order_total * 100,          // centavos
      'description' => "FOOD-2-GO Order #$order_id",
      'remarks' => 'Customer order payment',
      'billing' => [
        'name'  => $_SESSION['fullname'] ?? 'Guest User',
        'email' => $_SESSION['email'] ?? 'customer@example.com',
        'phone' => $_SESSION['phone'] ?? '09123456789'
      ],
      'success_url' => 'http://localhost/Project%20Po/Customer/payment_success.php',
      'failed_url'  => 'http://localhost/Project%20Po/Customer/payment_failed.php'
    ]
  ]
];

$ch = curl_init('https://api.paymongo.com/v1/links');
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_USERPWD => $secret_key . ':',
  CURLOPT_POST => true,
  CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
  CURLOPT_POSTFIELDS => json_encode($data)
]);
$response = curl_exec($ch);
curl_close($ch);

$result = json_decode($response, true);
$checkout_url = $result['data']['attributes']['checkout_url'] ?? null;

if ($checkout_url) {
  $_SESSION['payment_checkout_url'] = $checkout_url;
  $_SESSION['last_order_id'] = $order_id;
  $_SESSION['order_total'] = $order_total;
  header('Location: payment_redirect.php');
  exit;
} else {
  echo '<pre>'; print_r($result); echo '</pre>';
}
