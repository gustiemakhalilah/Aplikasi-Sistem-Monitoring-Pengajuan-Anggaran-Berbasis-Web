-- Database: monitoring_anggaran_bpkad
-- Kompatibel untuk MySQL 5.7+, MySQL 8.0+, dan MariaDB (cPanel / Shared Hosting)

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+08:00";

/*!40101 SET NAMES utf8mb4 */;

CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('admin','pegawai','pimpinan') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pegawai',
  `bidang` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pengajuan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kode` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `perangkat_daerah` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_pengajuan` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
  `jumlah` decimal(15,2) NOT NULL,
  `tanggal` date NOT NULL,
  `status` enum('Menunggu','Diproses','Disetujui','Ditolak') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Menunggu',
  `catatan` text COLLATE utf8mb4_unicode_ci,
  `lampiran` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dibuat_oleh` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode` (`kode`),
  KEY `fk_pengajuan_user` (`dibuat_oleh`),
  KEY `idx_pengajuan_status` (`status`),
  KEY `idx_pengajuan_tanggal` (`tanggal`),
  CONSTRAINT `fk_pengajuan_user` FOREIGN KEY (`dibuat_oleh`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `riwayat_status` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pengajuan_id` int NOT NULL,
  `status_lama` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status_baru` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `catatan` text COLLATE utf8mb4_unicode_ci,
  `user_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_riwayat_pengajuan` (`pengajuan_id`),
  KEY `fk_riwayat_user` (`user_id`),
  CONSTRAINT `fk_riwayat_pengajuan` FOREIGN KEY (`pengajuan_id`) REFERENCES `pengajuan` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_riwayat_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Akun default (segera ubah kata sandi setelah masuk ke sistem)
-- admin    : Admin123!
-- pegawai  : Pegawai123!
-- pimpinan : Pimpinan123!
INSERT INTO `users` (`nama`, `username`, `password`, `role`, `bidang`, `is_active`) VALUES
('Administrator', 'admin', '$2y$12$kMlscFGToXsnBfw1G9y/jOOCzM9NFlZpt/FovMmjMQTVoyTS.NkM.', 'admin', 'Sekretariat BPKAD', 1),
('Pegawai Bidang Perencanaan Anggaran', 'pegawai', '$2y$12$vkiFxHK8x.QfeE2EYphPn.wfCaZRRTKHi0ZJ7JFDafHeue0Ix1IGa', 'pegawai', 'Bidang Perencanaan Anggaran Daerah', 1),
('H. Fatkhan, S.E., M.M.', 'pimpinan', '$2y$12$rHLd2svNk2iHdWNOaDH90OhOHPODUsCP1G4kyvIuMxHrLoU3h.rFW', 'pimpinan', 'Kepala BPKAD Provinsi Kalimantan Selatan', 1)
ON DUPLICATE KEY UPDATE `username` = `username`;

COMMIT;
