-- =====================================================================
-- Card payment through Stripe (sandbox) - run AFTER tutor_feedback_update.sql
-- =====================================================================
-- Run this ONCE on an existing database (phpMyAdmin -> SQL tab).
-- A fresh import of library_management.sql already includes it.
--
-- The card is checked against payment_card (database), then charged
-- through Stripe test mode. So the dummy cards now use Stripe's sandbox
-- card numbers. Name / expiry / CVV are our own dummy data.
-- Stripe decides approve / decline, so the balance column is removed.
-- =====================================================================


-- 1. Cards: brand column, no balance any more ---------------------------

ALTER TABLE `payment_card`
  ADD COLUMN `card_brand` varchar(20) NOT NULL DEFAULT 'Visa' AFTER `card_number`,
  DROP COLUMN `card_balance`;


-- 2. Dummy cards with Stripe sandbox numbers (DEMO DATA ONLY) ------------
--
--  ID     Name           Card number           Expiry   CVV  Result
--  C0001  ALI BIN AHMAD  4242 4242 4242 4242   12/2029  123  Paid
--  C0002  TAN MEI LING   5555 5555 5555 4444   08/2028  456  Paid (Mastercard)
--  C0003  LIM WEI JIE    4000 0000 0000 9995   06/2030  789  Stripe: insufficient funds
--  C0004  SITI AMINAH    4000 0000 0000 0069   01/2030  321  Stripe: expired card
--  C0005  KUMAR RAJ      4000 0000 0000 0119   11/2029  654  Blocked in OUR database
--  C0006  WONG KAR MUN   4000 0000 0000 0127   03/2029  111  Stripe: incorrect CVC
--  C0007  NURUL HUDA     4000 0000 0000 0002   09/2029  222  Stripe: card declined

-- Free the old numbers first (card_number is UNIQUE).
UPDATE `payment_card` SET `card_number` = CONCAT('9', SUBSTRING(`card_id`, 2), '00000000000');

INSERT INTO `payment_card`
  (`card_id`, `card_holder`, `card_number`, `card_brand`, `expiry_month`, `expiry_year`, `cvv`, `card_status`)
VALUES
  ('C0001', 'ALI BIN AHMAD', '4242424242424242', 'Visa',       12, 2029, '123', 'Active'),
  ('C0002', 'TAN MEI LING',  '5555555555554444', 'Mastercard',  8, 2028, '456', 'Active'),
  ('C0003', 'LIM WEI JIE',   '4000000000009995', 'Visa',        6, 2030, '789', 'Active'),
  ('C0004', 'SITI AMINAH',   '4000000000000069', 'Visa',        1, 2030, '321', 'Active'),
  ('C0005', 'KUMAR RAJ',     '4000000000000119', 'Visa',       11, 2029, '654', 'Blocked'),
  ('C0006', 'WONG KAR MUN',  '4000000000000127', 'Visa',        3, 2029, '111', 'Active'),
  ('C0007', 'NURUL HUDA',    '4000000000000002', 'Visa',        9, 2029, '222', 'Active')
ON DUPLICATE KEY UPDATE
  `card_holder`  = VALUES(`card_holder`),
  `card_number`  = VALUES(`card_number`),
  `card_brand`   = VALUES(`card_brand`),
  `expiry_month` = VALUES(`expiry_month`),
  `expiry_year`  = VALUES(`expiry_year`),
  `cvv`          = VALUES(`cvv`),
  `card_status`  = VALUES(`card_status`);


-- 3. Penalty: remember the Stripe payment ------------------------------

ALTER TABLE `penalty`
  ADD COLUMN `stripe_payment_intent` varchar(255) DEFAULT NULL AFTER `card_id`;
