/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.20-13.1.2-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: library_management
-- ------------------------------------------------------
-- Server version	13.1.2-MariaDB

SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT;
SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS;
SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION;
SET NAMES utf8mb4;
SET @OLD_TIME_ZONE=@@TIME_ZONE;
SET TIME_ZONE='+00:00';
SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;
SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;

--
-- Table structure for table `book`
--

DROP TABLE IF EXISTS `book`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `book` (
  `book_id` varchar(5) NOT NULL,
  `book_category` varchar(255) NOT NULL,
  `title` varchar(255) NOT NULL,
  `author` varchar(255) NOT NULL,
  `book_price` decimal(10,2) DEFAULT NULL,
  `book_isbn` varchar(17) DEFAULT NULL,
  `book_status` enum('Available','Borrowed','Lost','Under Repair') DEFAULT 'Available',
  `book_description` varchar(255) DEFAULT NULL,
  `book_quantity` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`book_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `book`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `book` WRITE;
ALTER TABLE `book` DISABLE KEYS;
INSERT INTO `book` VALUES
('B0001','Education','The King','CWH',39.90,'9780000000087','Under Repair','',1),
('B0002','Education','Lion King','Gary',39.90,'9780000000092','Under Repair','',5),
('B0003','Fiction','The Silent Forest','Alex Morgan',35.90,'9780000000002','Available','A fictional story about a mysterious forest.',5),
('B0004','Fiction','Beyond the Stars','Emily Carter',42.00,'9780000000019','Available','A fictional adventure beyond the stars.',4),
('B0005','Technology','Introduction to Python','David Miller',59.90,'9780000000026','Available','An introduction to Python programming.',6),
('B0006','Technology','Web Development Basics','James Wilson',65.00,'9780000000033','Available','Basic concepts of HTML CSS and web development.',5),
('B0007','Science','The World of Physics','Michael Brown',48.50,'9780000000040','Available','An introduction to fundamental physics.',4),
('B0008','Science','Exploring the Universe','Sarah Johnson',52.90,'9780000000057','Available','An introduction to space and astronomy.',3),
('B0009','Business','Principles of Management','Robert Smith',55.00,'9780000000064','Available','Basic principles of business management.',5),
('B0010','Business','Financial Management','Daniel Lee',68.00,'9780000000071','Under Repair','Introduction to financial management.',4),
('B0011','Education','Modern Teaching Methods','Laura Green',39.90,'9780000000088','Available','Different approaches to modern teaching.',6),
('B0012','Education','Learning and Development','Olivia White',45.00,'9780000000095','Available','Introduction to learning and development.',5);
ALTER TABLE `book` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `booking`
--

DROP TABLE IF EXISTS `booking`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `booking` (
  `booking_id` varchar(7) NOT NULL,
  `user_id` int(7) NOT NULL,
  `facility_id` varchar(7) NOT NULL,
  `booking_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `booking_status` enum('Pending','Booked','Cancelled') DEFAULT 'Pending',
  PRIMARY KEY (`booking_id`),
  KEY `fk_booking_user` (`user_id`),
  KEY `fk_booking_facility` (`facility_id`),
  CONSTRAINT `fk_booking_facility` FOREIGN KEY (`facility_id`) REFERENCES `facility` (`facility_id`),
  CONSTRAINT `fk_booking_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `booking`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `booking` WRITE;
ALTER TABLE `booking` DISABLE KEYS;
ALTER TABLE `booking` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `facility`
--

DROP TABLE IF EXISTS `facility`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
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
  `facility_image_file_3` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`facility_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `facility`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `facility` WRITE;
ALTER TABLE `facility` DISABLE KEYS;
ALTER TABLE `facility` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `facility_issue`
--

DROP TABLE IF EXISTS `facility_issue`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `facility_issue` (
  `issue_id` varchar(7) NOT NULL,
  `user_id` int(7) NOT NULL,
  `facility_id` varchar(7) NOT NULL,
  `issue_description` varchar(100) NOT NULL,
  `report_date` date NOT NULL,
  `admin_reply_status` varchar(30) DEFAULT 'Pending',
  `reply_date` date DEFAULT NULL,
  `admin_reply` text DEFAULT NULL,
  `issue_status` enum('Pending','In Progress','Resolved') NOT NULL DEFAULT 'Pending',
  `issue_image_file` varchar(100) DEFAULT NULL,
  `issue_image_file_2` varchar(255) DEFAULT NULL,
  `issue_image_file_3` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`issue_id`),
  KEY `fk_issue_user` (`user_id`),
  KEY `fk_issue_facility` (`facility_id`),
  CONSTRAINT `fk_issue_facility` FOREIGN KEY (`facility_id`) REFERENCES `facility` (`facility_id`),
  CONSTRAINT `fk_issue_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `facility_issue`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `facility_issue` WRITE;
ALTER TABLE `facility_issue` DISABLE KEYS;
ALTER TABLE `facility_issue` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `favourite_list`
--

DROP TABLE IF EXISTS `favourite_list`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `favourite_list` (
  `favourite_id` varchar(5) NOT NULL,
  `user_id` int(7) NOT NULL,
  `book_id` varchar(5) NOT NULL,
  PRIMARY KEY (`favourite_id`),
  UNIQUE KEY `unique_user_book` (`user_id`,`book_id`),
  KEY `fk_favourite_book` (`book_id`),
  CONSTRAINT `fk_favourite_book` FOREIGN KEY (`book_id`) REFERENCES `book` (`book_id`),
  CONSTRAINT `fk_favourite_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `favourite_list`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `favourite_list` WRITE;
ALTER TABLE `favourite_list` DISABLE KEYS;
INSERT INTO `favourite_list` VALUES
('F0001',1000000,'B0003');
ALTER TABLE `favourite_list` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `loan`
--

DROP TABLE IF EXISTS `loan`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `loan` (
  `loan_id` varchar(5) NOT NULL,
  `book_id` varchar(5) NOT NULL,
  `user_id` int(7) NOT NULL,
  `loan_date` date NOT NULL,
  `due_date` date NOT NULL,
  PRIMARY KEY (`loan_id`),
  KEY `fk_loan_book` (`book_id`),
  KEY `fk_loan_user` (`user_id`),
  CONSTRAINT `fk_loan_book` FOREIGN KEY (`book_id`) REFERENCES `book` (`book_id`),
  CONSTRAINT `fk_loan_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `loan`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `loan` WRITE;
ALTER TABLE `loan` DISABLE KEYS;
INSERT INTO `loan` VALUES
('L1032','B0002',1000000,'2026-12-01','2026-12-08'),
('L2188','B0002',1000000,'2026-12-01','2026-12-08'),
('L3239','B0001',2506405,'2026-12-01','2026-12-06'),
('L4733','B0001',1000000,'2026-12-01','2026-12-08'),
('L4980','B0010',2506405,'2026-12-02','2026-12-07'),
('L5254','B0002',2506405,'2026-12-01','2026-12-06'),
('L6049','B0001',1000000,'2026-12-01','2026-12-08'),
('L6333','B0001',1000000,'2026-12-01','2026-12-08'),
('L6805','B0001',1000000,'2026-12-01','2026-12-08'),
('L8064','B0001',1000000,'2026-12-01','2026-12-08'),
('L8065','B0008',1000000,'2026-12-05','2026-12-12');
ALTER TABLE `loan` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `penalty`
--

DROP TABLE IF EXISTS `penalty`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `penalty` (
  `penalty_id` varchar(5) NOT NULL,
  `return_id` varchar(5) NOT NULL,
  `overdue_days` int(11) NOT NULL DEFAULT 0,
  `penalty_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `penalty_status` enum('Unpaid','Paid') DEFAULT 'Unpaid',
  `payment_date` date DEFAULT NULL,
  `stripe_session_id` varchar(255) DEFAULT NULL,
  `stripe_payment_intent` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`penalty_id`),
  KEY `fk_penalty_return` (`return_id`),
  CONSTRAINT `fk_penalty_return` FOREIGN KEY (`return_id`) REFERENCES `return` (`return_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `penalty`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `penalty` WRITE;
ALTER TABLE `penalty` DISABLE KEYS;
INSERT INTO `penalty` VALUES
('P1869','R1358',0,39.90,'Paid','2026-12-05','cs_test_a0TXiYd7aaKE616yLaesVbrrmYd1u0DuTTApZqmWt3iwauU5umprxjYbmq','pi_3UjGINCv5eOb67B50eL7ctni'),
('P3053','R3519',0,68.00,'Paid','2026-12-02',NULL,NULL),
('P3054','R1763',0,39.90,'Paid','2026-12-05','cs_test_a0xjVoxlgBH938m0T232GwnsglrYJS8EG0lhyzhd7ViDEFL2M0JgO9MGEX','pi_3UjGjKCv5eOb67B500SdjKIY'),
('P3055','R3023',0,39.90,'Unpaid',NULL,NULL,NULL);
ALTER TABLE `penalty` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `reply_facility_issue`
--

DROP TABLE IF EXISTS `reply_facility_issue`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `reply_facility_issue` (
  `reply_id` varchar(10) NOT NULL,
  `issue_id` varchar(10) NOT NULL,
  `admin_reply_message` text NOT NULL,
  `admin_reply_status` tinyint(1) NOT NULL DEFAULT 0,
  `reply_date` date DEFAULT NULL,
  `reply_image_file` varchar(100) DEFAULT NULL,
  `reply_image_file_2` varchar(255) DEFAULT NULL,
  `reply_image_file_3` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`reply_id`),
  KEY `issue_id` (`issue_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `reply_facility_issue`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `reply_facility_issue` WRITE;
ALTER TABLE `reply_facility_issue` DISABLE KEYS;
ALTER TABLE `reply_facility_issue` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `return`
--

DROP TABLE IF EXISTS `return`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
CREATE TABLE `return` (
  `return_id` varchar(5) NOT NULL,
  `loan_id` varchar(5) NOT NULL,
  `return_date` date NOT NULL,
  `return_status` varchar(30) NOT NULL DEFAULT 'Pending',
  PRIMARY KEY (`return_id`),
  UNIQUE KEY `unique_return_loan` (`loan_id`),
  CONSTRAINT `fk_return_loan` FOREIGN KEY (`loan_id`) REFERENCES `loan` (`loan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `return`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `return` WRITE;
ALTER TABLE `return` DISABLE KEYS;
INSERT INTO `return` VALUES
('R1358','L4733','2026-12-01','Damaged'),
('R1763','L6049','2026-12-01','Damaged'),
('R2027','L6333','2026-12-01','Pending'),
('R3023','L1032','2026-12-01','Damaged'),
('R3519','L4980','2026-12-02','Damaged'),
('R4603','L8064','2026-12-01','Pending'),
('R5134','L3239','2026-12-01','On-time'),
('R6955','L2188','2026-12-01','Pending'),
('R6965','L6805','2026-12-01','Pending'),
('R9082','L5254','2026-12-01','Pending');
ALTER TABLE `return` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;

--
-- Table structure for table `user`
--

DROP TABLE IF EXISTS `user`;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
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
  `password_reset_expires` datetime DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `unique_user_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET character_set_client = @saved_cs_client;

--
-- Dumping data for table `user`
--

SET @OLD_AUTOCOMMIT=@@AUTOCOMMIT, @@AUTOCOMMIT=0;
LOCK TABLES `user` WRITE;
ALTER TABLE `user` DISABLE KEYS;
INSERT INTO `user` VALUES
(1000000,'admin@library.local','Library Admin','','$2y$10$.naChUcyHwG0rIV0YJWAzuCQ1Al3r77A2.V4lSqpyJ5UdSYNXl6z2','Admin','Active','assets/uploads/profiles/profile_1000000_00e531e5056764f1.jpg',1,NULL,NULL,NULL,NULL),
(1112233,'cheongjn-wm25@student.tarc.edu.my','Jia Ni','01116599298','$2y$10$coT/AxBb.fbXd6SWUh3izOep1kDQXmdF2D78Q8gtWTZNSx1ByYKqa','Student','Active',NULL,1,NULL,NULL,NULL,NULL),
(2506197,'changjy-wm25@student.tarc.edu.my','Jiayao','0102417838','$2y$10$mtX5NwaDCOKYDoSPu/FR6.0Qtt3P8FAeK.sR6558YFeOOG.LYZPRq','Student','Active',NULL,0,'6f3ee23e8614214b629b7ca5cbee4f03910dc9c48184cfc1e26bfd4161df55f3','2026-12-01 20:56:02',NULL,NULL),
(2506198,'zhangjiayao012@gmail.com','Jiayao','0102417837','$2y$10$V4lH2fwGqF68TCw62/bazOAeyyXwuLOO5kviiAD3eXKg2ENfe0Zw2','Student','Active',NULL,1,NULL,NULL,NULL,NULL),
(2506405,'hongsz-wm25@student.tarc.edu.my','ShenZhe','01130230453','$2y$10$4d5G.2FQhajSu5VG3dOyX.WJcYWGEnp.7BVHgAYtQ8LhdULamU2ma','Student','Active','assets/uploads/profiles/profile_2506405_3663d4af26f0de52.jpg',1,NULL,NULL,NULL,NULL);
ALTER TABLE `user` ENABLE KEYS;
UNLOCK TABLES;
COMMIT;
SET AUTOCOMMIT=@OLD_AUTOCOMMIT;
SET TIME_ZONE=@OLD_TIME_ZONE;

SET SQL_MODE=@OLD_SQL_MODE;
SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;
SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT;
SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS;
SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

-- Dump completed on 2026-12-06 21:52:36
