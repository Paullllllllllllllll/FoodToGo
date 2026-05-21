<?php
// payment_redirect.php
session_start();

if (isset($_SESSION['payment_checkout_url'])) {
    $checkout_url = $_SESSION['payment_checkout_url'];
    $order_id = $_SESSION['last_order_id'];
    $order_total = $_SESSION['order_total'];
    
    // Clear the payment URL from session to prevent reuse
    unset($_SESSION['payment_checkout_url']);
} else {
    // If no checkout URL, show fallback message (not redirect)
    $checkout_url = null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Redirecting to Payment - FOOD-2-GO</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    body {
      font-family: 'Poppins', sans-serif;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      margin: 0;
      padding: 0;
      display: flex;
      justify-content: center;
      align-items: center;
      min-height: 100vh;
    }
    .payment-redirect {
      background: white;
      padding: 40px;
      border-radius: 15px;
      box-shadow: 0 15px 35px rgba(0,0,0,0.1);
      text-align: center;
      max-width: 500px;
      width: 90%;
    }
    .payment-icon {
      font-size: 64px;
      color: #28a745;
      margin-bottom: 20px;
    }
    .payment-redirect h1 {
      color: #333;
      margin-bottom: 15px;
    }
    .payment-redirect p {
      color: #666;
      margin-bottom: 25px;
      line-height: 1.6;
    }
    .order-details {
      background: #f8f9fa;
      padding: 20px;
      border-radius: 10px;
      margin: 20px 0;
      text-align: left;
    }
    .order-details h3 {
      margin-top: 0;
      color: #333;
    }
    .btn {
      display: inline-block;
      padding: 12px 30px;
      background: #007bff;
      color: white;
      text-decoration: none;
      border-radius: 8px;
      font-weight: 500;
      transition: all 0.3s ease;
      border: none;
      cursor: pointer;
      font-size: 16px;
    }
    .btn:hover {
      background: #0056b3;
      transform: translateY(-2px);
    }
    .btn-primary {
      background: #28a745;
    }
    .btn-primary:hover {
      background: #218838;
    }
    .auto-redirect {
      margin-top: 20px;
      color: #666;
      font-size: 14px;
    }
  </style>
</head>
<body>
  <div class="payment-redirect">
    <div class="payment-icon">
      <i class="fas fa-credit-card"></i>
    </div>

    <?php if ($checkout_url): ?>
      <h1>Redirecting to Payment</h1>
      <p>Your order has been placed successfully! You are now being redirected to complete your payment.</p>

      <div class="order-details">
        <h3>Order Details:</h3>
        <p><strong>Order ID:</strong> #<?php echo htmlspecialchars($order_id); ?></p>
        <p><strong>Amount to Pay:</strong> ₱<?php echo number_format($order_total, 2); ?></p>
        <p><strong>Payment Method:</strong> Online Payment</p>
      </div>

      <a href="<?php echo htmlspecialchars($checkout_url); ?>" class="btn btn-primary">
        <i class="fas fa-external-link-alt"></i> Proceed to Payment
      </a>

      <div class="auto-redirect">
        <p>If you are not redirected automatically, please click the button above.</p>
      </div>

      <script>
        // Auto-redirect after 5 seconds
        setTimeout(function() {
          window.location.href = '<?php echo $checkout_url; ?>';
        }, 5000);
      </script>

    <?php else: ?>
      <!-- 🧩 Fallback if no checkout URL -->
      <h1>Payment Link Not Found</h1>
      <p>It looks like your payment session has expired or does not exist.</p>
      <a href="http://localhost/Project%20Po/Customer/Menu.php" class="btn">
        <i class="fas fa-arrow-left"></i> Return to Menu
      </a>
    <?php endif; ?>
  </div>
</body>
</html>
