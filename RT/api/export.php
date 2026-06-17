<?php
require_once __DIR__ . '/../config/auth.php';
auth_start();
if (!is_logged_in()) { http_response_code(401); die(json_encode(['error'=>'Unauthorized'])); }
// api/export.php
require_once '../config/db.php';

$type = $_GET['type'] ?? 'products';
$db = getDB();

header('Content-Type: text/csv');

switch ($type) {
    case 'products':
        header('Content-Disposition: attachment; filename="inventory_products.csv"');
        $res = $db->query("
            SELECT p.sku, p.name, c.name AS category, s.name AS supplier,
                   p.unit_cost, p.selling_price, p.stock_qty, p.reorder_level,
                   (p.stock_qty * p.unit_cost) AS stock_value
            FROM products p
            JOIN categories c ON p.category_id = c.category_id
            JOIN suppliers  s ON p.supplier_id  = s.supplier_id
            ORDER BY c.name, p.name
        ");
        echo "SKU,Product Name,Category,Supplier,Unit Cost,Selling Price,Stock Qty,Reorder Level,Stock Value\n";
        while ($r = $res->fetch_assoc()) {
            echo implode(',', array_map(fn($v) => '"'.$v.'"', $r)) . "\n";
        }
        break;

    case 'movements':
        header('Content-Disposition: attachment; filename="stock_movements.csv"');
        $res = $db->query("
            SELECT sm.movement_id, p.sku, p.name AS product,
                   sm.movement_type, sm.quantity, sm.reference_no,
                   sm.notes, sm.moved_at
            FROM stock_movements sm
            JOIN products p ON sm.product_id = p.product_id
            ORDER BY sm.moved_at DESC
        ");
        echo "ID,SKU,Product,Type,Quantity,Reference,Notes,Date\n";
        while ($r = $res->fetch_assoc()) {
            echo implode(',', array_map(fn($v) => '"'.($v ?? '').'"', $r)) . "\n";
        }
        break;

    case 'fact_inventory':
        header('Content-Disposition: attachment; filename="fact_inventory_olap.csv"');
        $res = $db->query("
            SELECT fi.fact_id, dd.full_date, dd.month_name, dd.year_num,
                   dp.name AS product, dp.category, dp.supplier,
                   fi.movement_type, fi.quantity_moved,
                   fi.unit_cost, fi.total_value, fi.stock_after
            FROM fact_inventory fi
            JOIN dim_date     dd ON fi.date_id         = dd.date_id
            JOIN dim_product  dp ON fi.dim_product_id  = dp.dim_product_id
            ORDER BY dd.full_date DESC
        ");
        echo "Fact ID,Date,Month,Year,Product,Category,Supplier,Movement Type,Qty Moved,Unit Cost,Total Value,Stock After\n";
        while ($r = $res->fetch_assoc()) {
            echo implode(',', array_map(fn($v) => '"'.($v ?? '').'"', $r)) . "\n";
        }
        break;
}

$db->close();
