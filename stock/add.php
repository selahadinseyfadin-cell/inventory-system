<?php
require "../includes/auth_check.php";
require "../config/database.php";

$products = $conn->query("SELECT * FROM products ORDER BY name")->fetchAll();

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $product_id = (int)($_POST["product_id"] ?? 0);
    $quantity = (float)($_POST["quantity"] ?? 0);
    $purchase_price = (float)($_POST["purchase_price"] ?? 0);
    $stock_date = trim($_POST["stock_date"] ?? date("Y-m-d"));

    if ($product_id <= 0 || $quantity <= 0 || $purchase_price < 0 || empty($stock_date)) {
        $error = $lang['err_stock_validation'];
    } else {
        try {
            $sql = "INSERT INTO stock_batches (product_id, quantity, purchase_price, stock_date) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$product_id, $quantity, $purchase_price, $stock_date]);

            header("Location: index.php?msg=added");
            exit;
        } catch (PDOException $e) {
            $error = sprintf($lang['err_stock_add_failed'], $e->getMessage());
        }
    }
}

$page_title = $lang['add_stock'];
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2><?php echo $lang['record_stock_purchase']; ?></h2>
        <a href="index.php" class="btn btn-secondary"><?php echo $lang['back_to_stock']; ?></a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (empty($products)): ?>
        <div class="alert alert-warning">
            <?php echo $lang['err_no_products_create_first']; ?>
        </div>
    <?php else: ?>
        <form method="POST">
            <div class="form-group">
                <label for="product_id"><?php echo $lang['product']; ?> *</label>
                <select name="product_id" id="product_id" required>
                    <option value=""><?php echo $lang['select_product']; ?></option>
                    <?php foreach ($products as $product): ?>
                        <option value="<?php echo $product["product_id"]; ?>">
                            <?php echo htmlspecialchars($product["name"]) . " (" . htmlspecialchars($product["unit"]) . ")"; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="quantity"><?php echo $lang['quantity']; ?> (<?php echo $lang['purchased']; ?>) *</label>
                <input type="number" step="0.01" min="0.01" id="quantity" name="quantity" placeholder="<?php echo htmlspecialchars($lang['quantity']); ?>" required>
            </div>

            <div class="form-group">
                <label for="purchase_price"><?php echo $lang['purchase_price']; ?> ($) *</label>
                <input type="number" step="0.01" min="0" id="purchase_price" name="purchase_price" placeholder="<?php echo htmlspecialchars($lang['unit_cost']); ?>" required>
            </div>

            <div class="form-group">
                <label for="stock_date"><?php echo $lang['date']; ?> *</label>
                <input type="date" id="stock_date" name="stock_date" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <button type="submit" class="btn btn-success"><?php echo $lang['save_stock_purchase']; ?></button>
        </form>
    <?php endif; ?>
</div>

<?php require "../includes/footer.php"; ?>