<?php
require "../includes/auth_check.php";
require "../config/database.php";

$sql = "SELECT 
            c.*,
            COALESCE((
                SELECT SUM(si.quantity * si.selling_price)
                FROM sales s
                JOIN sale_items si ON s.sale_id = si.sale_id
                WHERE s.customer_id = c.customer_id
            ), 0) AS total_sales,
            COALESCE((
                SELECT SUM(pa.amount)
                FROM sales s
                JOIN payment_allocations pa ON s.sale_id = pa.sale_id
                WHERE s.customer_id = c.customer_id
            ), 0) AS total_paid
        FROM customers c
        ORDER BY c.name ASC";

$stmt = $conn->prepare($sql);
$stmt->execute();
$customers = $stmt->fetchAll();

$page_title = "Customers";
require "../includes/header.php";
?>

<div class="card">
    <div class="header-actions">
        <h2>Customer Accounts</h2>
        <a href="add.php" class="btn btn-success">+ Add New Customer</a>
    </div>

    <?php if (isset($_GET["msg"]) && $_GET["msg"] === "added"): ?>
        <div class="alert alert-success">Customer added successfully!</div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th>Customer Name</th>
                    <th>Phone</th>
                    <th>Address</th>
                    <th>Total Invoiced</th>
                    <th>Total Paid</th>
                    <th>Current Debt</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; color: #64748b;">No customers registered yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($customers as $customer): 
                        $debt = $customer["total_sales"] - $customer["total_paid"];
                    ?>
                        <tr>
                            <td data-label="Customer Name">
                                <a href="view.php?id=<?php echo $customer["customer_id"]; ?>" style="font-weight: 600; color: #2563eb; text-decoration: none;">
                                    <?php echo htmlspecialchars($customer["name"]); ?>
                                </a>
                            </td>
                            <td data-label="Phone"><?php echo htmlspecialchars($customer["phone"] ?? '-'); ?></td>
                            <td data-label="Address"><?php echo htmlspecialchars($customer["address"] ?? '-'); ?></td>
                            <td data-label="Total Invoiced">$<?php echo number_format($customer["total_sales"], 2); ?></td>
                            <td data-label="Total Paid">$<?php echo number_format($customer["total_paid"], 2); ?></td>
                            <td data-label="Current Debt">
                                <?php if ($debt > 0): ?>
                                    <span class="badge badge-danger">$<?php echo number_format($debt, 2); ?></span>
                                <?php else: ?>
                                    <span class="badge badge-success">$0.00</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Actions">
                                <a href="view.php?id=<?php echo $customer["customer_id"]; ?>" class="btn btn-sm btn-secondary">Ledger</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>