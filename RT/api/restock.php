<?php
require_once __DIR__ . '/../config/auth.php';
auth_start();
if (!is_logged_in()) { http_response_code(401); die(json_encode(['error'=>'Unauthorized'])); }
// api/restock.php
// POST: Receive stock / create purchase order with ACID transaction
header('Content-Type: application/json');
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$supplier_id = (int)($input['supplier_id'] ?? 0);
$items       = $input['items'] ?? [];
$notes       = trim($input['notes'] ?? '');

if (!$supplier_id || empty($items)) {
    echo json_encode(['error' => 'supplier_id and items are required']);
    exit;
}

$db = getDB();
$db->begin_transaction();

try {
    // Create purchase order
    $stmt = $db->prepare("INSERT INTO purchase_orders (supplier_id, status, total_cost) VALUES (?, 'received', 0)");
    $stmt->bind_param('i', $supplier_id);
    $stmt->execute();
    $po_id = $db->insert_id;
    $stmt->close();

    $total_cost = 0;
    $ref = 'PO-' . str_pad($po_id, 4, '0', STR_PAD_LEFT);

    foreach ($items as $item) {
        $product_id = (int)($item['product_id'] ?? 0);
        $quantity   = (int)($item['quantity'] ?? 0);
        if (!$product_id || $quantity < 1) throw new Exception("Invalid item data");

        // Get current unit cost
        $ps = $db->prepare("SELECT unit_cost FROM products WHERE product_id = ?");
        $ps->bind_param('i', $product_id);
        $ps->execute();
        $prow = $ps->get_result()->fetch_assoc();
        $ps->close();
        if (!$prow) throw new Exception("Product $product_id not found");

        $unit_cost = (float)$prow['unit_cost'];

        // Insert PO item
        $is = $db->prepare("INSERT INTO purchase_order_items (po_id, product_id, quantity, unit_cost) VALUES (?,?,?,?)");
        $is->bind_param('iiid', $po_id, $product_id, $quantity, $unit_cost);
        $is->execute();
        $is->close();

        // Update stock
        $us = $db->prepare("UPDATE products SET stock_qty = stock_qty + ? WHERE product_id = ?");
        $us->bind_param('ii', $quantity, $product_id);
        $us->execute();
        $us->close();

        // Log movement
        $ms = $db->prepare("INSERT INTO stock_movements (product_id, movement_type, quantity, reference_no, notes) VALUES (?, 'restock', ?, ?, ?)");
        $ms->bind_param('iiss', $product_id, $quantity, $ref, $notes);
        $ms->execute();
        $ms->close();

        $total_cost += $unit_cost * $quantity;
    }

    // Update PO total
    $ts = $db->prepare("UPDATE purchase_orders SET total_cost = ? WHERE po_id = ?");
    $ts->bind_param('di', $total_cost, $po_id);
    $ts->execute();
    $ts->close();

    $db->commit();
    echo json_encode(['success' => true, 'po_id' => $po_id, 'reference' => $ref, 'total_cost' => $total_cost]);

} catch (Exception $e) {
    $db->rollback();
    echo json_encode(['error' => $e->getMessage()]);
}

$db->close();
