-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Feb 18, 2026 at 07:58 AM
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
-- Database: `donation_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `campaign_goal`
--

CREATE TABLE `campaign_goal` (
  `id` int(11) NOT NULL,
  `target_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `donations`
--

CREATE TABLE `donations` (
  `id` int(10) UNSIGNED NOT NULL,
  `member_id` int(10) UNSIGNED NOT NULL,
  `donation_particulars` varchar(150) NOT NULL,
  `payment_received_particulars` varchar(150) DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `mode_of_payment` varchar(60) NOT NULL,
  `transaction_no` varchar(60) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `donations`
--

INSERT INTO `donations` (`id`, `member_id`, `donation_particulars`, `payment_received_particulars`, `amount`, `mode_of_payment`, `transaction_no`, `created_at`) VALUES
(1, 1, 'Other Donors', NULL, 2000.00, 'Cash', 'OR-2026-0001', '2026-01-25 14:11:59'),
(2, 1, 'Other Donors', NULL, 5000.00, 'Cash', 'OR-2026-0218', '2026-02-18 11:22:19');

-- --------------------------------------------------------

--
-- Table structure for table `logs`
--

CREATE TABLE `logs` (
  `log_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action_type` varchar(50) NOT NULL,
  `module` varchar(50) DEFAULT NULL,
  `record_id` varchar(20) NOT NULL,
  `description` text NOT NULL,
  `log_time` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `logs`
--

INSERT INTO `logs` (`log_id`, `user_id`, `action_type`, `module`, `record_id`, `description`, `log_time`) VALUES
(1, 0, 'LOGIN_FAILED', 'Authentication', '', 'Wrong password for email: admin@pb.com', '2026-02-06 00:57:26'),
(2, 0, 'LOGIN_FAILED', 'Authentication', '', 'Wrong password for email: admin@pb.com', '2026-02-06 00:57:34'),
(3, 0, 'LOGIN_FAILED', 'Authentication', '', 'Wrong password for email: admin@pb.com', '2026-02-06 01:08:34'),
(4, 1, 'LOGIN', 'Authentication', '', 'User logged in: UserID 1', '2026-02-06 01:09:30'),
(5, 1, 'LOGIN', 'Authentication', '', 'User logged in: UserID 1', '2026-02-18 00:44:18'),
(6, 1, 'LOGOUT', 'Authentication', '', 'User logged out', '2026-02-18 02:53:17'),
(7, 1, 'LOGIN', 'Authentication', '', 'User logged in: UserID 1', '2026-02-18 02:56:34'),
(8, 1, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 1', '2026-02-18 05:25:11'),
(9, 1, 'LOGOUT', 'Authentication', '', 'User logged out', '2026-02-18 05:25:17'),
(10, 0, 'LOGIN_FAILED', 'Authentication', '', 'User not found for email: test@pb.com', '2026-02-18 05:25:24'),
(11, 0, 'LOGIN_FAILED', 'Authentication', '', 'User not found for email: test@pb.com', '2026-02-18 05:25:30'),
(12, 0, 'LOGIN_FAILED', 'Authentication', '', 'User not found for email: test@pb.com', '2026-02-18 05:25:41'),
(13, 1, 'LOGIN', 'Authentication', '', 'User logged in: UserID 1', '2026-02-18 05:25:50'),
(14, 1, 'ADD', 'Users', '0', 'Added user test@pb.com with role admin (pending approval)', '2026-02-18 05:28:12'),
(15, 1, 'APPROVE', 'Users', '0', 'Approved user with ID 0', '2026-02-18 05:28:34'),
(16, 1, 'ADD', 'Users', '0', 'Added user test2@pb.com with role program_admin (pending approval)', '2026-02-18 05:28:57'),
(17, 1, 'APPROVE', 'Users', '0', 'Approved user with ID 0', '2026-02-18 05:29:08'),
(18, 1, 'ADD', 'Users', '5', 'Added user testt@pb.com with role admin (pending approval)', '2026-02-18 05:30:42'),
(19, 1, 'ADD', 'Users', '6', 'Added user testttt@pb.com with role admin (pending approval)', '2026-02-18 05:31:04'),
(20, 1, 'DELETE', 'Users', '6', 'Deleted user with ID 6', '2026-02-18 05:31:08'),
(21, 1, 'DELETE', 'Users', '5', 'Deleted user with ID 5', '2026-02-18 05:31:10'),
(22, 1, 'LOGOUT', 'Authentication', '', 'User logged out', '2026-02-18 05:31:15'),
(23, 2, 'LOGIN', 'Authentication', '', 'User logged in: UserID 2', '2026-02-18 05:31:25'),
(24, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:41:57'),
(25, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:41:58'),
(26, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:41:58'),
(27, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:41:59'),
(28, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:41:59'),
(29, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:41:59'),
(30, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:42:00'),
(31, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:42:00'),
(32, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:42:00'),
(33, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:42:00'),
(34, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:42:00'),
(35, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:42:01'),
(36, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:42:02'),
(37, 2, 'LOGIN', 'Authentication', '', 'User already logged in: UserID 2', '2026-02-18 05:42:03'),
(38, 2, 'LOGOUT', 'Authentication', '', 'User logged out', '2026-02-18 05:57:24'),
(39, 3, 'LOGIN', 'Authentication', '', 'User logged in: UserID 3', '2026-02-18 05:57:26'),
(40, 3, 'LOGOUT', 'Authentication', '', 'User logged out', '2026-02-18 05:58:11'),
(41, 1, 'LOGIN', 'Authentication', '', 'User logged in: UserID 1', '2026-02-18 05:58:20'),
(42, 1, 'LOGOUT', 'Authentication', '', 'User logged out', '2026-02-18 06:17:12'),
(43, 2, 'LOGIN', 'Authentication', '', 'User logged in: UserID 2', '2026-02-18 06:17:20'),
(44, 2, 'LOGOUT', 'Authentication', '', 'User logged out', '2026-02-18 06:17:40'),
(45, 2, 'LOGIN', 'Authentication', '', 'User logged in: UserID 2', '2026-02-18 06:17:48'),
(46, 2, 'LOGOUT', 'Authentication', '', 'User logged out', '2026-02-18 06:17:56'),
(47, 1, 'LOGIN', 'Authentication', '', 'User logged in: UserID 1', '2026-02-18 06:18:08');

-- --------------------------------------------------------

--
-- Table structure for table `members`
--

CREATE TABLE `members` (
  `id` int(10) UNSIGNED NOT NULL,
  `member_type` varchar(80) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `province` varchar(120) NOT NULL,
  `city` varchar(120) NOT NULL,
  `barangay` varchar(120) NOT NULL,
  `civil_status` enum('Single','Married','Widowed','Separated','Divorced') NOT NULL,
  `nationality` varchar(80) NOT NULL DEFAULT 'Filipino',
  `birthday` date DEFAULT NULL,
  `sex` enum('Male','Female') NOT NULL,
  `vicariate` varchar(150) DEFAULT NULL,
  `parish` varchar(150) DEFAULT NULL,
  `valid_id_path` varchar(255) DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `members`
--

INSERT INTO `members` (`id`, `member_type`, `last_name`, `first_name`, `middle_name`, `email`, `phone`, `province`, `city`, `barangay`, `civil_status`, `nationality`, `birthday`, `sex`, `vicariate`, `parish`, `valid_id_path`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Individual', 'MENDOZA', 'STEPHEN XAVIER', '', 'stephen.mendoza@lasaclipa.org', '639991955417', 'Batangas', 'Talisay', 'Banga', 'Single', 'Filipino', '1999-11-28', 'Male', 'VICARIATE XIV', 'SAN GUILLERMO PARISH, Talisay', 'uploads/valid_ids/mendoza_stephen_xavier_20260125_000138_8eb54812.jpg', 'active', '2026-01-25 00:01:38', '2026-01-25 13:17:42');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','program_admin','executive_admin') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `approval_status` enum('pending','approved','rejected') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `first_name`, `middle_name`, `last_name`, `email`, `password`, `role`, `created_at`, `approval_status`) VALUES
(1, 'John', NULL, 'Doe', 'admin@pb.com', '$2y$10$kkTdH17EOOY6gQrhqBLKHOGDVMJoo/0jcXJRt3B2MMm/G2BhQiHRO', 'executive_admin', '2026-01-24 12:49:44', 'approved'),
(2, 'Test', NULL, 'test', 'test@pb.com', '$2y$10$F06wwRVQJhoUpSqRqIzLtOZLAjIxpGHh6nu/FhQpFKwNZqZf1MO4S', 'admin', '2026-02-18 05:28:12', 'approved'),
(3, 'test2', '', 'test', 'test2@pb.com', '$2y$10$V5tMc0ac401yrCquMkqK1ef7CW8cW.YeOpWg5l1iA6vq/Y4oJ0auy', 'program_admin', '2026-02-18 05:28:57', 'approved');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `donations`
--
ALTER TABLE `donations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_member_id` (`member_id`);

--
-- Indexes for table `logs`
--
ALTER TABLE `logs`
  ADD PRIMARY KEY (`log_id`);

--
-- Indexes for table `members`
--
ALTER TABLE `members`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_member_name` (`last_name`,`first_name`),
  ADD KEY `idx_member_status` (`status`),
  ADD KEY `idx_member_city` (`city`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `donations`
--
ALTER TABLE `donations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `logs`
--
ALTER TABLE `logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `members`
--
ALTER TABLE `members`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `donations`
--
ALTER TABLE `donations`
  ADD CONSTRAINT `fk_donations_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
