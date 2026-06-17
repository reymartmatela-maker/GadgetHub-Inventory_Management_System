<?php
require_once __DIR__ . '/../config/auth.php';
auth_start();
if (!is_logged_in()) { http_response_code(401); die(json_encode(['error'=>'Unauthorized'])); }
// api/get_data.php
header('Content-Type: application/json');
require_once '../config/db.php';

$type = $_GET['type'] ?? '';
$db = getDB();

switch ($type) {

    case 'products':
        $res = $db->query("
            SELECT p.product_id, p.name, p.sku, c.name AS category,
                   s.name AS supplier, p.unit_cost, p.selling_price,
                   p.stock_qty, p.reorder_level,
                   (p.selling_price - p.unit_cost) AS margin,
                   (p.stock_qty * p.unit_cost) AS stock_value
            FROM products p
            JOIN categories c ON p.category_id = c.category_id
            JOIN suppliers  s ON p.supplier_id  = s.supplier_id
            ORDER BY p.name
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'products_simple':
        $res = $db->query("SELECT product_id, name, sku, selling_price, unit_cost, stock_qty FROM products ORDER BY name");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'suppliers':
        $res = $db->query("SELECT supplier_id, name, contact_person, email, phone, location FROM suppliers ORDER BY name");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'categories':
        $res = $db->query("SELECT * FROM categories ORDER BY name");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'movements':
        $limit = (int)($_GET['limit'] ?? 50);
        $res = $db->query("
            SELECT sm.movement_id, p.name AS product, p.sku,
                   sm.movement_type, sm.quantity, sm.reference_no,
                   sm.notes, sm.moved_at
            FROM stock_movements sm
            JOIN products p ON sm.product_id = p.product_id
            ORDER BY sm.moved_at DESC
            LIMIT $limit
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'purchase_orders':
        $res = $db->query("
            SELECT po.po_id, s.name AS supplier, po.po_date,
                   po.status, po.total_cost
            FROM purchase_orders po
            JOIN suppliers s ON po.supplier_id = s.supplier_id
            ORDER BY po.po_date DESC
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'low_stock':
        $res = $db->query("
            SELECT p.product_id, p.name, p.sku, p.stock_qty, p.reorder_level,
                   c.name AS category, s.name AS supplier
            FROM products p
            JOIN categories c ON p.category_id = c.category_id
            JOIN suppliers  s ON p.supplier_id  = s.supplier_id
            WHERE p.stock_qty <= p.reorder_level
            ORDER BY p.stock_qty ASC
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    default:
        echo json_encode(['error' => 'Unknown type']);
}

$db->close();
