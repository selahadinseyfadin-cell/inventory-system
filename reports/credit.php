<?php
require "../includes/auth_check.php";
require "../config/database.php";

$show_debt_only = isset($_GET["debt_only"]) ? (int)$_GET["debt_only"] : 0;

$sql = "SELECT 
            c.customer_id,
            c.name,
            c.phone,
            c.address,
            COALESCE((
                SELECT SUM(si.quantity * si.selling_price)
                FROM sales s
                JOIN sale_items si ON s.sale_id = si.sale_id
                WHERE s.customer_id = c.customer_id
            ), 0) AS total_invoiced,
            COALESCE((
                SELECT SUM(pa.amount)
                FROM payment_allocations pa
                WHERE pa.sale_id = s.sale_id
                WHERE s.customer_id = c.customer_id
            ), 0) AS total_paid
        FROM customers c
        ORDER BY c.name ASC";

// Note: Ensure the subquery is correct
$sql = "SELECT 
            c.customer_id,
            c.name,
            c.phone,
            c.address,
            COALESCE((
                SELECT SUM(si.quantity * si.selling_price)
                FROM sales s
                JOIN sale_items si ON s.sale_id = si.sale_id
                WHERE s.customer_id = c.customer_id
            ), 0) AS total_invoiced,
            COALESCE((
                SELECT SUM(pa.amount)
                FROM sales s
                JOIN payment_allocations pa ON s.sale_id = pa.sale_id
                WHERE s.customer_id = c.customer_id
            ), 0) AS total_paid
        FROM customers c
        ORDER BY c.name ASC";

$stmt = $conn->prepare($sql);
$stmt->execute();
$customers = $stmt->fetchAll();

$report_data = [];
$total_invoiced_all = 0;
$total_paid_all = 0;
$total_debt_all = 0;

foreach ($customers as $c) {
    $debt = $c["total_invoiced"] - $c["total_paid"];
    if ($show_debt_only && $debt <= 0.001) {
        continue;
    }
    $report_data[] = [
        "customer_id" => $c["customer_id"],
        "name" => $c["name"],
        "phone" => $c["phone"],
        "address" => $c["address"],
        "total_invoiced" => $c["total_invoiced"],
        "total_paid" => $c["total_paid"],
        "debt" => $debt
    ];
    $total_invoiced_all += $c["total_invoiced"];
    $total_paid_all += $c["total_paid"];
    $total_debt_all += $debt;
}

$page_title = $lang['customer_debt'];
require "../includes/header.php";
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['total_invoiced']; ?></h4>
            <div class="stat-icon blue">📋</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_invoiced_all, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['total_invoiced']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['total_paid']; ?></h4>
            <div class="stat-icon green">💵</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_paid_all, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['payments_received_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['unpaid_receivables']; ?></h4>
            <div class="stat-icon red">⚠️</div>
        </div>
        <div>
            <div class="stat-value" style="color: var(--danger);">$<?php echo number_format($total_debt_all, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['customer_balances_due_desc']; ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="header-actions">
        <h2><?php echo $lang['customer_debt_receivables']; ?></h2>
        <div>
            <?php if ($show_debt_only): ?>
                <a href="credit.php" class="btn btn-sm btn-secondary"><?php echo $lang['show_all_customers']; ?></a>
            <?php else: ?>
                <a href="credit.php?debt_only=1" class="btn btn-sm btn-warning"><?php echo $lang['show_only_debtors']; ?></a>
            <?php endif; ?>
            <a href="../payments/add.php" class="btn btn-sm btn-success">+ <?php echo $lang['receive_payment']; ?></a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th><?php echo $lang['customer_name']; ?></th>
                    <th><?php echo $lang['phone']; ?></th>
                    <th><?php echo $lang['address']; ?></th>
                    <th><?php echo $lang['total_invoiced']; ?></th>
                    <th><?php echo $lang['total_paid']; ?></th>
                    <th><?php echo $lang['debt_balance']; ?></th>
                    <th><?php echo $lang['status']; ?></th>
                    <th><?php echo $lang['action']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($report_data)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;"><?php echo $lang['no_customers_filter']; ?></td>
                    </tr>
                <?php else: ?>
                <?php foreach ($report_data as $row): ?>
                    <tr>
                        <td data-label="<?php echo htmlspecialchars($lang['customer']); ?>">
                            <a href="../customers/view.php?id=<?php echo $row["customer_id"]; ?>" style="font-weight: 600; color: var(--primary);">
                                <?php echo htmlspecialchars($row["name"]); ?>
                            </a>
                        </td>
                        <td data-label="<?php echo htmlspecialchars($lang['phone']); ?>"><?php echo htmlspecialchars($row["phone"] ?? '-'); ?></td>
                        <td data-label="<?php echo htmlspecialchars($lang['address']); ?>"><?php echo htmlspecialchars($row["address"] ?? '-'); ?></td>
                        <td data-label="<?php echo htmlspecialchars($lang['total_invoiced']); ?>">$<?php echo number_format($row["total_invoiced"], 2); ?></td>
                        <td data-label="<?php echo htmlspecialchars($lang['total_paid']); ?>">$<?php echo number_format($row["total_paid"], 2); ?></td>
                        <td data-label="<?php echo htmlspecialchars($lang['debt_balance']); ?>" style="font-weight: bold; color: <?php echo $row["debt"] > 0 ? 'var(--danger)' : 'var(--success)'; ?>;">
                            $<?php echo number_format($row["debt"], 2); ?>
                        </td>
                        <td data-label="<?php echo htmlspecialchars($lang['status']); ?>">
                            <?php if ($row["debt"] > 0.001): ?>
                                <span class="badge badge-danger"><?php echo $lang['badge_has_debt']; ?></span>
                            <?php else: ?>
                                <span class="badge badge-success"><?php echo $lang['badge_clear']; ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="<?php echo htmlspecialchars($lang['action']); ?>">
                            <a href="../payments/add.php?customer_id=<?php echo $row["customer_id"]; ?>" class="btn btn-sm btn-success"><?php echo $lang['pay']; ?></a>
                            <a href="../customers/view.php?id=<?php echo $row["customer_id"]; ?>" class="btn btn-sm btn-secondary"><?php echo $lang['ledger']; ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td data-label="<?php echo htmlspecialchars($lang['totals']); ?>" colspan="3" style="text-align: right;"><strong><?php echo $lang['totals']; ?>:</strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['total_invoiced']); ?>"><strong>$<?php echo number_format($total_invoiced_all, 2); ?></strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['total_paid']); ?>"><strong>$<?php echo number_format($total_paid_all, 2); ?></strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['outstanding_debt']); ?>" style="color: var(--danger);">
                        <strong>$<?php echo number_format($total_debt_all, 2); ?></strong>
                    </td>
                    <td data-label="" colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
