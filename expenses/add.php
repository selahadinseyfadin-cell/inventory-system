<?php
require "../includes/auth_check.php";
require "../config/database.php";

$accounts = $conn->query("SELECT * FROM accounts ORDER BY person_name ASC, account_name ASC")->fetchAll();
$selected_account_id = (int)($_GET["account_id"] ?? 0);

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $account_id = (int)($_POST["account_id"] ?? 0);
    $description = trim($_POST["description"] ?? "");
    $amount = (float)($_POST["amount"] ?? 0);
    $expense_date = trim($_POST["expense_date"] ?? date("Y-m-d"));

    if ($account_id <= 0 || empty($description) || $amount <= 0 || empty($expense_date)) {
        $error = $lang['err_expense_validation'];
    } else {
        $conn->beginTransaction();

        try {
            // Verify account exists
            $stmt_chk = $conn->prepare("SELECT * FROM accounts WHERE account_id = ?");
            $stmt_chk->execute([$account_id]);
            $acc = $stmt_chk->fetch();

            if (!$acc) {
                throw new Exception($lang['err_account_not_found']);
            }

            // 1. Insert into expenses
            $sql_exp = "INSERT INTO expenses (account_id, description, amount, expense_date) VALUES (?, ?, ?, ?)";
            $stmt_exp = $conn->prepare($sql_exp);
            $stmt_exp->execute([$account_id, $description, $amount, $expense_date]);
            $expense_id = $conn->lastInsertId();

            // 2. Automatically insert OUT transaction into account_transactions
            $tx_desc = "Expense: " . $description . " (Expense #" . $expense_id . ")";
            $sql_tx = "INSERT INTO account_transactions (account_id, transaction_type, amount, transaction_date, description) VALUES (?, 'OUT', ?, ?, ?)";
            $stmt_tx = $conn->prepare($sql_tx);
            $stmt_tx->execute([$account_id, $amount, $expense_date, $tx_desc]);

            $conn->commit();
            header("Location: index.php?msg=added");
            exit;

        } catch (Exception $e) {
            $conn->rollBack();
            $error = sprintf($lang['err_expense_add_failed'], $e->getMessage());
        }
    }
}

$page_title = $lang['record_expense'];
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2><?php echo $lang['record_expense']; ?></h2>
        <a href="index.php" class="btn btn-secondary"><?php echo $lang['back_to_expenses']; ?></a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (empty($accounts)): ?>
        <div class="alert alert-warning">
            <?php echo $lang['err_no_accounts_for_expense']; ?>
        </div>
    <?php else: ?>
        <form method="POST">
            <div class="form-group">
                <label for="account_id"><?php echo $lang['paid_from_account']; ?> *</label>
                <select name="account_id" id="account_id" required>
                    <option value=""><?php echo $lang['select_account']; ?></option>
                    <?php foreach ($accounts as $acc): ?>
                        <option value="<?php echo $acc["account_id"]; ?>" <?php echo ($selected_account_id === (int)$acc["account_id"]) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($acc["person_name"] . " — " . $acc["account_name"]); ?>
                            <?php if (!empty($acc["account_number"])): ?>
                                (<?php echo htmlspecialchars($acc["account_number"]); ?>)
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="description"><?php echo $lang['expense_purpose']; ?> *</label>
                <input type="text" name="description" id="description" placeholder="<?php echo htmlspecialchars($lang['expense_desc_placeholder']); ?>" value="<?php echo htmlspecialchars($_POST["description"] ?? ''); ?>" required autofocus>
            </div>

            <div class="form-group">
                <label for="amount"><?php echo $lang['amount']; ?> ($) *</label>
                <input type="number" step="0.01" min="0.01" name="amount" id="amount" placeholder="0.00" value="<?php echo htmlspecialchars($_POST["amount"] ?? ''); ?>" required>
            </div>

            <div class="form-group">
                <label for="expense_date"><?php echo $lang['date']; ?> *</label>
                <input type="date" name="expense_date" id="expense_date" value="<?php echo htmlspecialchars($_POST["expense_date"] ?? date('Y-m-d')); ?>" required>
            </div>

            <button type="submit" class="btn btn-warning" style="width: 100%; margin-top: 0.5rem; font-size: 1rem; padding: 0.75rem;">
                <?php echo $lang['save_expense_debit']; ?>
            </button>
        </form>
    <?php endif; ?>
</div>

<?php require "../includes/footer.php"; ?>
