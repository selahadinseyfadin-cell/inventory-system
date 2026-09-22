<?php
require "../includes/auth_check.php";
require "../config/database.php";

$product_id = $_GET["id"] ?? null;
if (!$product_id) {
    header("Location: index.php");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM products WHERE product_id = ?");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if (!$product) {
    die("Product not found.");
}

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $unit = trim($_POST["unit"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if ($name === "" || $unit === "") {
        $error = "Name and Unit are required.";
    } else {
        try {
            $sql = "UPDATE products SET name = ?, unit = ?, description = ? WHERE product_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$name, $unit, $description, $product_id]);

            header("Location: index.php?msg=updated");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to update product. Name may already exist.";
        }
    }
}

$page_title = "Edit Product";
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2>Edit Product</h2>
        <a href="index.php" class="btn btn-secondary">Back to Products</a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="name">Product Name *</label>
            <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($product["name"]); ?>" required>
        </div>

        <div class="form-group">
            <label for="unit">Unit of Measure (e.g. piece, kg, bottle, box) *</label>
            <input type="text" id="unit" name="unit" value="<?php echo htmlspecialchars($product["unit"]); ?>" required>
        </div>

        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description"><?php echo htmlspecialchars($product["description"] ?? ""); ?></textarea>
        </div>

        <button type="submit" class="btn">Update Product</button>
    </form>
</div>

<?php require "../includes/footer.php"; ?>
