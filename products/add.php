<?php
require "../includes/auth_check.php";
require "../config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $unit = trim($_POST["unit"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if ($name === "" || $unit === "") {
        $error = "Product name and unit are required.";
    } else {
        try {
            $sql = "INSERT INTO products (name, unit, description) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$name, $unit, $description]);

            header("Location: index.php?msg=added");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to add product. Product name may already exist.";
        }
    }
}

$page_title = "Add Product";
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2>Add New Product</h2>
        <a href="index.php" class="btn btn-secondary">Back to Products</a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="name">Product Name *</label>
            <input type="text" id="name" name="name" placeholder="e.g. Flour, Biscuit, Coca-Cola" required autofocus>
        </div>

        <div class="form-group">
            <label for="unit">Unit of Measure *</label>
            <input type="text" id="unit" name="unit" placeholder="e.g. piece, kg, bottle, box" required>
        </div>

        <div class="form-group">
            <label for="description">Description</label>
            <textarea id="description" name="description" placeholder="Optional notes or details"></textarea>
        </div>

        <button type="submit" class="btn btn-success">Save Product</button>
    </form>
</div>

<?php require "../includes/footer.php"; ?>