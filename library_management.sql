-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 07, 2026 at 08:30 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `library_management`
--

-- --------------------------------------------------------

--
-- Table structure for table `book`
--

CREATE TABLE `book` (
  `book_id` varchar(5) NOT NULL,
  `book_category` varchar(255) NOT NULL,
  `title` varchar(255) NOT NULL,
  `author` varchar(255) NOT NULL,
  `book_price` decimal(10,2) DEFAULT NULL,
  `book_isbn` varchar(17) DEFAULT NULL,
  `book_status` enum('Available','Borrowed','Lost','Under Repair') DEFAULT 'Available',
  `book_description` varchar(255) DEFAULT NULL,
  `book_quantity` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `book`
--

INSERT INTO `book` (`book_id`, `book_category`, `title`, `author`, `book_price`, `book_isbn`, `book_status`, `book_description`, `book_quantity`) VALUES
('B0001', 'Education', 'The King', 'CWH', 39.90, '9780000000087', 'Borrowed', '', 1),
('B0002', 'Education', 'Lion King', 'Gary', 39.90, '9780000000092', 'Under Repair', '', 5),
('B0003', 'Fiction', 'The Silent Forest', 'Alex Morgan', 35.90, '9780000000002', 'Available', 'A fictional story about a mysterious forest.', 5),
('B0004', 'Fiction', 'Beyond the Stars', 'Emily Carter', 42.00, '9780000000019', 'Available', 'A fictional adventure beyond the stars.', 4),
('B0005', 'Technology', 'Introduction to Python', 'David Miller', 59.90, '9780000000026', 'Available', 'An introduction to Python programming.', 6),
('B0006', 'Technology', 'Web Development Basics', 'James Wilson', 65.00, '9780000000033', 'Available', 'Basic concepts of HTML CSS and web development.', 5),
('B0007', 'Science', 'The World of Physics', 'Michael Brown', 48.50, '9780000000040', 'Available', 'An introduction to fundamental physics.', 4),
('B0008', 'Science', 'Exploring the Universe', 'Sarah Johnson', 52.90, '9780000000057', 'Available', 'An introduction to space and astronomy.', 3),
('B0009', 'Business', 'Principles of Management', 'Robert Smith', 55.00, '9780000000064', 'Available', 'Basic principles of business management.', 5),
('B0010', 'Business', 'Financial Management', 'Daniel Lee', 68.00, '9780000000071', 'Under Repair', 'Introduction to financial management.', 4),
('B0011', 'Education', 'Modern Teaching Methods', 'Laura Green', 39.90, '9780000000088', 'Available', 'Different approaches to modern teaching.', 6),
('B0012', 'Education', 'Learning and Development', 'Olivia White', 45.00, '9780000000095', 'Available', 'Introduction to learning and development.', 5);

-- --------------------------------------------------------

--
-- Table structure for table `booking`
--

CREATE TABLE `booking` (
  `booking_id` varchar(7) NOT NULL,
  `user_id` int(7) NOT NULL,
  `facility_id` varchar(7) NOT NULL,
  `booking_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `booking_status` enum('Pending','Booked','Cancelled') DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `booking`
--

INSERT INTO `booking` (`booking_id`, `user_id`, `facility_id`, `booking_date`, `start_time`, `end_time`, `booking_status`) VALUES
('BG00001', 1000000, 'FY00001', '2026-12-08', '18:00:00', '19:00:00', 'Booked');

-- --------------------------------------------------------

--
-- Table structure for table `facility`
--

CREATE TABLE `facility` (
  `facility_id` varchar(7) NOT NULL,
  `facility_name` varchar(30) NOT NULL,
  `location` varchar(50) NOT NULL,
  `capacity` int(3) NOT NULL,
  `facility_type` varchar(30) NOT NULL,
  `facility_status` enum('Available','Booked','Closed','Under Maintenance') DEFAULT 'Available',
  `facility_description` varchar(100) DEFAULT NULL,
  `facility_image_file` varchar(100) DEFAULT NULL,
  `facility_image_file_2` varchar(100) DEFAULT NULL,
  `facility_image_file_3` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `facility`
--

INSERT INTO `facility` (`facility_id`, `facility_name`, `location`, `capacity`, `facility_type`, `facility_status`, `facility_description`, `facility_image_file`, `facility_image_file_2`, `facility_image_file_3`) VALUES
('FY00001', 'Sleeping Room', 'CITC', 2, 'Private Study Room', 'Available', 'Free to sleep with air conditional', 'assets/uploads/facilities/f23a6271ecd2f6eb8114cf659610a0d3.jpg', 'assets/uploads/facilities/8ee75897cb233224743745b4768d49b5.jpg', 'assets/uploads/facilities/0c4952d6954c34f962001de1cd4b6f24.jpg'),
('FY00002', 'Sleeping Room 2', 'CITC', 2, 'Private Study Room', 'Available', 'Free to sleep with air conditional', 'assets/uploads/facilities/8aab40372bf997c9a96deec1fdaa1aba.jpg', 'assets/uploads/facilities/e17ada3ea5aa0020f74c48db066f6603.jpg', 'assets/uploads/facilities/9c1849faeb607964f861c954cab13560.jpg');

-- --------------------------------------------------------

--
-- Table structure for table `facility_issue`
--

CREATE TABLE `facility_issue` (
  `issue_id` varchar(7) NOT NULL,
  `user_id` int(7) NOT NULL,
  `facility_id` varchar(7) NOT NULL,
  `issue_description` varchar(100) NOT NULL,
  `report_date` date NOT NULL,
  `admin_reply_status` varchar(30) DEFAULT 'Pending',
  `issue_status` enum('Pending','In Progress','Resolved') NOT NULL DEFAULT 'Pending',
  `issue_image_file` varchar(100) DEFAULT NULL,
  `issue_image_file_2` varchar(255) DEFAULT NULL,
  `issue_image_file_3` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `facility_issue`
--

INSERT INTO `facility_issue` (`issue_id`, `user_id`, `facility_id`, `issue_description`, `report_date`, `admin_reply_status`, `issue_status`, `issue_image_file`, `issue_image_file_2`, `issue_image_file_3`) VALUES
('IS00001', 1000000, 'FY00001', 'No aircorn', '2026-12-07', 'Pending', 'Pending', 'assets/uploads/issues/06cabe17158e55929f60b2d17acb86e4.jpg', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `favourite_list`
--

CREATE TABLE `favourite_list` (
  `favourite_id` varchar(5) NOT NULL,
  `user_id` int(7) NOT NULL,
  `book_id` varchar(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `favourite_list`
--

INSERT INTO `favourite_list` (`favourite_id`, `user_id`, `book_id`) VALUES
('F0001', 1000000, 'B0003');

-- --------------------------------------------------------

--
-- Table structure for table `loan`
--

CREATE TABLE `loan` (
  `loan_id` varchar(5) NOT NULL,
  `book_id` varchar(5) NOT NULL,
  `user_id` int(7) NOT NULL,
  `loan_date` date NOT NULL,
  `due_date` date NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `loan`
--

INSERT INTO `loan` (`loan_id`, `book_id`, `user_id`, `loan_date`, `due_date`) VALUES
('L1032', 'B0002', 1000000, '2026-12-01', '2026-12-08'),
('L2188', 'B0002', 1000000, '2026-12-01', '2026-12-08'),
('L3239', 'B0001', 2506405, '2026-12-01', '2026-12-06'),
('L4733', 'B0001', 1000000, '2026-12-01', '2026-12-08'),
('L4980', 'B0010', 2506405, '2026-12-02', '2026-12-07'),
('L5254', 'B0002', 2506405, '2026-12-01', '2026-12-06'),
('L6049', 'B0001', 1000000, '2026-12-01', '2026-12-08'),
('L6333', 'B0001', 1000000, '2026-12-01', '2026-12-08'),
('L6805', 'B0001', 1000000, '2026-12-01', '2026-12-08'),
('L8064', 'B0001', 1000000, '2026-12-01', '2026-12-08'),
('L8065', 'B0008', 1000000, '2026-12-05', '2026-12-12');

-- --------------------------------------------------------

--
-- Table structure for table `penalty`
--

CREATE TABLE `penalty` (
  `penalty_id` varchar(5) NOT NULL,
  `return_id` varchar(5) NOT NULL,
  `overdue_days` int(11) NOT NULL DEFAULT 0,
  `penalty_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `penalty_status` enum('Unpaid','Paid') DEFAULT 'Unpaid',
  `payment_date` date DEFAULT NULL,
  `stripe_session_id` varchar(255) DEFAULT NULL,
  `stripe_payment_intent` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `penalty`
--

INSERT INTO `penalty` (`penalty_id`, `return_id`, `overdue_days`, `penalty_amount`, `penalty_status`, `payment_date`, `stripe_session_id`, `stripe_payment_intent`) VALUES
('P1869', 'R1358', 0, 39.90, 'Paid', '2026-12-05', 'cs_test_a0TXiYd7aaKE616yLaesVbrrmYd1u0DuTTApZqmWt3iwauU5umprxjYbmq', 'pi_3UjGINCv5eOb67B50eL7ctni'),
('P3053', 'R3519', 0, 68.00, 'Paid', '2026-12-02', NULL, NULL),
('P3054', 'R1763', 0, 39.90, 'Paid', '2026-12-05', 'cs_test_a0xjVoxlgBH938m0T232GwnsglrYJS8EG0lhyzhd7ViDEFL2M0JgO9MGEX', 'pi_3UjGjKCv5eOb67B500SdjKIY'),
('P3055', 'R3023', 0, 39.90, 'Paid', '2026-12-07', 'cs_test_a0ajfyUJtNMeZRacYvEqWjFf2FFTTcBD0sq48o7IzuE4gxvb17whm1pO49', 'pi_3Ujj2NCv5eOb67B51ksSkHvx'),
('P3056', 'R2027', 0, 39.90, 'Paid', '2026-12-07', 'cs_test_a0eFN6LKijFWmubIwfRXilao5jpKJDDdAUBJHb5BL06KRvQhrHQmh2SJtd', 'pi_3Ujj45Cv5eOb67B50dgbE4k4'),
('P3057', 'R6955', 0, 39.90, 'Unpaid', NULL, 'cs_test_a00IoJl58mGcH4eibpz37OdrZ8JkAUM1rFrFbFaK2WUptmvOcLSE5BtRsN', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `reply_facility_issue`
--

CREATE TABLE `reply_facility_issue` (
  `reply_id` varchar(10) NOT NULL,
  `issue_id` varchar(10) NOT NULL,
  `admin_reply_message` text NOT NULL,
  `admin_reply_status` tinyint(1) NOT NULL DEFAULT 0,
  `reply_date` date DEFAULT NULL,
  `reply_image_file` varchar(100) DEFAULT NULL,
  `reply_image_file_2` varchar(255) DEFAULT NULL,
  `reply_image_file_3` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reply_facility_issue`
--

INSERT INTO `reply_facility_issue` (`reply_id`, `issue_id`, `admin_reply_message`, `admin_reply_status`, `reply_date`, `reply_image_file`, `reply_image_file_2`, `reply_image_file_3`) VALUES
('RF00001', 'IS00001', 'Okay', 1, '2026-12-07', 'assets/uploads/replies/e2bf6b36894e334f224c92813d4437b1.jpg', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `return`
--

CREATE TABLE `return` (
  `return_id` varchar(5) NOT NULL,
  `loan_id` varchar(5) NOT NULL,
  `return_date` date NOT NULL,
  `return_status` varchar(30) NOT NULL DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `return`
--

INSERT INTO `return` (`return_id`, `loan_id`, `return_date`, `return_status`) VALUES
('R1358', 'L4733', '2026-12-01', 'Damaged'),
('R1763', 'L6049', '2026-12-01', 'Damaged'),
('R2027', 'L6333', '2026-12-01', 'Damaged'),
('R3023', 'L1032', '2026-12-01', 'Damaged'),
('R3519', 'L4980', '2026-12-02', 'Damaged'),
('R4603', 'L8064', '2026-12-01', 'On-time'),
('R5134', 'L3239', '2026-12-01', 'On-time'),
('R6955', 'L2188', '2026-12-01', 'Damaged'),
('R6965', 'L6805', '2026-12-01', 'Pending'),
('R9082', 'L5254', '2026-12-01', 'Pending');

-- --------------------------------------------------------

--
-- Table structure for table `user`
--

CREATE TABLE `user` (
  `user_id` int(7) NOT NULL,
  `email` varchar(100) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `contact_number` varchar(15) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('Student','Staff','Admin') NOT NULL,
  `account_status` enum('Active','BlackListed') DEFAULT 'Active',
  `profile_picture` varchar(255) DEFAULT NULL,
  `verified_status` tinyint(1) DEFAULT 0,
  `verification_link` varchar(255) DEFAULT NULL,
  `verification_expires` datetime DEFAULT NULL,
  `password_reset_token` varchar(64) DEFAULT NULL,
  `password_reset_expires` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `user`
--

INSERT INTO `user` (`user_id`, `email`, `full_name`, `contact_number`, `password`, `role`, `account_status`, `profile_picture`, `verified_status`, `verification_link`, `verification_expires`, `password_reset_token`, `password_reset_expires`) VALUES
(1000000, 'admin@library.local', 'Library Admin', '', '$2y$10$.naChUcyHwG0rIV0YJWAzuCQ1Al3r77A2.V4lSqpyJ5UdSYNXl6z2', 'Admin', 'Active', 'assets/uploads/profiles/profile_1000000_00e531e5056764f1.jpg', 1, NULL, NULL, NULL, NULL),
(1112233, 'cheongjn-wm25@student.tarc.edu.my', 'Jia Ni', '01116599298', '$2y$10$coT/AxBb.fbXd6SWUh3izOep1kDQXmdF2D78Q8gtWTZNSx1ByYKqa', 'Student', 'Active', NULL, 1, NULL, NULL, NULL, NULL),
(2506197, 'changjy-wm25@student.tarc.edu.my', 'Jiayao', '0102417838', '$2y$10$mtX5NwaDCOKYDoSPu/FR6.0Qtt3P8FAeK.sR6558YFeOOG.LYZPRq', 'Student', 'Active', NULL, 0, '6f3ee23e8614214b629b7ca5cbee4f03910dc9c48184cfc1e26bfd4161df55f3', '2026-12-01 20:56:02', NULL, NULL),
(2506198, 'zhangjiayao012@gmail.com', 'Jiayao', '0102417837', '$2y$10$V4lH2fwGqF68TCw62/bazOAeyyXwuLOO5kviiAD3eXKg2ENfe0Zw2', 'Student', 'Active', NULL, 1, NULL, NULL, NULL, NULL),
(2506405, 'hongsz-wm25@student.tarc.edu.my', 'ShenZhe', '01130230453', '$2y$10$4d5G.2FQhajSu5VG3dOyX.WJcYWGEnp.7BVHgAYtQ8LhdULamU2ma', 'Student', 'Active', 'assets/uploads/profiles/profile_2506405_3663d4af26f0de52.jpg', 1, NULL, NULL, NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `book`
--
ALTER TABLE `book`
  ADD PRIMARY KEY (`book_id`);

--
-- Indexes for table `booking`
--
ALTER TABLE `booking`
  ADD PRIMARY KEY (`booking_id`),
  ADD KEY `fk_booking_user` (`user_id`),
  ADD KEY `fk_booking_facility` (`facility_id`);

--
-- Indexes for table `facility`
--
ALTER TABLE `facility`
  ADD PRIMARY KEY (`facility_id`);

--
-- Indexes for table `facility_issue`
--
ALTER TABLE `facility_issue`
  ADD PRIMARY KEY (`issue_id`),
  ADD KEY `fk_issue_user` (`user_id`),
  ADD KEY `fk_issue_facility` (`facility_id`);

--
-- Indexes for table `favourite_list`
--
ALTER TABLE `favourite_list`
  ADD PRIMARY KEY (`favourite_id`),
  ADD UNIQUE KEY `unique_user_book` (`user_id`,`book_id`),
  ADD KEY `fk_favourite_book` (`book_id`);

--
-- Indexes for table `loan`
--
ALTER TABLE `loan`
  ADD PRIMARY KEY (`loan_id`),
  ADD KEY `fk_loan_book` (`book_id`),
  ADD KEY `fk_loan_user` (`user_id`);

--
-- Indexes for table `penalty`
--
ALTER TABLE `penalty`
  ADD PRIMARY KEY (`penalty_id`),
  ADD KEY `fk_penalty_return` (`return_id`);

--
-- Indexes for table `reply_facility_issue`
--
ALTER TABLE `reply_facility_issue`
  ADD PRIMARY KEY (`reply_id`),
  ADD KEY `issue_id` (`issue_id`);

--
-- Indexes for table `return`
--
ALTER TABLE `return`
  ADD PRIMARY KEY (`return_id`),
  ADD UNIQUE KEY `unique_return_loan` (`loan_id`);

--
-- Indexes for table `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `unique_user_email` (`email`);

--
-- Constraints for dumped tables
--

--
-- Constraints for table `booking`
--
ALTER TABLE `booking`
  ADD CONSTRAINT `fk_booking_facility` FOREIGN KEY (`facility_id`) REFERENCES `facility` (`facility_id`),
  ADD CONSTRAINT `fk_booking_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`);

--
-- Constraints for table `facility_issue`
--
ALTER TABLE `facility_issue`
  ADD CONSTRAINT `fk_issue_facility` FOREIGN KEY (`facility_id`) REFERENCES `facility` (`facility_id`),
  ADD CONSTRAINT `fk_issue_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`);

--
-- Constraints for table `favourite_list`
--
ALTER TABLE `favourite_list`
  ADD CONSTRAINT `fk_favourite_book` FOREIGN KEY (`book_id`) REFERENCES `book` (`book_id`),
  ADD CONSTRAINT `fk_favourite_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`);

--
-- Constraints for table `loan`
--
ALTER TABLE `loan`
  ADD CONSTRAINT `fk_loan_book` FOREIGN KEY (`book_id`) REFERENCES `book` (`book_id`),
  ADD CONSTRAINT `fk_loan_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`);

--
-- Constraints for table `penalty`
--
ALTER TABLE `penalty`
  ADD CONSTRAINT `fk_penalty_return` FOREIGN KEY (`return_id`) REFERENCES `return` (`return_id`);

--
-- Constraints for table `return`
--
ALTER TABLE `return`
  ADD CONSTRAINT `fk_return_loan` FOREIGN KEY (`loan_id`) REFERENCES `loan` (`loan_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;


-- =====================================================================
-- Tutor feedback changes (same as database/tutor_feedback_update.sql)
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


-- =====================================================================
-- Card processing fee - run AFTER stripe_card_update.sql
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
