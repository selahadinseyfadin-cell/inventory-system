<?php
require "../includes/auth_check.php";
require "../config/database.php";

$customer_id = (int)($_GET["customer_id"] ?? 0);

// Guard: reject invalid/missing customer IDs immediately
if ($customer_id <= 0) {
    echo "0.00";
    exit;
}

$sql = "SELECT
            COALESCE(SUM(
                sale_total - paid
            ), 0) AS debt
        FROM (
            SELECT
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
        ) AS customer_sales";

$stmt = $conn->prepare($sql);
$stmt->execute([$customer_id]);
$result = $stmt->fetch();

echo number_format((float)($result["debt"] ?? 0), 2, '.', '');