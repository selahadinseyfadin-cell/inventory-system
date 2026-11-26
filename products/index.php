<?php
require "../includes/auth_check.php";
require "../config/database.php";

$sql = "SELECT p.*,
        COALESCE(SUM(sb.quantity), 0) AS total_purchased,
        COALESCE((
            SELECT SUM(slb.quantity_used)
            FROM sale_batches slb
            JOIN stock_batches stk ON slb.batch_id = stk.batch_id
            WHERE stk.product_id = p.product_id
        ), 0) AS total_sold
        FROM products p
        LEFT JOIN stock_batches sb ON p.product_id = sb.product_id
        GROUP BY p.product_id
        ORDER BY p.name ASC";

$stmt = $conn->prepare($sql);
$stmt->execute();
$products = $stmt->fetchAll();

$page_title = $lang['products'];
require "../includes/header.php";
?>

<div class="card">
    <div class="header-actions">
        <h2><?php echo $lang['product_catalog']; ?></h2>
        <a href="add.php" class="btn btn-success">+ <?php echo $lang['add_new_product']; ?></a>
    </div>

    <?php if (isset($_GET["msg"])): ?>
        <?php if ($_GET["msg"] === "added"): ?>
            <div class="alert alert-success"><?php echo $lang['msg_product_added']; ?></div>
        <?php elseif ($_GET["msg"] === "updated"): ?>
            <div class="alert alert-success"><?php echo $lang['msg_product_updated']; ?></div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th><?php echo $lang['id']; ?></th>
                    <th><?php echo $lang['product_name']; ?></th>
                    <th><?php echo $lang['unit']; ?></th>
                    <th><?php echo $lang['current_stock']; ?></th>
                    <th><?php echo $lang['description']; ?></th>
                    <th><?php echo $lang['actions']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center; color: #64748b;"><?php echo $lang['no_products_found']; ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $product): 
                        $current_stock = $product["total_purchased"] - $product["total_sold"];
                    ?>
                        <tr>
                            <td data-label="<?php echo htmlspecialchars($lang['id']); ?>">#<?php echo $product["product_id"]; ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['product_name']); ?>"><strong><?php echo htmlspecialchars($product["name"]); ?></strong></td>
                            <td data-label="<?php echo htmlspecialchars($lang['unit']); ?>"><?php echo htmlspecialchars($product["unit"]); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['current_stock']); ?>">
                                <?php if ($current_stock <= 0): ?>
                                    <span class="badge badge-danger"><?php echo number_format($current_stock, 2); ?></span>
                                <?php elseif ($current_stock < 10): ?>
                                    <span class="badge badge-warning"><?php echo number_format($current_stock, 2); ?></span>
                                <?php else: ?>
                                    <span class="badge badge-success"><?php echo number_format($current_stock, 2); ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['description']); ?>"><?php echo htmlspecialchars($product["description"] ?? '-'); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['actions']); ?>">
                                <a href="edit.php?id=<?php echo $product["product_id"]; ?>" class="btn btn-sm btn-secondary"><?php echo $lang['edit']; ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>