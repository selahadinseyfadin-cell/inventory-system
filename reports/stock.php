<?php
require "../includes/auth_check.php";
require "../config/database.php";

// Query aggregated product stock
$sql_summary = "SELECT 
                    p.product_id,
                    p.name,
                    p.unit,
                    COALESCE(SUM(b.quantity), 0) AS total_purchased,
                    COALESCE((
                        SELECT SUM(sb.quantity_used)
                        FROM sale_batches sb
                        JOIN stock_batches b2 ON sb.batch_id = b2.batch_id
                        WHERE b2.product_id = p.product_id
                    ), 0) AS total_sold,
                    COALESCE((
                        SELECT SUM((b3.quantity - COALESCE(sb_sub.sold_qty, 0)) * b3.purchase_price)
                        FROM stock_batches b3
                        LEFT JOIN (
                            SELECT batch_id, SUM(quantity_used) AS sold_qty
                            FROM sale_batches
                            GROUP BY batch_id
                        ) sb_sub ON b3.batch_id = sb_sub.batch_id
                        WHERE b3.product_id = p.product_id
                    ), 0) AS total_stock_value
                FROM products p
                LEFT JOIN stock_batches b ON p.product_id = b.product_id
                GROUP BY p.product_id
                ORDER BY p.name ASC";

$stmt_summary = $conn->prepare($sql_summary);
$stmt_summary->execute();
$products_stock = $stmt_summary->fetchAll();

// Query batch-level stock
$sql_batches = "SELECT 
                    b.batch_id,
                    p.name,
                    p.unit,
                    b.quantity,
                    b.purchase_price,
                    b.stock_date,
                    COALESCE(SUM(sb.quantity_used), 0) AS sold,
                    b.quantity - COALESCE(SUM(sb.quantity_used), 0) AS remaining,
                    (b.quantity - COALESCE(SUM(sb.quantity_used), 0)) * b.purchase_price AS remaining_value
                FROM stock_batches b
                JOIN products p ON b.product_id = p.product_id
                LEFT JOIN sale_batches sb ON b.batch_id = sb.batch_id
                GROUP BY b.batch_id
                HAVING remaining > 0
                ORDER BY p.name ASC, b.stock_date ASC";

$stmt_batches = $conn->prepare($sql_batches);
$stmt_batches->execute();
$active_batches = $stmt_batches->fetchAll();

$total_inventory_value = 0;
$total_units_in_stock = 0;

foreach ($products_stock as $ps) {
    $remaining_units = $ps["total_purchased"] - $ps["total_sold"];
    $total_units_in_stock += $remaining_units;
    $total_inventory_value += $ps["total_stock_value"];
}

$page_title = "Stock Report";
require "../includes/header.php";
?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Catalog Items</h4>
            <div class="stat-icon blue">📦</div>
        </div>
        <div>
            <div class="stat-value"><?php echo count($products_stock); ?></div>
            <div class="stat-desc">Distinct registered products</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Total Units in Stock</h4>
            <div class="stat-icon green">📊</div>
        </div>
        <div>
            <div class="stat-value"><?php echo number_format($total_units_in_stock, 2); ?></div>
            <div class="stat-desc">Available warehouse quantity</div>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-card-top">
            <h4>Total Inventory Value</h4>
            <div class="stat-icon amber">💵</div>
        </div>
        <div>
            <div class="stat-value">$<?php echo number_format($total_inventory_value, 2); ?></div>
            <div class="stat-desc">Cumulative purchase cost</div>
        </div>
    </div>
</div>

<div class="card">
    <div class="header-actions">
        <h2>Product Stock Levels</h2>
        <a href="../stock/add.php" class="btn btn-success btn-sm">+ Add Stock Batch</a>
    </div>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Product Name</th>
                    <th>Unit</th>
                    <th>Purchased</th>
                    <th>Sold</th>
                    <th>Current Stock</th>
                    <th>Stock Valuation</th>
                    <th>Stock Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($products_stock)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;">No products found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products_stock as $p): 
                        $remaining = $p["total_purchased"] - $p["total_sold"];
                    ?>
                        <tr>
                            <td data-label="Product"><strong><?php echo htmlspecialchars($p["name"]); ?></strong></td>
                            <td data-label="Unit"><?php echo htmlspecialchars($p["unit"]); ?></td>
                            <td data-label="Purchased"><?php echo number_format($p["total_purchased"], 2); ?></td>
                            <td data-label="Sold"><?php echo number_format($p["total_sold"], 2); ?></td>
                            <td data-label="Current Stock"><strong><?php echo number_format($remaining, 2); ?></strong></td>
                            <td data-label="Valuation">$<?php echo number_format($p["total_stock_value"], 2); ?></td>
                            <td data-label="Status">
                                <?php if ($remaining <= 0): ?>
                                    <span class="badge badge-danger">Out of Stock</span>
                                <?php elseif ($remaining < 10): ?>
                                    <span class="badge badge-warning">Low Stock</span>
                                <?php else: ?>
                                    <span class="badge badge-success">In Stock</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td data-label="Inventory Valuation" colspan="4" style="text-align: right;"><strong>Total Inventory Valuation:</strong></td>
                    <td data-label="Inventory Valuation" colspan="3"><strong>$<?php echo number_format($total_inventory_value, 2); ?></strong></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">📦 Active FIFO Stock Batches</h3>
    </div>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Batch #</th>
                    <th>Product</th>
                    <th>Date</th>
                    <th>Initial Qty</th>
                    <th>Sold Qty</th>
                    <th>Remaining Qty</th>
                    <th>Unit Cost</th>
                    <th>Remaining Value</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($active_batches)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 1.5rem 0;">No active stock batches available.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($active_batches as $b): ?>
                        <tr>
                            <td data-label="Batch #">#<?php echo $b["batch_id"]; ?></td>
                            <td data-label="Product"><strong><?php echo htmlspecialchars($b["name"]); ?></strong></td>
                            <td data-label="Purchase Date"><?php echo htmlspecialchars($b["stock_date"]); ?></td>
                            <td data-label="Initial Qty"><?php echo number_format($b["quantity"], 2) . ' ' . htmlspecialchars($b["unit"]); ?></td>
                            <td data-label="Sold Qty"><?php echo number_format($b["sold"], 2); ?></td>
                            <td data-label="Remaining Qty"><strong><?php echo number_format($b["remaining"], 2); ?></strong></td>
                            <td data-label="Unit Cost">$<?php echo number_format($b["purchase_price"], 2); ?></td>
                            <td data-label="Remaining Value">$<?php echo number_format($b["remaining_value"], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
