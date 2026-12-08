-- =====================================================================
-- Tutor feedback update
-- =====================================================================
-- Run this ONCE on an existing database (phpMyAdmin -> SQL tab).
-- A fresh import of library_management.sql already includes all of it.
--
--  1. payment_card table + dummy cards (card payment is checked against
--     the database, Stripe has been removed)
--  2. Penalty: payment_method + card_id, Stripe columns removed
--  3. Book: up to 3 photos per book (same as Facility)
-- =====================================================================


-- ---------------------------------------------------------------------
-- 1. Payment cards (DEMO DATA ONLY - not real cards)
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `payment_card` (
  `card_id` varchar(10) NOT NULL,
  `card_holder` varchar(100) NOT NULL,
  `card_number` varchar(16) NOT NULL,
  `expiry_month` tinyint(2) NOT NULL,
  `expiry_year` smallint(4) NOT NULL,
  `cvv` varchar(4) NOT NULL,
  `card_balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `card_status` enum('Active','Blocked') NOT NULL DEFAULT 'Active',
  PRIMARY KEY (`card_id`),
  UNIQUE KEY `unique_card_number` (`card_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Test cards:
--   C0001  4111 1111 1111 1111  ALI BIN AHMAD   12/2029  CVV 123  RM 500.00  -> pays OK
--   C0002  5555 5555 5555 4444  TAN MEI LING    08/2028  CVV 456  RM 1000.00 -> pays OK
--   C0003  4000 0000 0000 0002  LIM WEI JIE     06/2030  CVV 789  RM 5.00    -> "Insufficient balance"
--   C0004  4000 0000 0000 0069  SITI AMINAH     01/2024  CVV 321  RM 300.00  -> "Card has expired"
--   C0005  4000 0000 0000 0119  KUMAR RAJ       11/2029  CVV 654  RM 300.00  -> "Card is blocked"
INSERT IGNORE INTO `payment_card`
  (`card_id`, `card_holder`, `card_number`, `expiry_month`, `expiry_year`, `cvv`, `card_balance`, `card_status`)
VALUES
  ('C0001', 'ALI BIN AHMAD', '4111111111111111', 12, 2029, '123', 500.00,  'Active'),
  ('C0002', 'TAN MEI LING',  '5555555555554444',  8, 2028, '456', 1000.00, 'Active'),
  ('C0003', 'LIM WEI JIE',   '4000000000000002',  6, 2030, '789', 5.00,    'Active'),
  ('C0004', 'SITI AMINAH',   '4000000000000069',  1, 2024, '321', 300.00,  'Active'),
  ('C0005', 'KUMAR RAJ',     '4000000000000119', 11, 2029, '654', 300.00,  'Blocked');


-- ---------------------------------------------------------------------
-- 2. Penalty: how it was paid
-- ---------------------------------------------------------------------

ALTER TABLE `penalty`
  ADD COLUMN `payment_method` enum('Card','Counter') DEFAULT NULL AFTER `payment_date`,
  ADD COLUMN `card_id` varchar(10) DEFAULT NULL AFTER `payment_method`,
  ADD KEY `fk_penalty_card` (`card_id`),
  ADD CONSTRAINT `fk_penalty_card` FOREIGN KEY (`card_id`) REFERENCES `payment_card` (`card_id`);

-- Penalties paid before this update: online ones were card payments.
UPDATE `penalty`
SET `payment_method` = CASE
        WHEN `stripe_payment_intent` IS NOT NULL THEN 'Card'
        ELSE 'Counter'
    END
WHERE `penalty_status` = 'Paid';

ALTER TABLE `penalty`
  DROP COLUMN `stripe_session_id`,
  DROP COLUMN `stripe_payment_intent`;


-- ---------------------------------------------------------------------
-- 3. Book photos (up to 3, the first one is the main photo)
-- ---------------------------------------------------------------------

ALTER TABLE `book`
  ADD COLUMN `book_image_file` varchar(100) DEFAULT NULL AFTER `book_quantity`,
  ADD COLUMN `book_image_file_2` varchar(100) DEFAULT NULL AFTER `book_image_file`,
  ADD COLUMN `book_image_file_3` varchar(100) DEFAULT NULL AFTER `book_image_file_2`;
