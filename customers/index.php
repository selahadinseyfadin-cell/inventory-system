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

$page_title = $lang['customers'];
require "../includes/header.php";
?>

<div class="card">
    <div class="header-actions">
        <h2><?php echo $lang['customer_accounts']; ?></h2>
        <a href="add.php" class="btn btn-success">+ <?php echo $lang['add_customer']; ?></a>
    </div>

    <?php if (isset($_GET["msg"]) && $_GET["msg"] === "added"): ?>
        <div class="alert alert-success"><?php echo $lang['msg_customer_added']; ?></div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="data-table responsive-cards">
            <thead>
                <tr>
                    <th><?php echo $lang['customer_name']; ?></th>
                    <th><?php echo $lang['phone']; ?></th>
                    <th><?php echo $lang['address']; ?></th>
                    <th><?php echo $lang['total_invoiced']; ?></th>
                    <th><?php echo $lang['total_paid']; ?></th>
                    <th><?php echo $lang['current_debt']; ?></th>
                    <th><?php echo $lang['actions']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; color: #64748b;"><?php echo $lang['no_customers_found']; ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($customers as $customer): 
                        $debt = $customer["total_sales"] - $customer["total_paid"];
                    ?>
                        <tr>
                            <td data-label="<?php echo htmlspecialchars($lang['customer_name']); ?>">
                                <a href="view.php?id=<?php echo $customer["customer_id"]; ?>" style="font-weight: 600; color: #2563eb; text-decoration: none;">
                                    <?php echo htmlspecialchars($customer["name"]); ?>
                                </a>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['phone']); ?>"><?php echo htmlspecialchars($customer["phone"] ?? '-'); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['address']); ?>"><?php echo htmlspecialchars($customer["address"] ?? '-'); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['total_invoiced']); ?>">$<?php echo number_format($customer["total_sales"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['total_paid']); ?>">$<?php echo number_format($customer["total_paid"], 2); ?></td>
                            <td data-label="<?php echo htmlspecialchars($lang['current_debt']); ?>">
                                <?php if ($debt > 0): ?>
                                    <span class="badge badge-danger">$<?php echo number_format($debt, 2); ?></span>
                                <?php else: ?>
                                    <span class="badge badge-success">$0.00</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="<?php echo htmlspecialchars($lang['actions']); ?>">
                                <a href="view.php?id=<?php echo $customer["customer_id"]; ?>" class="btn btn-sm btn-secondary"><?php echo $lang['ledger']; ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require "../includes/footer.php"; ?>