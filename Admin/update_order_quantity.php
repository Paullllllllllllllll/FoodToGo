<?php
session_start();
include("conn.php");

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$order_id = intval($_POST['order_id']);
$item_id = intval($_POST['item_id']);
$quantity = intval($_POST['quantity']);

if ($quantity < 1) {
    echo json_encode(['success' => false, 'message' => 'Quantity must be at least 1']);
    exit;
}

try {
    // Update quantity in order_items table
    $update_sql = "UPDATE order_items SET quantity = ? WHERE order_id = ? AND id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("iii", $quantity, $order_id, $item_id);
    
    if ($update_stmt->execute()) {
        // Recalculate order total
        $recalc_sql = "UPDATE orders SET total_amount = (
            SELECT SUM(oi.quantity * mi.price) 
            FROM order_items oi 
            JOIN menu_items mi ON oi.menu_item_id = mi.id 
            WHERE oi.order_id = ?
        ) WHERE id = ?";
        $recalc_stmt = $conn->prepare($recalc_sql);
        $recalc_stmt->bind_param("ii", $order_id, $order_id);
        $recalc_stmt->execute();
        
        echo json_encode(['success' => true, 'message' => 'Quantity updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update quantity']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>