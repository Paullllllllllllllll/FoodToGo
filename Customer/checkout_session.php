<?php
session_start();

$secret_key = 'sk_live_wm3BKMRVBLL9KKZjTM4KUShK';

// customer details from session
$customer_name  = $_SESSION['fullname'] ?? 'Guest User';
$customer_email = $_SESSION['email'] ?? 'customer@example.com';
$customer_phone = $_SESSION['phone'] ?? '09123456789';

$data = [
  'data' => [
    'attributes' => [
      'amount' => $_SESSION['order_total'] * 100, // convert to centavos
      'description' => 'FOOD-2-GO Order #' . $_SESSION['last_order_id'],
      'remarks' => 'Online payment from customer',
      'billing' => [
        'name'  => $customer_name,
        'email' => $customer_email,
        'phone' => $customer_phone
      ],
      // 🔥 success & fail URLs
      'success_url' => 'http://localhost/Project%20Po/Customer/payment_success.php',
      'failed_url'  => 'http://localhost/Project%20Po/Customer/payment_failed.php'
    ]
  ]
];

$ch = curl_init('https://api.paymongo.com/v1/links');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_USERPWD, $secret_key . ':');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
$response = curl_exec($ch);
curl_close($ch);

$result = json_decode($response, true);
$checkout_url = $result['data']['attributes']['checkout_url'] ?? null;

if ($checkout_url) {
    // ✅ save URL to session so redirect.php can use it
    $_SESSION['payment_checkout_url'] = $checkout_url;
    header("Location: payment_redirect.php");
    exit;
} else {
    echo "<h3 style='color:red;'>Error creating payment link.</h3>";
    echo "<pre>";
    print_r($result);
    echo "</pre>";
}
