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

// 5. Account Balances & Total Money in Accounts
$sql_accounts = "SELECT 
                    a.account_id,
                    a.person_name,
                    a.account_name,
                    a.account_number,
                    a.opening_balance,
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
$dashboard_accounts = $conn->query($sql_accounts)->fetchAll();

$total_funds = 0;
foreach ($dashboard_accounts as $acc) {
    $total_funds += (float)$acc["current_balance"];
}

$page_title = $lang['dashboard'];
require "../includes/header.php";
?>

<!-- Clean Modern Header & Quick Action Banner -->
<div class="action-banner">
    <div class="action-banner-text">
        <h2>👋 <?php echo htmlspecialchars(__("welcome_user", $_SESSION["username"])); ?></h2>
        <p><?php echo htmlspecialchars($lang['dashboard_subtitle']); ?></p>
    </div>
    <div class="action-banner-buttons">
        <a href="../sales/create.php" class="btn btn-primary-action">
            <span>+</span> <?php echo $lang['record_sale']; ?>
        </a>
        <a href="../payments/add.php" class="btn btn-sub-action">
            <span>+</span> <?php echo $lang['receive_payment']; ?>
        </a>
        <a href="../expenses/add.php" class="btn btn-sub-action">
            <span>-</span> <?php echo $lang['record_expense']; ?>
        </a>
        <a href="../stock/add.php" class="btn btn-sub-action">
            <span>+</span> <?php echo $lang['add_stock']; ?>
        </a>
    </div>
</div>

<!-- Core Inventory & Finance Metrics Grid -->
<div class="stats-grid">
    <!-- Available Account Funds -->
    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['available_funds']; ?></h4>
            <div class="stat-icon green">💵</div>
        </div>
        <div>
            <div class="stat-value" style="color: <?php echo $total_funds >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                $<?php echo number_format($total_funds, 2); ?>
            </div>
            <div class="stat-desc"><?php echo $lang['combined_money_desc']; ?></div>
        </div>
    </div>

    <!-- Total Sales Activity -->
    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['sales_invoiced']; ?></h4>
            <div class="stat-icon blue">💳</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_sales_revenue, 2); ?></div>
            <div class="stat-desc"><?php echo htmlspecialchars(__("sales_logged_desc", number_format($total_sales_count))); ?></div>
        </div>
    </div>

    <!-- Units in Stock -->
    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['units_in_stock']; ?></h4>
            <div class="stat-icon blue">📊</div>
        </div>
        <div>
            <div class="stat-value"><?php echo number_format($total_units_stock, 1); ?></div>
            <div class="stat-desc"><?php echo htmlspecialchars(__("catalog_products_desc", number_format($total_products))); ?></div>
        </div>
    </div>

    <!-- Stock Alerts -->
    <div class="stat-card">
        <div class="stat-card-top">
            <h4><?php echo $lang['stock_warnings']; ?></h4>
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
                    <?php echo $lang['all_stock_healthy']; ?>
                <?php else: ?>
                    <?php echo htmlspecialchars(__("stock_alert_summary", $out_of_stock_count, $low_stock_count)); ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Money Holding Accounts Overview Card -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">🏦 <?php echo $lang['money_accounts_live']; ?></h3>
        <div>
            <a href="../accounts/add.php" class="btn btn-sm btn-success">+ <?php echo $lang['add_account']; ?></a>
            <a href="../accounts/index.php" class="btn btn-sm btn-secondary"><?php echo $lang['all_accounts']; ?></a>
        </div>
    </div>
    
    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th><?php echo $lang['account_holder']; ?></th>
                    <th><?php echo $lang['account_channel']; ?></th>
                    <th><?php echo $lang['opening_balance']; ?></th>
                    <th><?php echo $lang['total_in']; ?></th>
                    <th><?php echo $lang['total_out']; ?></th>
                    <th><?php echo $lang['current_balance']; ?></th>
                    <th><?php echo $lang['action']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($dashboard_accounts)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;">
                            <?php echo $lang['no_accounts_dashboard']; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($dashboard_accounts as $acc): ?>
                        <tr>
                            <td data-label="<?php echo htmlspecialchars($lang['account_holder']); ?>">
                                <strong><?php echo htmlspecialchars($acc["person_name"]); ?></strong>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['account_channel']); ?>">
                                <?php echo htmlspecialchars($acc["account_name"]); ?>
                                <?php if (!empty($acc["account_number"])): ?>
                                    <span style="color: var(--text-muted); font-size: 0.82rem;">(<?php echo htmlspecialchars($acc["account_number"]); ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['opening_balance']); ?>">$<?php echo number_format($acc["opening_balance"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['total_in']); ?>" style="color: var(--success); font-weight: 600;">+$<?php echo number_format($acc["total_in"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['total_out']); ?>" style="color: var(--danger); font-weight: 600;">-$<?php echo number_format($acc["total_out"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['current_balance']); ?>" style="font-size: 1.05rem; font-weight: bold; color: <?php echo $acc["current_balance"] >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                                $<?php echo number_format($acc["current_balance"], 2); ?>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['action']); ?>">
                                <a href="../accounts/view.php?id=<?php echo $acc["account_id"]; ?>" class="btn btn-sm btn-secondary"><?php echo $lang['statement']; ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Main Activity & Alerts Grid -->
<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;" class="two-col-grid">
    <!-- Stock Alerts Widget -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">⚠️ <?php echo $lang['stock_alerts_restock']; ?></h3>
            <a href="../reports/stock.php" class="btn btn-sm btn-secondary"><?php echo $lang['stock_report']; ?></a>
        </div>
        
        <div class="table-responsive">
            <table class="data-table responsive-cards">
                <thead>
                    <tr>
                        <th><?php echo $lang['product']; ?></th>
                        <th><?php echo $lang['available']; ?></th>
                        <th><?php echo $lang['status']; ?></th>
                        <th><?php echo $lang['action']; ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($low_stock_items)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; color: var(--success); padding: 1.5rem 0;">
                                <strong><?php echo $lang['all_stock_healthy_msg']; ?></strong>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach (array_slice($low_stock_items, 0, 6) as $item): ?>
                            <tr>
                                <td data-label="<?php echo htmlspecialchars($lang['product']); ?>"><strong><?php echo htmlspecialchars($item["name"]); ?></strong></td>
                                <td data-label="<?php echo htmlspecialchars($lang['available']); ?>"><?php echo number_format($item["current_stock"], 2) . ' ' . htmlspecialchars($item["unit"]); ?></td>
                                <td data-label="<?php echo htmlspecialchars($lang['status']); ?>">
                                    <?php if ($item["current_stock"] <= 0): ?>
                                        <span class="badge badge-danger"><?php echo $lang['badge_out_of_stock']; ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-warning"><?php echo $lang['badge_low_stock']; ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?php echo htmlspecialchars($lang['action']); ?>">
                                    <a href="../stock/add.php" class="btn btn-sm btn-success">+ <?php echo $lang['restock']; ?></a>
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
            <h3 class="card-title">🕒 <?php echo $lang['recent_sales']; ?></h3>
            <a href="../sales/index.php" class="btn btn-sm btn-secondary"><?php echo $lang['all_sales']; ?></a>
        </div>
        
        <div class="table-responsive">
            <table class="data-table responsive-cards">
                <thead>
                    <tr>
                        <th><?php echo $lang['invoice']; ?></th>
                        <th><?php echo $lang['date']; ?></th>
                        <th><?php echo $lang['customer']; ?></th>
                        <th><?php echo $lang['total']; ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recent_sales)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;">
                                <?php echo $lang['no_sales_dashboard']; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_sales as $s): ?>
                            <tr>
                                <td data-label="<?php echo htmlspecialchars($lang['invoice']); ?>"><strong>#<?php echo $s["sale_id"]; ?></strong></td>
                                <td data-label="<?php echo htmlspecialchars($lang['date']); ?>"><?php echo htmlspecialchars($s["sale_date"]); ?></td>
                                <td data-label="<?php echo htmlspecialchars($lang['customer']); ?>"><?php echo htmlspecialchars($s["customer_name"] ?? $lang['walkin']); ?></td>
                                <td data-label="<?php echo htmlspecialchars($lang['total']); ?>"><strong>$<?php echo number_format($s["total_revenue"], 2); ?></strong></td>
                                <td data-label="<?php echo htmlspecialchars($lang['action']); ?>">
                                    <a href="../sales/view.php?id=<?php echo $s["sale_id"]; ?>" class="btn btn-sm btn-secondary"><?php echo $lang['view']; ?></a>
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
    <a href="../accounts/index.php" class="shortcut-card">
        <div class="shortcut-icon">🏦</div>
        <div class="shortcut-text">
            <h5><?php echo $lang['money_accounts']; ?></h5>
            <p><?php echo $lang['money_accounts_desc']; ?></p>
        </div>
    </a>

    <a href="../expenses/index.php" class="shortcut-card">
        <div class="shortcut-icon">💸</div>
        <div class="shortcut-text">
            <h5><?php echo $lang['business_expenses']; ?></h5>
            <p><?php echo $lang['business_expenses_desc']; ?></p>
        </div>
    </a>

    <a href="../reports/credit.php" class="shortcut-card">
        <div class="shortcut-icon">👥</div>
        <div class="shortcut-text">
            <h5><?php echo $lang['customer_receivables']; ?></h5>
            <p><?php echo $lang['customer_receivables_desc']; ?></p>
        </div>
    </a>

    <a href="../reports/profit.php" class="shortcut-card">
        <div class="shortcut-icon">📈</div>
        <div class="shortcut-text">
            <h5><?php echo $lang['profit_and_loss']; ?></h5>
            <p><?php echo $lang['profit_and_loss_desc']; ?></p>
        </div>
    </a>
</div>

<?php require "../includes/footer.php"; ?>