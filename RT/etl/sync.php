<?php
require_once __DIR__ . '/../config/auth.php';
auth_start();
if (!is_logged_in()) { http_response_code(401); die(json_encode(['error'=>'Unauthorized'])); }
// etl/sync.php
// ETL: Extract from OLTP stock_movements → Transform → Load into fact_inventory + dims
header('Content-Type: text/plain');
require_once '../config/db.php';

$db = getDB();
$log = '';

function etl_log(string $msg): void {
    global $log;
    $log .= '[' . date('H:i:s') . '] ' . $msg . "\n";
    echo '[' . date('H:i:s') . '] ' . $msg . "\n";
    flush();
}

etl_log('── ETL Sync Started ──');
etl_log('Step 1: Populate dim_date from stock_movements dates...');

// Dim Date
$res = $db->query("SELECT DISTINCT DATE(moved_at) AS d FROM stock_movements");
$inserted_dates = 0;
while ($row = $res->fetch_assoc()) {
    $date = $row['d'];
    $check = $db->prepare("SELECT date_id FROM dim_date WHERE full_date = ?");
    $check->bind_param('s', $date);
    $check->execute();
    if (!$check->get_result()->fetch_assoc()) {
        $ins = $db->prepare("
            INSERT INTO dim_date (full_date, day_num, month_num, month_name, quarter, year_num)
            VALUES (?, DAY(?), MONTH(?), MONTHNAME(?), QUARTER(?), YEAR(?))
        ");
        $ins->bind_param('ssssss', $date,$date,$date,$date,$date,$date);
        $ins->execute();
        $ins->close();
        $inserted_dates++;
    }
    $check->close();
}
etl_log("  → $inserted_dates new date records added.");

etl_log('Step 2: Populate dim_product...');
$res = $db->query("
    SELECT p.product_id, p.name, p.sku, c.name AS category, s.name AS supplier
    FROM products p
    JOIN categories c ON p.category_id = c.category_id
    JOIN suppliers  s ON p.supplier_id  = s.supplier_id
");
$inserted_prods = 0;
while ($row = $res->fetch_assoc()) {
    $chk = $db->prepare("SELECT dim_product_id FROM dim_product WHERE product_id = ?");
    $chk->bind_param('i', $row['product_id']);
    $chk->execute();
    if (!$chk->get_result()->fetch_assoc()) {
        $ins = $db->prepare("INSERT INTO dim_product (product_id, name, sku, category, supplier) VALUES (?,?,?,?,?)");
        $ins->bind_param('issss', $row['product_id'],$row['name'],$row['sku'],$row['category'],$row['supplier']);
        $ins->execute();
        $ins->close();
        $inserted_prods++;
    }
    $chk->close();
}
etl_log("  → $inserted_prods new product dimension records added.");

etl_log('Step 3: Populate dim_supplier...');
$res = $db->query("SELECT supplier_id, name, location FROM suppliers");
$inserted_sups = 0;
while ($row = $res->fetch_assoc()) {
    $chk = $db->prepare("SELECT dim_supplier_id FROM dim_supplier WHERE supplier_id = ?");
    $chk->bind_param('i', $row['supplier_id']);
    $chk->execute();
    if (!$chk->get_result()->fetch_assoc()) {
        $ins = $db->prepare("INSERT INTO dim_supplier (supplier_id, name, location) VALUES (?,?,?)");
        $ins->bind_param('iss', $row['supplier_id'],$row['name'],$row['location']);
        $ins->execute();
        $ins->close();
        $inserted_sups++;
    }
    $chk->close();
}
etl_log("  → $inserted_sups new supplier dimension records added.");

etl_log('Step 4: Load fact_inventory (upsert new movements)...');
// Get already-loaded movement_ids from notes/reference (we tag the fact)
// We use a staging approach: clear and reload (simple ETL)
$db->query("TRUNCATE TABLE fact_inventory");
etl_log("  → fact_inventory truncated. Reloading...");

$res = $db->query("
    SELECT sm.movement_id, sm.product_id, sm.movement_type, sm.quantity,
           sm.unit_cost_snapshot,
           DATE(sm.moved_at) AS mv_date,
           p.unit_cost,
           (SELECT SUM(quantity) FROM stock_movements sm2
            WHERE sm2.product_id = sm.product_id AND sm2.moved_at <= sm.moved_at) AS running_stock
    FROM (
        SELECT sm.*, p.unit_cost AS unit_cost_snapshot
        FROM stock_movements sm
        JOIN products p ON sm.product_id = p.product_id
    ) sm
    JOIN products p ON sm.product_id = p.product_id
    ORDER BY sm.moved_at
");

$inserted_facts = 0;
while ($row = $res->fetch_assoc()) {
    // Get dim keys
    $dd = $db->prepare("SELECT date_id FROM dim_date WHERE full_date = ?");
    $dd->bind_param('s', $row['mv_date']);
    $dd->execute();
    $date_id = ($dd->get_result()->fetch_assoc())['date_id'] ?? null;
    $dd->close();

    $dp = $db->prepare("SELECT dim_product_id FROM dim_product WHERE product_id = ?");
    $dp->bind_param('i', $row['product_id']);
    $dp->execute();
    $dim_product_id = ($dp->get_result()->fetch_assoc())['dim_product_id'] ?? null;
    $dp->close();

    // Get supplier via product
    $ds = $db->prepare("SELECT ds.dim_supplier_id FROM dim_supplier ds JOIN products p ON ds.supplier_id = p.supplier_id WHERE p.product_id = ? LIMIT 1");
    $ds->bind_param('i', $row['product_id']);
    $ds->execute();
    $dim_supplier_id = ($ds->get_result()->fetch_assoc())['dim_supplier_id'] ?? null;
    $ds->close();

    if (!$date_id || !$dim_product_id) continue;

    $unit_cost  = (float)$row['unit_cost_snapshot'];
    $qty        = (int)$row['quantity'];
    $total_val  = abs($qty) * $unit_cost;
    $stock_after = (int)($row['running_stock'] ?? 0);
    $mvtype      = $row['movement_type'];

    $ins = $db->prepare("
        INSERT INTO fact_inventory
          (date_id, dim_product_id, dim_supplier_id, movement_type,
           quantity_moved, unit_cost, total_value, stock_after)
        VALUES (?,?,?,?,?,?,?,?)
    ");
    $ins->bind_param('iiisiddi',
        $date_id, $dim_product_id, $dim_supplier_id, $mvtype,
        $qty, $unit_cost, $total_val, $stock_after
    );
    $ins->execute();
    $ins->close();
    $inserted_facts++;
}

etl_log("  → $inserted_facts fact records loaded.");
etl_log('── ETL Sync Complete ──');

echo $log;
