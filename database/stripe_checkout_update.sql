-- =====================================================================
-- Stripe Checkout page - run AFTER stripe_card_update.sql
-- =====================================================================
-- Run this ONCE on an existing database (phpMyAdmin -> SQL tab).
-- A fresh import of library_management.sql already includes it.
--
-- The card is checked on our page, then the user is redirected to
-- Stripe's payment page. This column remembers that page (session id).
-- =====================================================================

ALTER TABLE `penalty`
  ADD COLUMN `stripe_session_id` varchar(255) DEFAULT NULL AFTER `card_id`;
