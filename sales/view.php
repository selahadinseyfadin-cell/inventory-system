<?php
require "../includes/auth_check.php";
require "../config/database.php";

$sale_id = (int)($_GET["id"] ?? 0);

if (!$sale_id) {
    header("Location: index.php");
    exit;
}

// Master sale query
$stmt = $conn->prepare("SELECT s.*, c.name AS customer_name, c.phone, c.address, u.username
                        FROM sales s
                        LEFT JOIN customers c ON s.customer_id = c.customer_id
                        LEFT JOIN users u ON s.user_id = u.user_id
                        WHERE s.sale_id = ?");
$stmt->execute([$sale_id]);
$sale = $stmt->fetch();

if (!$sale) {
    die($lang['err_sale_not_found']);
}

// Sale line items query
$stmt_items = $conn->prepare("SELECT si.*, p.name AS product_name, p.unit,
                                COALESCE((
                                    SELECT SUM(sb.quantity_used * b.purchase_price)
                                    FROM sale_batches sb
                                    JOIN stock_batches b ON sb.batch_id = b.batch_id
                                    WHERE sb.sale_item_id = si.sale_item_id
                                ), 0) AS item_cost
                              FROM sale_items si
                              JOIN products p ON si.product_id = p.product_id
                              WHERE si.sale_id = ?");
$stmt_items->execute([$sale_id]);
$items = $stmt_items->fetchAll();

// Payments allocated to this sale
$stmt_payments = $conn->prepare("SELECT pa.*, p.payment_date
                                 FROM payment_allocations pa
                                 JOIN payments p ON pa.payment_id = p.payment_id
                                 WHERE pa.sale_id = ?");
$stmt_payments->execute([$sale_id]);
$allocations = $stmt_payments->fetchAll();

$total_revenue = 0;
$total_cogs = 0;
foreach ($items as $item) {
    $total_revenue += ($item["quantity"] * $item["selling_price"]);
    $total_cogs += $item["item_cost"];
}

$total_profit = $total_revenue - $total_cogs;
$total_paid = 0;
foreach ($allocations as $pa) {
    $total_paid += $pa["amount"];
}
$balance_due = $total_revenue - $total_paid;

$page_title = sprintf($lang['sale_invoice_title'], $sale["sale_id"]);
require "../includes/header.php";
?>

<div class="card">
    <div class="header-actions">
        <h2><?php echo sprintf($lang['sale_invoice_title'], $sale["sale_id"]); ?></h2>
        <div>
            <a href="create.php" class="btn btn-success btn-sm">+ <?php echo $lang['new_sale']; ?></a>
            <a href="index.php" class="btn btn-secondary btn-sm"><?php echo $lang['back_to_sales']; ?></a>
        </div>
    </div>

    <?php if (isset($_GET["msg"]) && $_GET["msg"] === "created"): ?>
        <div class="alert alert-success"><?php echo $lang['msg_sale_created']; ?></div>
    <?php endif; ?>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem; background: #f8fafc; padding: 1rem; border-radius: 6px;" class="two-col-grid">
        <div>
            <p><strong><?php echo $lang['date']; ?>:</strong> <?php echo htmlspecialchars($sale["sale_date"]); ?></p>
            <p><strong><?php echo $lang['customer']; ?>:</strong> <?php echo htmlspecialchars($sale["customer_name"] ?? $lang['walkin_customer']); ?></p>
            <?php if (!empty($sale["phone"])): ?>
                <p><strong><?php echo $lang['phone']; ?>:</strong> <?php echo htmlspecialchars($sale["phone"]); ?></p>
            <?php endif; ?>
            <p><strong><?php echo $lang['payment_method']; ?>:</strong>
                <?php
                    $pm = $sale["payment_method"] ?? 'cash';
                    $pm_labels = [
                        'cash'          => '💵 ' . $lang['payment_method_cash'],
                        'credit'        => '📋 ' . $lang['payment_method_credit'],
                        'bank_transfer' => '🏦 ' . $lang['payment_method_bank_transfer'],
                    ];
                    $pm_badge_colors = [
                        'cash'          => '#16a34a',
                        'credit'        => '#d97706',
                        'bank_transfer' => '#2563eb',
                    ];
                    $pm_display = $pm_labels[$pm] ?? htmlspecialchars($pm);
                    $pm_color = $pm_badge_colors[$pm] ?? '#334155';
                ?>
                <span style="display:inline-block; padding: 0.2rem 0.65rem; border-radius: 9999px; font-size: 0.82rem; font-weight: 600; background: <?php echo $pm_color; ?>22; color: <?php echo $pm_color; ?>; border: 1px solid <?php echo $pm_color; ?>44;">
                    <?php echo $pm_display; ?>
                </span>
            </p>
        </div>
        <div>
            <p><strong><?php echo $lang['status']; ?>:</strong> 
                <?php if ($balance_due <= 0.001): ?>
                    <span class="badge badge-success"><?php echo $lang['badge_fully_paid']; ?></span>
                <?php elseif ($total_paid > 0): ?>
                    <span class="badge badge-warning"><?php echo $lang['badge_partial']; ?> ($<?php echo number_format($balance_due, 2); ?>)</span>
                <?php else: ?>
                    <span class="badge badge-danger"><?php echo $lang['badge_unpaid']; ?> ($<?php echo number_format($balance_due, 2); ?>)</span>
                <?php endif; ?>
            </p>
            <p><strong><?php echo $lang['processed_by']; ?></strong> <?php echo htmlspecialchars($sale["username"] ?? "Admin"); ?></p>
        </div>
    </div>

    <h3><?php echo $lang['line_items']; ?></h3>
    <div class="table-responsive">
        <table class="data-table responsive-cards" style="margin-bottom: 1.5rem;">
            <thead>
                <tr>
                    <th><?php echo $lang['product']; ?></th>
                    <th><?php echo $lang['quantity']; ?></th>
                    <th><?php echo $lang['selling_price']; ?></th>
                    <th><?php echo $lang['revenue']; ?></th>
                    <th><?php echo $lang['cogs']; ?></th>
                    <th><?php echo $lang['profit']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): 
                    $item_revenue = $item["quantity"] * $item["selling_price"];
                    $item_profit = $item_revenue - $item["item_cost"];
                ?>
                    <tr>
                        <td data-label="<?php echo htmlspecialchars($lang['product']); ?>"><strong><?php echo htmlspecialchars($item["product_name"]); ?></strong></td>
                        <td data-label="<?php echo htmlspecialchars($lang['quantity']); ?>"><?php echo number_format($item["quantity"], 2) . ' ' . htmlspecialchars($item["unit"]); ?></td>
                        <td data-label="<?php echo htmlspecialchars($lang['unit_price']); ?>">$<?php echo number_format($item["selling_price"], 2); ?></td>
                        <td data-label="<?php echo htmlspecialchars($lang['revenue']); ?>">$<?php echo number_format($item_revenue, 2); ?></td>
                        <td data-label="<?php echo htmlspecialchars($lang['cost']); ?>">$<?php echo number_format($item["item_cost"], 2); ?></td>
                        <td data-label="<?php echo htmlspecialchars($lang['profit']); ?>" style="color: <?php echo $item_profit >= 0 ? '#16a34a' : '#dc2626'; ?>; font-weight: bold;">
                            $<?php echo number_format($item_profit, 2); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" style="text-align: right;"><strong><?php echo $lang['totals']; ?>:</strong></td>
                    <td><strong>$<?php echo number_format($total_revenue, 2); ?></strong></td>
                    <td><strong>$<?php echo number_format($total_cogs, 2); ?></strong></td>
                    <td style="color: <?php echo $total_profit >= 0 ? '#16a34a' : '#dc2626'; ?>;">
                        <strong>$<?php echo number_format($total_profit, 2); ?></strong>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;" class="two-col-grid">
        <div>
            <h3><?php echo $lang['payment_allocation_history']; ?></h3>
            <?php if (empty($allocations)): ?>
                <p style="color: #64748b; font-size: 0.9rem;"><?php echo $lang['no_payments_applied']; ?></p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table responsive-cards">
                        <thead>
                            <tr>
                                <th><?php echo $lang['payment_no']; ?></th>
                                <th><?php echo $lang['date']; ?></th>
                                <th><?php echo $lang['amount_allocated']; ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allocations as $a): ?>
                                <tr>
                                    <td data-label="<?php echo htmlspecialchars($lang['payment_no']); ?>">#<?php echo $a["payment_id"]; ?></td>
                                    <td data-label="<?php echo htmlspecialchars($lang['date']); ?>"><?php echo htmlspecialchars($a["payment_date"]); ?></td>
                                    <td data-label="<?php echo htmlspecialchars($lang['amount']); ?>">$<?php echo number_format($a["amount"], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div style="background: #f8fafc; padding: 1.25rem; border-radius: 6px; border: 1px solid #e2e8f0;">
            <h3 style="margin-bottom: 0.75rem;"><?php echo $lang['financial_summary']; ?></h3>
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                <span><?php echo $lang['total_invoiced']; ?>:</span>
                <strong>$<?php echo number_format($total_revenue, 2); ?></strong>
            </div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                <span><?php echo $lang['cogs']; ?>:</span>
                <span>$<?php echo number_format($total_cogs, 2); ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem; color: #16a34a; font-weight: bold;">
                <span><?php echo $lang['gross_profit']; ?>:</span>
                <span>$<?php echo number_format($total_profit, 2); ?></span>
            </div>
            <hr style="margin: 0.75rem 0; border: 0; border-top: 1px solid #cbd5e1;">
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                <span><?php echo $lang['total_paid']; ?>:</span>
                <span>$<?php echo number_format($total_paid, 2); ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 1.1rem; font-weight: bold; color: <?php echo $balance_due > 0 ? '#dc2626' : '#16a34a'; ?>;">
                <span><?php echo $lang['remaining_balance_due']; ?>:</span>
                <span>$<?php echo number_format($balance_due, 2); ?></span>
            </div>
        </div>
    </div>
</div>

<?php require "../includes/footer.php"; ?>