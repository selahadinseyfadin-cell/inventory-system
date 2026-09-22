<?php
require "../includes/auth_check.php";
require "../config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");

    if ($name === "") {
        $error = "Customer name is required.";
    } else {
        try {
            $sql = "INSERT INTO customers (name, phone, address) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$name, $phone, $address]);

            header("Location: index.php?msg=added");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to add customer: " . $e->getMessage();
        }
    }
}

$page_title = "Add Customer";
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2>Add New Customer</h2>
        <a href="index.php" class="btn btn-secondary">Back to Customers</a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="name">Customer Name *</label>
            <input type="text" id="name" name="name" placeholder="Full name or company" required autofocus>
        </div>

        <div class="form-group">
            <label for="phone">Phone Number</label>
            <input type="text" id="phone" name="phone" placeholder="e.g. 0912345678">
        </div>

        <div class="form-group">
            <label for="address">Address / Location</label>
            <input type="text" id="address" name="address" placeholder="e.g. Addis Ababa">
        </div>

        <button type="submit" class="btn btn-success">Save Customer</button>
    </form>
</div>

<?php require "../includes/footer.php"; ?>