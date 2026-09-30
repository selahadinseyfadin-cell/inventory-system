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
        $error = "Person Name and Account Name (e.g., CBE, Telebirr) are required.";
    } elseif ($opening_balance < 0) {
        $error = "Opening balance cannot be negative.";
    } else {
        try {
            $sql = "INSERT INTO accounts (person_name, account_name, account_number, opening_balance) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$person_name, $account_name, $account_number ?: null, $opening_balance]);

            header("Location: index.php?msg=added");
            exit;
        } catch (Exception $e) {
            $error = "Failed to create account: " . $e->getMessage();
        }
    }
}

$page_title = "Add New Account";
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2>Add New Money Account</h2>
        <a href="index.php" class="btn btn-secondary">Back to Accounts</a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="person_name">Account Holder / Person Name *</label>
            <input type="text" name="person_name" id="person_name" placeholder="e.g. Abubaker, Jemal" value="<?php echo htmlspecialchars($_POST["person_name"] ?? ''); ?>" required autofocus>
        </div>

        <div class="form-group">
            <label for="account_name">Account / Channel Name *</label>
            <input type="text" name="account_name" id="account_name" placeholder="e.g. CBE, Telebirr, Awash, Cash" value="<?php echo htmlspecialchars($_POST["account_name"] ?? ''); ?>" required>
        </div>

        <div class="form-group">
            <label for="account_number">Account Number (Optional)</label>
            <input type="text" name="account_number" id="account_number" placeholder="e.g. 1000123456789" value="<?php echo htmlspecialchars($_POST["account_number"] ?? ''); ?>">
        </div>

        <div class="form-group">
            <label for="opening_balance">Opening / Starting Balance ($)</label>
            <input type="number" step="0.01" min="0" name="opening_balance" id="opening_balance" placeholder="0.00" value="<?php echo htmlspecialchars($_POST["opening_balance"] ?? '0.00'); ?>" required>
            <small style="color: var(--text-muted); display: block; margin-top: 0.25rem;">
                Starting balance on initial setup. Does not generate a synthetic transaction.
            </small>
        </div>

        <button type="submit" class="btn btn-success" style="width: 100%; margin-top: 0.5rem; font-size: 1rem; padding: 0.75rem;">
            Save Account
        </button>
    </form>
</div>

<?php require "../includes/footer.php"; ?>
