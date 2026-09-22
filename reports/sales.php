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

$page_title = "Sales Report";
require "../includes/header.php";
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Sales Transactions</h4>
            <div class="stat-icon blue">💳</div>
        </div>
        <div>
            <div class="stat-value"><?php echo count($sales); ?></div>
            <div class="stat-desc">Completed orders in filter</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Total Invoiced</h4>
            <div class="stat-icon green">💰</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_period_sales, 2); ?></div>
            <div class="stat-desc">Gross sales value</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Amount Collected</h4>
            <div class="stat-icon blue">💵</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_period_paid, 2); ?></div>
            <div class="stat-desc">Cash/payments received</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Unpaid Receivables</h4>
            <div class="stat-icon red">⚠️</div>
        </div>
        <div>
            <div class="stat-value" style="color: var(--danger);">$<?php echo number_format($total_period_due, 2); ?></div>
            <div class="stat-desc">Customer balances due</div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">📋 Sales Transactions Log</h3>
    </div>

    <form method="GET" class="filter-bar">
        <div class="filter-group">
            <label for="from_date">From Date</label>
            <input type="date" id="from_date" name="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
        </div>

        <div class="filter-group">
            <label for="to_date">To Date</label>
            <input type="date" id="to_date" name="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
        </div>

        <div class="filter-group">
            <label for="customer_id">Customer</label>
            <select id="customer_id" name="customer_id">
                <option value="">-- All Customers --</option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?php echo $c["customer_id"]; ?>" <?php echo ($customer_id === (int)$c["customer_id"]) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c["name"]); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-sm">Filter</button>
        <?php if (!empty($from_date) || !empty($to_date) || $customer_id > 0): ?>
            <a href="sales.php" class="btn btn-sm btn-secondary">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th>Total Invoiced</th>
                    <th>Amount Paid</th>
                    <th>Balance Due</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;">No sales records found matching the filter criteria.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales as $s): 
                        $due = $s["total_revenue"] - $s["total_paid"];
                    ?>
                        <tr>
                            <td data-label="Invoice"><strong>#<?php echo $s["sale_id"]; ?></strong></td>
                            <td data-label="Date"><?php echo htmlspecialchars($s["sale_date"]); ?></td>
                            <td data-label="Customer"><?php echo htmlspecialchars($s["customer_name"] ?? "Walk-in"); ?></td>
                            <td data-label="Items Count"><?php echo $s["items_count"]; ?></td>
                            <td data-label="Invoiced">$<?php echo number_format($s["total_revenue"], 2); ?></td>
                            <td data-label="Amount Paid">$<?php echo number_format($s["total_paid"], 2); ?></td>
                            <td data-label="Balance Due"><strong>$<?php echo number_format($due, 2); ?></strong></td>
                            <td data-label="Status">
                                <?php if ($due <= 0.001): ?>
                                    <span class="badge badge-success">Paid</span>
                                <?php elseif ($s["total_paid"] > 0): ?>
                                    <span class="badge badge-warning">Partial</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Unpaid</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Action">
                                <a href="../sales/view.php?id=<?php echo $s["sale_id"]; ?>" class="btn btn-sm btn-secondary">View Invoice</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td data-label="Total Invoiced" colspan="4" style="text-align: right;"><strong>Totals:</strong></td>
                    <td data-label="Total Invoiced"><strong>$<?php echo number_format($total_period_sales, 2); ?></strong></td>
                    <td data-label="Total Paid"><strong>$<?php echo number_format($total_period_paid, 2); ?></strong></td>
                    <td data-label="Total Due" style="color: var(--danger);"><strong>$<?php echo number_format($total_period_due, 2); ?></strong></td>
                    <td data-label="" colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
