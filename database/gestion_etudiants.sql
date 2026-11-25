-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Aug 09, 2024 at 09:43 PM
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
-- Database: `gestion_etudiants`
--

-- --------------------------------------------------------

--
-- Table structure for table `etudiants`
--

CREATE TABLE `etudiants` (
  `id` int(11) NOT NULL,
  `prenom` varchar(50) NOT NULL,
  `nom` varchar(50) NOT NULL,
  `age` int(11) NOT NULL,
  `telephone` varchar(10) NOT NULL,
  `moyenne` decimal(4,2) NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `etudiants`
--

INSERT INTO `etudiants` (`id`, `prenom`, `nom`, `age`, `telephone`, `moyenne`, `date_creation`) VALUES
(104, 'Charlie', 'Durand', 21, '0612345680', 15.00, '2024-08-09 00:00:00'),
(105, 'David', 'Bernard', 24, '0612345681', 12.10, '2024-08-09 00:00:00'),
(106, 'Eve', 'Dubois', 22, '0612345682', 16.10, '2024-08-09 00:00:00'),
(107, 'François', 'Moreau', 20, '0612345683', 14.00, '2024-08-09 00:00:00'),
(108, 'Grace', 'Legrand', 21, '0612345684', 13.50, '2024-08-09 00:00:00'),
(109, 'Hélène', 'Lemoine', 23, '0612345685', 15.00, '2024-08-09 00:00:00'),
(110, 'Igor', 'Fontaine', 22, '0612345686', 14.20, '2024-08-09 00:00:00'),
(111, 'Jules', 'Rousseau', 24, '0612345687', 13.30, '2024-08-09 00:00:00'),
(112, 'Karine', 'Perrin', 20, '0612345688', 16.70, '2024-08-09 00:00:00'),
(113, 'Léo', 'Boyer', 21, '0612345689', 12.40, '2024-08-09 00:00:00'),
(114, 'Mia', 'Garnier', 23, '0612345690', 14.80, '2024-08-09 00:00:00'),
(115, 'Nicolas', 'Chevalier', 22, '0612345691', 15.50, '2024-08-09 00:00:00'),
(116, 'Olivia', 'Marchand', 24, '0612345692', 13.90, '2024-08-09 00:00:00'),
(117, 'Klein', 'Moudiba', 16, '77452888', 15.00, '2024-08-09 19:07:53');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `etudiants`
--
ALTER TABLE `etudiants`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `etudiants`
--
ALTER TABLE `etudiants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=118;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
