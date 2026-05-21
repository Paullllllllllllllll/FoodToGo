<?php
session_start();
require_once 'conn.php';

$order_id = $_GET['order_id'] ?? 0;
$payment_status = $_GET['payment_status'] ?? '';

// Fetch order details
$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    die("Order not found");
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Payment Successful</title>
    <style>
        .receipt {
            max-width: 400px;
            margin: 20px auto;
            padding: 20px;
            border: 1px solid #ddd;
            font-family: Arial, sans-serif;
        }
        .row {
            display: flex;
            justify-content: space-between;
            margin: 8px 0;
        }
        .success { color: #28a745; text-align: center; }
        .redirect { text-align: center; color: #666; margin-top: 20px; }
    </style>
</head>
<body>
    <div class="receipt">
        <div class="success">
            <h2>✅ GrabPay payment received!</h2>
        </div>
        
        <div class="row">
            <span>You are paying</span>
            <span><strong><?php echo htmlspecialchars($order['customer_name']); ?></strong></span>
        </div>
        
        <div class="row">
            <span>Payment amount</span>
            <span><strong>P <?php echo number_format($order['total_amount'], 2); ?></strong></span>
        </div>
        
        <div class="row">
            <span>Payment date</span>
            <span><strong><?php echo date('F j, Y, g:i A'); ?></strong></span>
        </div>
        
        <div class="row">
            <span>Payment method</span>
            <span><strong>GrabPay</strong></span>
        </div>
        
        <div class="row">
            <span>Payment for</span>
            <span><strong>Order #<?php echo $order_id; ?></strong></span>
        </div>
        
        <hr>
        
        <div class="row">
            <span><strong>ITEM NAME</strong></span>
            <span>Order #<?php echo $order_id; ?></span>
        </div>
        
        <div class="row">
            <span><strong>QTY</strong></span>
            <span>1</span>
        </div>
        
        <div class="row">
            <span><strong>PRICE</strong></span>
            <span>P <?php echo number_format($order['total_amount'], 2); ?></span>
        </div>
        
        <hr>
        
        <div class="row">
            <span><strong>Total:</strong></span>
            <span><strong>P <?php echo number_format($order['total_amount'], 2); ?></strong></span>
        </div>
        
        <p>An automated receipt will be sent to your email.</p>
        <p><strong>Profited back to merchant</strong></p>
        
        <div class="redirect">
            You will be redirected in 2 seconds...
        </div>
        
        <script>
            setTimeout(function() {
                window.location.href = 'https://yourdomain.com/merchant-dashboard.php';
            }, 2000);
        </script>
        
        <div style="text-align: center; margin-top: 20px; font-size: 12px; color: #999;">
            Powered by paymongo
        </div>
    </div>
</body>
</html>