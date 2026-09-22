<?php
require "../includes/auth_check.php";
require "../config/database.php";

// 1. Total Products
$total_products = $conn->query("SELECT COUNT(*) FROM products")->fetchColumn();

// 2. Inventory Valuation & Units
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
                ), 0) AS total_sold,
                COALESCE((
                    SELECT SUM((b3.quantity - COALESCE(sb_sub.sold_qty, 0)) * b3.purchase_price)
                    FROM stock_batches b3
                    LEFT JOIN (
                        SELECT batch_id, SUM(quantity_used) AS sold_qty
                        FROM sale_batches
                        GROUP BY batch_id
                    ) sb_sub ON b3.batch_id = sb_sub.batch_id
                    WHERE b3.product_id = p.product_id
                ), 0) AS product_stock_value
              FROM products p
              LEFT JOIN stock_batches b ON p.product_id = b.product_id
              GROUP BY p.product_id";

$stock_rows = $conn->query($sql_stock)->fetchAll();

$total_units_stock = 0;
$total_inventory_value = 0;
$low_stock_items = [];

foreach ($stock_rows as $row) {
    $remaining = $row["total_purchased"] - $row["total_sold"];
    $total_units_stock += $remaining;
    $total_inventory_value += $row["product_stock_value"];

    if ($remaining < 10) {
        $row["current_stock"] = $remaining;
        $low_stock_items[] = $row;
    }
}

// 3. Total Sales Revenue & Profit
$sql_sales_summary = "SELECT 
                        COALESCE(SUM(si.quantity * si.selling_price), 0) AS total_revenue,
                        COALESCE((
                            SELECT SUM(sb.quantity_used * b.purchase_price)
                            FROM sale_batches sb
                            JOIN stock_batches b ON sb.batch_id = b.batch_id
                        ), 0) AS total_cost
                      FROM sale_items si";

$sales_summary = $conn->query($sql_sales_summary)->fetch();
$total_sales_revenue = $sales_summary["total_revenue"] ?? 0;
$total_cost_of_goods = $sales_summary["total_cost"] ?? 0;
$total_net_profit = $total_sales_revenue - $total_cost_of_goods;

// 4. Total Customer Outstanding Debt
$sql_debt = "SELECT 
                COALESCE((
                    SELECT SUM(si.quantity * si.selling_price)
                    FROM sales s
                    JOIN sale_items si ON s.sale_id = si.sale_id
                    WHERE s.customer_id IS NOT NULL
                ), 0) -
                COALESCE((
                    SELECT SUM(pa.amount)
                    FROM sales s
                    JOIN payment_allocations pa ON s.sale_id = pa.sale_id
                    WHERE s.customer_id IS NOT NULL
                ), 0) AS total_debt";

$total_customer_debt = (float)$conn->query($sql_debt)->fetchColumn();

// 5. Recent 5 Sales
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

<div style="margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 style="margin-bottom: 0.25rem;">Dashboard</h1>
        <p style="color: #64748b;">Welcome back, <strong><?php echo htmlspecialchars($_SESSION["username"]); ?></strong></p>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="../sales/create.php" class="btn btn-success">+ Record Sale</a>
        <a href="../stock/add.php" class="btn btn-secondary">+ Add Stock</a>
        <a href="../products/add.php" class="btn btn-secondary">+ New Product</a>
        <a href="../payments/add.php" class="btn btn-secondary">+ Add Payment</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card info">
        <h4>Catalog Products</h4>
        <div class="stat-value"><?php echo number_format($total_products); ?></div>
        <small style="color: #64748b; font-size: 0.82rem;"><?php echo number_format($total_units_stock, 1); ?> total units in stock</small>
    </div>

    <div class="stat-card warning">
        <h4>Inventory Valuation</h4>
        <div class="stat-value">$<?php echo number_format($total_inventory_value, 2); ?></div>
        <small style="color: #64748b; font-size: 0.82rem;">Current cost value in warehouse</small>
    </div>

    <div class="stat-card info">
        <h4>Total Sales Revenue</h4>
        <div class="stat-value">$<?php echo number_format($total_sales_revenue, 2); ?></div>
        <small style="color: #64748b; font-size: 0.82rem;">Cumulative sales generated</small>
    </div>

    <div class="stat-card success">
        <h4>Total Net Profit</h4>
        <div class="stat-value">$<?php echo number_format($total_net_profit, 2); ?></div>
        <small style="color: #16a34a; font-size: 0.82rem;">Calculated via FIFO costing</small>
    </div>

    <div class="stat-card danger">
        <h4>Outstanding Receivables</h4>
        <div class="stat-value">$<?php echo number_format($total_customer_debt, 2); ?></div>
        <small style="color: #dc2626; font-size: 0.82rem;">Unpaid customer balances</small>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;" class="two-col-grid">
    <!-- Recent Sales -->
    <div class="card">
        <div class="header-actions">
            <h3>Recent Sales</h3>
            <a href="../sales/index.php" class="btn btn-sm btn-secondary">View All</a>
        </div>
        <div class="table-responsive">
            <table class="data-table responsive-cards">
                <thead>
                    <tr>
                        <th>Sale ID</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_sales)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: #64748b;">No sales yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_sales as $s): ?>
                            <tr>
                                <td data-label="Sale ID">#<?php echo $s["sale_id"]; ?></td>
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

    <!-- Stock Alerts -->
    <div class="card">
        <div class="header-actions">
            <h3>Stock Alerts (Low / Out of Stock)</h3>
            <a href="../reports/stock.php" class="btn btn-sm btn-secondary">Stock Report</a>
        </div>
        <div class="table-responsive">
            <table class="data-table responsive-cards">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Stock Left</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($low_stock_items)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; color: #16a34a;">All products have healthy stock levels!</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($low_stock_items as $item): ?>
                            <tr>
                                <td data-label="Product"><strong><?php echo htmlspecialchars($item["name"]); ?></strong></td>
                                <td data-label="Stock Left"><?php echo number_format($item["current_stock"], 2) . ' ' . htmlspecialchars($item["unit"]); ?></td>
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
</div>

<?php require "../includes/footer.php"; ?>