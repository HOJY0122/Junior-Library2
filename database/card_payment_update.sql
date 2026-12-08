-- =====================================================================
-- Card payment (own system, no Stripe) - run AFTER tutor_feedback_update.sql
-- =====================================================================
-- Run this ONCE on an existing database (phpMyAdmin -> SQL tab).
-- A fresh import of library_management.sql already includes it.
-- Safe to run whether or not the old Stripe updates were run before.
--
-- Payment is checked only against the payment_card table:
-- holder name, expiry, CVV, status and balance. The balance is deducted.
-- =====================================================================


-- 1. Cards: brand + balance ----------------------------------------------

ALTER TABLE `payment_card`
  ADD COLUMN IF NOT EXISTS `card_brand` varchar(20) NOT NULL DEFAULT 'Visa' AFTER `card_number`,
  ADD COLUMN IF NOT EXISTS `card_balance` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `cvv`;


-- 2. Dummy cards (DEMO DATA ONLY - not real cards) -----------------------
--
--  ID     Name           Card number           Expiry   CVV  Balance   Result
--  C0001  ALI BIN AHMAD  4242 4242 4242 4242   12/2029  123  RM 500    Paid
--  C0002  TAN MEI LING   5555 5555 5555 4444   08/2028  456  RM 1000   Paid (Mastercard)
--  C0003  LIM WEI JIE    4000 0000 0000 9995   06/2030  789  RM 5      Insufficient balance
--  C0004  SITI AMINAH    4000 0000 0000 0069   01/2024  321  RM 300    Card has expired
--  C0005  KUMAR RAJ      4000 0000 0000 0119   11/2029  654  RM 300    Card is blocked
--  C0006  WONG KAR MUN   4000 0000 0000 0127   03/2029  111  RM 200    Paid
--  C0007  NURUL HUDA     4000 0000 0000 0002   09/2029  222  RM 0      Insufficient balance

-- Free the old numbers first (card_number is UNIQUE).
UPDATE `payment_card` SET `card_number` = CONCAT('9', SUBSTRING(`card_id`, 2), '00000000000');

INSERT INTO `payment_card`
  (`card_id`, `card_holder`, `card_number`, `card_brand`, `expiry_month`, `expiry_year`, `cvv`, `card_balance`, `card_status`)
VALUES
  ('C0001', 'ALI BIN AHMAD', '4242424242424242', 'Visa',       12, 2029, '123',  500.00, 'Active'),
  ('C0002', 'TAN MEI LING',  '5555555555554444', 'Mastercard',  8, 2028, '456', 1000.00, 'Active'),
  ('C0003', 'LIM WEI JIE',   '4000000000009995', 'Visa',        6, 2030, '789',    5.00, 'Active'),
  ('C0004', 'SITI AMINAH',   '4000000000000069', 'Visa',        1, 2024, '321',  300.00, 'Active'),
  ('C0005', 'KUMAR RAJ',     '4000000000000119', 'Visa',       11, 2029, '654',  300.00, 'Blocked'),
  ('C0006', 'WONG KAR MUN',  '4000000000000127', 'Visa',        3, 2029, '111',  200.00, 'Active'),
  ('C0007', 'NURUL HUDA',    '4000000000000002', 'Visa',        9, 2029, '222',    0.00, 'Active')
ON DUPLICATE KEY UPDATE
  `card_holder`  = VALUES(`card_holder`),
  `card_number`  = VALUES(`card_number`),
  `card_brand`   = VALUES(`card_brand`),
  `expiry_month` = VALUES(`expiry_month`),
  `expiry_year`  = VALUES(`expiry_year`),
  `cvv`          = VALUES(`cvv`),
  `card_balance` = VALUES(`card_balance`),
  `card_status`  = VALUES(`card_status`);

-- Remove any other card (from older test data) that no penalty uses.
DELETE FROM `payment_card`
WHERE `card_id` NOT IN ('C0001','C0002','C0003','C0004','C0005','C0006','C0007')
AND `card_id` NOT IN (SELECT `card_id` FROM `penalty` WHERE `card_id` IS NOT NULL);


-- 3. Penalty: optional card fee, no Stripe columns -----------------------

ALTER TABLE `penalty`
  ADD COLUMN IF NOT EXISTS `processing_fee` decimal(10,2) NOT NULL DEFAULT 0.00 AFTER `penalty_amount`,
  DROP COLUMN IF EXISTS `stripe_payment_intent`,
  DROP COLUMN IF EXISTS `stripe_receipt_url`,
  DROP COLUMN IF EXISTS `stripe_session_id`;
