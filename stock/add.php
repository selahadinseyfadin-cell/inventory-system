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
        $error = "Please provide valid product, quantity (>0), purchase price, and date.";
    } else {
        try {
            $sql = "INSERT INTO stock_batches (product_id, quantity, purchase_price, stock_date) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$product_id, $quantity, $purchase_price, $stock_date]);

            header("Location: index.php?msg=added");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to record stock: " . $e->getMessage();
        }
    }
}

$page_title = "Add Stock";
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2>Record Stock Purchase</h2>
        <a href="index.php" class="btn btn-secondary">Back to Stock</a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (empty($products)): ?>
        <div class="alert alert-warning">
            No products found. Please <a href="../products/add.php">create a product</a> first before adding stock.
        </div>
    <?php else: ?>
        <form method="POST">
            <div class="form-group">
                <label for="product_id">Product *</label>
                <select name="product_id" id="product_id" required>
                    <option value="">Select product</option>
                    <?php foreach ($products as $product): ?>
                        <option value="<?php echo $product["product_id"]; ?>">
                            <?php echo htmlspecialchars($product["name"]) . " (" . htmlspecialchars($product["unit"]) . ")"; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="quantity">Quantity Purchased *</label>
                <input type="number" step="0.01" min="0.01" id="quantity" name="quantity" placeholder="Quantity" required>
            </div>

            <div class="form-group">
                <label for="purchase_price">Unit Purchase Price ($) *</label>
                <input type="number" step="0.01" min="0" id="purchase_price" name="purchase_price" placeholder="Unit cost" required>
            </div>

            <div class="form-group">
                <label for="stock_date">Purchase Date *</label>
                <input type="date" id="stock_date" name="stock_date" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <button type="submit" class="btn btn-success">Save Stock Purchase</button>
        </form>
    <?php endif; ?>
</div>

<?php require "../includes/footer.php"; ?>