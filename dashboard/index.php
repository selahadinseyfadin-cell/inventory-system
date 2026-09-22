<?php
require "../includes/auth_check.php";
require "../config/database.php";

// 1. Total Products Count
$total_products = (int)$conn->query("SELECT COUNT(*) FROM products")->fetchColumn();

// 2. Inventory Stock & Units Calculation
$sql_stock = "SELECT 
                p.product_id,
                p.name,
                p.unit,
                COALESCE(SUM(b.quantity), 0) AS total_purchased,
                COALESCE((
                    SELECT SUM(sb.quantity_used)
                    FROM sale_batches sb
                    JOIN stock_batches b2 ON sb.batch_id = b2.batch_id
                    WHERE b2.product_id = p.product_id
                ), 0) AS total_sold
              FROM products p
              LEFT JOIN stock_batches b ON p.product_id = b.product_id
              GROUP BY p.product_id
              ORDER BY p.name ASC";

$stock_rows = $conn->query($sql_stock)->fetchAll();

$total_units_stock = 0;
$low_stock_items = [];
$out_of_stock_count = 0;
$low_stock_count = 0;

foreach ($stock_rows as $row) {
    $remaining = $row["total_purchased"] - $row["total_sold"];
    $total_units_stock += $remaining;

    if ($remaining <= 0) {
        $out_of_stock_count++;
        $row["current_stock"] = $remaining;
        $low_stock_items[] = $row;
    } elseif ($remaining < 10) {
        $low_stock_count++;
        $row["current_stock"] = $remaining;
        $low_stock_items[] = $row;
    }
}

// 3. Sales Activity Count & Total
$sales_stat = $conn->query("SELECT COUNT(*) AS total_sales, COALESCE(SUM(si.quantity * si.selling_price), 0) AS total_revenue 
                             FROM sales s 
                             LEFT JOIN sale_items si ON s.sale_id = si.sale_id")->fetch();
$total_sales_count = (int)($sales_stat["total_sales"] ?? 0);
$total_sales_revenue = (float)($sales_stat["total_revenue"] ?? 0);

// 4. Recent 5 Sales
$sql_recent_sales = "SELECT 
                        s.sale_id,
                        s.sale_date,
                        c.name AS customer_name,
                        COALESCE(SUM(si.quantity * si.selling_price), 0) AS total_revenue
                     FROM sales s
                     LEFT JOIN customers c ON s.customer_id = c.customer_id
                     LEFT JOIN sale_items si ON s.sale_id = si.sale_id
                     GROUP BY s.sale_id
                     ORDER BY s.sale_date DESC, s.sale_id DESC
                     LIMIT 5";

$recent_sales = $conn->query($sql_recent_sales)->fetchAll();

$page_title = "Dashboard";
require "../includes/header.php";
?>

<!-- Clean Modern Header & Quick Action Banner -->
<div class="action-banner">
    <div class="action-banner-text">
        <h2>👋 Welcome, <?php echo htmlspecialchars($_SESSION["username"]); ?></h2>
        <p>Inventory overview & daily operations</p>
    </div>
    <div class="action-banner-buttons">
        <a href="../sales/create.php" class="btn btn-primary-action">
            <span>+</span> Record Sale
        </a>
        <a href="../stock/add.php" class="btn btn-sub-action">
            <span>+</span> Add Stock
        </a>
        <a href="../products/add.php" class="btn btn-sub-action">
            <span>+</span> New Product
        </a>
    </div>
</div>

<!-- Core Inventory Metrics Grid -->
<div class="stats-grid">
    <!-- Total Products -->
    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Catalog Products</h4>
            <div class="stat-icon blue">📦</div>
        </div>
        <div>
            <div class="stat-value"><?php echo number_format($total_products); ?></div>
            <div class="stat-desc">Active registered items</div>
        </div>
    </div>

    <!-- Units in Stock -->
    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Units In Stock</h4>
            <div class="stat-icon green">📊</div>
        </div>
        <div>
            <div class="stat-value"><?php echo number_format($total_units_stock, 1); ?></div>
            <div class="stat-desc">Total inventory volume</div>
        </div>
    </div>

    <!-- Stock Alerts -->
    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Stock Warnings</h4>
            <div class="stat-icon <?php echo ($out_of_stock_count > 0 || $low_stock_count > 0) ? 'amber' : 'green'; ?>">
                <?php echo ($out_of_stock_count > 0 || $low_stock_count > 0) ? '⚠️' : '✅'; ?>
            </div>
        </div>
        <div>
            <div class="stat-value" style="color: <?php echo ($out_of_stock_count > 0) ? 'var(--danger)' : (($low_stock_count > 0) ? 'var(--warning)' : 'var(--success)'); ?>;">
                <?php echo count($low_stock_items); ?>
            </div>
            <div class="stat-desc">
                <?php if (empty($low_stock_items)): ?>
                    All stock levels healthy
                <?php else: ?>
                    <?php echo $out_of_stock_count; ?> depleted, <?php echo $low_stock_count; ?> low
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Total Sales Activity -->
    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Sales Activity</h4>
            <div class="stat-icon blue">💳</div>
        </div>
        <div>
            <div class="stat-value"><?php echo number_format($total_sales_count); ?></div>
            <div class="stat-desc">$<?php echo number_format($total_sales_revenue, 2); ?> total sales logged</div>
        </div>
    </div>
</div>

<!-- Main Activity & Alerts Grid -->
<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;" class="two-col-grid">
    <!-- Stock Alerts Widget -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">⚠️ Stock Alerts & Restock</h3>
            <a href="../reports/stock.php" class="btn btn-sm btn-secondary">Full Stock Report</a>
        </div>
        
        <div class="table-responsive">
            <table class="data-table responsive-cards">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Available</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($low_stock_items)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; color: var(--success); padding: 1.5rem 0;">
                                <strong>🎉 All products have sufficient stock levels!</strong>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach (array_slice($low_stock_items, 0, 6) as $item): ?>
                            <tr>
                                <td data-label="Product"><strong><?php echo htmlspecialchars($item["name"]); ?></strong></td>
                                <td data-label="Available"><?php echo number_format($item["current_stock"], 2) . ' ' . htmlspecialchars($item["unit"]); ?></td>
                                <td data-label="Status">
                                    <?php if ($item["current_stock"] <= 0): ?>
                                        <span class="badge badge-danger">Out of Stock</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Low Stock</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Action">
                                    <a href="../stock/add.php" class="btn btn-sm btn-success">+ Restock</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recent Sales Activity Widget -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">🕒 Recent Sales</h3>
            <a href="../sales/index.php" class="btn btn-sm btn-secondary">All Sales</a>
        </div>
        
        <div class="table-responsive">
            <table class="data-table responsive-cards">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_sales)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;">
                                No sales recorded yet. <a href="../sales/create.php">Record your first sale</a>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_sales as $s): ?>
                            <tr>
                                <td data-label="Invoice"><strong>#<?php echo $s["sale_id"]; ?></strong></td>
                                <td data-label="Date"><?php echo htmlspecialchars($s["sale_date"]); ?></td>
                                <td data-label="Customer"><?php echo htmlspecialchars($s["customer_name"] ?? "Walk-in"); ?></td>
                                <td data-label="Total"><strong>$<?php echo number_format($s["total_revenue"], 2); ?></strong></td>
                                <td data-label="Action">
                                    <a href="../sales/view.php?id=<?php echo $s["sale_id"]; ?>" class="btn btn-sm btn-secondary">View</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Quick Shortcuts for Detailed Management & Reports -->
<div class="shortcut-grid">
    <a href="../products/index.php" class="shortcut-card">
        <div class="shortcut-icon">📦</div>
        <div class="shortcut-text">
            <h5>Product Catalog</h5>
            <p>Manage products & units</p>
        </div>
    </a>

    <a href="../reports/stock.php" class="shortcut-card">
        <div class="shortcut-icon">📋</div>
        <div class="shortcut-text">
            <h5>Stock Valuation</h5>
            <p>Batch levels & FIFO costs</p>
        </div>
    </a>

    <a href="../reports/profit.php" class="shortcut-card">
        <div class="shortcut-icon">📈</div>
        <div class="shortcut-text">
            <h5>Profit & Loss</h5>
            <p>Revenue & net margin analysis</p>
        </div>
    </a>

    <a href="../reports/credit.php" class="shortcut-card">
        <div class="shortcut-icon">👥</div>
        <div class="shortcut-text">
            <h5>Customer Receivables</h5>
            <p>Track unpaid debts & credit</p>
        </div>
    </a>
</div>

<?php require "../includes/footer.php"; ?>