-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 30, 2025 at 05:49 AM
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
-- Database: `foodtogo`
--

-- --------------------------------------------------------

--
-- Table structure for table `menu_items`
--

CREATE TABLE `menu_items` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `image_url` varchar(500) DEFAULT NULL,
  `category` varchar(100) NOT NULL,
  `is_bestseller` tinyint(1) DEFAULT 0,
  `is_popular` tinyint(1) DEFAULT 0,
  `is_spicy` tinyint(1) DEFAULT 0,
  `rating` decimal(2,1) DEFAULT 4.0,
  `status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `order_id` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `menu_items`
--

INSERT INTO `menu_items` (`id`, `name`, `description`, `price`, `image_url`, `category`, `is_bestseller`, `is_popular`, `is_spicy`, `rating`, `status`, `created_at`, `updated_at`, `order_id`) VALUES
(1, 'Chicken Adobo', 'Classic Filipino dish simmered in soy sauce, vinegar, and spices.', 150.00, '../uploads/Adobo.jpg', 'Main Dishes', 1, 0, 0, 4.5, 'active', '2025-10-27 13:08:10', '2025-10-29 03:29:23', 1),
(2, 'Sinigang na Baboy', 'Savory and sour pork soup with vegetables and tamarind broth.', 180.00, '../uploads/sinigang.jpg', 'Soups', 0, 1, 0, 5.0, 'active', '2025-10-27 13:08:10', '2025-10-29 03:29:28', 2),
(3, 'Kare-Kare', 'Rich peanut sauce stew with beef, tripe, and vegetables.', 200.00, '../uploads/690221573afc2.jpg', 'Main Dishes', 0, 0, 0, 4.0, 'active', '2025-10-27 13:08:10', '2025-10-29 14:14:47', 3),
(4, 'Lechon Kawali', 'Crispy deep-fried pork belly served with dipping sauce.', 220.00, '../uploads/Lechon.jpg', 'Main Dishes', 0, 0, 0, 4.5, 'active', '2025-10-27 13:08:10', '2025-10-29 03:29:37', 4),
(5, 'Halo-Halo', 'Colorful Filipino dessert with shaved ice, milk, and sweet toppings.', 120.00, '../uploads/halohalo.jpg', 'Desserts', 0, 0, 0, 5.0, 'active', '2025-10-27 13:08:10', '2025-10-29 03:29:39', 5),
(6, 'Pancit Canton', 'Stir-fried noodles with vegetables, pork, and shrimp.', 140.00, '../uploads/pancitcanton.jpg', 'Main Dishes', 0, 0, 0, 4.0, 'active', '2025-10-27 13:08:10', '2025-10-29 03:29:43', 6),
(7, 'Laing', 'Spicy taro leaves cooked in coconut milk and chili.', 130.00, '../uploads/Laing.jpg', 'Main Dishes', 0, 0, 1, 4.5, 'active', '2025-10-27 13:08:10', '2025-10-29 03:29:48', 7),
(8, 'Bicol Express', 'Creamy spicy pork stew cooked with coconut milk and chili peppers.', 150.00, '../uploads/bicol.jpg', 'Main Dishes', 0, 0, 1, 4.0, 'active', '2025-10-27 13:08:10', '2025-10-29 03:29:51', 8),
(9, 'Hotdog', 'Hotdog nga red.', 45.00, '../uploads/hotdog.jpg', 'Main Dishes', 0, 0, 0, 4.0, 'active', '2025-10-28 03:20:32', '2025-10-29 03:29:55', 9),
(10, 'Siomai', 'Siomai made from authentic and premium cat meat.', 95.00, '../uploads/69003a9583862.jpeg', 'Main Dishes', 0, 0, 0, 4.0, 'active', '2025-10-28 03:37:57', '2025-10-29 03:29:58', 10),
(11, 'Coke', 'hahaha', 60.00, '../uploads/69003e356f762.webp', 'Softdrinks', 1, 0, 0, 4.0, 'active', '2025-10-28 03:53:25', '2025-10-29 03:30:03', 11);

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `menu_id` int(11) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `status` enum('pending','accepted','preparing','ready for pickup','Out for Delivery','cancelled') NOT NULL DEFAULT 'pending',
  `order_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `delivery_address` text DEFAULT NULL,
  `payment_method` varchar(50) DEFAULT NULL,
  `payment_link_id` varchar(255) DEFAULT NULL,
  `customer_notes` text DEFAULT NULL,
  `quantity` int(11) DEFAULT NULL,
  `order_items` varchar(255) DEFAULT NULL,
  `total_order` decimal(10,2) DEFAULT NULL,
  `payment_status` varchar(20) DEFAULT 'pending',
  `payment_provider_url` varchar(255) DEFAULT NULL,
  `payment_provider_id` varchar(255) DEFAULT NULL,
  `paid_amount` decimal(10,2) DEFAULT NULL,
  `payment_date` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `user_id`, `menu_id`, `total_amount`, `status`, `order_date`, `delivery_address`, `payment_method`, `payment_link_id`, `customer_notes`, `quantity`, `order_items`, `total_order`, `payment_status`, `payment_provider_url`, `payment_provider_id`, `paid_amount`, `payment_date`) VALUES
(48, 2, 0, 220.00, 'pending', '2025-10-29 18:16:12', '', 'gcash', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/m961Sce', NULL, NULL, NULL),
(49, 2, 0, 220.00, 'pending', '2025-10-29 18:20:17', '', 'cod', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(50, 2, 0, 220.00, 'pending', '2025-10-29 18:24:00', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/ArtdWSK', NULL, NULL, NULL),
(51, 2, 0, 220.00, 'pending', '2025-10-29 18:24:45', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/rjNdGhW', NULL, NULL, NULL),
(52, 2, 0, 220.00, 'pending', '2025-10-29 18:28:44', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/iL2oAE8', NULL, NULL, NULL),
(53, 2, 0, 220.00, 'pending', '2025-10-29 18:39:08', '', 'gcash', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(54, 2, 0, 220.00, 'pending', '2025-10-29 18:46:22', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/tVt77UJ', NULL, NULL, NULL),
(55, 2, 0, 220.00, 'pending', '2025-10-29 18:47:57', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/kXPR1W7', NULL, NULL, NULL),
(56, 1, 0, 220.00, 'pending', '2025-10-29 22:28:18', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/s4RQMnP', NULL, NULL, NULL),
(57, 1, 0, 220.00, 'pending', '2025-10-29 22:32:01', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/5BHUfZz', NULL, NULL, NULL),
(58, 1, 0, 220.00, 'pending', '2025-10-29 23:34:22', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/XjuDKe3', NULL, NULL, NULL),
(59, 1, 0, 220.00, 'pending', '2025-10-29 23:34:50', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', 'https://pm.link/org-KT146pfdb7eogcCuU8QSFnRs/test/5uwGKBk', NULL, NULL, NULL),
(60, 1, 0, 220.00, 'pending', '2025-10-29 23:39:32', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(61, 1, 0, 220.00, 'pending', '2025-10-29 23:39:40', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(62, 1, 0, 220.00, 'pending', '2025-10-29 23:39:48', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(63, 1, 0, 220.00, 'pending', '2025-10-29 23:39:51', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(64, 1, 0, 220.00, 'pending', '2025-10-29 23:40:00', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(65, 1, 0, 220.00, 'pending', '2025-10-29 23:40:03', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(66, 1, 0, 220.00, 'pending', '2025-10-29 23:40:10', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(67, 2, 0, 220.00, 'pending', '2025-10-29 23:40:53', '', 'paymongo', NULL, '', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(68, 2, 0, 220.00, 'pending', '2025-10-29 23:41:45', '', 'paymongo', NULL, 'Arjay Supot', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(69, 2, 0, 220.00, 'pending', '2025-10-29 23:41:48', '', 'paymongo', NULL, 'Arjay Supot', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL),
(70, 2, 0, 220.00, 'pending', '2025-10-29 23:42:44', '', 'paymongo', NULL, 'Arjay Supot', NULL, NULL, NULL, 'pending', 'https://pm.link/org-vdSCK32NWoc7YXihTWesYzsk/test/8d39g5a', NULL, NULL, NULL),
(71, 2, 0, 220.00, 'pending', '2025-10-29 23:44:33', '', 'paymongo', NULL, 'Arjay Supot', NULL, NULL, NULL, 'pending', 'https://pm.link/org-vdSCK32NWoc7YXihTWesYzsk/test/2N5dzC3', NULL, NULL, NULL),
(72, 1, 0, 220.00, 'pending', '2025-10-30 00:43:59', '', 'paymongo', NULL, 'Arjay Supot', NULL, NULL, NULL, 'pending', 'https://pm.link/org-vdSCK32NWoc7YXihTWesYzsk/test/DzLCsTH', NULL, NULL, NULL),
(73, 2, 0, 250.00, 'pending', '2025-10-30 01:03:55', '', 'paymongo', NULL, 'Arjay Supot', NULL, NULL, NULL, 'pending', 'https://pm.link/org-vdSCK32NWoc7YXihTWesYzsk/test/HwtdpRk', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

CREATE TABLE `order_items` (
  `id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `menu_item_id` int(11) DEFAULT NULL,
  `quantity` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `fullname` varchar(50) NOT NULL,
  `phone` varchar(15) NOT NULL,
  `vehicle` varchar(20) NOT NULL,
  `email` varchar(50) NOT NULL,
  `password` varchar(20) NOT NULL,
  `role` varchar(15) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `fullname`, `phone`, `vehicle`, `email`, `password`, `role`) VALUES
(1, '', '', '', 'admin@gmail.com', '123456', 'admin'),
(2, 'JAYJAY', '09456547891', '', 'customer@gmail.com', '123456', 'customer'),
(3, 'arjay', '0987654321', '', 'arjayrillorta@gmail.com', 'JAYJAY1234', 'customer');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `menu_items`
--
ALTER TABLE `menu_items`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `menu_item_id` (`menu_item_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `menu_items`
--
ALTER TABLE `menu_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=74;

--
-- AUTO_INCREMENT for table `order_items`
--
ALTER TABLE `order_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
