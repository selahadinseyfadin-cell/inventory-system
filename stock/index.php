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

$page_title = "Stock Batches";
require "../includes/header.php";
?>

<div class="card">
    <div class="header-actions">
        <h2>Stock Batches (Purchases)</h2>
        <a href="add.php" class="btn btn-success">+ Record Stock Purchase</a>
    </div>

    <?php if (isset($_GET["msg"]) && $_GET["msg"] === "added"): ?>
        <div class="alert alert-success">Stock batch recorded successfully!</div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Batch #</th>
                    <th>Date</th>
                    <th>Product</th>
                    <th>Purchased</th>
                    <th>Sold</th>
                    <th>Remaining</th>
                    <th>Unit Cost</th>
                    <th>Batch Total</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($stock)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; color: #64748b;">No stock batches recorded yet.</td>
                    </tr>
                <?php else: ?>
                    <?php 
                    foreach ($stock as $row): 
                        $batch_cost = $row["quantity"] * $row["purchase_price"];
                    ?>
                        <tr>
                            <td data-label="Batch #">#<?php echo $row["batch_id"]; ?></td>
                            <td data-label="Date"><?php echo htmlspecialchars($row["stock_date"]); ?></td>
                            <td data-label="Product"><strong><?php echo htmlspecialchars($row["name"]); ?></strong></td>
                            <td data-label="Purchased"><?php echo number_format($row["quantity"], 2) . ' ' . htmlspecialchars($row["unit"]); ?></td>
                            <td data-label="Sold"><?php echo number_format($row["sold"], 2); ?></td>
                            <td data-label="Remaining"><strong><?php echo number_format($row["remaining"], 2); ?></strong></td>
                            <td data-label="Unit Cost">$<?php echo number_format($row["purchase_price"], 2); ?></td>
                            <td data-label="Batch Total">$<?php echo number_format($batch_cost, 2); ?></td>
                            <td data-label="Status">
                                <?php if ($row["remaining"] <= 0): ?>
                                    <span class="badge badge-danger">Depleted</span>
                                <?php elseif ($row["remaining"] < $row["quantity"]): ?>
                                    <span class="badge badge-warning">Partial</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Available</span>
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