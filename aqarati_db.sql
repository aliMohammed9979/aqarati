-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 27, 2026 at 04:32 AM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.3.37

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `aqarati_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `number` int(11) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `booking_id` int(11) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `booking_date` date NOT NULL,
  `transfer_amount` decimal(12,2) DEFAULT NULL,
  `receipt_image` varchar(255) DEFAULT NULL,
  `commission_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `supplier_payout` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `payment_status` varchar(30) NOT NULL DEFAULT 'unpaid',
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `bookings`
--

INSERT INTO `bookings` (`booking_id`, `supplier_id`, `property_id`, `booking_date`, `transfer_amount`, `receipt_image`, `commission_amount`, `supplier_payout`, `status`, `payment_status`, `verified_at`, `created_at`) VALUES
(1, 2, 1, '2026-11-26', 5665.00, 'uploads/receipts/rec_2_1795709024_76aad6ec.jpg', 0.00, 5665.00, 'confirmed', 'approved', '2026-11-26 16:16:08', '2026-11-26 11:57:29'),
(2, 3, 1, '2026-11-26', 80000.00, 'uploads/receipts/rec_3_1795736978_2cbee5ab.jpg', 5.00, 80000.00, 'confirmed', 'approved', '2026-11-26 23:50:24', '2026-11-26 11:59:44'),
(3, 3, 2, '2026-11-26', 550.00, 'uploads/receipts/rec_3_1795701660_d057f982.jpg', 0.00, 550.00, 'confirmed', 'approved', '2026-11-26 16:16:04', '2026-11-26 11:59:55'),
(4, 3, 3, '2026-11-27', 55000.00, 'uploads/receipts/rec_3_1795749998_ee0f0330.jpg', 0.00, 55000.00, 'confirmed', 'approved', '2026-11-27 03:27:04', '2026-11-27 03:26:17');

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `customer_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `number` int(11) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `properties`
--

CREATE TABLE `properties` (
  `property_id` int(11) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `price` decimal(12,2) NOT NULL CHECK (`price` > 0),
  `admin_commission` decimal(12,2) NOT NULL DEFAULT 0.00,
  `listing_type` enum('sale','rent') NOT NULL DEFAULT 'sale',
  `location` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `approval_status` varchar(25) NOT NULL DEFAULT 'pending_approval',
  `availability_status` varchar(25) NOT NULL DEFAULT 'available',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `properties`
--

INSERT INTO `properties` (`property_id`, `supplier_id`, `title`, `price`, `admin_commission`, `listing_type`, `location`, `description`, `image`, `approval_status`, `availability_status`, `created_at`) VALUES
(1, 3, '', 80000.00, 6000.00, 'sale', 'gdarif/raba', 'vfgfhjyuukuk', NULL, 'approved', 'sold', '2026-11-24 14:39:59'),
(2, 3, 'سكني', 550.00, 60.00, 'rent', 'القضارف', 'بلالابتيايبلب', 'uploads/properties/prop_2_1795631297_dc7e6e8f.jpg', 'approved', 'rented', '2026-11-25 18:28:17'),
(3, 3, 'سكني', 55000.00, 0.00, 'rent', 'القضارف', 'ققفقفقفقفق', 'uploads/properties/prop_2_1795749826_2ee86256.jpg', 'approved', 'rented', '2026-11-27 03:23:47');

-- --------------------------------------------------------

--
-- Table structure for table `suppliers`
--

CREATE TABLE `suppliers` (
  `supplier_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `number` int(11) NOT NULL,
  `password` varchar(255) NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `suppliers`
--

INSERT INTO `suppliers` (`supplier_id`, `name`, `email`, `number`, `password`, `image`, `created_at`) VALUES
(1, 'kaboos', 'kaboos@gmail.com', 990255684, '#kaboos.com#', NULL, '2026-11-24 14:34:28'),
(2, 'kaboos', 'kaboosrdwan@gmail.com', 53552357, '$2y$10$Hn/ZLx.zvAYtFy86h9LK7.RHNrBXBtg1YaiII0.2QAJXqOabOQ0s6', 'uploads/avatars/sup_2_1795634335_0bb4d611.jpg', '2026-11-24 15:52:03'),
(3, 'ali', 'ali@gmail.com', 68453925, '$2y$10$15YuGKjFydl4vn/Y6gx/TOLVWpq.RLf/fGUU5hr2ryo5iDAPDiLc2', NULL, '2026-11-26 09:15:39');

-- --------------------------------------------------------

--
-- Table structure for table `support_messages`
--

CREATE TABLE `support_messages` (
  `message_id` int(11) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `sender_type` enum('supplier','admin') NOT NULL,
  `body` text NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `support_messages`
--

INSERT INTO `support_messages` (`message_id`, `supplier_id`, `sender_type`, `body`, `created_at`) VALUES
(1, 2, 'supplier', 'grggffgfgfgf', '2026-11-26 07:34:53'),
(2, 2, 'admin', 'لاباس', '2026-11-26 07:41:17');

-- --------------------------------------------------------

--
-- Table structure for table `support_tickets`
--

CREATE TABLE `support_tickets` (
  `ticket_id` int(11) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `priority` enum('low','medium','high') NOT NULL DEFAULT 'medium',
  `message` text NOT NULL,
  `status` enum('open','in_progress','resolved') NOT NULL DEFAULT 'open',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `number` (`number`);

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`booking_id`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `idx_booking_status` (`status`),
  ADD KEY `idx_booking_date` (`booking_date`),
  ADD KEY `fk_bookings_supplier` (`supplier_id`);

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`customer_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `number` (`number`),
  ADD KEY `idx_customer_email` (`email`);

--
-- Indexes for table `properties`
--
ALTER TABLE `properties`
  ADD PRIMARY KEY (`property_id`),
  ADD KEY `supplier_id` (`supplier_id`),
  ADD KEY `idx_property_location` (`location`),
  ADD KEY `idx_property_price` (`price`),
  ADD KEY `idx_property_listing_type` (`listing_type`);

--
-- Indexes for table `suppliers`
--
ALTER TABLE `suppliers`
  ADD PRIMARY KEY (`supplier_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `number` (`number`),
  ADD KEY `idx_supplier_email` (`email`);

--
-- Indexes for table `support_messages`
--
ALTER TABLE `support_messages`
  ADD PRIMARY KEY (`message_id`),
  ADD KEY `idx_supplier_created` (`supplier_id`,`created_at`);

--
-- Indexes for table `support_tickets`
--
ALTER TABLE `support_tickets`
  ADD PRIMARY KEY (`ticket_id`),
  ADD KEY `idx_supplier_id` (`supplier_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `booking_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `customer_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `properties`
--
ALTER TABLE `properties`
  MODIFY `property_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `suppliers`
--
ALTER TABLE `suppliers`
  MODIFY `supplier_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `support_messages`
--
ALTER TABLE `support_messages`
  MODIFY `message_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `support_tickets`
--
ALTER TABLE `support_tickets`
  MODIFY `ticket_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `bookings_ibfk_2` FOREIGN KEY (`property_id`) REFERENCES `properties` (`property_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_bookings_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `properties`
--
ALTER TABLE `properties`
  ADD CONSTRAINT `properties_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`supplier_id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
