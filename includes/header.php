<?php
require_once __DIR__ . "/lang.php";

$base_url = '/inventory_system';
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
?>
<!DOCTYPE html>
<html lang="<?php echo $current_lang ?? 'en'; ?>" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? htmlspecialchars($page_title) . ' - ' . htmlspecialchars($lang['app_name'] ?? 'Inventory') : htmlspecialchars($lang['app_name'] ?? 'Inventory'); ?></title>
    <link rel="stylesheet" href="<?php echo $base_url; ?>/assets/css/style.css">
</head>
<body>

<?php if (isset($_SESSION["user_id"])): ?>
<nav class="navbar">
    <a href="<?php echo $base_url; ?>/dashboard/index.php" class="brand">📦 <?php echo htmlspecialchars($lang['app_name'] ?? 'Inventory'); ?></a>
    
    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle Navigation">
        ☰
    </button>

    <div class="nav-links" id="navLinks">
        <a href="<?php echo $base_url; ?>/dashboard/index.php" class="<?php echo $current_dir === 'dashboard' ? 'active' : ''; ?>"><?php echo $lang['dashboard'] ?? 'Dashboard'; ?></a>
        <a href="<?php echo $base_url; ?>/products/index.php" class="<?php echo $current_dir === 'products' ? 'active' : ''; ?>"><?php echo $lang['products'] ?? 'Products'; ?></a>
        <a href="<?php echo $base_url; ?>/stock/index.php" class="<?php echo $current_dir === 'stock' ? 'active' : ''; ?>"><?php echo $lang['stock'] ?? 'Stock'; ?></a>
        <a href="<?php echo $base_url; ?>/sales/index.php" class="<?php echo $current_dir === 'sales' ? 'active' : ''; ?>"><?php echo $lang['sales'] ?? 'Sales'; ?></a>
        <a href="<?php echo $base_url; ?>/customers/index.php" class="<?php echo $current_dir === 'customers' ? 'active' : ''; ?>"><?php echo $lang['customers'] ?? 'Customers'; ?></a>
        <a href="<?php echo $base_url; ?>/payments/add.php" class="<?php echo $current_dir === 'payments' ? 'active' : ''; ?>"><?php echo $lang['payments'] ?? 'Payments'; ?></a>
        <a href="<?php echo $base_url; ?>/accounts/index.php" class="<?php echo $current_dir === 'accounts' ? 'active' : ''; ?>"><?php echo $lang['accounts'] ?? 'Accounts'; ?></a>
        <a href="<?php echo $base_url; ?>/expenses/index.php" class="<?php echo $current_dir === 'expenses' ? 'active' : ''; ?>"><?php echo $lang['expenses'] ?? 'Expenses'; ?></a>
        <a href="<?php echo $base_url; ?>/reports/stock.php" class="<?php echo ($current_dir === 'reports' && $current_page === 'stock.php') ? 'active' : ''; ?>"><?php echo $lang['stock_report'] ?? 'Stock Report'; ?></a>
        <a href="<?php echo $base_url; ?>/reports/sales.php" class="<?php echo ($current_dir === 'reports' && $current_page === 'sales.php') ? 'active' : ''; ?>"><?php echo $lang['sales_report'] ?? 'Sales Report'; ?></a>
        <a href="<?php echo $base_url; ?>/reports/profit.php" class="<?php echo ($current_dir === 'reports' && $current_page === 'profit.php') ? 'active' : ''; ?>"><?php echo $lang['profit_report'] ?? 'Profit Report'; ?></a>
        <a href="<?php echo $base_url; ?>/reports/credit.php" class="<?php echo ($current_dir === 'reports' && $current_page === 'credit.php') ? 'active' : ''; ?>"><?php echo $lang['customer_debt'] ?? 'Customer Debt'; ?></a>
        
        <div class="lang-switcher">
            <a href="<?php echo get_lang_url('en'); ?>" class="<?php echo $current_lang === 'en' ? 'active' : ''; ?>" title="English">EN</a>
            <a href="<?php echo get_lang_url('am'); ?>" class="<?php echo $current_lang === 'am' ? 'active' : ''; ?>" title="አማርኛ">አማ</a>
        </div>

        <a href="<?php echo $base_url; ?>/auth/logout.php" class="logout-btn"><?php echo $lang['logout'] ?? 'Logout'; ?> (<?php echo htmlspecialchars($_SESSION["username"]); ?>)</a>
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
