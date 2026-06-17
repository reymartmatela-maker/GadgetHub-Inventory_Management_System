<?php
require_once __DIR__ . '/../config/auth.php';
auth_start();
if (!is_logged_in()) { http_response_code(401); die(json_encode(['error'=>'Unauthorized'])); }

header('Content-Type: application/json');
require_once '../config/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$entity = $_GET['entity'] ?? '';
$id     = (int)($_GET['id'] ?? 0);
$db     = getDB();

// ── DELETE ──────────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    if ($entity === 'product') {
        if (!$id) { echo json_encode(['error'=>'id required']); exit; }

        // Check if product has stock movements – soft-protect deletion
        $check = $db->prepare("SELECT COUNT(*) AS cnt FROM stock_movements WHERE product_id = ?");
        $check->bind_param('i', $id);
        $check->execute();
        $cnt = $check->get_result()->fetch_assoc()['cnt'];
        $check->close();
        if ($cnt > 0) {
            echo json_encode(['error'=>"Cannot delete: product has $cnt stock movement record(s). Archive it instead."]);
            exit;
        }
        //check
        $stmt = $db->prepare("DELETE FROM products WHERE product_id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        echo json_encode(['success' => $stmt->affected_rows > 0]);
        $stmt->close();

    } elseif ($entity === 'supplier') {
        if (!$id) { echo json_encode(['error'=>'id required']); exit; }

        $check = $db->prepare("SELECT COUNT(*) AS cnt FROM products WHERE supplier_id = ?");
        $check->bind_param('i', $id);
        $check->execute();
        $cnt = $check->get_result()->fetch_assoc()['cnt'];
        $check->close();
        if ($cnt > 0) {
            echo json_encode(['error'=>"Cannot delete: supplier has $cnt product(s) linked to it."]);
            exit;
        }

        $stmt = $db->prepare("DELETE FROM suppliers WHERE supplier_id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        echo json_encode(['success' => $stmt->affected_rows > 0]);
        $stmt->close();

    } elseif ($entity === 'category') {
        if (!$id) { echo json_encode(['error'=>'id required']); exit; }

        $check = $db->prepare("SELECT COUNT(*) AS cnt FROM products WHERE category_id = ?");
        $check->bind_param('i', $id);
        $check->execute();
        $cnt = $check->get_result()->fetch_assoc()['cnt'];
        $check->close();
        if ($cnt > 0) {
            echo json_encode(['error'=>"Cannot delete: category has $cnt product(s) linked to it."]);
            exit;
        }

        $stmt = $db->prepare("DELETE FROM categories WHERE category_id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        echo json_encode(['success' => $stmt->affected_rows > 0]);
        $stmt->close();

    } else {
        echo json_encode(['error'=>'Unknown entity']);
    }
    $db->close();
    exit;
}

// ── POST (Create / Update) ───────────────────────────────────────────────────
if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) { echo json_encode(['error'=>'Invalid JSON']); exit; }

    if ($entity === 'product') {
        $name          = trim($input['name'] ?? '');
        $sku           = trim($input['sku']  ?? '');
        $category_id   = (int)($input['category_id']  ?? 0);
        $supplier_id   = (int)($input['supplier_id']  ?? 0);
        $unit_cost     = (float)($input['unit_cost']  ?? 0);
        $selling_price = (float)($input['selling_price'] ?? 0);
        $stock_qty     = (int)($input['stock_qty']    ?? 0);
        $reorder_level = (int)($input['reorder_level'] ?? 0);

        if (!$name || !$sku || !$category_id || !$supplier_id) {
            echo json_encode(['error'=>'name, sku, category, and supplier are required']); exit;
        }

        if ($id) {
            // UPDATE
            $stmt = $db->prepare("UPDATE products SET name=?, sku=?, category_id=?, supplier_id=?, unit_cost=?, selling_price=?, stock_qty=?, reorder_level=? WHERE product_id=?");
            $stmt->bind_param('ssiidddii', $name, $sku, $category_id, $supplier_id, $unit_cost, $selling_price, $stock_qty, $reorder_level, $id);
            $stmt->execute();
            if ($stmt->error) { echo json_encode(['error'=>$stmt->error]); $stmt->close(); exit; }
            echo json_encode(['success'=>true, 'product_id'=>$id]);
            $stmt->close();
        } else {
            // CREATE
            // Check SKU uniqueness
            $ck = $db->prepare("SELECT product_id FROM products WHERE sku = ?");
            $ck->bind_param('s', $sku);
            $ck->execute();
            if ($ck->get_result()->num_rows > 0) {
                echo json_encode(['error'=>"SKU '$sku' already exists"]); $ck->close(); exit;
            }
            $ck->close();

            $stmt = $db->prepare("INSERT INTO products (name, sku, category_id, supplier_id, unit_cost, selling_price, stock_qty, reorder_level) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->bind_param('ssiiiddi', $name, $sku, $category_id, $supplier_id, $unit_cost, $selling_price, $stock_qty, $reorder_level);
            $stmt->execute();
            if ($stmt->error) { echo json_encode(['error'=>$stmt->error]); $stmt->close(); exit; }
            echo json_encode(['success'=>true, 'product_id'=>$db->insert_id]);
            $stmt->close();
        }

    } elseif ($entity === 'supplier') {
        $name     = trim($input['name']     ?? '');
        $contact  = trim($input['contact']  ?? '');
        $email    = trim($input['email']    ?? '');
        $phone    = trim($input['phone']    ?? '');
        $location = trim($input['location'] ?? '');

        if (!$name) { echo json_encode(['error'=>'Supplier name is required']); exit; }

        if ($id) {
            $stmt = $db->prepare("UPDATE suppliers SET name=?, contact_person=?, email=?, phone=?, location=? WHERE supplier_id=?");
            $stmt->bind_param('sssssi', $name, $contact, $email, $phone, $location, $id);
            $stmt->execute();
            if ($stmt->error) { echo json_encode(['error'=>$stmt->error]); $stmt->close(); exit; }
            echo json_encode(['success'=>true, 'supplier_id'=>$id]);
            $stmt->close();
        } else {
            $stmt = $db->prepare("INSERT INTO suppliers (name, contact_person, email, phone, location) VALUES (?,?,?,?,?)");
            $stmt->bind_param('sssss', $name, $contact, $email, $phone, $location);
            $stmt->execute();
            if ($stmt->error) { echo json_encode(['error'=>$stmt->error]); $stmt->close(); exit; }
            echo json_encode(['success'=>true, 'supplier_id'=>$db->insert_id]);
            $stmt->close();
        }

    } elseif ($entity === 'category') {
        $name        = trim($input['name']        ?? '');
        $description = trim($input['description'] ?? '');

        if (!$name) { echo json_encode(['error'=>'Category name is required']); exit; }

        if ($id) {
            $stmt = $db->prepare("UPDATE categories SET name=?, description=? WHERE category_id=?");
            $stmt->bind_param('ssi', $name, $description, $id);
            $stmt->execute();
            if ($stmt->error) { echo json_encode(['error'=>$stmt->error]); $stmt->close(); exit; }
            echo json_encode(['success'=>true, 'category_id'=>$id]);
            $stmt->close();
        } else {
            $stmt = $db->prepare("INSERT INTO categories (name, description) VALUES (?,?)");
            $stmt->bind_param('ss', $name, $description);
            $stmt->execute();
            if ($stmt->error) { echo json_encode(['error'=>$stmt->error]); $stmt->close(); exit; }
            echo json_encode(['success'=>true, 'category_id'=>$db->insert_id]);
            $stmt->close();
        }

    } else {
        echo json_encode(['error'=>'Unknown entity']);
    }

    $db->close();
    exit;
}

echo json_encode(['error'=>'Method not supported']);
$db->close();
