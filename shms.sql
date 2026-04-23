-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 23, 2026 at 06:47 AM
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
-- Database: `shms`
--

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `body` text NOT NULL,
  `posted_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`id`, `title`, `body`, `posted_by`, `created_at`) VALUES
(1, 'ds', 'fds', NULL, '2026-04-07 16:55:28');

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `appointment_date` date DEFAULT NULL,
  `time_slot` varchar(20) DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `status` varchar(20) DEFAULT 'Pending',
  `admin_notes` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `health_records`
--

CREATE TABLE `health_records` (
  `user_id` int(11) DEFAULT NULL,
  `weight` decimal(5,2) DEFAULT NULL,
  `height` decimal(5,2) DEFAULT NULL,
  `bmi` decimal(5,2) DEFAULT NULL,
  `blood_pressure` varchar(20) DEFAULT NULL,
  `temperature` decimal(4,2) DEFAULT NULL,
  `heart_rate` int(11) DEFAULT NULL,
  `oxygen_sat` decimal(5,2) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `record_date` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `health_records`
--

INSERT INTO `health_records` (`user_id`, `weight`, `height`, `bmi`, `blood_pressure`, `temperature`, `heart_rate`, `oxygen_sat`, `notes`, `record_date`) VALUES
(3, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(3, 70.00, 162.00, 26.67, NULL, NULL, NULL, NULL, NULL, '2026-04-19'),
(3, 70.00, 162.00, 26.67, NULL, NULL, NULL, NULL, NULL, '2026-04-19'),
(3, 70.00, 162.00, 26.67, NULL, NULL, NULL, NULL, NULL, '2026-04-19'),
(6, 58.50, 160.00, 22.85, '120/80', 35.50, 72, 98.00, 'hahaha', '2026-04-21'),
(2, 58.80, 156.00, 24.16, '120/80', 35.50, 72, 98.00, 'hahaha', '2026-04-21');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `first_name` varchar(50) DEFAULT NULL,
  `last_name` varchar(50) DEFAULT NULL,
  `course` varchar(50) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `email` varchar(100) DEFAULT NULL,
  `username` varchar(50) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `role` varchar(20) DEFAULT 'student'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `first_name`, `last_name`, `course`, `updated_at`, `email`, `username`, `password`, `role`) VALUES
(1, 'Admin', 'User', 'Admin', '2026-04-10 02:37:41', 'admin@gmail.com', 'admin', '$2y$12$1cfkCf79EjzKyXcKhuxNzO0C0Uvee20og/OD2F0uNsAwXCX0TCxGa', 'admin'),
(2, 'Reymar', 'Bayot', 'BSIS', '2026-04-10 02:37:41', 'reymar@gmail.com', 'Reymar', '$2y$12$iQ8I3WkU/gsTo4YmCImnJOyzNJ/4K3jk4z8LoEJVwD0Ja6gY6HKvu', 'student'),
(3, 'Maive Nicole', 'Lovina', 'BSIS', '2026-04-10 02:37:41', 'maive@gmail.com', 'Maive_Lovina', '$2y$12$3PZWlMEzlblvZJEO8pMvke1V2B0iSPG6wiciPJ9LhwH.QZVIVG0pu', 'student'),
(4, 'Rhea Mae', 'Petallar', 'BSIS', '2026-04-10 02:37:41', 'rheamae@gmail.com', 'rhea', '$2y$10$xPtHBzsRPoAIIzUBTPvRsebLzA8/M5BeivieUONKCt6PbCgvr0f7C', 'student'),
(5, 'Rhea Mae', 'Petallar', 'BSIS', '2026-04-10 02:37:41', 'rheamae30@gmail.com', 'rhea_mae', '$2y$12$UIfwaEgmY/g.YksbJ2RkEe8o5M9MovGxyPFihpu26tPdKzSqyI.c.', 'student'),
(6, 'Joenilo', 'Estose', 'BSIS', '2026-04-10 02:37:41', 'Joenilo@gmail.com', 'joe_estose', '$2y$12$.qTXwtcLjKTvNCGOFx9ojOeVC8pOvFRRyBhMp8F57x7WzZIh6o2DS', 'student'),
(7, 'lissa', 'milloria', 'BSIS', '2026-04-10 02:37:41', 'lissamilllroia@gmail.com', 'lissa_milloria', '$2y$12$jGgpPdJQDukrNUuMtnqjZ.ZMaapC/syH.XMZVEBXowheak6zCAtHe', 'student'),
(8, 'Precious', 'Memoracion', 'BSIS', '2026-04-10 12:18:44', 'precious@gmail.com', 'precious', '$2y$12$pb89nL7BxRCmQHyL7QXSdOR3l6i/vqdzNwyDupt7kMRDvo37VUWcu', 'student'),
(9, 'Joenilo', 'cabagnot', 'BSIT', '2026-04-21 07:21:12', 'joe@gmail.com', 'Joe21', '$2y$12$WU8z6in90R3jLmKkn5GGE.eoqoP6jUpZmZpB9e7ZRNQrd4IceNU3C', 'student');

-- --------------------------------------------------------

--
-- Table structure for table `vaccinations`
--

CREATE TABLE `vaccinations` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `vaccine_name` varchar(150) NOT NULL,
  `dose_number` tinyint(4) DEFAULT 1,
  `date_given` date DEFAULT NULL,
  `next_due_date` date DEFAULT NULL,
  `administered_by` varchar(100) DEFAULT NULL,
  `batch_number` varchar(60) DEFAULT NULL,
  `site` varchar(60) DEFAULT NULL,
  `status` varchar(50) DEFAULT 'Done',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vaccinations`
--

INSERT INTO `vaccinations` (`id`, `user_id`, `vaccine_name`, `dose_number`, `date_given`, `next_due_date`, `administered_by`, `batch_number`, `site`, `status`, `notes`, `created_at`) VALUES
(1, 6, 'moderna', 1, '2026-04-15', NULL, 'Jana', NULL, NULL, 'Done', NULL, '2026-04-21 06:39:47'),
(2, 6, 'moderna', 1, '2026-04-22', NULL, 'Jana', NULL, NULL, 'Pending', 'huhuhu', '2026-04-21 07:08:33');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `posted_by` (`posted_by`);

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `health_records`
--
ALTER TABLE `health_records`
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `vaccinations`
--
ALTER TABLE `vaccinations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `vaccinations`
--
ALTER TABLE `vaccinations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `appointments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `health_records`
--
ALTER TABLE `health_records`
  ADD CONSTRAINT `health_records_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `vaccinations`
--
ALTER TABLE `vaccinations`
  ADD CONSTRAINT `vaccinations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
