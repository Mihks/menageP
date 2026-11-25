-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Aug 16, 2024 at 03:37 AM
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
-- Database: `lavage`
--

-- --------------------------------------------------------

--
-- Table structure for table `commande`
--

CREATE TABLE `commande` (
  `id` int(11) NOT NULL,
  `matricule` varchar(13) DEFAULT NULL,
  `nom_client` varchar(50) DEFAULT NULL,
  `tel_client` varchar(10) NOT NULL,
  `date_cmde` datetime NOT NULL DEFAULT current_timestamp(),
  `date_livraison` datetime DEFAULT NULL,
  `quantite` decimal(10,2) DEFAULT NULL,
  `prix` float UNSIGNED DEFAULT NULL,
  `avance` float DEFAULT NULL,
  `etat` enum('En cours','Terminé') NOT NULL DEFAULT 'En cours',
  `id_service` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `commande`
--

INSERT INTO `commande` (`id`, `matricule`, `nom_client`, `tel_client`, `date_cmde`, `date_livraison`, `quantite`, `prix`, `avance`, `etat`, `id_service`) VALUES
(59, 'MOU-08-001/24', 'moudiba', '778548782', '2024-08-15 14:53:21', '2024-08-16 01:29:08', 4.00, 1200, NULL, 'Terminé', 1),
(60, 'MAR-08-002/24', 'mboumba', '774528880', '2024-08-15 15:07:05', '2024-08-15 17:59:51', 4.00, 4000, NULL, 'Terminé', 3),
(61, 'MOU-08-003/24', 'mouguegui', '774528880', '2024-08-15 17:55:50', NULL, 6.00, 6000, 1000, 'En cours', 3),
(62, 'MOU-08-004/24', 'mouata', '774528880', '2024-08-15 18:00:22', '2024-08-15 23:36:04', 2.00, 1200, 100, 'Terminé', 2),
(63, 'MOD-08-005/24', 'modou', '776553060', '2024-08-15 23:38:45', '2024-08-15 23:41:57', 5.00, 1500, 500, 'Terminé', 1),
(64, 'MOU-08-006/24', 'mouata', '774528880', '2024-08-16 00:08:06', NULL, 2.00, 2000, NULL, 'En cours', 3),
(65, 'MOU-08-007/24', 'mouatam', '774528880', '2024-08-16 00:14:11', NULL, 2.00, 2000, 500, 'En cours', 3);

-- --------------------------------------------------------

--
-- Table structure for table `service`
--

CREATE TABLE `service` (
  `id` int(11) NOT NULL,
  `nom_service` varchar(255) DEFAULT NULL,
  `prix_service` int(11) NOT NULL,
  `create_at` date NOT NULL DEFAULT current_timestamp(),
  `kilo` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

--
-- Dumping data for table `service`
--

INSERT INTO `service` (`id`, `nom_service`, `prix_service`, `create_at`, `kilo`) VALUES
(1, 'Lavage simple', 300, '2024-08-14', 1),
(2, 'Lavage séchage', 600, '2024-08-14', 1),
(3, 'Lavage repassage', 1000, '2024-08-14', 1),
(4, 'Repassage', 500, '2024-08-14', 1),
(5, 'Paire de Chaussures', 1000, '2024-08-14', 1);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `commande`
--
ALTER TABLE `commande`
  ADD PRIMARY KEY (`id`),
  ADD KEY `id_service` (`id_service`);

--
-- Indexes for table `service`
--
ALTER TABLE `service`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `commande`
--
ALTER TABLE `commande`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=66;

--
-- AUTO_INCREMENT for table `service`
--
ALTER TABLE `service`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `commande`
--
ALTER TABLE `commande`
  ADD CONSTRAINT `commande_ibfk_1` FOREIGN KEY (`id_service`) REFERENCES `service` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
