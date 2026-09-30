<?php
require "../includes/auth_check.php";
require "../config/database.php";

$customer_id = (int)($_GET["id"] ?? 0);
if (!$customer_id) {
    header("Location: index.php");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM customers WHERE customer_id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

if (!$customer) {
    die("Customer not found.");
}

$sql = "SELECT
            s.sale_id,
            s.sale_date,
            COALESCE((
                SELECT SUM(si.quantity * si.selling_price)
                FROM sale_items si
                WHERE si.sale_id = s.sale_id
            ), 0) AS total,
            COALESCE((
                SELECT SUM(pa.amount)
                FROM payment_allocations pa
                WHERE pa.sale_id = s.sale_id
            ), 0) AS paid
        FROM sales s
        WHERE s.customer_id = ?
        ORDER BY s.sale_date ASC, s.sale_id ASC";

$stmt = $conn->prepare($sql);
$stmt->execute([$customer_id]);
$sales = $stmt->fetchAll();

// Payments list made by customer
$sql_pay = "SELECT p.*, a.person_name, a.account_name 
            FROM payments p 
            LEFT JOIN accounts a ON p.account_id = a.account_id 
            WHERE p.customer_id = ? 
            ORDER BY p.payment_date DESC, p.payment_id DESC";
$stmt_pay = $conn->prepare($sql_pay);
$stmt_pay->execute([$customer_id]);
$payments = $stmt_pay->fetchAll();

$total_invoiced = 0;
$total_paid = 0;
$total_debt = 0;

$page_title = "Customer: " . $customer["name"];
require "../includes/header.php";
?>

<div class="card">
    <div class="header-actions">
        <h2>Customer Ledger: <?php echo htmlspecialchars($customer["name"]); ?></h2>
        <div>
            <a href="../payments/add.php?customer_id=<?php echo $customer["customer_id"]; ?>" class="btn btn-success btn-sm">+ Record Payment</a>
            <a href="index.php" class="btn btn-secondary btn-sm">Back to Customers</a>
        </div>
    </div>

    <div style="background: #f8fafc; padding: 1rem; border-radius: 6px; margin-bottom: 1.5rem; display: flex; gap: 1.5rem; flex-wrap: wrap; border: 1px solid #e2e8f0;">
        <div><strong>Phone:</strong> <?php echo htmlspecialchars($customer["phone"] ?? 'N/A'); ?></div>
        <div><strong>Address:</strong> <?php echo htmlspecialchars($customer["address"] ?? 'N/A'); ?></div>
        <div><strong>Customer Since:</strong> <?php echo htmlspecialchars(date('Y-m-d', strtotime($customer["created_at"]))); ?></div>
    </div>

    <h3>Sales Invoices</h3>
    <div class="table-responsive" style="margin-bottom: 2rem;">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Sale ID</th>
                    <th>Date</th>
                    <th>Total Invoiced</th>
                    <th>Total Paid</th>
                    <th>Balance Due</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sales)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; color: #64748b;">No sales records found for this customer.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sales as $sale): 
                        $remaining = $sale["total"] - $sale["paid"];
                        $total_invoiced += $sale["total"];
                        $total_paid += $sale["paid"];
                        $total_debt += $remaining;
                    ?>
                        <tr>
                            <td data-label="Sale ID"><strong>#<?php echo $sale["sale_id"]; ?></strong></td>
                            <td data-label="Date"><?php echo htmlspecialchars($sale["sale_date"]); ?></td>
                            <td data-label="Total Invoiced">$<?php echo number_format($sale["total"], 2); ?></td>
                            <td data-label="Total Paid">$<?php echo number_format($sale["paid"], 2); ?></td>
                            <td data-label="Balance Due"><strong>$<?php echo number_format($remaining, 2); ?></strong></td>
                            <td data-label="Status">
                                <?php if ($remaining <= 0.001): ?>
                                    <span class="badge badge-success">Paid</span>
                                <?php elseif ($sale["paid"] > 0): ?>
                                    <span class="badge badge-warning">Partial</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Unpaid</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Action">
                                <a href="../sales/view.php?id=<?php echo $sale["sale_id"]; ?>" class="btn btn-sm btn-secondary">View Sale</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" style="text-align: right;"><strong>Totals:</strong></td>
                    <td><strong>$<?php echo number_format($total_invoiced, 2); ?></strong></td>
                    <td><strong>$<?php echo number_format($total_paid, 2); ?></strong></td>
                    <td colspan="3" style="color: <?php echo $total_debt > 0 ? '#dc2626' : '#16a34a'; ?>; font-size: 1.05rem;">
                        <strong>Outstanding Debt: $<?php echo number_format($total_debt, 2); ?></strong>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>

    <h3>Payment Receipts</h3>
    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Payment #</th>
                    <th>Date</th>
                    <th>Received Into Account</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($payments)): ?>
                    <tr>
                        <td colspan="4" style="text-align: center; color: #64748b;">No payment entries on file.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td data-label="Payment #">#<?php echo $p["payment_id"]; ?></td>
                            <td data-label="Date"><?php echo htmlspecialchars($p["payment_date"]); ?></td>
                            <td data-label="Received Into">
                                <?php if (!empty($p["person_name"])): ?>
                                    <a href="../accounts/view.php?id=<?php echo $p["account_id"]; ?>" style="font-weight: 600; color: var(--primary);">
                                        <?php echo htmlspecialchars($p["person_name"] . " — " . $p["account_name"]); ?>
                                    </a>
                                <?php else: ?>
                                    <span style="color: var(--text-muted);">-</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Amount"><strong>$<?php echo number_format($p["amount"], 2); ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>