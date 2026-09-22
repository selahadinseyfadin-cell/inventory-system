<?php
require "../includes/auth_check.php";
require "../config/database.php";

$customers = $conn->query("SELECT * FROM customers ORDER BY name")->fetchAll();
$selected_customer_id = (int)($_GET["customer_id"] ?? 0);

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $customer_id = (int)($_POST["customer_id"] ?? 0);
    $amount = (float)($_POST["amount"] ?? 0);
    $payment_date = trim($_POST["payment_date"] ?? date("Y-m-d"));

    if ($customer_id <= 0 || $amount <= 0 || empty($payment_date)) {
        $error = "Please select a customer and enter a valid payment amount (>0) and date.";
    } else {
        $conn->beginTransaction();

        try {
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
                throw new Exception("This customer has no outstanding debt.");
            }

            if ($amount > ($total_debt + 0.0001)) {
                throw new Exception("Payment amount ($" . number_format($amount, 2) . ") exceeds total outstanding debt ($" . number_format($total_debt, 2) . ").");
            }

            // Create payment
            $sql = "INSERT INTO payments (customer_id, amount, payment_date) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$customer_id, $amount, $payment_date]);
            $payment_id = $conn->lastInsertId();

            $remaining_payment = $amount;

            // Allocate payment to oldest unpaid sales first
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

            $conn->commit();
            $success = "Payment of $" . number_format($amount, 2) . " recorded and allocated successfully!";
            $selected_customer_id = $customer_id;

        } catch (Exception $e) {
            $conn->rollBack();
            $error = $e->getMessage();
        }
    }
}

$page_title = "Record Payment";
require "../includes/header.php";
?>

<div class="card" style="max-width: 600px; margin: 0 auto;">
    <div class="header-actions">
        <h2>Record Customer Payment</h2>
        <a href="../customers/index.php" class="btn btn-secondary">Customers List</a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label for="customer_id">Select Customer *</label>
            <select name="customer_id" id="customer_id" required>
                <option value="">-- Choose Customer --</option>
                <?php foreach ($customers as $customer): ?>
                    <option value="<?php echo $customer["customer_id"]; ?>" <?php echo ($selected_customer_id === (int)$customer["customer_id"]) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($customer["name"]); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div id="debtBox" style="background: #f1f5f9; padding: 0.75rem; border-radius: 4px; margin-bottom: 1rem;">
            <strong>Current Debt: </strong><span id="debtDisplay" style="color: #dc2626; font-weight: bold;">$0.00</span>
        </div>

        <div class="form-group">
            <label for="amount">Payment Amount ($) *</label>
            <input type="number" step="0.01" min="0.01" id="amount" name="amount" placeholder="e.g. 500.00" required>
        </div>

        <div class="form-group">
            <label for="payment_date">Payment Date *</label>
            <input type="date" id="payment_date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
        </div>

        <button type="submit" class="btn btn-success" style="width: 100%; margin-top: 0.5rem;">Save Payment</button>
    </form>
</div>

<script>
const customerSelect = document.getElementById("customer_id");
const debtDisplay = document.getElementById("debtDisplay");

function updateDebt() {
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
            debtDisplay.textContent = "Error fetching debt";
        });
}

customerSelect.addEventListener("change", updateDebt);
if (customerSelect.value) {
    updateDebt();
}
</script>

<?php require "../includes/footer.php"; ?>