<?php
header('Content-Type: application/json');
require 'db_connect.php'; // Connect to your DB

// Read raw JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['order']) || !is_array($input['order'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid order data']);
    exit;
}

// Begin transaction
$conn->begin_transaction();

try {
    // Insert order master (optional: you can have order_id, date, total)
    $stmtMaster = $conn->prepare("INSERT INTO orders_master (order_date, total_amount) VALUES (NOW(), ?)");
    $totalAmount = array_reduce($input['order'], fn($sum, $item) => $sum + ($item['price'] * $item['quantity']), 0);
    $stmtMaster->bind_param("d", $totalAmount);
    $stmtMaster->execute();
    $order_id = $stmtMaster->insert_id;

    // Insert each item into orders table
    $stmtItem = $conn->prepare("INSERT INTO orders (order_id, product_id, name, size, temp, quantity, price) VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($input['order'] as $item) {
        $stmtItem->bind_param(
            "iisssid",
            $order_id,
            $item['product_id'],
            $item['name'],
            $item['size'],
            $item['temp'],
            $item['quantity'],
            $item['price']
        );
        $stmtItem->execute();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Order saved successfully!']);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error saving order: ' . $e->getMessage()]);
}

// Close statements
$stmtMaster->close();
$stmtItem->close();
$conn->close();
?>
