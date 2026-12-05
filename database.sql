-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 05, 2026 at 04:19 AM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.4.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `onedolphins`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin_password_setups`
--

CREATE TABLE `admin_password_setups` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admin_registration_requests`
--

CREATE TABLE `admin_registration_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `account_type` enum('faculty','staff','organization','administrators') NOT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `organization_name` varchar(100) DEFAULT NULL,
  `department` varchar(150) DEFAULT NULL,
  `personnel_number` varchar(50) DEFAULT NULL,
  `office` enum('Registrar','Accounting','Treasury') DEFAULT NULL,
  `admin_position` varchar(150) DEFAULT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) DEFAULT NULL,
  `email_verified_at` datetime NOT NULL,
  `status` enum('pending','approved','declined') NOT NULL DEFAULT 'pending',
  `approved_role` enum('super_admin','event_admin','announcement_admin') DEFAULT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `decline_reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_registration_requests`
--

INSERT INTO `admin_registration_requests` (`id`, `account_type`, `first_name`, `last_name`, `organization_name`, `department`, `personnel_number`, `office`, `admin_position`, `email`, `password_hash`, `email_verified_at`, `status`, `approved_role`, `user_id`, `reviewed_by`, `reviewed_at`, `decline_reason`, `created_at`, `updated_at`) VALUES
(2, 'organization', NULL, NULL, 'AWS Student Builder Group - PCU Cavite', 'College of Informatics', NULL, NULL, NULL, 'awscloudclub.pcucavite@gmail.com', NULL, '2026-11-27 14:18:57', 'approved', NULL, 15, 11, '2026-11-27 14:19:27', NULL, '2026-11-27 14:18:59', '2026-11-27 14:19:27');

-- --------------------------------------------------------

--
-- Table structure for table `admin_roles`
--

CREATE TABLE `admin_roles` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `role` enum('super_admin','event_admin','announcement_admin') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_roles`
--

INSERT INTO `admin_roles` (`user_id`, `role`, `created_at`) VALUES
(11, 'super_admin', '2026-11-27 05:28:05');

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `author` varchar(150) NOT NULL,
  `category` varchar(100) NOT NULL,
  `content` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `organization_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`id`, `title`, `author`, `category`, `content`, `created_at`, `organization_id`) VALUES
(8, 'Test Announcement', 'AWS Student Builder Group - PCU Cavite', 'Organization', 'This is a test announcement.', '2026-12-04 22:53:41', 8);

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `entity_type` varchar(80) NOT NULL,
  `entity_id` int(10) UNSIGNED DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `organization_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `audit_logs`
--

INSERT INTO `audit_logs` (`id`, `admin_id`, `action`, `entity_type`, `entity_id`, `details`, `created_at`, `organization_id`) VALUES
(33, 11, 'organization.create', 'organization', 8, '{\"name\":\"AWS Student Builder Group - PCU Cavite\",\"category\":\"Academic\",\"logo_changed\":true}', '2026-11-27 14:15:09', NULL),
(34, 11, 'org.program_mapping', 'organization', 8, '{\"program\":\"BS Information Technology\"}', '2026-11-27 14:15:49', 8),
(35, 11, 'organization.update', 'organization', 8, '{\"name\":\"AWS Student Builder Group - PCU Cavite\",\"category\":\"Academic\",\"logo_changed\":false}', '2026-11-27 14:16:19', NULL),
(36, 11, 'org.president_approve', 'user', 15, '[]', '2026-11-27 14:19:27', 8),
(37, 11, 'admin.application_approve', 'admin_registration_request', 2, '{\"user_id\":15,\"account_type\":\"organization\",\"role\":null}', '2026-11-27 14:19:27', NULL),
(38, 15, 'org.officer_grant', 'user', 14, '[]', '2026-11-27 14:21:23', 8),
(39, 15, 'org.officer_revoke', 'user', 14, '[]', '2026-11-27 14:21:34', 8),
(40, 15, 'org.event_create', 'event', 8, '{\"title\":\"AWSpeak Victory: Fail Forward Fluently\"}', '2026-11-27 14:37:18', 8),
(41, 15, 'org.attendance_check_in', 'event_registration', 8, '[]', '2026-11-27 14:42:17', 8),
(42, 11, 'marketplace.approve', 'marketplace_product', 7, '{\"name\":\"Calculator\",\"seller_id\":14,\"status\":\"approved\"}', '2026-11-27 14:48:40', NULL),
(43, 11, 'marketplace.decline', 'marketplace_product', 7, '{\"name\":\"Calculator\",\"seller_id\":14,\"status\":\"declined\",\"reason\":\"Wrong brand.\"}', '2026-11-27 14:48:58', NULL),
(44, 11, 'marketplace.decline', 'marketplace_product', 8, '{\"name\":\"Shaboo\",\"seller_id\":14,\"status\":\"declined\",\"reason\":\"Bawal magbenta niyan dito. Lika dito sa OSA, boi. Malamig dito : )\"}', '2026-11-27 14:51:11', NULL),
(45, 15, 'org.event_create', 'event', 9, '{\"title\":\"AWS Builder Starter: Your First Step as a Student Builder\"}', '2026-11-30 14:17:40', 8),
(46, 11, 'event.update', 'event', 9, '{\"title\":\"AWS Builder Starter: Your First Step as a Student Builder\",\"category\":\"Organization\",\"changed_fields\":[\"date\\/time\"]}', '2026-11-30 14:29:17', NULL),
(47, 11, 'attendance.check_in', 'event_registration', 11, '{\"event_id\":9,\"registration_id\":11}', '2026-11-30 14:32:44', NULL),
(48, 11, 'announcement.create', 'announcement', 7, '{\"title\":\"ADBS Final Project Demonstration\",\"category\":\"PCU\"}', '2026-11-30 14:34:21', NULL),
(49, 11, 'announcement.update', 'announcement', 7, '{\"title\":\"ADBS Final Project - Updated\",\"category\":\"PCU\"}', '2026-11-30 14:35:45', NULL),
(50, 11, 'announcement.delete', 'announcement', 7, '{\"title\":\"ADBS Final Project - Updated\"}', '2026-11-30 14:36:20', NULL),
(51, 11, 'marketplace.create', 'marketplace_product', 9, '{\"name\":\"Sample Product\",\"category\":\"University Store\",\"quantity\":10,\"price\":\"250\"}', '2026-11-30 14:42:43', NULL),
(52, 11, 'profile_picture_approved', 'user', 14, '{\"request_token\":\"f8b26118496b42b12501f518de83b5f1\",\"reason\":null}', '2026-12-03 16:21:08', NULL),
(53, 15, 'org.announcement_save', 'announcement', 8, '[]', '2026-12-04 22:53:41', 8),
(54, 15, 'org.merchandise_create', 'marketplace_product', 10, '{\"name\":\"AWS Owala Bottle\",\"price\":\"3000\",\"quantity\":5}', '2026-12-04 23:05:19', 8);

-- --------------------------------------------------------

--
-- Table structure for table `email_verification_rate_limits`
--

CREATE TABLE `email_verification_rate_limits` (
  `scope` enum('email','ip') NOT NULL,
  `key_hash` char(64) NOT NULL,
  `window_start` datetime NOT NULL,
  `requests` smallint(5) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `email_verification_rate_limits`
--

INSERT INTO `email_verification_rate_limits` (`scope`, `key_hash`, `window_start`, `requests`) VALUES
('email', '54a2bc459f1a2bb4042b11d2914965849966b738bf275af0d0ade5250345764d', '2026-11-27 13:00:00', 1),
('email', '580cd69ed471b7d8295259534483d1ab70a546009a4087f8c090fec3d44a49f7', '2026-11-27 15:00:00', 1),
('email', 'b078243c0155fefb54910e552a7746e918c79ff8a431029d33cb2f3f30121712', '2026-11-27 14:00:00', 1),
('ip', 'eff8e7ca506627fe15dda5e0e512fcaad70b6d520f37cc76597fdb4f2d83a1a3', '2026-11-27 13:00:00', 1),
('ip', 'eff8e7ca506627fe15dda5e0e512fcaad70b6d520f37cc76597fdb4f2d83a1a3', '2026-11-27 14:00:00', 1),
('ip', 'eff8e7ca506627fe15dda5e0e512fcaad70b6d520f37cc76597fdb4f2d83a1a3', '2026-11-27 15:00:00', 1);

-- --------------------------------------------------------

--
-- Table structure for table `events`
--

CREATE TABLE `events` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `organizer` varchar(150) NOT NULL,
  `category` enum('University','Organization') NOT NULL,
  `event_type` varchar(100) DEFAULT NULL,
  `description` text NOT NULL,
  `event_date` datetime NOT NULL,
  `location` varchar(255) NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `archived_at` datetime DEFAULT NULL,
  `organization_id` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `events`
--

INSERT INTO `events` (`id`, `title`, `organizer`, `category`, `event_type`, `description`, `event_date`, `location`, `image`, `created_at`, `archived_at`, `organization_id`) VALUES
(8, 'AWSpeak Victory: Fail Forward Fluently', 'AWS Student Builder Group - PCU Cavite', 'Organization', 'Seminar', 'This is a test event.', '2026-11-27 22:37:00', '21st Floor of Arthaland Century Pacific Tower (5th Avenue corner 30th Street, Bonifacio Global City, Taguig, 1634 Metro Manila', 'assets/uploads/events/0e80ecd30d7535d22723efe98ac121f9.jpg', '2026-11-27 14:37:18', NULL, 8),
(9, 'AWS Builder Starter: Your First Step as a Student Builder', 'AWS Student Builder Group - PCU Cavite', 'Organization', 'Hands-on Bootcamp', 'AWS Builder Starter is a beginner-friendly, hands-on bootcamp designed to help College of Informatics students take an idea from interface design to a deployed website.', '2026-11-30 22:31:00', 'PCU-D AVR New Academic Building 5th Floor & New Academic Building 3rd Floor Computer Laboratory', 'assets/uploads/events/c0ffde98fa3e326a368610a17ea9f641.jpg', '2026-11-30 14:17:40', NULL, 8);

-- --------------------------------------------------------

--
-- Table structure for table `event_admin_assignments`
--

CREATE TABLE `event_admin_assignments` (
  `event_id` int(10) UNSIGNED NOT NULL,
  `admin_id` int(10) UNSIGNED NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `event_registrations`
--

CREATE TABLE `event_registrations` (
  `id` int(10) UNSIGNED NOT NULL,
  `event_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `registered_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `ticket_code` varchar(32) DEFAULT NULL,
  `checked_in_at` datetime DEFAULT NULL,
  `checked_in_by` int(10) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `event_registrations`
--

INSERT INTO `event_registrations` (`id`, `event_id`, `user_id`, `registered_at`, `ticket_code`, `checked_in_at`, `checked_in_by`) VALUES
(8, 8, 14, '2026-11-27 14:38:05', '6F6D73348465126EC5CF175DC4699713', '2026-11-27 22:42:17', 15),
(11, 9, 14, '2026-11-30 14:31:03', '0F37054B8B78E9AE4E4444609C92F170', '2026-11-30 22:32:44', 11);

-- --------------------------------------------------------

--
-- Table structure for table `marketplace_products`
--

CREATE TABLE `marketplace_products` (
  `id` int(10) UNSIGNED NOT NULL,
  `seller_id` int(10) UNSIGNED NOT NULL,
  `organization_id` int(10) UNSIGNED DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `category` enum('University Store','Organization Merchandise','Preloved Items') NOT NULL,
  `price` decimal(10,2) UNSIGNED NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `image` varchar(255) DEFAULT NULL,
  `item_condition` enum('New','Like New','Good','Fair') NOT NULL DEFAULT 'New',
  `status` enum('pending','approved','declined') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `decline_reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `archived_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `marketplace_products`
--

INSERT INTO `marketplace_products` (`id`, `seller_id`, `organization_id`, `name`, `description`, `category`, `price`, `quantity`, `image`, `item_condition`, `status`, `reviewed_by`, `reviewed_at`, `decline_reason`, `created_at`, `updated_at`, `archived_at`) VALUES
(7, 14, NULL, 'Calculator', 'Casio Calculator', 'Preloved Items', 450.00, 1, '0c10190d35fe35d9a1e70e056601ddf6.jpg', 'Like New', 'declined', 11, '2026-11-27 22:48:58', 'Wrong brand.', '2026-11-27 14:48:12', '2026-11-27 14:48:58', NULL),
(8, 14, NULL, 'Shaboo', 'Good item \'to, bro.', 'Preloved Items', 1000.00, 1, 'a72c2d1a41c08d374b2ce1695b539669.jpg', 'New', 'declined', 11, '2026-11-27 22:51:11', 'Bawal magbenta niyan dito. Lika dito sa OSA, boi. Malamig dito : )', '2026-11-27 14:50:16', '2026-11-27 14:51:11', NULL),
(9, 11, NULL, 'Sample Product', 'This is a sample product.', 'University Store', 250.00, 8, NULL, 'New', 'approved', 11, '2026-11-30 22:42:43', NULL, '2026-11-30 14:42:43', '2026-11-30 14:43:41', NULL),
(10, 15, 8, 'AWS Owala Bottle', 'This is a test organization merchandise.', 'Organization Merchandise', 3000.00, 5, '39675f25ca0a04324bf002057d3a2c18.png', 'New', 'approved', 15, '2026-12-05 07:05:19', NULL, '2026-12-04 23:05:19', '2026-12-04 23:05:19', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `marketplace_reservations`
--

CREATE TABLE `marketplace_reservations` (
  `id` int(10) UNSIGNED NOT NULL,
  `product_id` int(10) UNSIGNED NOT NULL,
  `buyer_id` int(10) UNSIGNED NOT NULL,
  `seller_id` int(10) UNSIGNED NOT NULL,
  `product_name` varchar(150) NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL,
  `unit_price` decimal(10,2) UNSIGNED NOT NULL,
  `total_price` decimal(18,2) UNSIGNED NOT NULL,
  `reservation_code` varchar(32) NOT NULL,
  `status` enum('pending','confirmed','declined','cancelled','completed') NOT NULL DEFAULT 'pending',
  `decline_reason` varchar(500) DEFAULT NULL,
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `marketplace_reservations`
--

INSERT INTO `marketplace_reservations` (`id`, `product_id`, `buyer_id`, `seller_id`, `product_name`, `quantity`, `unit_price`, `total_price`, `reservation_code`, `status`, `decline_reason`, `reviewed_by`, `reviewed_at`, `cancelled_at`, `completed_at`, `created_at`, `updated_at`) VALUES
(5, 9, 14, 11, 'Sample Product', 2, 250.00, 500.00, 'f7eb672b4e4316ee8759e6033122b54f', 'pending', NULL, NULL, NULL, NULL, NULL, '2026-11-30 14:43:41', '2026-11-30 14:43:41');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `type` varchar(50) NOT NULL,
  `related_url` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `type`, `related_url`, `is_read`, `created_at`) VALUES
(57, 14, 'New Event', 'A new event is available: AWSpeak Victory: Fail Forward Fluently', 'new_event', '/OneDolphins/event_details.php?id=8', 1, '2026-11-27 14:37:18'),
(58, 14, 'Event Registration Confirmed', 'You successfully registered for: AWSpeak Victory: Fail Forward Fluently', 'event_registration', '/OneDolphins/my_events.php', 1, '2026-11-27 14:38:05'),
(59, 14, 'Attendance Confirmed', 'Your attendance for AWSpeak Victory: Fail Forward Fluently has been recorded.', 'attendance_confirmed', '/OneDolphins/my_events.php', 1, '2026-11-27 14:42:17'),
(60, 14, 'Marketplace Listing Approved', 'Your listing \'Calculator\' was approved.', 'marketplace_approved', '/OneDolphins/my_listings.php', 1, '2026-11-27 14:48:40'),
(61, 14, 'Marketplace Listing Declined', 'Your listing \'Calculator\' was declined. Reason: Wrong brand.', 'marketplace_declined', '/OneDolphins/my_listings.php', 1, '2026-11-27 14:48:58'),
(62, 14, 'Marketplace Listing Declined', 'Your listing \'Shaboo\' was declined. Reason: Bawal magbenta niyan dito. Lika dito sa OSA, boi. Malamig dito : )', 'marketplace_declined', '/OneDolphins/my_listings.php', 1, '2026-11-27 14:51:11'),
(63, 14, 'New Event', 'A new event is available: AWS Builder Starter: Your First Step as a Student Builder', 'new_event', '/OneDolphins/event_details.php?id=9', 1, '2026-11-30 14:17:40'),
(64, 16, 'New Event', 'A new event is available: AWS Builder Starter: Your First Step as a Student Builder', 'new_event', '/OneDolphins/event_details.php?id=9', 0, '2026-11-30 14:17:40'),
(66, 14, 'Event Registration Confirmed', 'You successfully registered for: AWS Builder Starter: Your First Step as a Student Builder', 'event_registration', '/OneDolphins/my_events.php', 1, '2026-11-30 14:26:06'),
(67, 14, 'Event Details Updated', 'An event you\'re registered for has changed: AWS Builder Starter: Your First Step as a Student Builder. Updated: date/time. Please review the latest event details.', 'event_updated', '/OneDolphins/event_details.php?id=9', 1, '2026-11-30 14:29:17'),
(68, 14, 'Event Registration Confirmed', 'You successfully registered for: AWS Builder Starter: Your First Step as a Student Builder', 'event_registration', '/OneDolphins/my_events.php', 1, '2026-11-30 14:31:03'),
(69, 14, 'Attendance Confirmed', 'Your attendance for AWS Builder Starter: Your First Step as a Student Builder has been recorded.', 'attendance_confirmed', '/OneDolphins/my_events.php', 1, '2026-11-30 14:32:44'),
(70, 14, 'New Announcement', 'New announcement from PCU: ADBS Final Project Demonstration', 'new_announcement', '/OneDolphins/announcement_details.php?id=7', 1, '2026-11-30 14:34:21'),
(71, 16, 'New Announcement', 'New announcement from PCU: ADBS Final Project Demonstration', 'new_announcement', '/OneDolphins/announcement_details.php?id=7', 0, '2026-11-30 14:34:21'),
(73, 14, 'Reservation Submitted', 'Your reservation for Sample Product (quantity: 2) is pending confirmation.', 'reservation_submitted', '/OneDolphins/my_reservations.php', 1, '2026-11-30 14:43:41'),
(74, 14, 'Profile Picture Approved', 'Your new profile picture has been approved and is now visible.', 'profile_picture_approved', '/OneDolphins/profile.php', 1, '2026-12-03 16:21:08'),
(75, 14, 'New Announcement', 'New announcement from AWS Student Builder Group - PCU Cavite: Test Announcement', 'new_announcement', '/OneDolphins/announcement_details.php?id=8', 1, '2026-12-04 22:53:41'),
(76, 16, 'New Announcement', 'New announcement from AWS Student Builder Group - PCU Cavite: Test Announcement', 'new_announcement', '/OneDolphins/announcement_details.php?id=8', 0, '2026-12-04 22:53:41');

-- --------------------------------------------------------

--
-- Table structure for table `organizations`
--

CREATE TABLE `organizations` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `acronym` varchar(30) DEFAULT NULL,
  `category` enum('Academic','Non-Academic') NOT NULL,
  `description` text NOT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `email` varchar(190) DEFAULT NULL,
  `facebook_url` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `archived_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `organizations`
--

INSERT INTO `organizations` (`id`, `name`, `acronym`, `category`, `description`, `logo`, `email`, `facebook_url`, `created_at`, `updated_at`, `archived_at`) VALUES
(8, 'AWS Student Builder Group - PCU Cavite', 'AWS SBG - PCU Cavite', 'Academic', 'A student-led user group dedicated to fostering a collaborative learning environment where tertiary-level students can explore the transformative power of AWS Cloud technologies.', '00217f5d45aaf3c580b4bc33bb6adc34.png', 'awscloudclub.pcucavite@gmail.com', 'https://www.facebook.com/AWSSBGPCUCavite', '2026-11-27 14:15:09', '2026-11-27 14:15:09', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `organization_members`
--

CREATE TABLE `organization_members` (
  `organization_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `joined_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `organization_members`
--

INSERT INTO `organization_members` (`organization_id`, `user_id`, `joined_at`) VALUES
(8, 14, '2026-11-27 14:21:08'),
(8, 16, '2026-11-27 15:09:28');

-- --------------------------------------------------------

--
-- Table structure for table `organization_notifications`
--

CREATE TABLE `organization_notifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `organization_id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED DEFAULT NULL,
  `message` varchar(500) NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `organization_notifications`
--

INSERT INTO `organization_notifications` (`id`, `organization_id`, `student_id`, `message`, `is_read`, `created_at`) VALUES
(2, 8, 14, 'Aeron Alingasa joined your organization.', 1, '2026-11-27 14:21:08'),
(3, 8, 16, 'Edcel Macarayon joined your organization.', 1, '2026-11-27 15:09:28');

-- --------------------------------------------------------

--
-- Table structure for table `organization_officers`
--

CREATE TABLE `organization_officers` (
  `organization_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `officer_role` enum('president','officer') NOT NULL DEFAULT 'officer',
  `president_organization_id` int(10) UNSIGNED GENERATED ALWAYS AS (case when `officer_role` = 'president' then `organization_id` else NULL end) STORED,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `organization_officers`
--

INSERT INTO `organization_officers` (`organization_id`, `user_id`, `officer_role`, `created_at`) VALUES
(8, 15, 'president', '2026-11-27 14:19:27');

-- --------------------------------------------------------

--
-- Table structure for table `organization_programs`
--

CREATE TABLE `organization_programs` (
  `organization_id` int(10) UNSIGNED NOT NULL,
  `program` varchar(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `organization_programs`
--

INSERT INTO `organization_programs` (`organization_id`, `program`) VALUES
(8, 'BS Information Technology');

-- --------------------------------------------------------

--
-- Table structure for table `profile_picture_requests`
--

CREATE TABLE `profile_picture_requests` (
  `student_id` int(10) UNSIGNED NOT NULL,
  `request_token` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `photo_filename` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','declined') NOT NULL DEFAULT 'pending',
  `submitted_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_by` int(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `decline_reason` varchar(500) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `profile_picture_requests`
--

INSERT INTO `profile_picture_requests` (`student_id`, `request_token`, `photo_filename`, `status`, `submitted_at`, `reviewed_by`, `reviewed_at`, `decline_reason`) VALUES
(14, 'f8b26118496b42b12501f518de83b5f1', 'a0a7217871d4f9d99869f5bef5b7d52e.jpg', 'approved', '2026-12-04 00:20:54', 11, '2026-12-04 00:21:08', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `student_email_verifications`
--

CREATE TABLE `student_email_verifications` (
  `email` varchar(190) NOT NULL,
  `challenge_hash` char(64) NOT NULL,
  `code_hash` varchar(255) DEFAULT NULL,
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `last_sent_at` datetime DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `student_email_verifications`
--

INSERT INTO `student_email_verifications` (`email`, `challenge_hash`, `code_hash`, `attempts`, `expires_at`, `last_sent_at`, `verified_at`, `consumed_at`, `created_at`, `updated_at`) VALUES
('aefalingasa@pcu.edu.ph', 'd64e8cf54c3859dc39edd79883844674a25f038844ca7b74fa67f74876bd3445', NULL, 0, '2026-11-27 13:58:48', '2026-11-27 13:42:56', '2026-11-27 13:43:48', '2026-11-27 13:43:49', '2026-11-27 13:42:56', '2026-11-27 13:43:49'),
('awscloudclub.pcucavite@gmail.com', '598bd6da78398dc5e83d82ef19e030f292a470c4f37fa71b890be530778f1ab7', NULL, 0, '2026-11-27 14:33:57', '2026-11-27 14:18:37', '2026-11-27 14:18:57', '2026-11-27 14:18:59', '2026-11-27 14:18:37', '2026-11-27 14:18:59'),
('evmacarayon@pcu.edu.ph', 'cd3e0415d4150f2e3a61b30c20882f5058bc2c1001c5dfd6d2000b7d392027a7', NULL, 0, '2026-11-27 15:22:24', '2026-11-27 15:07:03', '2026-11-27 15:07:24', '2026-11-27 15:07:25', '2026-11-27 15:07:03', '2026-11-27 15:07:25');

-- --------------------------------------------------------

--
-- Table structure for table `student_google_identities`
--

CREATE TABLE `student_google_identities` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `google_sub` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `linked_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `student_google_identities`
--

INSERT INTO `student_google_identities` (`user_id`, `google_sub`, `linked_at`) VALUES
(14, '106740611122003033549', '2026-12-05 03:10:51');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `student_number` varchar(30) DEFAULT NULL,
  `year_level` tinyint(3) UNSIGNED DEFAULT NULL,
  `program` varchar(150) DEFAULT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('student','admin') NOT NULL DEFAULT 'student',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `profile_picture` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `first_name`, `last_name`, `student_number`, `year_level`, `program`, `email`, `password_hash`, `role`, `created_at`, `profile_picture`) VALUES
(11, 'One', 'Dolphins', NULL, NULL, NULL, 'onedolphins.pcud@gmail.com', '$2y$10$1b1Ct/z6OCG6SxkKd3YEiedmsDuuN2YDpkk5bPduYYFYzjM2wELqm', 'admin', '2026-11-27 05:28:05', NULL),
(14, 'Aeron', 'Alingasa', '202203222D', 3, 'BS Information Technology', 'aefalingasa@pcu.edu.ph', '$2y$10$ajOAHBWuNWr2ZiYd4QpmoujwFONlDohqpNXKCU3zQeeBDqQ1K8iGO', 'student', '2026-11-27 13:43:49', 'a0a7217871d4f9d99869f5bef5b7d52e.jpg'),
(15, 'AWS Student Builder Group - PCU Cavite', '', NULL, NULL, NULL, 'awscloudclub.pcucavite@gmail.com', '$2y$10$GBX2jqgNZf5ERvMG2iR2GuF7MvTWVDBHkOz7qPeQO0LnQPugMGuZO', 'admin', '2026-11-27 14:19:27', NULL),
(16, 'Edcel', 'Macarayon', '202203253D', 3, 'BS Computer Science', 'evmacarayon@pcu.edu.ph', '$2y$10$EzXUgurDDBoI7JQLFEp8wOkWPX8OXWGvDPX7X31kR8tQPr8EHlf7G', 'student', '2026-11-27 15:07:25', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_password_setups`
--
ALTER TABLE `admin_password_setups`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `token_hash` (`token_hash`);

--
-- Indexes for table `admin_registration_requests`
--
ALTER TABLE `admin_registration_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_admin_request_email` (`email`),
  ADD KEY `idx_admin_request_status` (`status`,`id`),
  ADD KEY `fk_admin_request_user` (`user_id`),
  ADD KEY `fk_admin_request_reviewer` (`reviewed_by`);

--
-- Indexes for table `admin_roles`
--
ALTER TABLE `admin_roles`
  ADD PRIMARY KEY (`user_id`);

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_announcement_org` (`organization_id`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_created` (`created_at`),
  ADD KEY `idx_audit_admin` (`admin_id`),
  ADD KEY `idx_audit_org` (`organization_id`);

--
-- Indexes for table `email_verification_rate_limits`
--
ALTER TABLE `email_verification_rate_limits`
  ADD PRIMARY KEY (`scope`,`key_hash`,`window_start`),
  ADD KEY `idx_rate_limit_window` (`window_start`);

--
-- Indexes for table `events`
--
ALTER TABLE `events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_event_org` (`organization_id`);

--
-- Indexes for table `event_admin_assignments`
--
ALTER TABLE `event_admin_assignments`
  ADD PRIMARY KEY (`event_id`,`admin_id`),
  ADD KEY `fk_assignment_admin` (`admin_id`);

--
-- Indexes for table `event_registrations`
--
ALTER TABLE `event_registrations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_registration` (`event_id`,`user_id`),
  ADD UNIQUE KEY `ticket_code` (`ticket_code`),
  ADD KEY `fk_user_registration` (`user_id`);

--
-- Indexes for table `marketplace_products`
--
ALTER TABLE `marketplace_products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_marketplace_listing` (`status`,`archived_at`,`category`),
  ADD KEY `fk_marketplace_seller` (`seller_id`),
  ADD KEY `fk_marketplace_organization` (`organization_id`),
  ADD KEY `fk_marketplace_reviewer` (`reviewed_by`);

--
-- Indexes for table `marketplace_reservations`
--
ALTER TABLE `marketplace_reservations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_reservation_code` (`reservation_code`),
  ADD KEY `idx_reservation_buyer` (`buyer_id`,`status`),
  ADD KEY `idx_reservation_seller` (`seller_id`,`status`),
  ADD KEY `idx_reservation_product` (`product_id`,`status`),
  ADD KEY `fk_reservation_reviewer` (`reviewed_by`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notification_user_read` (`user_id`,`is_read`,`created_at`);

--
-- Indexes for table `organizations`
--
ALTER TABLE `organizations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_organization_name` (`name`);

--
-- Indexes for table `organization_members`
--
ALTER TABLE `organization_members`
  ADD PRIMARY KEY (`organization_id`,`user_id`),
  ADD KEY `idx_org_member_user` (`user_id`);

--
-- Indexes for table `organization_notifications`
--
ALTER TABLE `organization_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_org_note` (`organization_id`,`is_read`,`created_at`),
  ADD KEY `fk_org_note_student` (`student_id`);

--
-- Indexes for table `organization_officers`
--
ALTER TABLE `organization_officers`
  ADD PRIMARY KEY (`organization_id`,`user_id`),
  ADD UNIQUE KEY `uq_org_single_president` (`president_organization_id`),
  ADD KEY `idx_org_officer_user` (`user_id`);

--
-- Indexes for table `organization_programs`
--
ALTER TABLE `organization_programs`
  ADD PRIMARY KEY (`organization_id`,`program`);

--
-- Indexes for table `profile_picture_requests`
--
ALTER TABLE `profile_picture_requests`
  ADD PRIMARY KEY (`student_id`),
  ADD UNIQUE KEY `uq_profile_request_token` (`request_token`),
  ADD KEY `idx_profile_request_status` (`status`,`submitted_at`),
  ADD KEY `fk_profile_request_reviewer` (`reviewed_by`);

--
-- Indexes for table `student_email_verifications`
--
ALTER TABLE `student_email_verifications`
  ADD PRIMARY KEY (`email`),
  ADD KEY `idx_verification_expiry` (`expires_at`);

--
-- Indexes for table `student_google_identities`
--
ALTER TABLE `student_google_identities`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `uq_student_google_sub` (`google_sub`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `student_number` (`student_number`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_registration_requests`
--
ALTER TABLE `admin_registration_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=55;

--
-- AUTO_INCREMENT for table `events`
--
ALTER TABLE `events`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `event_registrations`
--
ALTER TABLE `event_registrations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `marketplace_products`
--
ALTER TABLE `marketplace_products`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `marketplace_reservations`
--
ALTER TABLE `marketplace_reservations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=77;

--
-- AUTO_INCREMENT for table `organizations`
--
ALTER TABLE `organizations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `organization_notifications`
--
ALTER TABLE `organization_notifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admin_password_setups`
--
ALTER TABLE `admin_password_setups`
  ADD CONSTRAINT `fk_admin_setup_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `admin_registration_requests`
--
ALTER TABLE `admin_registration_requests`
  ADD CONSTRAINT `fk_admin_request_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_admin_request_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `admin_roles`
--
ALTER TABLE `admin_roles`
  ADD CONSTRAINT `fk_admin_role_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `fk_announcement_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `fk_audit_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_audit_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);

--
-- Constraints for table `events`
--
ALTER TABLE `events`
  ADD CONSTRAINT `fk_event_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`);

--
-- Constraints for table `event_admin_assignments`
--
ALTER TABLE `event_admin_assignments`
  ADD CONSTRAINT `fk_assignment_admin` FOREIGN KEY (`admin_id`) REFERENCES `admin_roles` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_assignment_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `event_registrations`
--
ALTER TABLE `event_registrations`
  ADD CONSTRAINT `fk_event_registration` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_user_registration` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `marketplace_products`
--
ALTER TABLE `marketplace_products`
  ADD CONSTRAINT `fk_marketplace_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  ADD CONSTRAINT `fk_marketplace_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_marketplace_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `marketplace_reservations`
--
ALTER TABLE `marketplace_reservations`
  ADD CONSTRAINT `fk_reservation_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_reservation_product` FOREIGN KEY (`product_id`) REFERENCES `marketplace_products` (`id`),
  ADD CONSTRAINT `fk_reservation_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_reservation_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `organization_members`
--
ALTER TABLE `organization_members`
  ADD CONSTRAINT `fk_org_member_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  ADD CONSTRAINT `fk_org_member_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `organization_notifications`
--
ALTER TABLE `organization_notifications`
  ADD CONSTRAINT `fk_org_note_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  ADD CONSTRAINT `fk_org_note_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `organization_officers`
--
ALTER TABLE `organization_officers`
  ADD CONSTRAINT `fk_org_officer_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  ADD CONSTRAINT `fk_org_officer_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `organization_programs`
--
ALTER TABLE `organization_programs`
  ADD CONSTRAINT `fk_org_program_org` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `profile_picture_requests`
--
ALTER TABLE `profile_picture_requests`
  ADD CONSTRAINT `fk_profile_request_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_profile_request_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_google_identities`
--
ALTER TABLE `student_google_identities`
  ADD CONSTRAINT `fk_student_google_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
