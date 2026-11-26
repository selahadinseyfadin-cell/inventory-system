<?php
require "../includes/auth_check.php";
require "../config/database.php";

$sql = "SELECT
            s.sale_id,
            s.sale_date,
            s.payment_method,
            s.customer_id,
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

$page_title = $lang['sales'];
require "../includes/header.php";
?>

<div class="card">
    <div class="header-actions">
        <h2><?php echo $lang['sales_transactions_title']; ?></h2>
        <a href="create.php" class="btn btn-success">+ <?php echo $lang['record_new_sale']; ?></a>
    </div>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th><?php echo $lang['sale_id']; ?></th>
                    <th><?php echo $lang['date']; ?></th>
                    <th><?php echo $lang['customer']; ?></th>
                    <th><?php echo $lang['items']; ?></th>
                    <th><?php echo $lang['revenue']; ?></th>
                    <th><?php echo $lang['profit']; ?></th>
                    <th><?php echo $lang['status']; ?></th>
                    <th><?php echo $lang['action']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales)): ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: #64748b;"><?php echo $lang['no_sales_found']; ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales as $sale):
                        $profit = $sale["total_revenue"] - $sale["total_cost"];
                        $due    = $sale["total_revenue"] - $sale["total_paid"];
                        // Walk-in cash/bank sales have no payment_allocations rows, so $due always
                        // equals the full total even when cash was collected. Treat them as paid
                        // when payment_method is cash or bank_transfer (money is in the till).
                        $is_walkin_cash = ($sale["customer_id"] === null
                                           && in_array($sale["payment_method"] ?? '', ['cash', 'bank_transfer']));
                    ?>
                        <tr>
                            <td data-label="<?php echo htmlspecialchars($lang['sale_id']); ?>"><strong>#<?php echo $sale["sale_id"]; ?></strong></td>
                            <td data-label="<?php echo htmlspecialchars($lang['date']); ?>"><?php echo htmlspecialchars($sale["sale_date"]); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['customer']); ?>"><?php echo htmlspecialchars($sale["customer_name"] ?? $lang['walkin']); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['items_count']); ?>"><?php echo $sale["total_items"]; ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['revenue']); ?>">$<?php echo number_format($sale["total_revenue"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['profit']); ?>" style="color: <?php echo $profit >= 0 ? '#16a34a' : '#dc2626'; ?>; font-weight: 600;">
                                $<?php echo number_format($profit, 2); ?>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['status']); ?>">
                                <?php if ($is_walkin_cash): ?>
                                    <span class="badge badge-success"><?php echo $lang['badge_walkin_paid']; ?></span>
                                <?php elseif ($due <= 0.001): ?>
                                    <span class="badge badge-success"><?php echo $lang['badge_paid']; ?></span>
                                <?php elseif ($sale["total_paid"] > 0): ?>
                                    <span class="badge badge-warning"><?php echo $lang['badge_partial']; ?> ($<?php echo number_format($due, 2); ?>)</span>
                                <?php else: ?>
                                    <span class="badge badge-danger"><?php echo $lang['badge_unpaid']; ?> ($<?php echo number_format($due, 2); ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['action']); ?>">
                                <a href="view.php?id=<?php echo $sale["sale_id"]; ?>" class="btn btn-sm btn-secondary"><?php echo $lang['view_invoice']; ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>
