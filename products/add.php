<?php
require "../includes/auth_check.php";
require "../config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $unit = trim($_POST["unit"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if ($name === "" || $unit === "") {
        $error = $lang['err_product_required'];
    } else {
        try {
            $sql = "INSERT INTO products (name, unit, description) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$name, $unit, $description]);

            header("Location: index.php?msg=added");
            exit;
        } catch (PDOException $e) {
            $error = $lang['err_product_add_failed'];
        }
    }
}

$page_title = $lang['add_product'];
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2><?php echo $lang['add_new_product']; ?></h2>
        <a href="index.php" class="btn btn-secondary"><?php echo $lang['back_to_products']; ?></a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="name"><?php echo $lang['product_name']; ?> *</label>
            <input type="text" id="name" name="name" placeholder="<?php echo htmlspecialchars($lang['product_placeholder']); ?>" required autofocus>
        </div>

        <div class="form-group">
            <label for="unit"><?php echo $lang['unit_of_measure']; ?> *</label>
            <input type="text" id="unit" name="unit" placeholder="<?php echo htmlspecialchars($lang['unit_placeholder']); ?>" required>
        </div>

        <div class="form-group">
            <label for="description"><?php echo $lang['description']; ?></label>
            <textarea id="description" name="description" placeholder="<?php echo htmlspecialchars($lang['desc_placeholder']); ?>"></textarea>
        </div>

        <button type="submit" class="btn btn-success"><?php echo $lang['save_product']; ?></button>
    </form>
</div>

<?php require "../includes/footer.php"; ?>