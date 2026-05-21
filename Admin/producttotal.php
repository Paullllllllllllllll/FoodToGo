<?php
include "conn.php";

$product_sql = "SELECT COUNT(*) as total FROM menu_items WHERE status = 'active'";
$product_result = $conn->query(query: $product_sql);
if ($product_result) {
    $product_data = $product_result->fetch_assoc();
    $total_products = $product_data['total'];
    echo 'total products: ' . $total_products . '<br>';
}

$user_sql = "SELECT COUNT(*) as total FROM users WHERE role = 'customer'";
$user_result = $conn->query($user_sql);
if ($user_result && $user_result->num_rows > 0) {
    $user_data = $user_result->fetch_assoc();
    $total_users = $user_data['total'];
    echo 'total user: ' . $total_users;
}