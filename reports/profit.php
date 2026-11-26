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

$page_title = $lang['profit_report'];
require "../includes/header.php";
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['sales_revenue']; ?></h4>
            <div class="stat-icon blue">💰</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_revenue, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['sales_period_revenue_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['cogs_title']; ?></h4>
            <div class="stat-icon amber">📦</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_cost, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['cogs_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['net_profit']; ?></h4>
            <div class="stat-icon green">📈</div>
        </div>
        <div>
            <div class="stat-value" style="color: <?php echo $total_profit >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                $<?php echo number_format($total_profit, 2); ?>
            </div>
            <div class="stat-desc"><?php echo $lang['net_profit_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['profit_margin']; ?></h4>
            <div class="stat-icon blue">📊</div>
        </div>
        <div>
            <div class="stat-value"><?php echo number_format($profit_margin, 1); ?>%</div>
            <div class="stat-desc"><?php echo $lang['margin_desc']; ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">📈 <?php echo $lang['profit_loss_breakdown']; ?></h3>
    </div>

    <form method="GET" class="filter-bar">
        <div class="filter-group">
            <label for="from_date"><?php echo $lang['from_date']; ?></label>
            <input type="date" id="from_date" name="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
        </div>

        <div class="filter-group">
            <label for="to_date"><?php echo $lang['to_date']; ?></label>
            <input type="date" id="to_date" name="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
        </div>

        <button type="submit" class="btn btn-sm"><?php echo $lang['filter']; ?></button>
        <?php if (!empty($from_date) || !empty($to_date)): ?>
            <a href="profit.php" class="btn btn-sm btn-secondary"><?php echo $lang['reset']; ?></a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th><?php echo $lang['sale_id']; ?></th>
                    <th><?php echo $lang['date']; ?></th>
                    <th><?php echo $lang['customer']; ?></th>
                    <th><?php echo $lang['product']; ?></th>
                    <th><?php echo $lang['quantity']; ?></th>
                    <th><?php echo $lang['price']; ?></th>
                    <th><?php echo $lang['revenue']; ?></th>
                    <th><?php echo $lang['cost']; ?></th>
                    <th><?php echo $lang['profit']; ?></th>
                    <th><?php echo $lang['margin']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales_data)): ?>
                    <tr>
                        <td colspan="10" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;"><?php echo $lang['no_sales_period']; ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales_data as $row): 
                        $item_profit = $row["revenue"] - $row["cost"];
                        $item_margin = $row["revenue"] > 0 ? ($item_profit / $row["revenue"]) * 100 : 0;
                    ?>
                        <tr>
                            <td data-label="<?php echo htmlspecialchars($lang['sale_id']); ?>">
                                <a href="../sales/view.php?id=<?php echo $row["sale_id"]; ?>" style="font-weight: 600; color: var(--primary);">
                                    #<?php echo $row["sale_id"]; ?>
                                </a>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['date']); ?>"><?php echo htmlspecialchars($row["sale_date"]); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['customer']); ?>"><?php echo htmlspecialchars($row["customer_name"] ?? $lang['walkin']); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['product']); ?>"><strong><?php echo htmlspecialchars($row["product_name"]); ?></strong></td>
                            <td data-label="<?php echo htmlspecialchars($lang['quantity']); ?>"><?php echo number_format($row["quantity"], 2) . ' ' . htmlspecialchars($row["unit"]); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['unit_price']); ?>">$<?php echo number_format($row["selling_price"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['revenue']); ?>">$<?php echo number_format($row["revenue"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['cost']); ?>">$<?php echo number_format($row["cost"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['profit']); ?>" style="color: <?php echo $item_profit >= 0 ? 'var(--success)' : 'var(--danger)'; ?>; font-weight: bold;">
                                $<?php echo number_format($item_profit, 2); ?>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['margin']); ?>"><?php echo number_format($item_margin, 1); ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td data-label="<?php echo htmlspecialchars($lang['totals']); ?>" colspan="6" style="text-align: right;"><strong><?php echo $lang['totals']; ?>:</strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['revenue']); ?>"><strong>$<?php echo number_format($total_revenue, 2); ?></strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['cost']); ?>"><strong>$<?php echo number_format($total_cost, 2); ?></strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['net_profit']); ?>" style="color: <?php echo $total_profit >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                        <strong>$<?php echo number_format($total_profit, 2); ?></strong>
                    </td>
                    <td data-label="<?php echo htmlspecialchars($lang['margin']); ?>"><strong><?php echo number_format($profit_margin, 1); ?>%</strong></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
