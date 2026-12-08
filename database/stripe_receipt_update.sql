-- =====================================================================
-- Stripe receipt link - run AFTER processing_fee_update.sql
-- =====================================================================
-- Run this ONCE on an existing database (phpMyAdmin -> SQL tab).
-- A fresh import of library_management.sql already includes it.
--
-- The card is typed once on our page, checked in the database, then
-- charged through Stripe by the server. Stripe's own receipt page link
-- is saved so the receipt can open it.
-- (stripe_session_id was only used by the old redirect version.)
-- =====================================================================

ALTER TABLE `penalty`
  ADD COLUMN IF NOT EXISTS `stripe_receipt_url` varchar(500) DEFAULT NULL AFTER `stripe_payment_intent`,
  DROP COLUMN IF EXISTS `stripe_session_id`;
