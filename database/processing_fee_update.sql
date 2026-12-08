-- =====================================================================
-- Card processing fee - run AFTER stripe_checkout_update.sql
-- =====================================================================
-- Run this ONCE on an existing database (phpMyAdmin -> SQL tab).
-- A fresh import of library_management.sql already includes it.
--
-- Card payments add a processing fee (config/app.php, RM 1.50) so even
-- small penalties are above Stripe's RM 2.00 minimum. The fee paid is
-- kept here so the receipt can show it. Counter payments: 0.00.
-- =====================================================================

ALTER TABLE `penalty`
  ADD COLUMN `processing_fee` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `penalty_amount`;
