<?php
require "../includes/auth_check.php";
require "../config/database.php";

// Fetch all accounts with their aggregated IN and OUT transactions
$sql = "SELECT 
            a.account_id,
            a.person_name,
            a.account_name,
            a.account_number,
            a.opening_balance,
            a.created_at,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'IN' THEN t.amount ELSE 0 END), 0) AS total_in,
            COALESCE(SUM(CASE WHEN t.transaction_type = 'OUT' THEN t.amount ELSE 0 END), 0) AS total_out,
            (a.opening_balance 
             + COALESCE(SUM(CASE WHEN t.transaction_type = 'IN' THEN t.amount ELSE 0 END), 0) 
             - COALESCE(SUM(CASE WHEN t.transaction_type = 'OUT' THEN t.amount ELSE 0 END), 0)
            ) AS current_balance
        FROM accounts a
        LEFT JOIN account_transactions t ON a.account_id = t.account_id
        GROUP BY a.account_id
        ORDER BY a.person_name ASC, a.account_name ASC";

$stmt = $conn->prepare($sql);
$stmt->execute();
$accounts = $stmt->fetchAll();

$total_opening_balance = 0;
$total_in_all = 0;
$total_out_all = 0;
$total_current_balance = 0;

foreach ($accounts as $acc) {
    $total_opening_balance += (float)$acc["opening_balance"];
    $total_in_all += (float)$acc["total_in"];
    $total_out_all += (float)$acc["total_out"];
    $total_current_balance += (float)$acc["current_balance"];
}

$page_title = $lang['accounts'];
require "../includes/header.php";
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['total_available_funds']; ?></h4>
            <div class="stat-icon green">💵</div>
        </div>
        <div>
            <div class="stat-value" style="color: <?php echo $total_current_balance >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                $<?php echo number_format($total_current_balance, 2); ?>
            </div>
            <div class="stat-desc"><?php echo $lang['current_balance_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['total_inflows']; ?></h4>
            <div class="stat-icon blue">📥</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_in_all, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['inflows_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['total_outflows']; ?></h4>
            <div class="stat-icon red">📤</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_out_all, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['outflows_desc']; ?></div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['starting_funds']; ?></h4>
            <div class="stat-icon amber">🏦</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_opening_balance, 2); ?></div>
            <div class="stat-desc"><?php echo $lang['starting_funds_desc']; ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="header-actions">
        <h2><?php echo $lang['money_holding_accounts']; ?></h2>
        <div>
            <a href="add.php" class="btn btn-success">+ <?php echo $lang['add_new_account']; ?></a>
            <a href="../expenses/add.php" class="btn btn-warning">- <?php echo $lang['record_expense']; ?></a>
            <a href="../payments/add.php" class="btn btn-primary">+ <?php echo $lang['receive_payment']; ?></a>
        </div>
    </div>

    <?php if (isset($_GET["msg"]) && $_GET["msg"] === "added"): ?>
        <div class="alert alert-success"><?php echo $lang['msg_account_added']; ?></div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th><?php echo $lang['person_holder']; ?></th>
                    <th><?php echo $lang['account_channel']; ?></th>
                    <th><?php echo $lang['account_number']; ?></th>
                    <th><?php echo $lang['opening_balance']; ?></th>
                    <th><?php echo $lang['total_in']; ?></th>
                    <th><?php echo $lang['total_out']; ?></th>
                    <th><?php echo $lang['current_balance']; ?></th>
                    <th><?php echo $lang['actions']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($accounts)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;">
                            <?php echo $lang['no_accounts_found']; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($accounts as $acc): ?>
                        <tr>
                            <td data-label="<?php echo htmlspecialchars($lang['person_holder']); ?>">
                                <a href="view.php?id=<?php echo $acc["account_id"]; ?>" style="font-weight: 600; color: var(--primary);">
                                    <?php echo htmlspecialchars($acc["person_name"]); ?>
                                </a>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['account_channel']); ?>">
                                <strong><?php echo htmlspecialchars($acc["account_name"]); ?></strong>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['account_number']); ?>"><?php echo htmlspecialchars($acc["account_number"] ?: '-'); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['opening_balance']); ?>">$<?php echo number_format($acc["opening_balance"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['total_in']); ?>" style="color: var(--success); font-weight: 600;">+$<?php echo number_format($acc["total_in"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['total_out']); ?>" style="color: var(--danger); font-weight: 600;">-$<?php echo number_format($acc["total_out"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['current_balance']); ?>" style="font-size: 1.05rem; font-weight: bold; color: <?php echo $acc["current_balance"] >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                                $<?php echo number_format($acc["current_balance"], 2); ?>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['actions']); ?>">
                                <a href="view.php?id=<?php echo $acc["account_id"]; ?>" class="btn btn-sm btn-secondary"><?php echo $lang['statement']; ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td data-label="<?php echo htmlspecialchars($lang['totals']); ?>" colspan="3" style="text-align: right;"><strong><?php echo $lang['totals']; ?>:</strong></td>
                    <td data-label="<?php echo htmlspecialchars($lang['opening_balance']); ?>">$<?php echo number_format($total_opening_balance, 2); ?></td>
                    <td data-label="<?php echo htmlspecialchars($lang['total_in']); ?>" style="color: var(--success);">+$<?php echo number_format($total_in_all, 2); ?></td>
                    <td data-label="<?php echo htmlspecialchars($lang['total_out']); ?>" style="color: var(--danger);">-$<?php echo number_format($total_out_all, 2); ?></td>
                    <td data-label="<?php echo htmlspecialchars($lang['net_balance']); ?>" style="color: <?php echo $total_current_balance >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                        <strong>$<?php echo number_format($total_current_balance, 2); ?></strong>
                    </td>
                    <td data-label=""></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
