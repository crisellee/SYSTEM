<?php
session_start();
header('Content-Type: application/json');
require 'db_connect.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit;
}

$user_id = $_SESSION['user_id']; // Cashier / Staff ID

// Read order data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['order']) || !is_array($input['order'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid order data']);
    exit;
}

$payment_method = $input['payment_method'] ?? 'Cash';
$orderItems = $input['order'];

$conn->begin_transaction();

try {
    // 1️⃣ Add main sale record
    $totalAmount = 0;
    foreach ($orderItems as $item) {
        $totalAmount += $item['price'] * $item['quantity'];
    }

    $stmtSale = $conn->prepare("INSERT INTO sales (user_id, total, payment_method) VALUES (?, ?, ?)");
    $stmtSale->bind_param("ids", $user_id, $totalAmount, $payment_method);
    $stmtSale->execute();
    $sale_id = $stmtSale->insert_id; // ✅ Get generated sale ID

    // 2️⃣ Insert sale items + Deduct stock
    $stmtItem = $conn->prepare("INSERT INTO sale_items (sale_id, product_id, quantity, subtotal) VALUES (?, ?, ?, ?)");
    $stmtStock = $conn->prepare("UPDATE products SET stock = stock - ? WHERE product_id = ?");

    foreach ($orderItems as $item) {
        $subtotal = $item['price'] * $item['quantity'];

        // Insert into sale_items
        $stmtItem->bind_param("iiid", $sale_id, $item['product_id'], $item['quantity'], $subtotal);
        $stmtItem->execute();

        // Deduct stock
        $stmtStock->bind_param("ii", $item['quantity'], $item['product_id']);
        $stmtStock->execute();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Order saved successfully!', 'sale_id' => $sale_id]);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

$stmtSale->close();
$stmtItem->close();
$stmtStock->close();
$conn->close();
?>
