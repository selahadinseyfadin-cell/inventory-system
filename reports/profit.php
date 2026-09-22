<?php
require "../includes/auth_check.php";
require "../config/database.php";

$from_date = trim($_GET["from_date"] ?? "");
$to_date = trim($_GET["to_date"] ?? "");

$where = [];
$params = [];

if (!empty($from_date)) {
    $where[] = "s.sale_date >= ?";
    $params[] = $from_date;
}
if (!empty($to_date)) {
    $where[] = "s.sale_date <= ?";
    $params[] = $to_date;
}

$where_clause = !empty($where) ? " WHERE " . implode(" AND ", $where) : "";

$sql = "SELECT 
            s.sale_id,
            s.sale_date,
            c.name AS customer_name,
            p.name AS product_name,
            p.unit,
            si.quantity,
            si.selling_price,
            (si.quantity * si.selling_price) AS revenue,
            COALESCE((
                SELECT SUM(sb.quantity_used * b.purchase_price)
                FROM sale_batches sb
                JOIN stock_batches b ON sb.batch_id = b.batch_id
                WHERE sb.sale_item_id = si.sale_item_id
            ), 0) AS cost
        FROM sales s
        LEFT JOIN customers c ON s.customer_id = c.customer_id
        JOIN sale_items si ON s.sale_id = si.sale_id
        JOIN products p ON si.product_id = p.product_id
        $where_clause
        ORDER BY s.sale_date DESC, s.sale_id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$sales_data = $stmt->fetchAll();

$total_revenue = 0;
$total_cost = 0;

foreach ($sales_data as $row) {
    $total_revenue += $row["revenue"];
    $total_cost += $row["cost"];
}

$total_profit = $total_revenue - $total_cost;
$profit_margin = $total_revenue > 0 ? ($total_profit / $total_revenue) * 100 : 0;

$page_title = "Profit & Loss Report";
require "../includes/header.php";
?>

<div class="stats-grid">
    <div class="stat-card info">
        <h4>Total Sales Revenue</h4>
        <div class="stat-value">$<?php echo number_format($total_revenue, 2); ?></div>
    </div>
    <div class="stat-card warning">
        <h4>Cost of Goods Sold (COGS)</h4>
        <div class="stat-value">$<?php echo number_format($total_cost, 2); ?></div>
    </div>
    <div class="stat-card success">
        <h4>Net Profit Generated</h4>
        <div class="stat-value">$<?php echo number_format($total_profit, 2); ?></div>
    </div>
    <div class="stat-card info">
        <h4>Overall Profit Margin</h4>
        <div class="stat-value"><?php echo number_format($profit_margin, 1); ?>%</div>
    </div>
</div>

<div class="card">
    <h2>Profit Report</h2>

    <form method="GET" class="filter-bar">
        <div class="filter-group">
            <label for="from_date">From Date</label>
            <input type="date" id="from_date" name="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
        </div>

        <div class="filter-group">
            <label for="to_date">To Date</label>
            <input type="date" id="to_date" name="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
        </div>

        <button type="submit" class="btn btn-sm">Filter</button>
        <?php if (!empty($from_date) || !empty($to_date)): ?>
            <a href="profit.php" class="btn btn-sm btn-secondary">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Sale ID</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Product</th>
                    <th>Qty</th>
                    <th>Selling Price</th>
                    <th>Revenue</th>
                    <th>Cost (COGS)</th>
                    <th>Profit</th>
                    <th>Margin %</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales_data)): ?>
                    <tr>
                        <td colspan="10" style="text-align: center; color: #64748b;">No sales records found for this period.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales_data as $row): 
                        $item_profit = $row["revenue"] - $row["cost"];
                        $item_margin = $row["revenue"] > 0 ? ($item_profit / $row["revenue"]) * 100 : 0;
                    ?>
                        <tr>
                            <td data-label="Sale ID">
                                <a href="../sales/view.php?id=<?php echo $row["sale_id"]; ?>">
                                    #<?php echo $row["sale_id"]; ?>
                                </a>
                            </td>
                            <td data-label="Date"><?php echo htmlspecialchars($row["sale_date"]); ?></td>
                            <td data-label="Customer"><?php echo htmlspecialchars($row["customer_name"] ?? "Walk-in"); ?></td>
                            <td data-label="Product"><strong><?php echo htmlspecialchars($row["product_name"]); ?></strong></td>
                            <td data-label="Quantity"><?php echo number_format($row["quantity"], 2) . ' ' . htmlspecialchars($row["unit"]); ?></td>
                            <td data-label="Selling Price">$<?php echo number_format($row["selling_price"], 2); ?></td>
                            <td data-label="Revenue">$<?php echo number_format($row["revenue"], 2); ?></td>
                            <td data-label="Cost (COGS)">$<?php echo number_format($row["cost"], 2); ?></td>
                            <td data-label="Profit" style="color: <?php echo $item_profit >= 0 ? '#16a34a' : '#dc2626'; ?>; font-weight: bold;">
                                $<?php echo number_format($item_profit, 2); ?>
                            </td>
                            <td data-label="Margin"><?php echo number_format($item_margin, 1); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="6" style="text-align: right;"><strong>Totals:</strong></td>
                    <td><strong>$<?php echo number_format($total_revenue, 2); ?></strong></td>
                    <td><strong>$<?php echo number_format($total_cost, 2); ?></strong></td>
                    <td style="color: <?php echo $total_profit >= 0 ? '#16a34a' : '#dc2626'; ?>;">
                        <strong>$<?php echo number_format($total_profit, 2); ?></strong>
                    </td>
                    <td><strong><?php echo number_format($profit_margin, 1); ?>%</strong></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
