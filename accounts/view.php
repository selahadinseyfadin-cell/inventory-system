<?php
require "../includes/auth_check.php";
require "../config/database.php";

$account_id = (int)($_GET["id"] ?? 0);
if (!$account_id) {
    header("Location: index.php");
    exit;
}

// Fetch account details
$stmt = $conn->prepare("SELECT * FROM accounts WHERE account_id = ?");
$stmt->execute([$account_id]);
$account = $stmt->fetch();

if (!$account) {
    die("Account not found.");
}

$from_date = trim($_GET["from_date"] ?? "");
$to_date = trim($_GET["to_date"] ?? "");

// Calculate overall summary (all time)
$stmt_summary = $conn->prepare("SELECT 
    COALESCE(SUM(CASE WHEN transaction_type = 'IN' THEN amount ELSE 0 END), 0) AS total_in,
    COALESCE(SUM(CASE WHEN transaction_type = 'OUT' THEN amount ELSE 0 END), 0) AS total_out
    FROM account_transactions WHERE account_id = ?");
$stmt_summary->execute([$account_id]);
$summary = $stmt_summary->fetch();

$total_in_all = (float)$summary["total_in"];
$total_out_all = (float)$summary["total_out"];
$current_balance = (float)$account["opening_balance"] + $total_in_all - $total_out_all;

// Fetch all transactions chronologically to compute running balance
$sql_tx = "SELECT * FROM account_transactions WHERE account_id = ? ORDER BY transaction_date ASC, transaction_id ASC";
$stmt_tx = $conn->prepare($sql_tx);
$stmt_tx->execute([$account_id]);
$all_transactions = $stmt_tx->fetchAll();

// Compute running balance for each transaction
$running = (float)$account["opening_balance"];
$processed_tx = [];
foreach ($all_transactions as $tx) {
    if ($tx["transaction_type"] === "IN") {
        $running += (float)$tx["amount"];
    } else {
        $running -= (float)$tx["amount"];
    }
    $tx["running_balance"] = $running;
    $processed_tx[] = $tx;
}

// Filter displayed transactions if date filter provided
$displayed_tx = [];
foreach ($processed_tx as $tx) {
    if (!empty($from_date) && $tx["transaction_date"] < $from_date) {
        continue;
    }
    if (!empty($to_date) && $tx["transaction_date"] > $to_date) {
        continue;
    }
    $displayed_tx[] = $tx;
}

// Order displayed transactions newest first for easier viewing
$displayed_tx = array_reverse($displayed_tx);

$page_title = $account["person_name"] . " - " . $account["account_name"] . " Statement";
require "../includes/header.php";
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Current Balance</h4>
            <div class="stat-icon green">💰</div>
        </div>
        <div>
            <div class="stat-value" style="color: <?php echo $current_balance >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                $<?php echo number_format($current_balance, 2); ?>
            </div>
            <div class="stat-desc">Opening ($<?php echo number_format($account["opening_balance"], 2); ?>) + IN - OUT</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Total Inflows (IN)</h4>
            <div class="stat-icon blue">📥</div>
        </div>
        <div>
            <div class="stat-value" style="color: var(--success);">
                +$<?php echo number_format($total_in_all, 2); ?>
            </div>
            <div class="stat-desc">Customer payments received</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Total Outflows (OUT)</h4>
            <div class="stat-icon red">📤</div>
        </div>
        <div>
            <div class="stat-value" style="color: var(--danger);">
                -$<?php echo number_format($total_out_all, 2); ?>
            </div>
            <div class="stat-desc">Expenses paid from account</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Opening Balance</h4>
            <div class="stat-icon amber">🏦</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($account["opening_balance"], 2); ?></div>
            <div class="stat-desc">Initial starting balance</div>
        </div>
    </div>
</div>

<div class="card">
    <div class="header-actions">
        <div>
            <h2>Statement: <?php echo htmlspecialchars($account["person_name"]); ?> — <?php echo htmlspecialchars($account["account_name"]); ?></h2>
            <?php if (!empty($account["account_number"])): ?>
                <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0.15rem;">
                    <strong>Account No:</strong> <?php echo htmlspecialchars($account["account_number"]); ?>
                </p>
            <?php endif; ?>
        </div>
        <div>
            <a href="../payments/add.php" class="btn btn-sm btn-success">+ Record Payment</a>
            <a href="../expenses/add.php?account_id=<?php echo $account["account_id"]; ?>" class="btn btn-sm btn-warning">- Record Expense</a>
            <a href="index.php" class="btn btn-sm btn-secondary">All Accounts</a>
        </div>
    </div>

    <form method="GET" class="filter-bar">
        <input type="hidden" name="id" value="<?php echo $account_id; ?>">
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
            <a href="view.php?id=<?php echo $account_id; ?>" class="btn btn-sm btn-secondary">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Tx #</th>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Description</th>
                    <th>Amount</th>
                    <th>Balance After</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($displayed_tx)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;">
                            No transactions recorded for this period.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($displayed_tx as $tx): ?>
                        <tr>
                            <td data-label="Tx #">#<?php echo $tx["transaction_id"]; ?></td>
                            <td data-label="Date"><?php echo htmlspecialchars($tx["transaction_date"]); ?></td>
                            <td data-label="Type">
                                <?php if ($tx["transaction_type"] === 'IN'): ?>
                                    <span class="badge badge-success">IN (Received)</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">OUT (Spent)</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Description"><?php echo htmlspecialchars($tx["description"] ?? '-'); ?></td>
                            <td data-label="Amount" style="font-weight: 600; color: <?php echo $tx["transaction_type"] === 'IN' ? 'var(--success)' : 'var(--danger)'; ?>;">
                                <?php echo $tx["transaction_type"] === 'IN' ? '+' : '-'; ?>$<?php echo number_format($tx["amount"], 2); ?>
                            </td>
                            <td data-label="Balance After" style="font-weight: 600;">
                                $<?php echo number_format($tx["running_balance"], 2); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
