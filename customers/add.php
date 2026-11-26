<?php
require "../includes/auth_check.php";
require "../config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");

    if ($name === "") {
        $error = $lang['err_customer_name_required'];
    } else {
        try {
            $sql = "INSERT INTO customers (name, phone, address) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$name, $phone, $address]);

            header("Location: index.php?msg=added");
            exit;
        } catch (PDOException $e) {
            $error = sprintf($lang['err_customer_add_failed'], $e->getMessage());
        }
    }
}

$page_title = $lang['add_customer'];
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2><?php echo $lang['add_new_customer']; ?></h2>
        <a href="index.php" class="btn btn-secondary"><?php echo $lang['back_to_customers']; ?></a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="name"><?php echo $lang['customer_name']; ?> *</label>
            <input type="text" id="name" name="name" placeholder="<?php echo htmlspecialchars($lang['full_name_or_company']); ?>" required autofocus>
        </div>

        <div class="form-group">
            <label for="phone"><?php echo $lang['phone_number']; ?></label>
            <input type="text" id="phone" name="phone" placeholder="<?php echo htmlspecialchars($lang['phone_placeholder']); ?>">
        </div>

        <div class="form-group">
            <label for="address"><?php echo $lang['address_location']; ?></label>
            <input type="text" id="address" name="address" placeholder="<?php echo htmlspecialchars($lang['address_placeholder']); ?>">
        </div>

        <button type="submit" class="btn btn-success"><?php echo $lang['save_customer']; ?></button>
    </form>
</div>

<?php require "../includes/footer.php"; ?>