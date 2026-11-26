<?php
require "../includes/auth_check.php";
require "../config/database.php";

$from_date = trim($_GET["from_date"] ?? "");
$to_date = trim($_GET["to_date"] ?? "");
$customer_id = (int)($_GET["customer_id"] ?? 0);

$customers = $conn->query("SELECT * FROM customers ORDER BY name")->fetchAll();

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
if ($customer_id > 0) {
    $where[] = "s.customer_id = ?";
    $params[] = $customer_id;
}

$where_clause = !empty($where) ? " WHERE " . implode(" AND ", $where) : "";

$sql = "SELECT 
            s.sale_id,
            s.sale_date,
            c.name AS customer_name,
            COUNT(si.sale_item_id) AS items_count,
            COALESCE(SUM(si.quantity * si.selling_price), 0) AS total_revenue,
            COALESCE((
                SELECT SUM(pa.amount)
                FROM payment_allocations pa
                WHERE pa.sale_id = s.sale_id
            ), 0) AS total_paid
        FROM sales s
        LEFT JOIN customers c ON s.customer_id = c.customer_id
        LEFT JOIN sale_items si ON s.sale_id = si.sale_id
        $where_clause
        GROUP BY s.sale_id
        ORDER BY s.sale_date DESC, s.sale_id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

$total_period_sales = 0;
$total_period_paid = 0;
$total_period_due = 0;

foreach ($sales as $s) {
    $total_period_sales += $s["total_revenue"];
    $total_period_paid += $s["total_paid"];
    $total_period_due += ($s["total_revenue"] - $s["total_paid"]);
}

$page_title = $lang['sales_report'];
require "../includes/header.php";
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['sales_transactions']; ?></h4>
            <div class="stat-icon blue">💳</div>
        </div>
        <div>
            <div class="stat-value"><?php echo count($sales); ?></div>
            <div class="stat-desc"><?php echo $lang['orders_in_filter_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['total_invoiced']; ?></h4>
            <div class="stat-icon green">💰</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_period_sales, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['sales_period_revenue_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['amount_collected']; ?></h4>
            <div class="stat-icon blue">💵</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_period_paid, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['payments_received_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['unpaid_receivables']; ?></h4>
            <div class="stat-icon red">⚠️</div>
        </div>
        <div>
            <div class="stat-value" style="color: var(--danger);">$<?php echo number_format($total_period_due, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['customer_balances_due_desc']; ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">📋 <?php echo $lang['sales_transactions_log']; ?></h3>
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

        <div class="filter-group">
            <label for="customer_id"><?php echo $lang['customer']; ?></label>
            <select id="customer_id" name="customer_id">
                <option value=""><?php echo $lang['all_customers_option']; ?></option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?php echo $c["customer_id"]; ?>" <?php echo ($customer_id === (int)$c["customer_id"]) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c["name"]); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-sm"><?php echo $lang['filter']; ?></button>
        <?php if (!empty($from_date) || !empty($to_date) || $customer_id > 0): ?>
            <a href="sales.php" class="btn btn-sm btn-secondary"><?php echo $lang['reset']; ?></a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th><?php echo $lang['invoice']; ?></th>
                    <th><?php echo $lang['date']; ?></th>
                    <th><?php echo $lang['customer']; ?></th>
                    <th><?php echo $lang['items']; ?></th>
                    <th><?php echo $lang['total_invoiced']; ?></th>
                    <th><?php echo $lang['amount_paid']; ?></th>
                    <th><?php echo $lang['balance_due']; ?></th>
                    <th><?php echo $lang['status']; ?></th>
                    <th><?php echo $lang['action']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;"><?php echo $lang['no_sales_filter']; ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales as $s): 
                        $due = $s["total_revenue"] - $s["total_paid"];
                    ?>
                        <tr>
                            <td data-label="<?php echo htmlspecialchars($lang['invoice']); ?>"><strong>#<?php echo $s["sale_id"]; ?></strong></td>
                            <td data-label="<?php echo htmlspecialchars($lang['date']); ?>"><?php echo htmlspecialchars($s["sale_date"]); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['customer']); ?>"><?php echo htmlspecialchars($s["customer_name"] ?? $lang['walkin']); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['items_count']); ?>"><?php echo $s["items_count"]; ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['total_invoiced']); ?>">$<?php echo number_format($s["total_revenue"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['amount_paid']); ?>">$<?php echo number_format($s["total_paid"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['balance_due']); ?>"><strong>$<?php echo number_format($due, 2); ?></strong></td>
                            <td data-label="<?php echo htmlspecialchars($lang['status']); ?>">
                                <?php if ($due <= 0.001): ?>
                                    <span class="badge badge-success"><?php echo $lang['badge_paid']; ?></span>
                                <?php elseif ($s["total_paid"] > 0): ?>
                                    <span class="badge badge-warning"><?php echo $lang['badge_partial']; ?></span>
                                <?php else: ?>
                                    <span class="badge badge-danger"><?php echo $lang['badge_unpaid']; ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['action']); ?>">
                                <a href="../sales/view.php?id=<?php echo $s["sale_id"]; ?>" class="btn btn-sm btn-secondary"><?php echo $lang['view_invoice']; ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td data-label="<?php echo htmlspecialchars($lang['totals']); ?>" colspan="4" style="text-align: right;"><strong><?php echo $lang['totals']; ?>:</strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['total_invoiced']); ?>"><strong>$<?php echo number_format($total_period_sales, 2); ?></strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['total_paid']); ?>"><strong>$<?php echo number_format($total_period_paid, 2); ?></strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['total_due']); ?>" style="color: var(--danger);"><strong>$<?php echo number_format($total_period_due, 2); ?></strong></td>
                    <td data-label="" colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
