<?php
require "../includes/auth_check.php";
require "../config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $person_name = trim($_POST["person_name"] ?? "");
    $account_name = trim($_POST["account_name"] ?? "");
    $account_number = trim($_POST["account_number"] ?? "");
    $opening_balance = isset($_POST["opening_balance"]) && $_POST["opening_balance"] !== '' ? (float)$_POST["opening_balance"] : 0.00;

    if ($person_name === "" || $account_name === "") {
        $error = $lang['err_account_name_required'];
    } elseif ($opening_balance < 0) {
        $error = $lang['err_opening_balance_negative'];
    } else {
        try {
            $sql = "INSERT INTO accounts (person_name, account_name, account_number, opening_balance) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$person_name, $account_name, $account_number ?: null, $opening_balance]);

            header("Location: index.php?msg=added");
            exit;
        } catch (Exception $e) {
            $error = sprintf($lang['err_account_create_failed'], $e->getMessage());
        }
    }
}

$page_title = $lang['add_new_account'];
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2><?php echo $lang['add_new_account']; ?></h2>
        <a href="index.php" class="btn btn-secondary"><?php echo $lang['back_to_accounts']; ?></a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="person_name"><?php echo $lang['account_holder']; ?> *</label>
            <input type="text" name="person_name" id="person_name" placeholder="<?php echo htmlspecialchars($lang['account_holder_placeholder']); ?>" value="<?php echo htmlspecialchars($_POST["person_name"] ?? ''); ?>" required autofocus>
        </div>

        <div class="form-group">
            <label for="account_name"><?php echo $lang['account_name']; ?> *</label>
            <input type="text" name="account_name" id="account_name" placeholder="<?php echo htmlspecialchars($lang['account_name_placeholder']); ?>" value="<?php echo htmlspecialchars($_POST["account_name"] ?? ''); ?>" required>
        </div>

        <div class="form-group">
            <label for="account_number"><?php echo $lang['account_number']; ?></label>
            <input type="text" name="account_number" id="account_number" placeholder="<?php echo htmlspecialchars($lang['account_number_placeholder']); ?>" value="<?php echo htmlspecialchars($_POST["account_number"] ?? ''); ?>">
        </div>

        <div class="form-group">
            <label for="opening_balance"><?php echo $lang['opening_balance']; ?> ($)</label>
            <input type="number" step="0.01" min="0" name="opening_balance" id="opening_balance" placeholder="0.00" value="<?php echo htmlspecialchars($_POST["opening_balance"] ?? '0.00'); ?>" required>
            <small style="color: var(--text-muted); display: block; margin-top: 0.25rem;">
                <?php echo $lang['opening_balance_help']; ?>
            </small>
        </div>

        <button type="submit" class="btn btn-success" style="width: 100%; margin-top: 0.5rem; font-size: 1rem; padding: 0.75rem;">
            <?php echo $lang['save_account']; ?>
        </button>
    </form>
</div>

<?php require "../includes/footer.php"; ?>
