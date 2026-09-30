<?php
require "../includes/auth_check.php";
require "../config/database.php";

$from_date = trim($_GET["from_date"] ?? "");
$to_date = trim($_GET["to_date"] ?? "");
$account_id = (int)($_GET["account_id"] ?? 0);

$where = [];
$params = [];

if (!empty($from_date)) {
    $where[] = "e.expense_date >= ?";
    $params[] = $from_date;
}
if (!empty($to_date)) {
    $where[] = "e.expense_date <= ?";
    $params[] = $to_date;
}
if ($account_id > 0) {
    $where[] = "e.account_id = ?";
    $params[] = $account_id;
}

$where_clause = !empty($where) ? " WHERE " . implode(" AND ", $where) : "";

$sql = "SELECT 
            e.expense_id,
            e.description,
            e.amount,
            e.expense_date,
            a.account_id,
            a.person_name,
            a.account_name,
            a.account_number
        FROM expenses e
        JOIN accounts a ON e.account_id = a.account_id
        $where_clause
        ORDER BY e.expense_date DESC, e.expense_id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$expenses = $stmt->fetchAll();

$accounts = $conn->query("SELECT * FROM accounts ORDER BY person_name, account_name")->fetchAll();

$total_expense_amount = 0;
foreach ($expenses as $e) {
    $total_expense_amount += (float)$e["amount"];
}

$page_title = "Expenses";
require "../includes/header.php";
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Total Expenses Logged</h4>
            <div class="stat-icon red">💸</div>
        </div>
        <div>
            <div class="stat-value" style="color: var(--danger);">$<?php echo number_format($total_expense_amount, 2); ?></div>
            <div class="stat-desc"><?php echo count($expenses); ?> expense records in selected range</div>
        </div>
    </div>
</div>

<div class="card">
    <div class="header-actions">
        <h2>Operating & Business Expenses</h2>
        <div>
            <a href="add.php" class="btn btn-warning">+ Record New Expense</a>
            <a href="../accounts/index.php" class="btn btn-secondary">Accounts Overview</a>
        </div>
    </div>

    <?php if (isset($_GET["msg"]) && $_GET["msg"] === "added"): ?>
        <div class="alert alert-success">Expense recorded and account debited successfully!</div>
    <?php endif; ?>

    <form method="GET" class="filter-bar">
        <div class="filter-group">
            <label for="account_id">Filter by Account</label>
            <select name="account_id" id="account_id">
                <option value="0">All Accounts</option>
                <?php foreach ($accounts as $a): ?>
                    <option value="<?php echo $a["account_id"]; ?>" <?php echo $account_id === (int)$a["account_id"] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($a["person_name"] . " — " . $a["account_name"]); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-group">
            <label for="from_date">From Date</label>
            <input type="date" id="from_date" name="from_date" value="<?php echo htmlspecialchars($from_date); ?>">
        </div>

        <div class="filter-group">
            <label for="to_date">To Date</label>
            <input type="date" id="to_date" name="to_date" value="<?php echo htmlspecialchars($to_date); ?>">
        </div>

        <button type="submit" class="btn btn-sm">Filter</button>
        <?php if (!empty($from_date) || !empty($to_date) || $account_id > 0): ?>
            <a href="index.php" class="btn btn-sm btn-secondary">Reset</a>
        <?php endif; ?>
    </form>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Expense #</th>
                    <th>Date</th>
                    <th>Paid From Account</th>
                    <th>Description</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($expenses)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;">
                            No expense entries found. <a href="add.php">Record your first expense</a>.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($expenses as $exp): ?>
                        <tr>
                            <td data-label="Expense #">#<?php echo $exp["expense_id"]; ?></td>
                            <td data-label="Date"><?php echo htmlspecialchars($exp["expense_date"]); ?></td>
                            <td data-label="Paid From">
                                <a href="../accounts/view.php?id=<?php echo $exp["account_id"]; ?>" style="font-weight: 600; color: var(--primary);">
                                    <?php echo htmlspecialchars($exp["person_name"] . " — " . $exp["account_name"]); ?>
                                </a>
                            </td>
                            <td data-label="Description"><?php echo htmlspecialchars($exp["description"]); ?></td>
                            <td data-label="Amount" style="font-weight: 600; color: var(--danger);">
                                -$<?php echo number_format($exp["amount"], 2); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td data-label="Total Expenses" colspan="4" style="text-align: right;"><strong>Total Expenses:</strong></td>
                    <td data-label="Total Amount" style="color: var(--danger);">
                        <strong>-$<?php echo number_format($total_expense_amount, 2); ?></strong>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
