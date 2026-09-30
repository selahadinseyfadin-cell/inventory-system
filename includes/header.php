<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$base_url = '/inventory_system';
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) . ' - Inventory System' : 'Inventory System'; ?></title>
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
</head>
<body>

<?php if (isset($_SESSION["user_id"])): ?>
<nav class="navbar">
    <a href="<?php echo $base_url; ?>/dashboard/index.php" class="brand">📦 Inventory System</a>
    
    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle Navigation">
        ☰
    </button>

    <div class="nav-links" id="navLinks">
        <a href="<?php echo $base_url; ?>/dashboard/index.php" class="<?php echo $current_dir === 'dashboard' ? 'active' : ''; ?>">Dashboard</a>
        <a href="<?php echo $base_url; ?>/products/index.php" class="<?php echo $current_dir === 'products' ? 'active' : ''; ?>">Products</a>
        <a href="<?php echo $base_url; ?>/stock/index.php" class="<?php echo $current_dir === 'stock' ? 'active' : ''; ?>">Stock</a>
        <a href="<?php echo $base_url; ?>/sales/index.php" class="<?php echo $current_dir === 'sales' ? 'active' : ''; ?>">Sales</a>
        <a href="<?php echo $base_url; ?>/customers/index.php" class="<?php echo $current_dir === 'customers' ? 'active' : ''; ?>">Customers</a>
        <a href="<?php echo $base_url; ?>/payments/add.php" class="<?php echo $current_dir === 'payments' ? 'active' : ''; ?>">Payments</a>
        <a href="<?php echo $base_url; ?>/accounts/index.php" class="<?php echo $current_dir === 'accounts' ? 'active' : ''; ?>">Accounts</a>
        <a href="<?php echo $base_url; ?>/expenses/index.php" class="<?php echo $current_dir === 'expenses' ? 'active' : ''; ?>">Expenses</a>
        <a href="<?php echo $base_url; ?>/reports/stock.php" class="<?php echo ($current_dir === 'reports' && $current_page === 'stock.php') ? 'active' : ''; ?>">Stock Report</a>
        <a href="<?php echo $base_url; ?>/reports/sales.php" class="<?php echo ($current_dir === 'reports' && $current_page === 'sales.php') ? 'active' : ''; ?>">Sales Report</a>
        <a href="<?php echo $base_url; ?>/reports/profit.php" class="<?php echo ($current_dir === 'reports' && $current_page === 'profit.php') ? 'active' : ''; ?>">Profit Report</a>
        <a href="<?php echo $base_url; ?>/reports/credit.php" class="<?php echo ($current_dir === 'reports' && $current_page === 'credit.php') ? 'active' : ''; ?>">Customer Debt</a>
        <a href="<?php echo $base_url; ?>/auth/logout.php" class="logout-btn">Logout (<?php echo htmlspecialchars($_SESSION["username"]); ?>)</a>
    </div>
</nav>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const toggleBtn = document.getElementById('menuToggle');
    const navLinks = document.getElementById('navLinks');
    if (toggleBtn && navLinks) {
        toggleBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            navLinks.classList.toggle('open');
        });

        // Close menu on click outside
        document.addEventListener('click', function(e) {
            if (!navLinks.contains(e.target) && !toggleBtn.contains(e.target)) {
                navLinks.classList.remove('open');
            }
        });
    }
});
</script>
<?php endif; ?>

<div class="container">
