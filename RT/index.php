<?php
require_once 'config/auth.php';
auth_start();
require_login();
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Inventory Management System — GadgetHub</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<link rel="stylesheet" href="style.css">
</head>
<body>

<!-- NAV -->
<nav>
  <div class="nav-brand">
    &#9707; GadgetHub IMS
    <span>/ Inventory Management System</span>
  </div>
  <div class="nav-tabs">
    <button class="tab-btn active" onclick="showPage('dashboard',this)">Dashboard</button>
    <button class="tab-btn" onclick="showPage('restock',this)">Restock</button>
    <button class="tab-btn" onclick="showPage('manage',this)">&#9998; Manage</button>
    <button class="tab-btn" onclick="showPage('olap',this)">OLAP</button>
    <button class="tab-btn" onclick="showPage('etl',this)">ETL Sync</button>
  </div>
  <div style="display:flex;align-items:center;gap:12px;">
    <span style="color:var(--muted);font-size:12px;">&#128100; <?= htmlspecialchars($_SESSION['username'] ?? 'admin') ?></span>
    <a href="logout.php" style="display:inline-flex;align-items:center;gap:6px;background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.3);color:#ef4444;font-size:12px;font-weight:600;padding:6px 14px;border-radius:6px;text-decoration:none;transition:opacity .2s;" onmouseover="this.style.opacity='.75'" onmouseout="this.style.opacity='1'">
      &#10148; Logout
    </a>
  </div>
</nav>

<div id="toast"></div>

<!-- ========== PAGE: DASHBOARD ========== -->
<div class="page active" id="page-dashboard">

  <div class="section-title">Inventory KPIs</div>
  <div class="kpi-grid">
    <div class="kpi-card">
      <div class="kpi-label">Total Stock Value</div>
      <div class="kpi-value green" id="kpi-stock-value">—</div>
      <div class="kpi-sub">Cost-based valuation</div>
    </div>
    <div class="kpi-card blue">
      <div class="kpi-label">Total Retail Value</div>
      <div class="kpi-value accent" id="kpi-retail-value">—</div>
      <div class="kpi-sub">At selling price</div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Total Products</div>
      <div class="kpi-value" id="kpi-products">—</div>
      <div class="kpi-sub">Unique SKUs tracked</div>
    </div>
    <div class="kpi-card red">
      <div class="kpi-label">Low Stock Alerts</div>
      <div class="kpi-value red" id="kpi-low-stock">—</div>
      <div class="kpi-sub">At or below reorder level</div>
    </div>
  </div>

  <div id="low-stock-banner" style="display:none" class="alert-banner">
    &#9888; Some items are at or below their reorder level. Check the Low Stock section below.
  </div>

  <div class="section-title">Stock Overview</div>
  <div class="charts-row col2">
    <div class="chart-card">
      <div class="chart-title">Monthly Stock Movements</div>
      <div class="chart-sub">Roll-up: inbound vs outbound units per month</div>
      <div class="chart-wrap"><canvas id="chart-movements"></canvas></div>
    </div>
    <div class="chart-card">
      <div class="chart-title">Stock Value by Category</div>
      <div class="chart-sub">Slice: across product categories</div>
      <div class="chart-wrap"><canvas id="chart-category"></canvas></div>
    </div>
  </div>

  <div class="charts-row col22">
    <div class="chart-card">
      <div class="chart-title">Top Products by Stock Value</div>
      <div class="chart-sub">Drill-down: highest-value inventory items</div>
      <div class="chart-wrap"><canvas id="chart-top-products"></canvas></div>
    </div>
    <div class="chart-card">
      <div class="chart-title">Stock Value by Supplier</div>
      <div class="chart-sub">Slice: by procurement source</div>
      <div class="chart-wrap"><canvas id="chart-supplier"></canvas></div>
    </div>
  </div>

  <div class="section-title" style="display:flex;justify-content:space-between;align-items:center">
    <span>Current Inventory</span>
    <div style="display:flex;gap:8px">
      <button class="btn btn-ghost" onclick="exportCSV('products')">&#8659; Export Products CSV</button>
      <button class="btn btn-ghost" onclick="exportCSV('movements')">&#8659; Export Movements CSV</button>
    </div>
  </div>
  <div class="chart-card">
    <div class="table-wrap">
      <table id="inventory-table">
        <thead><tr>
          <th>SKU</th><th>Product</th><th>Category</th><th>Supplier</th>
          <th>Unit Cost</th><th>Sell Price</th><th>Stock</th><th>Reorder Lvl</th><th>Stock Value</th><th>Actions</th>
        </tr></thead>
        <tbody id="inventory-body">
          <tr><td colspan="10" style="color:var(--muted);text-align:center;padding:24px">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="section-title">Low Stock Alerts</div>
  <div class="chart-card">
    <div class="table-wrap">
      <table>
        <thead><tr><th>SKU</th><th>Product</th><th>Category</th><th>Supplier</th><th>Stock</th><th>Reorder Level</th><th>Status</th></tr></thead>
        <tbody id="low-stock-body">
          <tr><td colspan="7" style="color:var(--muted);text-align:center;padding:24px">Checking...</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ========== PAGE: RESTOCK ========== -->
<div class="page" id="page-restock">

  <div class="section-title">Create Restock / Purchase Order (OLTP Transaction)</div>
  <div class="chart-card" style="max-width:720px">
    <div class="form-grid">
      <div class="form-group">
        <label>Supplier</label>
        <select id="po-supplier"><option value="">Select supplier...</option></select>
      </div>
      <div class="form-group">
        <label>Notes / Reference</label>
        <input type="text" id="po-notes" placeholder="e.g. Monthly restock run">
      </div>
    </div>

    <div class="section-title" style="margin-top:20px">Items to Restock</div>
    <div id="items-container"></div>
    <button class="btn btn-ghost" onclick="addRestockItem()" style="margin-bottom:20px">+ Add Product</button>

    <div style="display:flex;gap:10px">
      <button class="btn btn-primary" onclick="submitRestock()" id="restock-btn">&#10003; Receive Stock (Commit Transaction)</button>
      <button class="btn btn-ghost" onclick="clearRestock()">Clear</button>
    </div>
    <div id="po-info" style="margin-top:16px;font-size:12px;color:var(--muted);font-family:var(--mono)"></div>
  </div>

  <div class="section-title" style="margin-top:32px">Purchase Order History</div>
  <div class="chart-card">
    <div class="table-wrap">
      <table>
        <thead><tr><th>PO ID</th><th>Supplier</th><th>Date</th><th>Status</th><th>Total Cost</th></tr></thead>
        <tbody id="po-body">
          <tr><td colspan="5" style="color:var(--muted);text-align:center;padding:24px">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="section-title" style="margin-top:32px">Recent Stock Movements</div>
  <div class="chart-card">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Product</th><th>SKU</th><th>Type</th><th>Qty</th><th>Reference</th><th>Date</th></tr></thead>
        <tbody id="movements-body">
          <tr><td colspan="6" style="color:var(--muted);text-align:center;padding:24px">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ========== PAGE: MANAGE ========== -->
<div class="page" id="page-manage">

  <!-- Manage sub-tabs -->
  <div class="olap-tabs">
    <button class="olap-tab active" onclick="showManageView('products',this)">&#128230; Products</button>
    <button class="olap-tab" onclick="showManageView('suppliers',this)">&#128101; Suppliers</button>
    <button class="olap-tab" onclick="showManageView('categories',this)">&#127991; Categories</button>
  </div>

  <!-- ── Products ── -->
  <div id="manage-products">
    <div class="section-title" style="display:flex;justify-content:space-between;align-items:center">
      <span>Products</span>
      <button class="btn btn-primary" style="font-size:13px" onclick="openAddProduct()">+ Add Product</button>
    </div>
    <div class="chart-card">
      <div style="margin-bottom:12px;display:flex;gap:10px">
        <input type="text" id="product-search" placeholder="&#128269; Search by name, SKU, category..." style="flex:1;background:var(--surface2);border:1px solid var(--border);color:var(--text);padding:8px 12px;border-radius:6px;font-size:13px" oninput="filterProductTable()">
      </div>
      <div class="table-wrap">
        <table id="manage-product-table">
          <thead><tr>
            <th>SKU</th><th>Product</th><th>Category</th><th>Supplier</th>
            <th>Unit Cost</th><th>Sell Price</th><th>Stock</th><th>Reorder</th><th>Actions</th>
          </tr></thead>
          <tbody id="manage-product-body">
            <tr><td colspan="9" style="color:var(--muted);text-align:center;padding:24px">Loading...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ── Suppliers ── -->
  <div id="manage-suppliers" style="display:none">
    <div class="section-title" style="display:flex;justify-content:space-between;align-items:center">
      <span>Suppliers</span>
      <button class="btn btn-primary" style="font-size:13px" onclick="openAddSupplier()">+ Add Supplier</button>
    </div>
    <div class="chart-card">
      <div class="table-wrap">
        <table id="manage-supplier-table">
          <thead><tr>
            <th>Name</th><th>Contact Person</th><th>Email</th><th>Phone</th><th>Location</th><th>Actions</th>
          </tr></thead>
          <tbody id="manage-supplier-body">
            <tr><td colspan="6" style="color:var(--muted);text-align:center;padding:24px">Loading...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ── Categories ── -->
  <div id="manage-categories" style="display:none">
    <div class="section-title" style="display:flex;justify-content:space-between;align-items:center">
      <span>Categories</span>
      <button class="btn btn-primary" style="font-size:13px" onclick="openAddCategory()">+ Add Category</button>
    </div>
    <div class="chart-card">
      <div class="table-wrap">
        <table>
          <thead><tr><th>Category</th><th>Description</th><th>Products</th><th>Actions</th></tr></thead>
          <tbody id="manage-category-body">
            <tr><td colspan="4" style="color:var(--muted);text-align:center;padding:24px">Loading...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ========== MODAL ========== -->
<div id="crud-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:1000;display:none;align-items:center;justify-content:center">
  <div id="crud-modal-box" style="background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:28px;width:520px;max-width:95vw;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.5)">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
      <div id="modal-title" style="font-size:16px;font-weight:700;color:var(--text)"></div>
      <button onclick="closeModal()" style="background:none;border:none;color:var(--muted);font-size:20px;cursor:pointer;line-height:1">&#10005;</button>
    </div>
    <div id="modal-body"></div>
    <div style="display:flex;gap:10px;margin-top:20px;justify-content:flex-end">
      <button class="btn btn-ghost" onclick="closeModal()">Cancel</button>
      <button class="btn btn-primary" id="modal-save-btn" onclick="saveModal()">Save</button>
    </div>
  </div>
</div>

<!-- ========== PAGE: OLAP ========== -->
<div class="page" id="page-olap">
  <div class="olap-tabs">
    <button class="olap-tab active" onclick="showOlapView('rollup',this)">&#9650; Roll-Up</button>
    <button class="olap-tab" onclick="showOlapView('drilldown',this)">&#9660; Drill-Down</button>
    <button class="olap-tab" onclick="showOlapView('slice',this)">&#9633; Slice</button>
    <button class="olap-tab" onclick="showOlapView('dice',this)">&#9632; Dice</button>
  </div>

  <!-- ROLL-UP -->
  <div id="olap-rollup" class="chart-card">
    <div class="chart-title">Roll-Up: Inventory Movements by Year → Quarter → Month</div>
    <div class="chart-sub">Aggregates stock inflows and outflows from granular movement records up to quarterly and yearly totals using GROUP BY WITH ROLLUP.</div>
    <div class="table-wrap" style="margin-top:16px">
      <table>
        <thead><tr><th>Year</th><th>Quarter</th><th>Month</th><th>Qty In (Restock)</th><th>Qty Out (Sales)</th></tr></thead>
        <tbody id="rollup-body"></tbody>
      </table>
    </div>
  </div>

  <!-- DRILL-DOWN -->
  <div id="olap-drilldown" class="chart-card" style="display:none">
    <div class="chart-title">Drill-Down: Category → Individual Products</div>
    <div class="chart-sub">Click a category row to expand and view the individual products within that category and their stock values.</div>
    <div class="table-wrap" style="margin-top:16px">
      <table>
        <thead><tr><th>Category / Product</th><th>Stock Value (Cost)</th><th>Units in Stock</th></tr></thead>
        <tbody id="drilldown-body"></tbody>
      </table>
    </div>
  </div>

  <!-- SLICE -->
  <div id="olap-slice" class="chart-card" style="display:none">
    <div class="chart-title">Slice: Filter by Supplier Dimension</div>
    <div class="chart-sub">Fixes the Supplier dimension to a single value and shows stock breakdown across product categories for that supplier.</div>
    <div class="filter-bar" style="margin-top:16px">
      <div class="form-group">
        <label>Supplier</label>
        <select id="slice-supplier" onchange="loadSlice()">
          <option value="">All Suppliers</option>
          <option>TechHub Distributors</option>
          <option>GadgetWholesale PH</option>
          <option>MobileParts Depot</option>
          <option>SmartGear Imports</option>
        </select>
      </div>
    </div>
    <div class="chart-wrap" style="max-width:700px"><canvas id="chart-slice"></canvas></div>
  </div>

  <!-- DICE -->
  <div id="olap-dice" class="chart-card" style="display:none">
    <div class="chart-title">Dice: Filter by Supplier + Category</div>
    <div class="chart-sub">Applies two simultaneous dimension filters (Supplier + Category) to narrow down the data cube to a specific sub-cube.</div>
    <div class="filter-bar" style="margin-top:16px">
      <div class="form-group">
        <label>Supplier</label>
        <select id="dice-supplier" onchange="loadDice()">
          <option value="">All Suppliers</option>
          <option>TechHub Distributors</option>
          <option>GadgetWholesale PH</option>
          <option>MobileParts Depot</option>
          <option>SmartGear Imports</option>
        </select>
      </div>
      <div class="form-group">
        <label>Category</label>
        <select id="dice-category" onchange="loadDice()">
          <option value="">All Categories</option>
          <option>Smartphones</option>
          <option>Laptops &amp; Tablets</option>
          <option>Audio &amp; Wearables</option>
          <option>Accessories</option>
          <option>Smart Home</option>
        </select>
      </div>
    </div>
    <div class="table-wrap" style="margin-top:16px">
      <table>
        <thead><tr><th>Product</th><th>Category</th><th>Supplier</th><th>Stock Qty</th><th>Unit Cost</th><th>Sell Price</th><th>Stock Value</th></tr></thead>
        <tbody id="dice-body"></tbody>
      </table>
    </div>
  </div>
</div>

<!-- ========== PAGE: ETL ========== -->
<div class="page" id="page-etl">
  <div class="section-title">ETL Sync — OLTP → OLAP</div>
  <div class="chart-card" style="max-width:700px">
    <p style="color:var(--muted);font-size:13px;line-height:1.8;margin-bottom:20px">
      The ETL process extracts stock movement records from the OLTP tables, transforms them
      into dimensional records, and loads them into the OLAP star schema
      (<strong style="color:var(--amber)">fact_inventory</strong> + dimension tables).
      Run this after receiving new stock or recording movements so the OLAP views reflect the latest data.
    </p>
    <button class="btn btn-primary" onclick="runETL()" id="etl-btn">&#9654; Run ETL Sync Now</button>
    <div class="section-title" style="margin-top:24px">ETL Log</div>
    <div class="etl-log" id="etl-log">Ready. Click "Run ETL Sync Now" to start.</div>
  </div>

  <div class="section-title" style="margin-top:28px">Star Schema Reference</div>
  <div class="chart-card">
    <div style="font-family:var(--mono);font-size:12px;color:var(--muted);line-height:2.2">
      <span style="color:var(--amber)">fact_inventory</span>
        (fact_id,
         date_id → <span style="color:var(--accent)">dim_date</span>,
         dim_product_id → <span style="color:var(--accent)">dim_product</span>,
         dim_supplier_id → <span style="color:var(--accent)">dim_supplier</span>,
         movement_type, quantity_moved, unit_cost, total_value, stock_after)<br>
      <span style="color:var(--accent)">dim_date</span>
        (date_id, full_date, day_num, month_num, month_name, quarter, year_num)<br>
      <span style="color:var(--accent)">dim_product</span>
        (dim_product_id, product_id, name, sku, category, supplier)<br>
      <span style="color:var(--accent)">dim_supplier</span>
        (dim_supplier_id, supplier_id, name, location)
    </div>
  </div>

  <div class="section-title" style="margin-top:28px">OLAP Export</div>
  <div style="display:flex;gap:12px;flex-wrap:wrap">
    <button class="btn btn-ghost" onclick="exportCSV('fact_inventory')">&#8659; Export fact_inventory CSV</button>
    <button class="btn btn-ghost" onclick="exportCSV('products')">&#8659; Export Products CSV</button>
    <button class="btn btn-ghost" onclick="exportCSV('movements')">&#8659; Export Movements CSV</button>
  </div>
</div>

<script>
// ── Utilities ──
const $ = id => document.getElementById(id);
const fmt  = n => '₱' + Number(n).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
const fmtN = n => Number(n).toLocaleString('en-PH');

function toast(msg, type = 'success') {
  const t = $('toast');
  t.textContent = msg;
  t.className = 'show ' + type;
  setTimeout(() => t.className = '', 3000);
}

// ── Navigation ──
function showPage(id, btn) {
  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  $('page-' + id).classList.add('active');
  if (btn) btn.classList.add('active');
  if (id === 'restock') loadRestockPage();
  if (id === 'olap')    { showOlapView('rollup', document.querySelector('.olap-tab')); }
  if (id === 'manage')  { showManageView('products', document.querySelector('#page-manage .olap-tab')); }
}

// ── Chart Helpers ──
const COLORS = ['#00d9a3','#3b82f6','#f59e0b','#ef4444','#a78bfa','#38bdf8','#f97316','#10b981'];
let charts = {};

function makeChart(id, type, labels, datasets, opts = {}) {
  if (charts[id]) charts[id].destroy();
  const ctx = $(id).getContext('2d');
  charts[id] = new Chart(ctx, {
    type,
    data: { labels, datasets },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: {
        legend: {
          display: type === 'doughnut' || opts.legend,
          labels: { color: '#5a6a8a', boxWidth: 12, font: { size: 11 } }
        },
        tooltip: {
          callbacks: {
            label: ctx => ' ' + (opts.currency ? fmt(ctx.raw) : fmtN(ctx.raw))
          }
        }
      },
      scales: type === 'doughnut' ? {} : {
        x: { ticks: { color: '#5a6a8a', font: { size: 11 } }, grid: { color: '#192035' }, stacked: opts.stacked },
        y: { ticks: { color: '#5a6a8a', font: { size: 11 },
                      callback: v => opts.currency ? '₱' + Number(v).toLocaleString() : v },
             grid: { color: '#192035' }, stacked: opts.stacked }
      }
    }
  });
}

// ── Dashboard ──
async function loadDashboard() {
  // KPIs
  const kpi = await fetch('api/analytics.php?query=kpi').then(r => r.json());
  $('kpi-stock-value').textContent  = fmt(kpi.total_stock_value  || 0);
  $('kpi-retail-value').textContent = fmt(kpi.total_retail_value || 0);
  $('kpi-products').textContent     = kpi.total_products || 0;
  $('kpi-low-stock').textContent    = kpi.low_stock_count || 0;
  if ((kpi.low_stock_count || 0) > 0) $('low-stock-banner').style.display = 'flex';

  // Monthly movements stacked bar
  const mv = await fetch('api/analytics.php?query=monthly_movements').then(r => r.json());
  makeChart('chart-movements', 'bar',
    mv.map(r => r.month_name.slice(0,3) + ' ' + r.year_num),
    [
      { label: 'Stock In',  data: mv.map(r => parseInt(r.qty_in)),  backgroundColor: '#00d9a340', borderColor: '#00d9a3', borderWidth: 1.5 },
      { label: 'Stock Out', data: mv.map(r => parseInt(r.qty_out)), backgroundColor: '#ef444440', borderColor: '#ef4444', borderWidth: 1.5 }
    ],
    { stacked: true, legend: true }
  );

  // Category doughnut
  const cats = await fetch('api/analytics.php?query=by_category').then(r => r.json());
  makeChart('chart-category', 'doughnut',
    cats.map(r => r.category),
    [{ data: cats.map(r => parseFloat(r.stock_value)), backgroundColor: COLORS }],
    { currency: true }
  );

  // Top products bar
  const prods = await fetch('api/analytics.php?query=top_products_value').then(r => r.json());
  makeChart('chart-top-products', 'bar',
    prods.map(r => r.product.length > 20 ? r.product.slice(0,20)+'…' : r.product),
    [{ data: prods.map(r => parseFloat(r.stock_value)), backgroundColor: COLORS }],
    { currency: true }
  );

  // Supplier bar
  const sups = await fetch('api/analytics.php?query=by_supplier').then(r => r.json());
  makeChart('chart-supplier', 'bar',
    sups.map(r => r.supplier),
    [{ data: sups.map(r => parseFloat(r.stock_value)), backgroundColor: COLORS }],
    { currency: true }
  );

  // Inventory table (also cache cats/sups for the edit modal)
  const [products, _cats, _sups] = await Promise.all([
    fetch('api/get_data.php?type=products').then(r => r.json()),
    fetch('api/get_data.php?type=categories').then(r => r.json()),
    fetch('api/get_data.php?type=suppliers').then(r => r.json()),
  ]);
  manageCategoriesCache = _cats;
  manageSuppliersCache  = _sups;
  const tbody = $('inventory-body');
  tbody.innerHTML = products.map(p => {
    const pct = Math.min(100, Math.round((p.stock_qty / Math.max(p.reorder_level * 3, 1)) * 100));
    const barColor = p.stock_qty <= p.reorder_level ? 'var(--red)' : p.stock_qty <= p.reorder_level * 2 ? 'var(--amber)' : 'var(--accent)';
    return `<tr>
      <td style="font-family:var(--mono);color:var(--accent2);font-size:12px">${p.sku}</td>
      <td style="font-weight:500">${p.name}</td>
      <td style="color:var(--muted)">${p.category}</td>
      <td style="color:var(--muted)">${p.supplier}</td>
      <td style="font-family:var(--mono)">${fmt(p.unit_cost)}</td>
      <td style="font-family:var(--mono);color:var(--green)">${fmt(p.selling_price)}</td>
      <td>
        <div class="stock-cell">
          <span style="font-family:var(--mono);color:${barColor}">${fmtN(p.stock_qty)}</span>
          <div class="stock-bar-bg"><div class="stock-bar" style="width:${pct}%;background:${barColor}"></div></div>
        </div>
      </td>
      <td style="font-family:var(--mono);color:var(--muted)">${p.reorder_level}</td>
      <td style="font-family:var(--mono);color:var(--amber)">${fmt(p.stock_value)}</td>
      <td style="white-space:nowrap">
        <button class="btn btn-ghost" style="padding:4px 10px;font-size:11px" onclick="openEditProduct(${JSON.stringify(p).replace(/"/g,'&quot;')})">&#9998; Edit</button>
        <button class="btn" style="padding:4px 10px;font-size:11px;background:rgba(239,68,68,.15);color:#ef4444;border:1px solid rgba(239,68,68,.3)" onclick="deleteProduct(${p.product_id},'${p.name.replace(/'/g,"\\'")}')">&#10005; Del</button>
      </td>
    </tr>`;
  }).join('');

  // Low stock table
  const low = await fetch('api/get_data.php?type=low_stock').then(r => r.json());
  const lbody = $('low-stock-body');
  if (!low.length) {
    lbody.innerHTML = '<tr><td colspan="7" style="color:var(--accent);text-align:center;padding:20px">&#10003; All products above reorder levels.</td></tr>';
  } else {
    lbody.innerHTML = low.map(p => `<tr>
      <td style="font-family:var(--mono);color:var(--accent2);font-size:12px">${p.sku}</td>
      <td style="font-weight:500">${p.name}</td>
      <td style="color:var(--muted)">${p.category}</td>
      <td style="color:var(--muted)">${p.supplier}</td>
      <td style="font-family:var(--mono);color:var(--red);font-weight:700">${p.stock_qty}</td>
      <td style="font-family:var(--mono);color:var(--muted)">${p.reorder_level}</td>
      <td><span class="badge" style="background:#2a1000;color:var(--amber)">&#9888; Low Stock</span></td>
    </tr>`).join('');
  }
}

// ── Restock Page ──
let restockProducts = [];

async function loadRestockPage() {
  const suppliers = await fetch('api/get_data.php?type=suppliers').then(r => r.json());
  const sel = $('po-supplier');
  sel.innerHTML = '<option value="">Select supplier...</option>' +
    suppliers.map(s => `<option value="${s.supplier_id}">${s.name} — ${s.location}</option>`).join('');

  restockProducts = await fetch('api/get_data.php?type=products_simple').then(r => r.json());

  // PO history
  const pos = await fetch('api/get_data.php?type=purchase_orders').then(r => r.json());
  $('po-body').innerHTML = pos.length
    ? pos.map(po => `<tr>
        <td style="font-family:var(--mono);color:var(--accent2)">PO-${String(po.po_id).padStart(4,'0')}</td>
        <td>${po.supplier}</td>
        <td style="color:var(--muted)">${po.po_date.slice(0,10)}</td>
        <td><span class="badge ${po.status}">${po.status}</span></td>
        <td style="font-family:var(--mono);color:var(--amber)">${fmt(po.total_cost)}</td>
      </tr>`).join('')
    : '<tr><td colspan="5" style="color:var(--muted);text-align:center;padding:20px">No purchase orders yet.</td></tr>';

  // Movements
  const mvs = await fetch('api/get_data.php?type=movements&limit=30').then(r => r.json());
  $('movements-body').innerHTML = mvs.length
    ? mvs.map(m => `<tr>
        <td style="font-weight:500">${m.product}</td>
        <td style="font-family:var(--mono);color:var(--accent2);font-size:12px">${m.sku}</td>
        <td><span class="badge ${m.movement_type}">${m.movement_type}</span></td>
        <td style="font-family:var(--mono);color:${m.quantity > 0 ? 'var(--accent)' : '#a78bfa'}">${m.quantity > 0 ? '+' : ''}${m.quantity}</td>
        <td style="color:var(--muted)">${m.reference_no || '—'}</td>
        <td style="color:var(--muted)">${m.moved_at.slice(0,10)}</td>
      </tr>`).join('')
    : '<tr><td colspan="6" style="color:var(--muted);text-align:center;padding:20px">No movements recorded.</td></tr>';

  if (!$('items-container').children.length) addRestockItem();
}

function addRestockItem() {
  const opts = restockProducts.map(p =>
    `<option value="${p.product_id}" data-cost="${p.unit_cost}">${p.name} — Stock: ${p.stock_qty} (${p.sku})</option>`
  ).join('');
  const row = document.createElement('div');
  row.className = 'item-row';
  row.innerHTML = `
    <select class="item-product">
      <option value="">Select product...</option>${opts}
    </select>
    <input type="number" class="item-qty" min="1" value="1" placeholder="Qty">
    <button class="remove-btn" onclick="this.parentElement.remove(); updatePOTotal()">✕</button>`;
  row.querySelector('.item-product').addEventListener('change', updatePOTotal);
  row.querySelector('.item-qty').addEventListener('input', updatePOTotal);
  $('items-container').appendChild(row);
  updatePOTotal();
}

function updatePOTotal() {
  let total = 0;
  document.querySelectorAll('.item-row').forEach(row => {
    const sel = row.querySelector('.item-product');
    const qty = parseInt(row.querySelector('.item-qty').value) || 0;
    const cost = parseFloat(sel.selectedOptions[0]?.dataset.cost || 0);
    total += cost * qty;
  });
  $('po-info').textContent = total > 0 ? `Estimated PO total: ${fmt(total)}` : '';
}

function clearRestock() {
  $('items-container').innerHTML = '';
  $('po-supplier').value = '';
  $('po-notes').value = '';
  $('po-info').textContent = '';
  addRestockItem();
}

async function submitRestock() {
  const supplier_id = parseInt($('po-supplier').value);
  if (!supplier_id) { toast('Please select a supplier', 'error'); return; }

  const items = [];
  let valid = true;
  document.querySelectorAll('.item-row').forEach(row => {
    const pid = parseInt(row.querySelector('.item-product').value);
    const qty = parseInt(row.querySelector('.item-qty').value);
    if (!pid || !qty || qty < 1) { valid = false; return; }
    items.push({ product_id: pid, quantity: qty });
  });

  if (!valid || !items.length) { toast('Add at least one valid item', 'error'); return; }

  const btn = $('restock-btn');
  btn.disabled = true; btn.textContent = 'Processing...';

  try {
    const res = await fetch('api/restock.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ supplier_id, items, notes: $('po-notes').value })
    }).then(r => r.json());

    if (res.success) {
      toast(`${res.reference} created — ${fmt(res.total_cost)} received!`, 'success');
      clearRestock();
      loadRestockPage();
      loadDashboard();
    } else {
      toast(res.error || 'Restock failed', 'error');
    }
  } catch(e) {
    toast('Network error', 'error');
  }

  btn.disabled = false; btn.textContent = '✓ Receive Stock (Commit Transaction)';
}

// ── OLAP ──
let sliceLoaded = false;

function showOlapView(view, btn) {
  ['rollup','drilldown','slice','dice'].forEach(v => {
    $('olap-' + v).style.display = v === view ? '' : 'none';
  });
  document.querySelectorAll('.olap-tab').forEach(b => b.classList.remove('active'));
  if (btn) btn.classList.add('active');
  if (view === 'rollup')    loadRollup();
  if (view === 'drilldown') loadDrilldown();
  if (view === 'slice' && !sliceLoaded) { loadSlice(); sliceLoaded = true; }
  if (view === 'dice')      loadDice();
}

async function loadRollup() {
  const data = await fetch('api/analytics.php?query=rollup').then(r => r.json());
  $('rollup-body').innerHTML = data.map(r => {
    const isSubtotal = !r.month_name;
    const style = isSubtotal ? 'style="background:var(--surface2);font-weight:700"' : '';
    return `<tr ${style}>
      <td style="font-family:var(--mono)">${r.year_num}</td>
      <td style="color:var(--muted)">Q${r.quarter || '—'}</td>
      <td style="color:var(--muted)">${r.month_name || '<em>Subtotal</em>'}</td>
      <td style="font-family:var(--mono);color:var(--accent)">${fmtN(r.qty_in)}</td>
      <td style="font-family:var(--mono);color:#a78bfa">${fmtN(r.qty_out)}</td>
    </tr>`;
  }).join('');
}

async function loadDrilldown() {
  const cats  = await fetch('api/analytics.php?query=drilldown_categories').then(r => r.json());
  const prods = await fetch('api/analytics.php?query=drilldown_products').then(r => r.json());
  let html = '';
  cats.forEach(cat => {
    html += `<tr style="background:var(--surface2);cursor:pointer" onclick="toggleCat('${cat.category.replace(/[^a-zA-Z0-9]/g,'-')}')">
      <td style="font-weight:700">&#9658; ${cat.category}</td>
      <td style="font-family:var(--mono);color:var(--amber)">${fmt(cat.stock_value)}</td>
      <td style="color:var(--muted)">${fmtN(cat.total_units)} units</td>
    </tr>`;
    prods.filter(p => p.category === cat.category).forEach(p => {
      html += `<tr class="dd-${cat.category.replace(/[^a-zA-Z0-9]/g,'-')}" style="display:none">
        <td style="padding-left:36px;color:var(--muted)">&#8627; ${p.product}</td>
        <td style="font-family:var(--mono)">${fmt(p.stock_value)}</td>
        <td style="color:var(--muted)">${fmtN(p.stock_qty)} units</td>
      </tr>`;
    });
  });
  $('drilldown-body').innerHTML = html;
}

function toggleCat(key) {
  document.querySelectorAll('.dd-' + key).forEach(row => {
    row.style.display = row.style.display === 'none' ? '' : 'none';
  });
}

async function loadSlice() {
  const supplier = $('slice-supplier').value;
  const url = 'api/analytics.php?query=slice' + (supplier ? '&supplier=' + encodeURIComponent(supplier) : '');
  const data = await fetch(url).then(r => r.json());
  makeChart('chart-slice', 'bar',
    data.map(r => r.category),
    [{ data: data.map(r => parseFloat(r.stock_value)), backgroundColor: COLORS }],
    { currency: true }
  );
}

async function loadDice() {
  const supplier = $('dice-supplier').value;
  const category = $('dice-category').value;
  const params = new URLSearchParams({ query: 'dice', supplier, category });
  const data = await fetch('api/analytics.php?' + params).then(r => r.json());
  $('dice-body').innerHTML = data.length
    ? data.map(r => `<tr>
        <td style="font-weight:500">${r.product}</td>
        <td style="color:var(--muted)">${r.category}</td>
        <td style="color:var(--muted)">${r.supplier}</td>
        <td style="font-family:var(--mono);color:var(--accent)">${fmtN(r.stock_qty)}</td>
        <td style="font-family:var(--mono)">${fmt(r.unit_cost)}</td>
        <td style="font-family:var(--mono);color:var(--green)">${fmt(r.selling_price)}</td>
        <td style="font-family:var(--mono);color:var(--amber)">${fmt(r.stock_value)}</td>
      </tr>`).join('')
    : '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:24px">No products match this filter.</td></tr>';
}

// ── ETL ──
async function runETL() {
  const btn = $('etl-btn');
  const log = $('etl-log');
  btn.disabled = true; btn.textContent = 'Running...';
  log.textContent = 'Starting ETL...\n';
  try {
    const text = await fetch('etl/sync.php').then(r => r.text());
    log.textContent = text || 'Done.';
    toast('ETL sync completed!', 'success');
    loadDashboard();
  } catch(e) {
    log.textContent = 'Error: ' + e.message;
    toast('ETL failed', 'error');
  }
  btn.disabled = false; btn.textContent = '▶ Run ETL Sync Now';
}

// ── Export ──
function exportCSV(type) {
  window.location.href = 'api/export.php?type=' + type;
  toast('Downloading CSV...', 'success');
}

// ── Manage Page ──────────────────────────────────────────────────────────────

let manageProductsCache = [];
let manageCategoriesCache = [];
let manageSuppliersCache = [];

function showManageView(view, btn) {
  ['products','suppliers','categories'].forEach(v => {
    const el = $('manage-' + v);
    if (el) el.style.display = v === view ? '' : 'none';
  });
  document.querySelectorAll('#page-manage .olap-tab').forEach(b => b.classList.remove('active'));
  if (btn) btn.classList.add('active');
  if (view === 'products')   loadManageProducts();
  if (view === 'suppliers')  loadManageSuppliers();
  if (view === 'categories') loadManageCategories();
}

async function loadManageProducts() {
  const [products, cats, sups] = await Promise.all([
    fetch('api/get_data.php?type=products').then(r=>r.json()),
    fetch('api/get_data.php?type=categories').then(r=>r.json()),
    fetch('api/get_data.php?type=suppliers').then(r=>r.json()),
  ]);
  manageProductsCache = products;
  manageCategoriesCache = cats;
  manageSuppliersCache  = sups;
  renderManageProducts(products);
}

function renderManageProducts(products) {
  const tbody = $('manage-product-body');
  if (!products.length) {
    tbody.innerHTML = '<tr><td colspan="9" style="color:var(--muted);text-align:center;padding:24px">No products found.</td></tr>';
    return;
  }
  tbody.innerHTML = products.map(p => {
    const stockColor = p.stock_qty <= p.reorder_level ? 'var(--red)' : p.stock_qty <= p.reorder_level * 2 ? 'var(--amber)' : 'var(--green)';
    return `<tr>
      <td style="font-family:var(--mono);color:var(--accent2);font-size:12px">${p.sku}</td>
      <td style="font-weight:500">${p.name}</td>
      <td style="color:var(--muted)">${p.category}</td>
      <td style="color:var(--muted)">${p.supplier}</td>
      <td style="font-family:var(--mono)">${fmt(p.unit_cost)}</td>
      <td style="font-family:var(--mono);color:var(--green)">${fmt(p.selling_price)}</td>
      <td style="font-family:var(--mono);color:${stockColor};font-weight:600">${p.stock_qty}</td>
      <td style="font-family:var(--mono);color:var(--muted)">${p.reorder_level}</td>
      <td style="white-space:nowrap">
        <button class="btn btn-ghost" style="padding:4px 10px;font-size:11px" onclick='openEditProductManage(${JSON.stringify(p)})'>&#9998; Edit</button>
        <button class="btn" style="padding:4px 10px;font-size:11px;background:rgba(239,68,68,.15);color:#ef4444;border:1px solid rgba(239,68,68,.3)" onclick="deleteProduct(${p.product_id},'${p.name.replace(/'/g,"\\'")}')">&#10005; Delete</button>
      </td>
    </tr>`;
  }).join('');
}

function filterProductTable() {
  const q = $('product-search').value.toLowerCase();
  const filtered = manageProductsCache.filter(p =>
    p.name.toLowerCase().includes(q) ||
    p.sku.toLowerCase().includes(q) ||
    p.category.toLowerCase().includes(q) ||
    p.supplier.toLowerCase().includes(q)
  );
  renderManageProducts(filtered);
}

async function loadManageSuppliers() {
  const sups = await fetch('api/get_data.php?type=suppliers').then(r=>r.json());
  manageSuppliersCache = sups;
  const tbody = $('manage-supplier-body');
  if (!sups.length) {
    tbody.innerHTML = '<tr><td colspan="6" style="color:var(--muted);text-align:center;padding:24px">No suppliers found.</td></tr>';
    return;
  }
  tbody.innerHTML = sups.map(s => `<tr>
    <td style="font-weight:500">${s.name}</td>
    <td style="color:var(--muted)">${s.contact_person || '—'}</td>
    <td style="color:var(--muted)">${s.email || '—'}</td>
    <td style="color:var(--muted)">${s.phone || '—'}</td>
    <td style="color:var(--muted)">${s.location || '—'}</td>
    <td style="white-space:nowrap">
      <button class="btn btn-ghost" style="padding:4px 10px;font-size:11px" onclick='openEditSupplier(${JSON.stringify(s)})'>&#9998; Edit</button>
      <button class="btn" style="padding:4px 10px;font-size:11px;background:rgba(239,68,68,.15);color:#ef4444;border:1px solid rgba(239,68,68,.3)" onclick="deleteSupplier(${s.supplier_id},'${s.name.replace(/'/g,"\\'")}')">&#10005; Delete</button>
    </td>
  </tr>`).join('');
}

async function loadManageCategories() {
  const [cats, products] = await Promise.all([
    fetch('api/get_data.php?type=categories').then(r=>r.json()),
    fetch('api/get_data.php?type=products').then(r=>r.json()),
  ]);
  manageCategoriesCache = cats;
  const countMap = {};
  products.forEach(p => { countMap[p.category] = (countMap[p.category]||0)+1; });
  const tbody = $('manage-category-body');
  if (!cats.length) {
    tbody.innerHTML = '<tr><td colspan="4" style="color:var(--muted);text-align:center;padding:24px">No categories found.</td></tr>';
    return;
  }
  tbody.innerHTML = cats.map(c => `<tr>
    <td style="font-weight:500">${c.name}</td>
    <td style="color:var(--muted)">${c.description || '—'}</td>
    <td><span class="badge" style="background:var(--surface2);color:var(--text)">${countMap[c.name]||0} products</span></td>
    <td style="white-space:nowrap">
      <button class="btn btn-ghost" style="padding:4px 10px;font-size:11px" onclick='openEditCategory(${JSON.stringify(c)})'>&#9998; Edit</button>
      <button class="btn" style="padding:4px 10px;font-size:11px;background:rgba(239,68,68,.15);color:#ef4444;border:1px solid rgba(239,68,68,.3)" onclick="deleteCategory(${c.category_id},'${c.name.replace(/'/g,"\\'")}')">&#10005; Delete</button>
    </td>
  </tr>`).join('');
}

// ── Modal helpers ─────────────────────────────────────────────────────────────

let _modalSaveHandler = null;

function openModal(title, bodyHTML, saveHandler) {
  $('modal-title').textContent = title;
  $('modal-body').innerHTML = bodyHTML;
  _modalSaveHandler = saveHandler;
  const modal = $('crud-modal');
  modal.style.display = 'flex';
}

function closeModal() {
  $('crud-modal').style.display = 'none';
  _modalSaveHandler = null;
}

async function saveModal() {
  if (_modalSaveHandler) await _modalSaveHandler();
}

// Close modal on backdrop click
document.addEventListener('click', e => {
  if (e.target.id === 'crud-modal') closeModal();
});

function fieldRow(label, inputHTML) {
  return `<div class="form-group" style="margin-bottom:14px">
    <label style="font-size:12px;color:var(--muted);font-weight:600;display:block;margin-bottom:5px">${label}</label>
    ${inputHTML}
  </div>`;
}

const inputStyle = `style="width:100%;background:var(--surface2);border:1px solid var(--border);color:var(--text);padding:8px 12px;border-radius:6px;font-size:13px;box-sizing:border-box"`;

// ── Product CRUD ──────────────────────────────────────────────────────────────

function productFormHTML(p = {}) {
  const catOpts = manageCategoriesCache.map(c =>
    `<option value="${c.category_id}" ${c.category_id == p.category_id ? 'selected' : ''}>${c.name}</option>`).join('');
  const supOpts = manageSuppliersCache.map(s =>
    `<option value="${s.supplier_id}" ${s.supplier_id == p.supplier_id ? 'selected' : ''}>${s.name}</option>`).join('');
  return `
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 16px">
      ${fieldRow('Product Name *', `<input id="f-name" ${inputStyle} value="${p.name||''}">`)}
      ${fieldRow('SKU *', `<input id="f-sku" ${inputStyle} value="${p.sku||''}">`)}
      ${fieldRow('Category *', `<select id="f-cat" ${inputStyle}><option value="">Select...</option>${catOpts}</select>`)}
      ${fieldRow('Supplier *', `<select id="f-sup" ${inputStyle}><option value="">Select...</option>${supOpts}</select>`)}
      ${fieldRow('Unit Cost (₱)', `<input id="f-cost" type="number" step="0.01" min="0" ${inputStyle} value="${p.unit_cost||0}">`)}
      ${fieldRow('Selling Price (₱)', `<input id="f-price" type="number" step="0.01" min="0" ${inputStyle} value="${p.selling_price||0}">`)}
      ${fieldRow('Stock Qty', `<input id="f-stock" type="number" min="0" ${inputStyle} value="${p.stock_qty||0}">`)}
      ${fieldRow('Reorder Level', `<input id="f-reorder" type="number" min="0" ${inputStyle} value="${p.reorder_level||0}">`)}
    </div>`;
}

function openAddProduct() {
  // Ensure we have category/supplier caches
  if (!manageCategoriesCache.length || !manageSuppliersCache.length) {
    Promise.all([
      fetch('api/get_data.php?type=categories').then(r=>r.json()),
      fetch('api/get_data.php?type=suppliers').then(r=>r.json()),
    ]).then(([cats,sups]) => {
      manageCategoriesCache = cats;
      manageSuppliersCache  = sups;
      openModal('Add New Product', productFormHTML(), () => saveProduct(null));
    });
  } else {
    openModal('Add New Product', productFormHTML(), () => saveProduct(null));
  }
}

function openEditProduct(p) {
  if (!manageCategoriesCache.length || !manageSuppliersCache.length) {
    Promise.all([
      fetch('api/get_data.php?type=categories').then(r=>r.json()),
      fetch('api/get_data.php?type=suppliers').then(r=>r.json()),
    ]).then(([cats,sups]) => {
      manageCategoriesCache = cats;
      manageSuppliersCache  = sups;
      openModal('Edit Product', productFormHTML(p), () => saveProduct(p.product_id));
    });
  } else {
    openModal('Edit Product', productFormHTML(p), () => saveProduct(p.product_id));
  }
}

function openEditProductManage(p) { openEditProduct(p); }

async function saveProduct(id) {
  const body = {
    name:          $('f-name').value.trim(),
    sku:           $('f-sku').value.trim(),
    category_id:   parseInt($('f-cat').value),
    supplier_id:   parseInt($('f-sup').value),
    unit_cost:     parseFloat($('f-cost').value),
    selling_price: parseFloat($('f-price').value),
    stock_qty:     parseInt($('f-stock').value),
    reorder_level: parseInt($('f-reorder').value),
  };
  const url = id ? `api/crud.php?entity=product&id=${id}` : 'api/crud.php?entity=product';
  const res = await fetch(url, { method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(body) }).then(r=>r.json());
  if (res.error) { toast(res.error, 'error'); return; }
  toast(id ? 'Product updated!' : 'Product added!', 'success');
  closeModal();
  loadManageProducts();
  loadDashboard();
}

async function deleteProduct(id, name) {
  if (!confirm(`Delete product "${name}"?\n\nThis cannot be undone.`)) return;
  const res = await fetch(`api/crud.php?entity=product&id=${id}`, { method:'DELETE' }).then(r=>r.json());
  if (res.error) { toast(res.error, 'error'); return; }
  toast(`"${name}" deleted.`, 'success');
  loadManageProducts();
  loadDashboard();
}

// ── Supplier CRUD ─────────────────────────────────────────────────────────────

function supplierFormHTML(s = {}) {
  return `
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0 16px">
      ${fieldRow('Supplier Name *', `<input id="s-name" ${inputStyle} value="${s.name||''}">`)}
      ${fieldRow('Contact Person', `<input id="s-contact" ${inputStyle} value="${s.contact_person||''}">`)}
      ${fieldRow('Email', `<input id="s-email" type="email" ${inputStyle} value="${s.email||''}">`)}
      ${fieldRow('Phone', `<input id="s-phone" ${inputStyle} value="${s.phone||''}">`)}
    </div>
    ${fieldRow('Location / Address', `<input id="s-location" ${inputStyle} value="${s.location||''}">`)}`;
}

function openAddSupplier() {
  openModal('Add New Supplier', supplierFormHTML(), () => saveSupplier(null));
}

function openEditSupplier(s) {
  openModal('Edit Supplier', supplierFormHTML(s), () => saveSupplier(s.supplier_id));
}

async function saveSupplier(id) {
  const body = {
    name:     $('s-name').value.trim(),
    contact:  $('s-contact').value.trim(),
    email:    $('s-email').value.trim(),
    phone:    $('s-phone').value.trim(),
    location: $('s-location').value.trim(),
  };
  const url = id ? `api/crud.php?entity=supplier&id=${id}` : 'api/crud.php?entity=supplier';
  const res = await fetch(url, { method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(body) }).then(r=>r.json());
  if (res.error) { toast(res.error, 'error'); return; }
  toast(id ? 'Supplier updated!' : 'Supplier added!', 'success');
  closeModal();
  loadManageSuppliers();
}

async function deleteSupplier(id, name) {
  if (!confirm(`Delete supplier "${name}"?\n\nThis cannot be undone.`)) return;
  const res = await fetch(`api/crud.php?entity=supplier&id=${id}`, { method:'DELETE' }).then(r=>r.json());
  if (res.error) { toast(res.error, 'error'); return; }
  toast(`"${name}" deleted.`, 'success');
  loadManageSuppliers();
}

// ── Category CRUD ─────────────────────────────────────────────────────────────

function categoryFormHTML(c = {}) {
  return `
    ${fieldRow('Category Name *', `<input id="c-name" ${inputStyle} value="${c.name||''}">`)}
    ${fieldRow('Description', `<input id="c-desc" ${inputStyle} value="${c.description||''}">`)}`;
}

function openAddCategory() {
  openModal('Add New Category', categoryFormHTML(), () => saveCategory(null));
}

function openEditCategory(c) {
  openModal('Edit Category', categoryFormHTML(c), () => saveCategory(c.category_id));
}

async function saveCategory(id) {
  const body = {
    name:        $('c-name').value.trim(),
    description: $('c-desc').value.trim(),
  };
  const url = id ? `api/crud.php?entity=category&id=${id}` : 'api/crud.php?entity=category';
  const res = await fetch(url, { method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(body) }).then(r=>r.json());
  if (res.error) { toast(res.error, 'error'); return; }
  toast(id ? 'Category updated!' : 'Category added!', 'success');
  closeModal();
  loadManageCategories();
}

async function deleteCategory(id, name) {
  if (!confirm(`Delete category "${name}"?\n\nThis cannot be undone.`)) return;
  const res = await fetch(`api/crud.php?entity=category&id=${id}`, { method:'DELETE' }).then(r=>r.json());
  if (res.error) { toast(res.error, 'error'); return; }
  toast(`"${name}" deleted.`, 'success');
  loadManageCategories();
}

// ── Init ──
loadDashboard();
</script>
</body>
</html>
