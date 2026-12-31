/*
SQLyog Ultimate v10.3 
MySQL - 5.5.5-10.1.38-MariaDB : Database - lke_ampuh
*********************************************************************
*/

/*!40101 SET NAMES utf8 */;

/*!40101 SET SQL_MODE=''*/;

/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
CREATE DATABASE /*!32312 IF NOT EXISTS*/`lke_ampuh` /*!40100 DEFAULT CHARACTER SET latin1 */;

USE `lke_ampuh`;

/*Table structure for table `audit_log` */

DROP TABLE IF EXISTS `audit_log`;

CREATE TABLE `audit_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `aksi` varchar(100) NOT NULL,
  `detail` text,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

/*Table structure for table `indikator` */

DROP TABLE IF EXISTS `indikator`;

CREATE TABLE `indikator` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nomor` int(11) NOT NULL,
  `kriteria_id` int(11) NOT NULL,
  `judul` text NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kriteria_id` (`kriteria_id`),
  CONSTRAINT `indikator_ibfk_1` FOREIGN KEY (`kriteria_id`) REFERENCES `kriteria` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=83 DEFAULT CHARSET=latin1;

/*Table structure for table `kriteria` */

DROP TABLE IF EXISTS `kriteria`;

CREATE TABLE `kriteria` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama` (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

/*Table structure for table `lokasi_asesmen` */

DROP TABLE IF EXISTS `lokasi_asesmen`;

CREATE TABLE `lokasi_asesmen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nama` varchar(150) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nama` (`nama`)
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=latin1;

/*Table structure for table `notifikasi` */

DROP TABLE IF EXISTS `notifikasi`;

CREATE TABLE `notifikasi` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `jenis` enum('verifikasi','catatan') NOT NULL,
  `penilaian_id` bigint(20) NOT NULL,
  `dibaca_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `penilaian_id` (`penilaian_id`),
  CONSTRAINT `notifikasi_ibfk_1` FOREIGN KEY (`penilaian_id`) REFERENCES `penilaian` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

/*Table structure for table `penilaian` */

DROP TABLE IF EXISTS `penilaian`;

CREATE TABLE `penilaian` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `periode_id` int(11) NOT NULL,
  `sub_id` int(11) NOT NULL,
  `status` enum('belum','menunggu','terverifikasi') NOT NULL DEFAULT 'belum',
  `link_dokumen` varchar(1000) DEFAULT NULL,
  `catatan_pengguna` text,
  `catatan_admin` text,
  `ditandai_at` datetime DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `periode_id` (`periode_id`,`sub_id`),
  KEY `sub_id` (`sub_id`),
  KEY `verified_by` (`verified_by`),
  CONSTRAINT `penilaian_ibfk_1` FOREIGN KEY (`periode_id`) REFERENCES `periode` (`id`),
  CONSTRAINT `penilaian_ibfk_2` FOREIGN KEY (`sub_id`) REFERENCES `sub_kelengkapan` (`id`),
  CONSTRAINT `penilaian_ibfk_3` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

/*Table structure for table `periode` */

DROP TABLE IF EXISTS `periode`;

CREATE TABLE `periode` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tahun` smallint(6) NOT NULL,
  `semester` tinyint(4) NOT NULL,
  `is_aktif` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `tahun` (`tahun`,`semester`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=latin1;

/*Table structure for table `riwayat_catatan` */

DROP TABLE IF EXISTS `riwayat_catatan`;

CREATE TABLE `riwayat_catatan` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `penilaian_id` bigint(20) NOT NULL,
  `pelaku` enum('pengguna','admin') NOT NULL,
  `aksi` enum('ditambah','diubah','dijawab','dihapus') NOT NULL,
  `isi` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `penilaian_id` (`penilaian_id`),
  CONSTRAINT `riwayat_catatan_ibfk_1` FOREIGN KEY (`penilaian_id`) REFERENCES `penilaian` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

/*Table structure for table `sesi_online` */

DROP TABLE IF EXISTS `sesi_online`;

CREATE TABLE `sesi_online` (
  `sesi_id` char(36) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `halaman` varchar(100) NOT NULL,
  `last_seen` datetime NOT NULL,
  PRIMARY KEY (`sesi_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `sesi_online_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

/*Table structure for table `sub_kelengkapan` */

DROP TABLE IF EXISTS `sub_kelengkapan`;

CREATE TABLE `sub_kelengkapan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `indikator_id` int(11) NOT NULL,
  `urutan` int(11) NOT NULL,
  `uraian` text NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `indikator_id` (`indikator_id`),
  CONSTRAINT `sub_kelengkapan_ibfk_1` FOREIGN KEY (`indikator_id`) REFERENCES `indikator` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=405 DEFAULT CHARSET=latin1;

/*Table structure for table `sub_lokasi` */

DROP TABLE IF EXISTS `sub_lokasi`;

CREATE TABLE `sub_lokasi` (
  `sub_id` int(11) NOT NULL,
  `lokasi_id` int(11) NOT NULL,
  PRIMARY KEY (`sub_id`,`lokasi_id`),
  KEY `lokasi_id` (`lokasi_id`),
  CONSTRAINT `sub_lokasi_ibfk_1` FOREIGN KEY (`sub_id`) REFERENCES `sub_kelengkapan` (`id`),
  CONSTRAINT `sub_lokasi_ibfk_2` FOREIGN KEY (`lokasi_id`) REFERENCES `lokasi_asesmen` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

/*Table structure for table `users` */

DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `role` enum('admin') NOT NULL DEFAULT 'admin',
  `is_utama` tinyint(1) NOT NULL DEFAULT '0',
  `wajib_ganti_password` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=latin1;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;
