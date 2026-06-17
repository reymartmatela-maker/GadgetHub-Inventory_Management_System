<?php
require_once __DIR__ . '/../config/auth.php';
auth_start();
if (!is_logged_in()) { http_response_code(401); die(json_encode(['error'=>'Unauthorized'])); }
// api/analytics.php
header('Content-Type: application/json');
require_once '../config/db.php';

$query = $_GET['query'] ?? '';
$db = getDB();

switch ($query) {

    case 'kpi':
        // Total products, stock value, low-stock count, categories
        $r = $db->query("
            SELECT
              COUNT(*)                          AS total_products,
              SUM(stock_qty * unit_cost)        AS total_stock_value,
              SUM(stock_qty * selling_price)    AS total_retail_value,
              SUM(CASE WHEN stock_qty <= reorder_level THEN 1 ELSE 0 END) AS low_stock_count
            FROM products
        ")->fetch_assoc();
        echo json_encode($r);
        break;

    case 'monthly_movements':
        // Roll-up: quantity moved in/out by month
        $res = $db->query("
            SELECT
              YEAR(moved_at)  AS year_num,
              MONTH(moved_at) AS month_num,
              MONTHNAME(moved_at) AS month_name,
              SUM(CASE WHEN quantity > 0 THEN quantity  ELSE 0 END) AS qty_in,
              SUM(CASE WHEN quantity < 0 THEN -quantity ELSE 0 END) AS qty_out,
              SUM(quantity) AS net_change
            FROM stock_movements
            GROUP BY year_num, month_num, month_name
            ORDER BY year_num, month_num
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'by_category':
        // Stock value and unit count by category
        $res = $db->query("
            SELECT c.name AS category,
                   SUM(p.stock_qty)              AS total_units,
                   SUM(p.stock_qty * p.unit_cost)AS stock_value
            FROM products p
            JOIN categories c ON p.category_id = c.category_id
            GROUP BY c.name
            ORDER BY stock_value DESC
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'by_supplier':
        // Products and stock value per supplier
        $res = $db->query("
            SELECT s.name AS supplier,
                   COUNT(p.product_id)            AS product_count,
                   SUM(p.stock_qty * p.unit_cost) AS stock_value
            FROM products p
            JOIN suppliers s ON p.supplier_id = s.supplier_id
            GROUP BY s.name
            ORDER BY stock_value DESC
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'top_products_value':
        // Top products by stock value
        $res = $db->query("
            SELECT p.name AS product, c.name AS category,
                   p.stock_qty,
                   (p.stock_qty * p.unit_cost) AS stock_value
            FROM products p
            JOIN categories c ON p.category_id = c.category_id
            ORDER BY stock_value DESC
            LIMIT 8
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'movement_type_breakdown':
        // Movement type totals
        $res = $db->query("
            SELECT movement_type,
                   COUNT(*) AS txn_count,
                   SUM(ABS(quantity)) AS total_units
            FROM stock_movements
            GROUP BY movement_type
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'rollup':
        // OLAP Roll-up: movements aggregated by year → quarter → month
        $res = $db->query("
            SELECT
              YEAR(moved_at)     AS year_num,
              QUARTER(moved_at)  AS quarter,
              MONTHNAME(moved_at) AS month_name,
              SUM(CASE WHEN quantity > 0 THEN quantity  ELSE 0 END) AS qty_in,
              SUM(CASE WHEN quantity < 0 THEN -quantity ELSE 0 END) AS qty_out
            FROM stock_movements
            GROUP BY year_num, quarter, month_name WITH ROLLUP
            HAVING year_num IS NOT NULL
            ORDER BY year_num, quarter, MONTH(moved_at)
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'drilldown_categories':
        $res = $db->query("
            SELECT c.name AS category,
                   SUM(p.stock_qty) AS total_units,
                   SUM(p.stock_qty * p.unit_cost) AS stock_value
            FROM products p JOIN categories c ON p.category_id = c.category_id
            GROUP BY c.name ORDER BY stock_value DESC
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'drilldown_products':
        $res = $db->query("
            SELECT p.name AS product, c.name AS category,
                   p.stock_qty, (p.stock_qty * p.unit_cost) AS stock_value,
                   p.unit_cost, p.selling_price
            FROM products p JOIN categories c ON p.category_id = c.category_id
            ORDER BY c.name, stock_value DESC
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'slice':
        // Slice by supplier: movements for a given supplier
        $supplier = $db->real_escape_string($_GET['supplier'] ?? '');
        $where = $supplier ? "WHERE s.name = '$supplier'" : '';
        $res = $db->query("
            SELECT s.name AS supplier, c.name AS category,
                   SUM(p.stock_qty) AS total_units,
                   SUM(p.stock_qty * p.unit_cost) AS stock_value
            FROM products p
            JOIN suppliers  s ON p.supplier_id  = s.supplier_id
            JOIN categories c ON p.category_id  = c.category_id
            $where
            GROUP BY s.name, c.name
            ORDER BY stock_value DESC
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    case 'dice':
        // Dice: filter by supplier + category
        $supplier = $db->real_escape_string($_GET['supplier'] ?? '');
        $category = $db->real_escape_string($_GET['category'] ?? '');
        $where = [];
        if ($supplier) $where[] = "s.name = '$supplier'";
        if ($category) $where[] = "c.name = '$category'";
        $wClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $res = $db->query("
            SELECT p.name AS product, c.name AS category, s.name AS supplier,
                   p.stock_qty, p.unit_cost, p.selling_price,
                   (p.stock_qty * p.unit_cost) AS stock_value
            FROM products p
            JOIN categories c ON p.category_id = c.category_id
            JOIN suppliers  s ON p.supplier_id  = s.supplier_id
            $wClause
            ORDER BY stock_value DESC
        ");
        $rows = [];
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        echo json_encode($rows);
        break;

    default:
        echo json_encode(['error' => 'Unknown query']);
}

$db->close();
