<?php
require "../includes/auth_check.php";
require "../config/database.php";

$customers = $conn->query("SELECT * FROM customers ORDER BY name")->fetchAll();
$accounts = $conn->query("SELECT * FROM accounts ORDER BY person_name ASC, account_name ASC")->fetchAll();
$selected_customer_id = (int)($_GET["customer_id"] ?? 0);
$selected_account_id = (int)($_GET["account_id"] ?? 0);

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $customer_id = (int)($_POST["customer_id"] ?? 0);
    $account_id = (int)($_POST["account_id"] ?? 0);
    $amount = (float)($_POST["amount"] ?? 0);
    $payment_date = trim($_POST["payment_date"] ?? date("Y-m-d"));

    if ($customer_id <= 0 || $account_id <= 0 || $amount <= 0 || empty($payment_date)) {
        $error = $lang['err_payment_validation'];
    } else {
        $conn->beginTransaction();

        try {
            // Verify receiving account exists
            $stmt_acc = $conn->prepare("SELECT * FROM accounts WHERE account_id = ?");
            $stmt_acc->execute([$account_id]);
            $account_data = $stmt_acc->fetch();
            if (!$account_data) {
                throw new Exception($lang['err_account_not_found']);
            }

            // Get customer details
            $stmt_c = $conn->prepare("SELECT name FROM customers WHERE customer_id = ?");
            $stmt_c->execute([$customer_id]);
            $cust_data = $stmt_c->fetch();
            $customer_name = $cust_data ? $cust_data["name"] : "Customer #$customer_id";

            // Get customer's unpaid sales
            $sql = "SELECT
                        s.sale_id,
                        COALESCE((
                            SELECT SUM(si.quantity * si.selling_price)
                            FROM sale_items si
                            WHERE si.sale_id = s.sale_id
                        ), 0) AS sale_total,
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

            $total_debt = 0;
            foreach ($sales as $s) {
                $d = $s["sale_total"] - $s["paid"];
                if ($d > 0) {
                    $total_debt += $d;
                }
            }

            if ($total_debt <= 0.0001) {
                throw new Exception($lang['err_no_outstanding_debt']);
            }

            if ($amount > ($total_debt + 0.0001)) {
                throw new Exception(sprintf($lang['err_payment_exceeds_debt'], number_format($amount, 2), number_format($total_debt, 2)));
            }

            // 1. Create payment with account_id
            $sql = "INSERT INTO payments (customer_id, amount, payment_date, account_id) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$customer_id, $amount, $payment_date, $account_id]);
            $payment_id = $conn->lastInsertId();

            $remaining_payment = $amount;

            // 2. Allocate payment to oldest unpaid sales first
            foreach ($sales as $sale) {
                if ($remaining_payment <= 0.0001) {
                    break;
                }

                $debt = $sale["sale_total"] - $sale["paid"];
                if ($debt <= 0.0001) {
                    continue;
                }

                $allocated = min($remaining_payment, $debt);

                $sql_alloc = "INSERT INTO payment_allocations (payment_id, sale_id, amount) VALUES (?, ?, ?)";
                $stmt_alloc = $conn->prepare($sql_alloc);
                $stmt_alloc->execute([$payment_id, $sale["sale_id"], $allocated]);

                $remaining_payment -= $allocated;
            }

            // 3. Automatically create IN transaction in account_transactions
            $tx_desc = "Payment from " . $customer_name . " (Payment #" . $payment_id . ")";
            $sql_tx = "INSERT INTO account_transactions (account_id, transaction_type, amount, transaction_date, description) VALUES (?, 'IN', ?, ?, ?)";
            $stmt_tx = $conn->prepare($sql_tx);
            $stmt_tx->execute([$account_id, $amount, $payment_date, $tx_desc]);

            $conn->commit();
            $acc_display = $account_data["person_name"] . " — " . $account_data["account_name"];
            $success = sprintf($lang['msg_payment_success'], number_format($amount, 2), htmlspecialchars($acc_display));
            $selected_customer_id = $customer_id;
            $selected_account_id = $account_id;

        } catch (Exception $e) {
            $conn->rollBack();
            $error = $e->getMessage();
        }
    }
}

$page_title = $lang['payments'];
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2><?php echo $lang['record_customer_payment']; ?></h2>
        <div>
            <a href="../customers/index.php" class="btn btn-secondary"><?php echo $lang['customers_list']; ?></a>
            <a href="../accounts/index.php" class="btn btn-secondary"><?php echo $lang['accounts']; ?></a>
        </div>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if (empty($accounts)): ?>
        <div class="alert alert-warning">
            <?php echo $lang['err_no_accounts_for_payment']; ?>
        </div>
    <?php else: ?>
        <form method="POST">
            <div class="form-group">
                <label for="customer_id"><?php echo $lang['customer']; ?> *</label>
                <select name="customer_id" id="customer_id" required>
                    <option value=""><?php echo $lang['select_customer']; ?></option>
                    <?php foreach ($customers as $customer): ?>
                        <option value="<?php echo $customer["customer_id"]; ?>" <?php echo ($selected_customer_id === (int)$customer["customer_id"]) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($customer["name"]); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="debtBox" style="background: #f1f5f9; padding: 0.75rem; border-radius: 4px; margin-bottom: 1rem;">
                <strong><?php echo $lang['current_debt']; ?>: </strong><span id="debtDisplay" style="color: #dc2626; font-weight: bold;">$0.00</span>
            </div>

            <div class="form-group">
                <label for="account_id"><?php echo $lang['deposit_into_account']; ?></label>
                <select name="account_id" id="account_id" required>
                    <option value=""><?php echo $lang['select_receiving_account']; ?></option>
                    <?php foreach ($accounts as $acc): ?>
                        <option value="<?php echo $acc["account_id"]; ?>" <?php echo ($selected_account_id === (int)$acc["account_id"]) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($acc["person_name"] . " — " . $acc["account_name"]); ?>
                            <?php if (!empty($acc["account_number"])): ?>
                                (<?php echo htmlspecialchars($acc["account_number"]); ?>)
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="amount"><?php echo $lang['payment_amount']; ?> ($) *</label>
                <input type="number" step="0.01" min="0.01" id="amount" name="amount" placeholder="<?php echo htmlspecialchars($lang['payment_amount']); ?>" required>
            </div>

            <div class="form-group">
                <label for="payment_date"><?php echo $lang['date']; ?> *</label>
                <input type="date" id="payment_date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <button type="submit" class="btn btn-success" style="width: 100%; margin-top: 0.5rem; font-size: 1rem; padding: 0.75rem;">
                <?php echo $lang['save_payment_credit']; ?>
            </button>
        </form>
    <?php endif; ?>
</div>

<script>
const customerSelect = document.getElementById("customer_id");
const debtDisplay = document.getElementById("debtDisplay");

function updateDebt() {
    if (!customerSelect) return;
    const customerId = customerSelect.value;
    if (customerId === "") {
        debtDisplay.textContent = "$0.00";
        return;
    }

    fetch("get_debt.php?customer_id=" + encodeURIComponent(customerId))
        .then(response => response.text())
        .then(debt => {
            const num = parseFloat(debt) || 0;
            debtDisplay.textContent = "$" + num.toFixed(2);
        })
        .catch(() => {
            debtDisplay.textContent = <?php echo json_encode($lang['err_fetching_debt']); ?>;
        });
}

if (customerSelect) {
    customerSelect.addEventListener("change", updateDebt);
    if (customerSelect.value) {
        updateDebt();
    }
}
</script>

<?php require "../includes/footer.php"; ?>