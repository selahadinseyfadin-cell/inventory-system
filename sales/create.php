<?php
require "../includes/auth_check.php";
require "../config/database.php";

$products = $conn->query("SELECT * FROM products ORDER BY name")->fetchAll();
$customers = $conn->query("SELECT * FROM customers ORDER BY name")->fetchAll();
$accounts = $conn->query("SELECT * FROM accounts ORDER BY person_name ASC, account_name ASC")->fetchAll();

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $customer_mode = trim($_POST["customer_mode"] ?? "walkin");
    $customer_id = null;

    $sale_date = trim($_POST["sale_date"] ?? date("Y-m-d"));
    $amount_paid = isset($_POST["amount_paid"]) && $_POST["amount_paid"] !== '' ? (float)$_POST["amount_paid"] : 0.0;
    $account_id = (int)($_POST["account_id"] ?? 0);

    // Payment method
    $allowed_methods = ['cash', 'credit', 'bank_transfer'];
    $payment_method = trim($_POST["payment_method"] ?? "cash");
    if (!in_array($payment_method, $allowed_methods)) {
        $payment_method = 'cash';
    }

    $product_ids = $_POST["product_id"] ?? [];
    $quantities = $_POST["quantity"] ?? [];
    $selling_prices = $_POST["selling_price"] ?? [];

    // Filter valid items
    $items = [];
    $total_sale_amount = 0;

    if (is_array($product_ids)) {
        for ($i = 0; $i < count($product_ids); $i++) {
            $pid = (int)($product_ids[$i] ?? 0);
            $qty = (float)($quantities[$i] ?? 0);
            $price = (float)($selling_prices[$i] ?? 0);

            if ($pid > 0 && $qty > 0 && $price >= 0) {
                $items[] = [
                    "product_id" => $pid,
                    "quantity" => $qty,
                    "selling_price" => $price,
                    "subtotal" => $qty * $price
                ];
                $total_sale_amount += ($qty * $price);
            }
        }
    }

    if (empty($items)) {
        $error = $lang['err_sale_item_required'];
    } elseif ($customer_mode === "walkin" && $payment_method === "credit") {
        $error = $lang['err_walkin_credit_not_allowed'];
    } elseif ($amount_paid < 0) {
        $error = $lang['err_amount_negative'];
    } elseif ($amount_paid > $total_sale_amount) {
        $error = sprintf($lang['err_amount_exceeds_total'], number_format($amount_paid, 2), number_format($total_sale_amount, 2));
    } elseif (in_array($payment_method, ['cash', 'bank_transfer']) && $amount_paid <= 0) {
        // Bug fix: cash/bank_transfer must have a payment recorded; use credit mode for deferred payment
        $error = $lang['err_cash_requires_payment'];
    } else {
        $conn->beginTransaction();

        try {
            // Handle Customer Registration / Selection
            if ($customer_mode === "new") {
                $new_name = trim($_POST["new_customer_name"] ?? "");
                $new_phone = trim($_POST["new_customer_phone"] ?? "");
                $new_address = trim($_POST["new_customer_address"] ?? "");

                if ($new_name === "") {
                    throw new Exception($lang['err_new_customer_name_required']);
                }

                $sql_c = "INSERT INTO customers (name, phone, address) VALUES (?, ?, ?)";
                $stmt_c = $conn->prepare($sql_c);
                $stmt_c->execute([$new_name, $new_phone, $new_address]);
                $customer_id = $conn->lastInsertId();

            } elseif ($customer_mode === "existing") {
                $selected_id = (int)($_POST["existing_customer_id"] ?? 0);
                if ($selected_id <= 0) {
                    throw new Exception($lang['err_choose_existing_customer']);
                }
                $customer_id = $selected_id;
            } else {
                // Walk-in
                $customer_id = null;
            }

            if ($amount_paid > 0) {
                // For all sales: require a receiving account when money changes hands
                if ($account_id <= 0) {
                    throw new Exception(sprintf($lang['err_select_receiving_account'], number_format($amount_paid, 2)));
                }
            }

            // 1. Insert master sale record
            $sql = "INSERT INTO sales (user_id, customer_id, sale_date, payment_method) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                $_SESSION["user_id"],
                $customer_id,
                $sale_date,
                $payment_method
            ]);
            $sale_id = $conn->lastInsertId();

            // 2. Process each sale item with FIFO stock batch depletion
            foreach ($items as $item) {
                $pid = $item["product_id"];
                $qty_needed = $item["quantity"];
                $price = $item["selling_price"];

                // Insert into sale_items
                $sql_item = "INSERT INTO sale_items (sale_id, product_id, quantity, selling_price) VALUES (?, ?, ?, ?)";
                $stmt_item = $conn->prepare($sql_item);
                $stmt_item->execute([$sale_id, $pid, $qty_needed, $price]);
                $sale_item_id = $conn->lastInsertId();

                // Fetch available stock batches for this product ordered FIFO (oldest first)
                $sql_batches = "SELECT 
                                    b.batch_id,
                                    b.quantity,
                                    b.purchase_price,
                                    COALESCE(SUM(sb.quantity_used), 0) AS sold
                                FROM stock_batches b
                                LEFT JOIN sale_batches sb ON b.batch_id = sb.batch_id
                                WHERE b.product_id = ?
                                GROUP BY b.batch_id
                                HAVING b.quantity - sold > 0
                                ORDER BY b.stock_date ASC, b.batch_id ASC";
                $stmt_batches = $conn->prepare($sql_batches);
                $stmt_batches->execute([$pid]);
                $available_batches = $stmt_batches->fetchAll();

                $remaining_qty = $qty_needed;

                foreach ($available_batches as $batch) {
                    if ($remaining_qty <= 0) {
                        break;
                    }

                    $batch_available = $batch["quantity"] - $batch["sold"];
                    $used = min($remaining_qty, $batch_available);

                    $sql_sb = "INSERT INTO sale_batches (sale_item_id, batch_id, quantity_used) VALUES (?, ?, ?)";
                    $stmt_sb = $conn->prepare($sql_sb);
                    $stmt_sb->execute([$sale_item_id, $batch["batch_id"], $used]);

                    $remaining_qty -= $used;
                }

                if ($remaining_qty > 0) {
                    $p_stmt = $conn->prepare("SELECT name FROM products WHERE product_id = ?");
                    $p_stmt->execute([$pid]);
                    $prod_row = $p_stmt->fetch();
                    $pname = $prod_row ? $prod_row["name"] : "Product #$pid";

                    throw new Exception(sprintf($lang['err_insufficient_stock'], $pname, $qty_needed, $remaining_qty));
                }
            }

            // 3. Process payment if amount paid > 0
            if ($amount_paid > 0 && $customer_id !== null) {
                // Registered customer: create payment record + allocation + account transaction
                $stmt_acc = $conn->prepare("SELECT person_name, account_name FROM accounts WHERE account_id = ?");
                $stmt_acc->execute([$account_id]);
                $acc_row = $stmt_acc->fetch();
                if (!$acc_row) {
                    throw new Exception($lang['err_account_not_found']);
                }

                $c_stmt = $conn->prepare("SELECT name FROM customers WHERE customer_id = ?");
                $c_stmt->execute([$customer_id]);
                $c_info = $c_stmt->fetch();
                $c_name = $c_info ? $c_info["name"] : "Customer #$customer_id";

                $sql_pay = "INSERT INTO payments (customer_id, amount, payment_date, account_id) VALUES (?, ?, ?, ?)";
                $stmt_pay = $conn->prepare($sql_pay);
                $stmt_pay->execute([$customer_id, $amount_paid, $sale_date, $account_id]);
                $payment_id = $conn->lastInsertId();

                $sql_alloc = "INSERT INTO payment_allocations (payment_id, sale_id, amount) VALUES (?, ?, ?)";
                $stmt_alloc = $conn->prepare($sql_alloc);
                $stmt_alloc->execute([$payment_id, $sale_id, $amount_paid]);

                // Record the IN transaction on the account
                $tx_desc = "Payment for Sale #" . $sale_id . " - " . $c_name . " (Payment #" . $payment_id . ")";
                $sql_tx = "INSERT INTO account_transactions (account_id, transaction_type, amount, transaction_date, description) VALUES (?, 'IN', ?, ?, ?)";
                $stmt_tx = $conn->prepare($sql_tx);
                $stmt_tx->execute([$account_id, $amount_paid, $sale_date, $tx_desc]);

            } elseif ($amount_paid > 0 && $customer_id === null) {
                // Walk-in customer: no customer record exists, so no payments/allocations row.
                // Record the cash/bank receipt directly as an account IN transaction.
                $stmt_acc = $conn->prepare("SELECT person_name, account_name FROM accounts WHERE account_id = ?");
                $stmt_acc->execute([$account_id]);
                $acc_row = $stmt_acc->fetch();
                if (!$acc_row) {
                    throw new Exception($lang['err_account_not_found']);
                }

                $tx_desc = "Walk-in Cash Sale #" . $sale_id . " (" . ucfirst(str_replace('_', ' ', $payment_method)) . ")";
                $sql_tx = "INSERT INTO account_transactions (account_id, transaction_type, amount, transaction_date, description) VALUES (?, 'IN', ?, ?, ?)";
                $stmt_tx = $conn->prepare($sql_tx);
                $stmt_tx->execute([$account_id, $amount_paid, $sale_date, $tx_desc]);
            }

            $conn->commit();
            header("Location: view.php?id=" . $sale_id . "&msg=created");
            exit;

        } catch (Exception $e) {
            $conn->rollBack();
            $error = $e->getMessage();
        }
    }
}

$page_title = $lang['record_sale'];
require "../includes/header.php";
?>

<div class="card" style="max-width: 800px; margin: 0 auto;">
    <div class="header-actions">
        <h2><?php echo $lang['record_new_sale']; ?></h2>
        <a href="index.php" class="btn btn-secondary"><?php echo $lang['back_to_sales']; ?></a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST" id="saleForm">
        <!-- Customer Section -->
        <div style="background: #f8fafc; padding: 1rem; border-radius: 6px; border: 1px solid #e2e8f0; margin-bottom: 1.25rem;">
            <label style="font-weight: bold; margin-bottom: 0.5rem; display: block;"><?php echo $lang['customer_information']; ?></label>
            
            <div class="radio-group" style="margin-bottom: 0.75rem;">
                <label>
                    <input type="radio" name="customer_mode" value="walkin" checked onchange="toggleCustomerFields()">
                    <?php echo $lang['walkin_cash']; ?>
                </label>
                <label>
                    <input type="radio" name="customer_mode" value="existing" onchange="toggleCustomerFields()">
                    <?php echo $lang['existing_customer']; ?>
                </label>
                <label>
                    <input type="radio" name="customer_mode" value="new" onchange="toggleCustomerFields()">
                    <strong><?php echo $lang['new_customer']; ?></strong>
                </label>
            </div>

            <!-- Existing Customer Select -->
            <div id="existingCustomerBox" style="display: none; margin-top: 0.5rem;">
                <label for="existing_customer_id"><?php echo $lang['select_existing_customer']; ?></label>
                <select name="existing_customer_id" id="existing_customer_id">
                    <option value=""><?php echo $lang['select_customer']; ?></option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?php echo $c["customer_id"]; ?>">
                            <?php echo htmlspecialchars($c["name"]); ?> (<?php echo htmlspecialchars($c["phone"] ?? '-'); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- New Customer Fields -->
            <div id="newCustomerBox" style="display: none; margin-top: 0.5rem;">
                <div class="form-group" style="margin-bottom: 0.65rem;">
                    <label for="new_customer_name"><?php echo $lang['customer_name']; ?> *</label>
                    <input type="text" name="new_customer_name" id="new_customer_name" placeholder="<?php echo htmlspecialchars($lang['full_name_or_company']); ?>">
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem;" class="two-col-grid">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="new_customer_phone"><?php echo $lang['phone_number']; ?></label>
                        <input type="text" name="new_customer_phone" id="new_customer_phone" placeholder="<?php echo htmlspecialchars($lang['phone_placeholder']); ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="new_customer_address"><?php echo $lang['address']; ?></label>
                        <input type="text" name="new_customer_address" id="new_customer_address" placeholder="<?php echo htmlspecialchars($lang['address_placeholder']); ?>">
                    </div>
                </div>
            </div>
        </div>

        <!-- Date -->
        <div class="form-group">
            <label for="sale_date"><?php echo $lang['date']; ?> *</label>
            <input type="date" name="sale_date" id="sale_date" value="<?php echo date('Y-m-d'); ?>" required>
        </div>

        <!-- Payment Method -->
        <div class="form-group">
            <label><?php echo $lang['payment_method']; ?> *</label>
            <div class="radio-group" style="margin-top: 0.25rem;">
                <label>
                    <input type="radio" name="payment_method" value="cash" checked>
                    💵 <?php echo $lang['payment_method_cash']; ?>
                </label>
                <label id="paymentMethodCreditLabel">
                    <input type="radio" name="payment_method" id="payment_method_credit" value="credit">
                    📋 <?php echo $lang['payment_method_credit']; ?>
                </label>
                <label>
                    <input type="radio" name="payment_method" value="bank_transfer">
                    🏦 <?php echo $lang['payment_method_bank_transfer']; ?>
                </label>
            </div>
        </div>

        <!-- Line Items -->
        <h3 style="font-size: 1.1rem; margin-top: 1.25rem; margin-bottom: 0.5rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.3rem;"><?php echo $lang['line_items']; ?></h3>

        <div id="product-rows-container">
            <div class="product-row" style="display: grid; grid-template-columns: 2fr 1fr 1fr auto; gap: 0.5rem; align-items: center; margin-bottom: 0.75rem;">
                <div>
                    <label style="font-size: 0.8rem; margin-bottom: 2px;"><?php echo $lang['product']; ?> *</label>
                    <select name="product_id[]" required onchange="calculateTotal()">
                        <option value=""><?php echo $lang['select_product']; ?></option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?php echo $p["product_id"]; ?>">
                                <?php echo htmlspecialchars($p["name"]) . " (" . htmlspecialchars($p["unit"]) . ")"; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size: 0.8rem; margin-bottom: 2px;"><?php echo $lang['quantity']; ?> *</label>
                    <input type="number" step="0.01" min="0.01" name="quantity[]" placeholder="<?php echo htmlspecialchars($lang['quantity']); ?>" required oninput="calculateTotal()">
                </div>
                <div>
                    <label style="font-size: 0.8rem; margin-bottom: 2px;"><?php echo $lang['unit_price']; ?> ($) *</label>
                    <input type="number" step="0.01" min="0" name="selling_price[]" placeholder="<?php echo htmlspecialchars($lang['price']); ?>" required oninput="calculateTotal()">
                </div>
                <div style="padding-top: 1.2rem;">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="removeRow(this)" style="background: #dc2626; color: #fff;">✕</button>
                </div>
            </div>
        </div>

        <button type="button" class="btn btn-sm btn-secondary" onclick="addProductRow()" style="margin-bottom: 1.25rem;">
            <?php echo $lang['add_item']; ?>
        </button>

        <div style="background: #f8fafc; padding: 1rem; border-radius: 6px; margin-bottom: 1.25rem; display: flex; justify-content: space-between; align-items: center; border: 1px solid #e2e8f0;">
            <span style="font-size: 1.05rem; font-weight: 600;"><?php echo $lang['total_sale_amount']; ?></span>
            <span id="grandTotal" style="font-size: 1.3rem; font-weight: bold; color: #16a34a;">$0.00</span>
        </div>

        <div class="form-group">
            <label for="amount_paid"><?php echo $lang['amount_paid_now']; ?></label>
            <input type="number" step="0.01" min="0" id="amount_paid" name="amount_paid" placeholder="<?php echo htmlspecialchars($lang['amount_paid']); ?>" oninput="toggleAccountField()">
            <small style="color: #64748b;" id="amount_paid_help_text"><?php echo $lang['amount_paid_help']; ?></small>
        </div>

        <div class="form-group" id="accountBox" style="display: none;">
            <label for="account_id"><?php echo $lang['receive_payment_into']; ?></label>
            <select name="account_id" id="account_id">
                <option value=""><?php echo $lang['select_account']; ?></option>
                <?php foreach ($accounts as $acc): ?>
                    <option value="<?php echo $acc["account_id"]; ?>">
                        <?php echo htmlspecialchars($acc["person_name"] . " — " . $acc["account_name"]); ?>
                        <?php if (!empty($acc["account_number"])): ?>
                            (<?php echo htmlspecialchars($acc["account_number"]); ?>)
                        <?php endif; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-success" style="width: 100%; margin-top: 0.5rem; font-size: 1.05rem; padding: 0.75rem;">
            <?php echo $lang['complete_sale']; ?>
        </button>
    </form>
</div>

<script>
function getCustomerMode() {
    const checked = document.querySelector('input[name="customer_mode"]:checked');
    return checked ? checked.value : 'walkin';
}

function getPaymentMethod() {
    const checked = document.querySelector('input[name="payment_method"]:checked');
    return checked ? checked.value : 'cash';
}

function toggleAccountField() {
    const amountPaid = parseFloat(document.getElementById("amount_paid").value) || 0;
    const accountBox = document.getElementById("accountBox");
    const accountSelect = document.getElementById("account_id");
    const mode = getCustomerMode();
    const method = getPaymentMethod();

    // Show account box when:
    // - amount_paid > 0 (any mode), OR
    // - walk-in + cash/bank (account required to record the cash even before amount is typed)
    const showAccount = amountPaid > 0 || (mode === 'walkin' && method !== 'credit');

    if (showAccount) {
        accountBox.style.display = "block";
        accountSelect.setAttribute("required", "required");
    } else {
        accountBox.style.display = "none";
        accountSelect.removeAttribute("required");
        accountSelect.value = "";
    }
}

function toggleCustomerFields() {
    const mode = getCustomerMode();
    const existingBox = document.getElementById('existingCustomerBox');
    const newBox = document.getElementById('newCustomerBox');
    const newNameInput = document.getElementById('new_customer_name');
    const existingSelect = document.getElementById('existing_customer_id');
    const creditLabel = document.getElementById('paymentMethodCreditLabel');
    const creditRadio = document.getElementById('payment_method_credit');
    const cashRadio = document.querySelector('input[name="payment_method"][value="cash"]');

    if (mode === 'existing') {
        existingBox.style.display = 'block';
        newBox.style.display = 'none';
        newNameInput.removeAttribute('required');
        existingSelect.setAttribute('required', 'required');
        creditLabel.style.display = '';
        creditRadio.disabled = false;
    } else if (mode === 'new') {
        existingBox.style.display = 'none';
        newBox.style.display = 'block';
        newNameInput.setAttribute('required', 'required');
        existingSelect.removeAttribute('required');
        creditLabel.style.display = '';
        creditRadio.disabled = false;
    } else {
        // Walk-in
        existingBox.style.display = 'none';
        newBox.style.display = 'none';
        newNameInput.removeAttribute('required');
        existingSelect.removeAttribute('required');
        if (creditRadio.checked) {
            cashRadio.checked = true;
        }
        creditLabel.style.display = 'none';
        creditRadio.disabled = true;
    }

    // Re-evaluate account box visibility whenever customer mode or payment method changes
    toggleAccountField();
}

// Also re-evaluate account box when payment method radio changes
document.querySelectorAll('input[name="payment_method"]').forEach(function(radio) {
    radio.addEventListener('change', toggleAccountField);
});

function addProductRow() {
    const container = document.getElementById("product-rows-container");
    const firstRow = document.querySelector(".product-row");
    const newRow = firstRow.cloneNode(true);

    newRow.querySelector("select").value = "";
    newRow.querySelectorAll("input").forEach(input => input.value = "");
    container.appendChild(newRow);
    calculateTotal();
}

function removeRow(btn) {
    const rows = document.querySelectorAll(".product-row");
    if (rows.length > 1) {
        btn.closest(".product-row").remove();
        calculateTotal();
    } else {
        alert(<?php echo json_encode($lang['err_sale_at_least_one_item']); ?>);
    }
}

function calculateTotal() {
    const rows = document.querySelectorAll(".product-row");
    let total = 0;

    rows.forEach(row => {
        const qty = parseFloat(row.querySelector('input[name="quantity[]"]').value) || 0;
        const price = parseFloat(row.querySelector('input[name="selling_price[]"]').value) || 0;
        total += (qty * price);
    });

    document.getElementById("grandTotal").textContent = "$" + total.toFixed(2);
}

toggleCustomerFields();
</script>

<?php require "../includes/footer.php"; ?>