<?php
require "../includes/auth_check.php";
require "../config/database.php";

$sql = "SELECT
            s.sale_id,
            s.sale_date,
            c.name AS customer_name,
            COUNT(si.sale_item_id) AS total_items,
            COALESCE(SUM(si.quantity * si.selling_price), 0) AS total_revenue,
            COALESCE((
                SELECT SUM(sb.quantity_used * b.purchase_price)
                FROM sale_items si2
                JOIN sale_batches sb ON si2.sale_item_id = sb.sale_item_id
                JOIN stock_batches b ON sb.batch_id = b.batch_id
                WHERE si2.sale_id = s.sale_id
            ), 0) AS total_cost,
            COALESCE((
                SELECT SUM(pa.amount)
                FROM payment_allocations pa
                WHERE pa.sale_id = s.sale_id
            ), 0) AS total_paid
        FROM sales s
        LEFT JOIN customers c ON s.customer_id = c.customer_id
        LEFT JOIN sale_items si ON s.sale_id = si.sale_id
        GROUP BY s.sale_id
        ORDER BY s.sale_date DESC, s.sale_id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute();
$sales = $stmt->fetchAll();

$page_title = "Sales";
require "../includes/header.php";
?>

<div class="card">
    <div class="header-actions">
        <h2>Sales Transactions</h2>
        <a href="create.php" class="btn btn-success">+ Record New Sale</a>
    </div>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Sale ID</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th>Revenue</th>
                    <th>Profit</th>
                    <th>Payment Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: #64748b;">No sales recorded yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales as $sale): 
                        $profit = $sale["total_revenue"] - $sale["total_cost"];
                        $due = $sale["total_revenue"] - $sale["total_paid"];
                    ?>
                        <tr>
                            <td data-label="Sale ID"><strong>#<?php echo $sale["sale_id"]; ?></strong></td>
                            <td data-label="Date"><?php echo htmlspecialchars($sale["sale_date"]); ?></td>
                            <td data-label="Customer"><?php echo htmlspecialchars($sale["customer_name"] ?? "Walk-in"); ?></td>
                            <td data-label="Items Count"><?php echo $sale["total_items"]; ?> item(s)</td>
                            <td data-label="Revenue">$<?php echo number_format($sale["total_revenue"], 2); ?></td>
                            <td data-label="Profit" style="color: <?php echo $profit >= 0 ? '#16a34a' : '#dc2626'; ?>; font-weight: 600;">
                                $<?php echo number_format($profit, 2); ?>
                            </td>
                            <td data-label="Status">
                                <?php if ($due <= 0.001): ?>
                                    <span class="badge badge-success">Paid</span>
                                <?php elseif ($sale["total_paid"] > 0): ?>
                                    <span class="badge badge-warning">Partial ($<?php echo number_format($due, 2); ?> due)</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Unpaid ($<?php echo number_format($due, 2); ?> due)</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Action">
                                <a href="view.php?id=<?php echo $sale["sale_id"]; ?>" class="btn btn-sm btn-secondary">View Invoice</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>