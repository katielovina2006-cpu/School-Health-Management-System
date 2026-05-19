-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 19, 2026 at 06:11 AM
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
(5, 'bgjrdecdf', 'bsedsade', NULL, '2026-05-07 11:45:47'),
(9, 'fhbhjnklyu', 'vddfgejkg,', NULL, '2026-05-08 18:37:23'),
(10, 'ghghtrhr', 'Monday', NULL, '2026-05-12 11:28:07');

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `appointment_date` date NOT NULL,
  `reason` varchar(255) NOT NULL,
  `notes` text DEFAULT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'Pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `appointments`
--

INSERT INTO `appointments` (`id`, `user_id`, `appointment_date`, `reason`, `notes`, `status`, `created_at`) VALUES
(6, 23, '2026-05-30', 'General Check-up', NULL, 'Approved', '2026-05-07 11:19:00'),
(7, 24, '2026-05-08', 'Follow-up Consultation', 'sfhrhtr', 'Approved', '2026-05-08 10:00:56'),
(8, 3, '2026-05-08', 'Follow-up Consultation', 'hrjrtwer', 'Approved', '2026-05-08 18:45:25'),
(9, 24, '2026-05-08', 'Injury / First Aid', 'bfhtrhtrh', 'Approved', '2026-05-08 18:50:28'),
(10, 3, '2026-05-08', 'Mental Health Concern', 'dgtfrh', 'Approved', '2026-05-08 19:10:13'),
(11, 2, '2026-05-12', 'General Check-up', 'regheh', 'Approved', '2026-05-12 11:26:52'),
(12, 3, '2026-05-13', 'Follow-up Consultation', 'fhtyjkuykl', 'Approved', '2026-05-13 19:32:40');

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
(24, 52.00, 152.00, 22.51, '110/60', 36.00, 85, 98.00, 'cgnnty', '2026-05-08'),
(3, 55.00, 162.00, 20.96, '110/60', 37.00, 80, 90.00, 'hjntjt', '2026-05-19');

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
(2, 'Reymar', 'Bayot', 'BSIS', '2026-05-10 01:28:23', 'reymar@gmail.com', 'Reymar', '$2y$12$iQ8I3WkU/gsTo4YmCImnJOyzNJ/4K3jk4z8LoEJVwD0Ja6gY6HKvu', 'student'),
(3, 'Maive Nicole', 'Lovina', 'BSIS', '2026-05-13 13:39:24', 'maive@gmail.com', 'Maive_Lovina', '$2y$12$3PZWlMEzlblvZJEO8pMvke1V2B0iSPG6wiciPJ9LhwH.QZVIVG0pu', 'student'),
(8, 'Precious', 'Memoracion', 'BSIS', '2026-04-10 12:18:44', 'precious@gmail.com', 'precious', '$2y$12$pb89nL7BxRCmQHyL7QXSdOR3l6i/vqdzNwyDupt7kMRDvo37VUWcu', 'student'),
(22, 'Admin', 'Admin', NULL, '2026-05-07 03:10:02', 'admin@email.com', 'admin', '$2y$12$Q68GXvgq4ZVrjuRoBvda..C2CxAOK8x2r4py277wZOta8l3CPfZ5.', 'admin'),
(24, 'Rhea Mae', 'Petallar', 'BSIS', '2026-05-08 10:33:34', 'rheapetallar@gmail.com', 'rhea', '$2y$12$D3mLqmuZdvH.FGz7sQFHpenb/UaNi446R4v2Y6FWlGiu01Cm/apYm', 'student'),
(25, 'Reymar Jay', 'Bayot', 'BSIS', '2026-05-12 03:23:36', 'reymar3214@gmail.com', 'Rymar20', '$2y$12$qtMghmrWrg6I.RggGbEi2uR6IXXSq4wz6x.66zBKQdJfQiJKXw5/6', 'student'),
(27, 'jhonlie', 'melecio', 'BSIS', '2026-05-19 00:29:14', 'jhonlie@gmail.com', 'Jhonlie', '$2y$12$/9T733wRZy/LEfDrIwO45eDcd32c3N0I9GssdOAb7KwOUHbzqvYja', 'student');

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
(5, 3, 'moderna', 1, '2026-05-01', NULL, 'jana', NULL, NULL, 'Done', 'fgehet', '2026-05-01 02:03:07'),
(11, 2, 'hfrghshs', 1, '2026-05-05', NULL, 'ggsdfgsdfhs', NULL, NULL, 'Done', 'sdhfsdfhsd', '2026-05-07 07:28:21'),
(14, 8, 'fdhtrgh', 1, '2026-05-13', NULL, 'bbhgcweewf', NULL, NULL, 'Pending', 'fhtrhtrh', '2026-05-13 11:30:52');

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
  ADD PRIMARY KEY (`id`);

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
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `vaccinations`
--
ALTER TABLE `vaccinations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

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
