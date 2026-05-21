<?php
$secret_key = 'YOUR_API_KEY';

$data = [
    'data' => [
        'attributes' => [
            'amount' => 10000,
            'description' => 'FarmWizard Payment Test',
        ]
    ]
];

$ch = curl_init('https://api.paymongo.com/v1/links');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Basic ' . base64_encode($secret_key . ':'),
        'Content-Type: application/json',
    ],
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($data),
]);

$response = curl_exec($ch);
curl_close($ch);

$result = json_decode($response, true);

// Add back button at the top
echo "<div style='margin-bottom: 20px;'>";
echo "<button onclick='window.history.back()' style='padding: 10px 15px; background: #007bff; color: white; border: none; border-radius: 5px; cursor: pointer;'>";
echo "← Back";
echo "</button>";
echo "</div>";

if (isset($result['data']['attributes']['checkout_url'])) {
    echo "✅ Payment link created successfully!<br>";
    echo "👉 <a href='index.php" . $result['data']['attributes']['checkout_url'] . "' target='_blank'>Click to pay here</a>";
} else {
    echo "❌ Error: " . htmlspecialchars($response);
}
?>