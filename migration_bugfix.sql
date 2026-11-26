-- =============================================================================
-- Migration Script: Bug Fixes
-- Apply this once to an existing live inventory_db database.
-- Safe to run multiple times (uses IF NOT EXISTS / ALTER IGNORE).
-- =============================================================================

-- -----------------------------------------------------------------------
-- Bug 3 Fix: Add missing payment_method column to sales table
-- -----------------------------------------------------------------------
ALTER TABLE `sales`
    ADD COLUMN IF NOT EXISTS `payment_method`
        ENUM('cash','credit','bank_transfer') NOT NULL DEFAULT 'cash'
    AFTER `customer_id`;

-- -----------------------------------------------------------------------
-- Bug 5 Diagnostic: Show payments with no account recorded
-- These $118k+ payments were inserted by old code before account tracking
-- was added. Run this SELECT first to see how many rows need attention.
-- -----------------------------------------------------------------------
-- SELECT payment_id, customer_id, amount, payment_date
-- FROM payments
-- WHERE account_id IS NULL
-- ORDER BY payment_date ASC;

-- -----------------------------------------------------------------------
-- Bug 5 Fix: Assign a default account to all NULL-account payments.
-- IMPORTANT: Replace <YOUR_ACCOUNT_ID> with the real account_id from
-- the `accounts` table where this legacy cash was held (e.g. 1 for cash box).
-- -----------------------------------------------------------------------
-- UPDATE `payments`
-- SET account_id = <YOUR_ACCOUNT_ID>
-- WHERE account_id IS NULL;

-- -----------------------------------------------------------------------
-- Bug 5 Fix (part 2): Create the missing account_transactions IN rows
-- for every payment that had account_id IS NULL (now fixed above).
-- Run AFTER updating account_id above. Replace <YOUR_ACCOUNT_ID> again.
-- -----------------------------------------------------------------------
-- INSERT INTO account_transactions (account_id, transaction_type, amount, transaction_date, description)
-- SELECT
--     p.account_id,
--     'IN',
--     p.amount,
--     p.payment_date,
--     CONCAT('Backfill: Payment #', p.payment_id, ' from Customer #', p.customer_id)
-- FROM payments p
-- WHERE p.account_id = <YOUR_ACCOUNT_ID>
--   AND NOT EXISTS (
--       SELECT 1 FROM account_transactions t
--       WHERE t.account_id = p.account_id
--         AND t.amount = p.amount
--         AND t.transaction_date = p.payment_date
--         AND t.description LIKE CONCAT('%Payment #', p.payment_id, '%')
--   );

-- -----------------------------------------------------------------------
-- Bug 6 Diagnostic: Find orphan payments with zero allocations
-- Payment #2 ($5000, Customer 1) has no payment_allocations row.
-- -----------------------------------------------------------------------
-- SELECT p.payment_id, p.customer_id, p.amount, p.payment_date,
--        COALESCE(SUM(pa.amount), 0) AS allocated
-- FROM payments p
-- LEFT JOIN payment_allocations pa ON p.payment_id = pa.payment_id
-- GROUP BY p.payment_id
-- HAVING allocated < p.amount
-- ORDER BY p.payment_id;

-- -----------------------------------------------------------------------
-- Bug 6 Fix: Manually allocate payment #2 to the correct sale.
-- Check which sale(s) Customer 1 still owes on, then run:
-- INSERT INTO payment_allocations (payment_id, sale_id, amount)
-- VALUES (2, <SALE_ID>, 5000.00);
-- -----------------------------------------------------------------------
