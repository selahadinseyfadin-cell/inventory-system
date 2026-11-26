<?php
require "../includes/auth_check.php";
require "../config/database.php";

$sql = "SELECT 
            b.batch_id,
            p.name,
            p.unit,
            b.quantity,
            b.purchase_price,
            b.stock_date,
            COALESCE(SUM(sb.quantity_used), 0) AS sold,
            b.quantity - COALESCE(SUM(sb.quantity_used), 0) AS remaining
        FROM stock_batches b
        JOIN products p ON b.product_id = p.product_id
        LEFT JOIN sale_batches sb ON b.batch_id = sb.batch_id
        GROUP BY b.batch_id
        ORDER BY b.stock_date DESC, b.batch_id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute();
$stock = $stmt->fetchAll();

$page_title = $lang['stock'];
require "../includes/header.php";
?>

<div class="card">
    <div class="header-actions">
        <h2><?php echo $lang['stock_batches_title']; ?></h2>
        <a href="add.php" class="btn btn-success">+ <?php echo $lang['record_stock_purchase']; ?></a>
    </div>

    <?php if (isset($_GET["msg"]) && $_GET["msg"] === "added"): ?>
        <div class="alert alert-success"><?php echo $lang['msg_stock_added']; ?></div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th><?php echo $lang['batch_no']; ?></th>
                    <th><?php echo $lang['date']; ?></th>
                    <th><?php echo $lang['product']; ?></th>
                    <th><?php echo $lang['purchased']; ?></th>
                    <th><?php echo $lang['sold']; ?></th>
                    <th><?php echo $lang['remaining']; ?></th>
                    <th><?php echo $lang['unit_cost']; ?></th>
                    <th><?php echo $lang['batch_total']; ?></th>
                    <th><?php echo $lang['status']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($stock)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; color: #64748b;"><?php echo $lang['no_stock_batches_found']; ?></td>
                    </tr>
                <?php else: ?>
                    <?php 
                    foreach ($stock as $row): 
                        $batch_cost = $row["quantity"] * $row["purchase_price"];
                    ?>
                        <tr>
                            <td data-label="<?php echo htmlspecialchars($lang['batch_no']); ?>">#<?php echo $row["batch_id"]; ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['date']); ?>"><?php echo htmlspecialchars($row["stock_date"]); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['product']); ?>"><strong><?php echo htmlspecialchars($row["name"]); ?></strong></td>
                            <td data-label="<?php echo htmlspecialchars($lang['purchased']); ?>"><?php echo number_format($row["quantity"], 2) . ' ' . htmlspecialchars($row["unit"]); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['sold']); ?>"><?php echo number_format($row["sold"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['remaining']); ?>"><strong><?php echo number_format($row["remaining"], 2); ?></strong></td>
                            <td data-label="<?php echo htmlspecialchars($lang['unit_cost']); ?>">$<?php echo number_format($row["purchase_price"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['batch_total']); ?>">$<?php echo number_format($batch_cost, 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['status']); ?>">
                                <?php if ($row["remaining"] <= 0): ?>
                                    <span class="badge badge-danger"><?php echo $lang['badge_depleted']; ?></span>
                                <?php elseif ($row["remaining"] < $row["quantity"]): ?>
                                    <span class="badge badge-warning"><?php echo $lang['badge_partial']; ?></span>
                                <?php else: ?>
                                    <span class="badge badge-success"><?php echo $lang['badge_available']; ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>