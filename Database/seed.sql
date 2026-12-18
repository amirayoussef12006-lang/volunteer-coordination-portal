-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 17, 2026 at 05:40 PM
-- Server version: 10.11.20-MariaDB
-- PHP Version: 8.6.0

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET FOREIGN_KEY_CHECKS = 0;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `volunteer_portal`
--

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`announcement_id`, `campaign_id`, `author_id`, `title`, `body`, `created_at`) VALUES
(1, 1, 2, 'Meeting Point for Tree Planting Drive', 'Please gather at the university main gate by 8:45 AM for role assignments and equipment distribution.', '2026-12-17 16:16:43'),
(2, NULL, 1, 'Welcome to the Volunteer Coordination Portal', 'The platform is now open for organizations and community initiatives to register campaigns and recruit volunteers.', '2026-12-17 16:16:43');

--
-- Dumping data for table `campaigns`
--

INSERT INTO `campaigns` (`campaign_id`, `org_id`, `title`, `description`, `location`, `start_date`, `end_date`, `status`, `created_at`) VALUES
(1, 1, 'Campus Tree Planting Drive', 'Planting 200 fruit and shade trees across the university campus.', 'University Campus - Main Gate', '2026-12-25 09:00:00', '2026-12-25 13:00:00', 'open', '2026-12-17 16:16:42'),
(2, 1, 'Food Box Distribution Convoy', 'Packing and delivering food boxes to underserved families in the local area.', 'Helping Hands Headquarters', '2026-12-10 10:00:00', '2026-12-10 15:00:00', 'completed', '2026-12-17 16:16:42');

--
-- Dumping data for table `campaign_roles`
--

INSERT INTO `campaign_roles` (`role_id`, `campaign_id`, `role_title`, `capacity`, `hours_credit`) VALUES
(1, 1, 'Registration & Welcome Coordinator', 2, 4.00),
(2, 1, 'Media & Documentation Photographer', 1, 3.00),
(3, 2, 'Packing & Distribution Volunteer', 5, 4.00);

--
-- Dumping data for table `organizations`
--

INSERT INTO `organizations` (`org_id`, `organizer_id`, `org_name`, `description`, `city`, `contact_email`, `status`, `created_at`) VALUES
(1, 2, 'Helping Hands Foundation', 'Community initiative organizing environmental and charitable volunteering campaigns.', 'Mansoura', 'contact@helpinghands.org', 'approved', '2026-12-17 16:16:42'),
(2, 2, 'Youth Pulse Student Club', 'University student club focused on volunteering, awareness, and campus outreach.', 'Mansoura', 'pulse@nmu.edu.eg', 'pending', '2026-12-17 16:16:42');

--
-- Dumping data for table `registrations`
--

INSERT INTO `registrations` (`registration_id`, `user_id`, `role_id`, `status`, `attended`, `earned_hours`, `certificate_code`, `registered_at`, `attended_at`) VALUES
(1, 3, 1, 'confirmed', 0, 0.00, NULL, '2026-12-17 16:16:42', NULL),
(2, 4, 1, 'confirmed', 0, 0.00, NULL, '2026-12-17 16:16:42', NULL),
(3, 5, 1, 'waitlist', 0, 0.00, NULL, '2026-12-17 16:16:42', NULL),
(4, 3, 3, 'confirmed', 1, 4.00, 'CERT-2026-0001', '2026-12-17 16:16:42', '2026-12-10 15:05:00'),
(5, 6, 3, 'confirmed', 0, 0.00, NULL, '2026-12-17 16:16:42', NULL);

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `full_name`, `email`, `password_hash`, `phone`, `role`, `total_hours`, `created_at`) VALUES
(1, 'System Admin', 'admin@volunteer.org', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01000000001', 'admin', 0.00, '2026-12-17 16:16:42'),
(2, 'Ahmed Mahmoud', 'ahmed.org@volunteer.org', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01000000002', 'organizer', 0.00, '2026-12-17 16:16:42'),
(3, 'Sara Ali', 'sara.v@volunteer.org', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01000000003', 'volunteer', 4.00, '2026-12-17 16:16:42'),
(4, 'Youssef Khaled', 'youssef.v@volunteer.org', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01000000004', 'volunteer', 0.00, '2026-12-17 16:16:42'),
(5, 'Mariam Hassan', 'mariam.v@volunteer.org', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01000000005', 'volunteer', 0.00, '2026-12-17 16:16:42'),
(6, 'Omar Tarek', 'omar.v@volunteer.org', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '01000000006', 'volunteer', 0.00, '2026-12-17 16:16:42');
SET FOREIGN_KEY_CHECKS = 1;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
