-- =====================================================================
--  Database: rental_mobil  (versi perbaikan)
--  Untuk MariaDB 10.4+ / MySQL 5.7+ (XAMPP)
--
--  Cara pakai: buat database `rental_mobil` di phpMyAdmin, lalu Import file ini.
--  File ini MENGHAPUS & membuat ulang semua tabel, lalu mengisi data lama
--  yang sudah dirapikan.
--
--  Perubahan dari versi sebelumnya:
--   * pembayaran: + status_verifikasi, dicatat_oleh, catatan_verifikasi, diverifikasi_at
--   * rental_mobil: + biaya_kerusakan; status_denda kosong ('') diperbaiki
--   * mobil: + jumlah_kursi; kondisi kosong ('') -> 'Baik'
--   * tabel baru log_reputasi
--   * trigger diganti: trg_update_total_biaya (tetap) + trg_rental_status_mobil
--     (trg_mobil_disewa, trg_mobil_kembali, trg_rental_batal, trg_hitung_denda dihapus;
--      denda kini dihitung oleh aplikasi saat admin memproses pengembalian)
--   * data akun admin tidak lagi tercatat sebagai pelanggan
--
--  Login admin bawaan: admin / admin123
-- =====================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+07:00";
SET NAMES utf8mb4;
START TRANSACTION;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `log_reputasi`, `invoice`, `pembayaran`, `rental_mobil`, `rental`, `mobil`, `pelanggan`, `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- --------------------------------------------------------
-- Akun login (admin & pelanggan)
-- --------------------------------------------------------
CREATE TABLE `users` (
  `id_user` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `no_hp` varchar(20) DEFAULT NULL,
  `role` enum('admin','pelanggan') NOT NULL,
  `status` enum('aktif','nonaktif','banned') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Data pelanggan (1 user pelanggan = 1 baris)
-- reputasi: skala 0-10, awal 5
-- --------------------------------------------------------
CREATE TABLE `pelanggan` (
  `id_pelanggan` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) DEFAULT NULL,
  `nama_pelanggan` varchar(100) NOT NULL,
  `no_ktp` varchar(30) DEFAULT NULL,
  `no_hp` varchar(20) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `reputasi` tinyint(3) UNSIGNED NOT NULL DEFAULT 5,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_pelanggan`),
  UNIQUE KEY `id_user` (`id_user`),
  CONSTRAINT `fk_pelanggan_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Armada mobil
-- status 'Disewa' hanya diset saat rental benar-benar Berjalan (lewat trigger)
-- --------------------------------------------------------
CREATE TABLE `mobil` (
  `id_mobil` int(11) NOT NULL AUTO_INCREMENT,
  `plat_nomor` varchar(20) NOT NULL,
  `merk` varchar(50) NOT NULL,
  `model` varchar(50) DEFAULT NULL,
  `tahun` year(4) DEFAULT NULL,
  `tarif_per_hari` decimal(14,2) NOT NULL DEFAULT 0.00,
  `status` enum('Tersedia','Disewa','Maintenance','Nonaktif') NOT NULL DEFAULT 'Tersedia',
  `kondisi` enum('Baik','Rusak Ringan','Rusak Berat') NOT NULL DEFAULT 'Baik',
  `warna` varchar(30) DEFAULT NULL,
  `jumlah_kursi` tinyint(3) UNSIGNED NOT NULL DEFAULT 5,
  `foto` varchar(255) DEFAULT NULL,
  `transmisi` enum('Manual','Otomatis') DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_mobil`),
  UNIQUE KEY `plat_nomor` (`plat_nomor`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Penyewaan
-- Alur status: Diproses -> Berjalan -> Selesai   (atau Diproses -> Dibatalkan)
-- --------------------------------------------------------
CREATE TABLE `rental` (
  `id_rental` int(11) NOT NULL AUTO_INCREMENT,
  `id_pelanggan` int(11) NOT NULL,
  `tanggal_mulai` date NOT NULL,
  `tanggal_estimasi_kembali` date NOT NULL,
  `tanggal_kembali_actual` date DEFAULT NULL,
  `total_biaya` decimal(16,2) NOT NULL DEFAULT 0.00,
  `status` enum('Diproses','Berjalan','Selesai','Dibatalkan') NOT NULL DEFAULT 'Diproses',
  `keterangan` varchar(255) DEFAULT NULL,
  `cancellation_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_rental`),
  KEY `fk_rental_pelanggan` (`id_pelanggan`),
  KEY `idx_rental_status` (`status`),
  CONSTRAINT `fk_rental_pelanggan` FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Detail mobil per penyewaan
-- denda           = denda keterlambatan
-- biaya_kerusakan = biaya kerusakan yang diinput admin saat pengembalian
-- --------------------------------------------------------
CREATE TABLE `rental_mobil` (
  `id_rental_mobil` int(11) NOT NULL AUTO_INCREMENT,
  `id_rental` int(11) NOT NULL,
  `id_mobil` int(11) NOT NULL,
  `durasi_hari` int(11) NOT NULL DEFAULT 1,
  `tarif_harian` decimal(14,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(16,2) NOT NULL DEFAULT 0.00,
  `kondisi_awal` varchar(255) DEFAULT NULL,
  `kondisi_akhir` varchar(255) DEFAULT NULL,
  `denda` decimal(14,2) NOT NULL DEFAULT 0.00,
  `biaya_kerusakan` decimal(14,2) NOT NULL DEFAULT 0.00,
  `status_denda` enum('Tidak ada Denda','Belum Dibayar','Sudah Dibayar') NOT NULL DEFAULT 'Tidak ada Denda',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_rental_mobil`),
  KEY `idx_rm_rental` (`id_rental`),
  KEY `idx_rm_mobil` (`id_mobil`),
  CONSTRAINT `fk_rm_mobil` FOREIGN KEY (`id_mobil`) REFERENCES `mobil` (`id_mobil`) ON UPDATE CASCADE,
  CONSTRAINT `fk_rm_rental` FOREIGN KEY (`id_rental`) REFERENCES `rental` (`id_rental`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Pembayaran
-- Pembayaran dari pelanggan masuk sebagai 'Menunggu' dan harus diverifikasi admin.
-- Pembayaran yang dicatat admin (mis. tunai di kantor) langsung 'Diterima'.
-- Hanya pembayaran 'Diterima' yang dihitung sebagai uang masuk.
-- --------------------------------------------------------
CREATE TABLE `pembayaran` (
  `id_pembayaran` int(11) NOT NULL AUTO_INCREMENT,
  `id_rental` int(11) NOT NULL,
  `tanggal_bayar` timestamp NOT NULL DEFAULT current_timestamp(),
  `jumlah_bayar` decimal(16,2) NOT NULL,
  `metode_pembayaran` enum('Tunai','Transfer','E-Wallet','Kartu') NOT NULL,
  `status_pembayaran` enum('Belum Lunas','DP','Lunas') NOT NULL DEFAULT 'Belum Lunas',
  `status_verifikasi` enum('Menunggu','Diterima','Ditolak') NOT NULL DEFAULT 'Menunggu',
  `dicatat_oleh` enum('pelanggan','admin') NOT NULL DEFAULT 'pelanggan',
  `catatan_verifikasi` varchar(255) DEFAULT NULL,
  `diverifikasi_at` timestamp NULL DEFAULT NULL,
  `bukti_pembayaran` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_pembayaran`),
  KEY `idx_pembayaran_rental` (`id_rental`),
  KEY `idx_pembayaran_verifikasi` (`status_verifikasi`),
  CONSTRAINT `fk_pembayaran_rental` FOREIGN KEY (`id_rental`) REFERENCES `rental` (`id_rental`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Invoice (dibuat/diperbarui setiap kali invoice dibuka)
-- --------------------------------------------------------
CREATE TABLE `invoice` (
  `id_invoice` int(11) NOT NULL AUTO_INCREMENT,
  `id_rental` int(11) NOT NULL,
  `tanggal_invoice` date NOT NULL DEFAULT curdate(),
  `total_tagihan` decimal(16,2) NOT NULL,
  `file_invoice` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_invoice`),
  UNIQUE KEY `id_rental` (`id_rental`),
  CONSTRAINT `fk_invoice_rental` FOREIGN KEY (`id_rental`) REFERENCES `rental` (`id_rental`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Riwayat perubahan reputasi pelanggan
-- --------------------------------------------------------
CREATE TABLE `log_reputasi` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `id_pelanggan` int(11) NOT NULL,
  `perubahan` tinyint(4) NOT NULL,
  `reputasi_baru` tinyint(3) UNSIGNED NOT NULL,
  `alasan` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_log`),
  KEY `idx_log_pelanggan` (`id_pelanggan`),
  CONSTRAINT `fk_log_pelanggan` FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- DATA
-- --------------------------------------------------------
SET FOREIGN_KEY_CHECKS = 0;
INSERT INTO `users` (`id_user`, `username`, `email`, `password_hash`, `no_hp`, `role`, `status`, `created_at`) VALUES (1,'khoirul11','khoirulimam1136@gmail.com','$2y$10$ESJxec2eeV61V9rOLQxqEeqrFH46A1jyOiNSuVcfL5VQ6rZsfYCeS','087844572265','pelanggan','aktif','2025-12-04 13:21:51');
INSERT INTO `users` (`id_user`, `username`, `email`, `password_hash`, `no_hp`, `role`, `status`, `created_at`) VALUES (2,'blabla1','kimjoongunn@gmail.com','$2y$10$jG5lj/015fQGKvg85A3IjuP.kN1bI6MoKneNeI/U8uyzb4Ukce53W','0845796214','pelanggan','aktif','2025-12-04 13:40:17');
INSERT INTO `users` (`id_user`, `username`, `email`, `password_hash`, `no_hp`, `role`, `status`, `created_at`) VALUES (3,'bilal1','bilal@gmail.com','$2y$10$fjI/ZbbMIZ3g6GVq74M1Y.87BppLVwXSE5F4gazrzHkUwbp5VHo26','0863214587','pelanggan','aktif','2025-12-05 09:23:29');
INSERT INTO `users` (`id_user`, `username`, `email`, `password_hash`, `no_hp`, `role`, `status`, `created_at`) VALUES (5,'admin','admin@rentalmobil.local','$2y$10$A.Nqg8oiZLAgfejL/TqtoeQzwPBg6Xw3/e1oIBUURfwaMu1doh79G',NULL,'admin','aktif','2025-12-06 08:51:29');
INSERT INTO `users` (`id_user`, `username`, `email`, `password_hash`, `no_hp`, `role`, `status`, `created_at`) VALUES (6,'Lidia3','lidia@gmail.com','$2y$10$2zucgfRwtfqOUXQoHVs/8ei4euoXWCgbg10Khx4Eseiuh/wxGefZW','086547923','pelanggan','aktif','2025-12-08 03:48:19');
INSERT INTO `users` (`id_user`, `username`, `email`, `password_hash`, `no_hp`, `role`, `status`, `created_at`) VALUES (7,'meisi','meisi@gmail.com','$2y$10$uF4WYjQ.j9cXshElj/8FluJ8idJL2kreohTZx16gH4RZ89t.MMCQO','089564','pelanggan','aktif','2025-12-08 05:48:15');
INSERT INTO `pelanggan` (`id_pelanggan`, `id_user`, `nama_pelanggan`, `no_ktp`, `no_hp`, `alamat`, `reputasi`, `is_active`, `created_at`, `updated_at`) VALUES (1,1,'Khoirul Imam','24041450082','087844572265','Jl. Ki Anwar Mangku Talang kemang RT.18 RW.05 no.905',5,1,'2025-12-04 13:21:51','2025-12-04 13:21:51');
INSERT INTO `pelanggan` (`id_pelanggan`, `id_user`, `nama_pelanggan`, `no_ktp`, `no_hp`, `alamat`, `reputasi`, `is_active`, `created_at`, `updated_at`) VALUES (2,2,'Kimjongun','24041450012','0845796214','jalan talang keramat',6,1,'2025-12-04 13:40:17','2025-12-06 17:03:55');
INSERT INTO `pelanggan` (`id_pelanggan`, `id_user`, `nama_pelanggan`, `no_ktp`, `no_hp`, `alamat`, `reputasi`, `is_active`, `created_at`, `updated_at`) VALUES (3,3,'M. Bilal Alwali','2404145042','0863214587','jalan hancur',5,1,'2025-12-05 09:23:29','2025-12-05 09:23:29');
INSERT INTO `pelanggan` (`id_pelanggan`, `id_user`, `nama_pelanggan`, `no_ktp`, `no_hp`, `alamat`, `reputasi`, `is_active`, `created_at`, `updated_at`) VALUES (5,6,'Lidia Apriani','465621337','086547923','jalan kertapati',5,1,'2025-12-08 03:48:19','2025-12-08 03:48:19');
INSERT INTO `pelanggan` (`id_pelanggan`, `id_user`, `nama_pelanggan`, `no_ktp`, `no_hp`, `alamat`, `reputasi`, `is_active`, `created_at`, `updated_at`) VALUES (6,7,'meisi salsabilah','24041450076','089564','jln sako',5,1,'2025-12-08 05:48:15','2025-12-08 05:48:15');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (1,'B 1234 ABC','Toyota','Avanza',2020,350000.00,'Tersedia','Baik','Silver',7,'uploads/cars/car_1765256366_6937acaeae8c0.jpeg','Manual',1,'2025-12-04 14:34:15','2025-12-15 20:33:41');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (2,'B 5678 XYZ','Honda','Brio',2021,300000.00,'Tersedia','Baik','Kuning',5,'uploads/cars/car_1765096644_69353cc445500.png','Otomatis',1,'2025-12-04 14:34:15','2025-12-15 20:33:41');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (3,'D 9988 FF','Toyota','Fortuner',2019,650000.00,'Disewa','Baik','Hitam',7,NULL,'Otomatis',1,'2025-12-04 14:34:15','2026-11-28 04:00:49');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (4,'F 4477 LL','Mitsubishi','Xpander',2021,450000.00,'Tersedia','Baik','Merah',7,NULL,'Manual',1,'2025-12-04 14:34:15','2025-12-06 14:28:17');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (5,'B 2211 CD','Suzuki','Ertiga',2020,330000.00,'Tersedia','Baik','Putih',7,'uploads/cars/car_1765256736_6937ae207074e.png','Otomatis',1,'2025-12-04 14:34:15','2025-12-13 04:20:28');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (6,'B 3311 EE','Honda','CR-V',2022,700000.00,'Tersedia','Baik','Hitam',5,'uploads/cars/car_1765256439_6937acf7b9176.png','Manual',1,'2025-12-04 14:34:15','2025-12-09 05:13:36');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (7,'H 1122 TT','Daihatsu','Sigra',2021,270000.00,'Nonaktif','Baik','Biru',7,'uploads/cars/car_1765034949_69344bc53f347.png','Manual',1,'2025-12-04 14:34:15','2025-12-06 16:15:47');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (8,'L 7788 QQ','Toyota','Camry',2022,900000.00,'Tersedia','Baik','Hitam',5,NULL,'Otomatis',1,'2025-12-04 14:34:15','2025-12-06 14:28:44');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (9,'N 3333 RR','Mazda','CX-5',2021,850000.00,'Tersedia','Baik','Abu-abu',5,NULL,'Otomatis',1,'2025-12-04 14:34:15','2025-12-06 15:07:10');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (10,'B 9090 HH','Mercedes-Benz','C200',2022,1500000.00,'Tersedia','Baik','Putih',5,NULL,'Otomatis',1,'2025-12-04 14:34:15','2025-12-06 14:29:03');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (11,'B 2490 BDE','Mitsubishi','Xpander',2021,150000.00,'Tersedia','Baik','Hitam',7,NULL,'Manual',1,'2025-12-06 12:47:43','2025-12-07 08:21:45');
INSERT INTO `mobil` (`id_mobil`, `plat_nomor`, `merk`, `model`, `tahun`, `tarif_per_hari`, `status`, `kondisi`, `warna`, `jumlah_kursi`, `foto`, `transmisi`, `is_active`, `created_at`, `updated_at`) VALUES (12,'U 2567 ZX','Suzuki','Saintss',2019,350000.00,'Tersedia','Baik','Biru',5,'uploads/cars/car_1765031906_69343fe237916.jpeg','Manual',1,'2025-12-06 14:38:26','2025-12-08 04:46:12');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (1,2,'2025-12-05','2025-12-06',NULL,650000.00,'Dibatalkan',NULL,'Dibatalkan oleh pelanggan','2025-12-05 04:12:43','2026-11-28 04:00:49');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (2,2,'2025-12-05','2025-12-08','2025-12-06',2910000.00,'Selesai',NULL,NULL,'2025-12-05 04:21:48','2026-11-28 04:00:49');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (3,3,'2025-12-06','2025-12-08','2025-12-07',660000.00,'Selesai',NULL,NULL,'2025-12-05 09:24:31','2025-12-07 08:39:28');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (4,3,'2025-12-05','2025-12-07','2025-12-07',1300000.00,'Selesai',NULL,NULL,'2025-12-05 15:44:01','2025-12-07 08:39:15');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (5,2,'2025-12-06','2025-12-10',NULL,1400000.00,'Dibatalkan',NULL,'Dibatalkan oleh pelanggan','2025-12-06 05:46:46','2025-12-06 06:00:17');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (6,3,'2025-12-06','2025-12-06','2025-12-07',350000.00,'Selesai',NULL,NULL,'2025-12-06 06:35:18','2025-12-07 07:07:01');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (7,3,'2025-12-03','2025-12-05','2025-12-07',300000.00,'Selesai',NULL,NULL,'2025-12-07 08:21:02','2025-12-07 08:21:45');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (8,3,'2025-12-04','2025-12-05',NULL,350000.00,'Dibatalkan',NULL,'Dibatalkan oleh pelanggan','2025-12-07 08:29:00','2025-12-07 08:39:00');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (9,5,'2025-12-07','2025-12-12','2025-12-08',3500000.00,'Selesai',NULL,NULL,'2025-12-08 03:49:26','2025-12-08 03:52:23');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (10,5,'2025-12-06','2025-12-11','2025-12-08',1750000.00,'Selesai',NULL,NULL,'2025-12-08 04:42:49','2025-12-08 04:43:12');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (11,5,'2025-12-03','2025-12-05','2025-12-08',700000.00,'Selesai',NULL,NULL,'2025-12-08 04:44:26','2025-12-08 04:46:12');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (12,5,'2025-12-03','2025-12-04','2025-12-08',650000.00,'Selesai',NULL,NULL,'2025-12-08 04:51:40','2026-11-28 04:00:49');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (13,5,'2025-12-06','2025-12-08',NULL,700000.00,'Dibatalkan',NULL,'Dibatalkan oleh pelanggan','2025-12-08 04:52:22','2025-12-08 04:52:37');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (14,6,'2025-12-01','2025-12-04','2025-12-09',2100000.00,'Selesai',NULL,NULL,'2025-12-08 05:49:32','2025-12-09 05:13:36');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (15,6,'2025-12-04','2025-12-06','2025-12-09',700000.00,'Selesai',NULL,NULL,'2025-12-09 05:25:02','2025-12-09 05:25:23');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (16,6,'2025-12-09','2025-12-10',NULL,350000.00,'Dibatalkan',NULL,'Dibatalkan oleh pelanggan','2025-12-09 05:25:45','2025-12-09 05:25:52');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (17,6,'2025-12-03','2025-12-07','2025-12-09',1400000.00,'Selesai',NULL,NULL,'2025-12-09 05:29:08','2025-12-09 05:29:30');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (18,6,'2025-12-03','2025-12-06','2025-12-10',1050000.00,'Selesai',NULL,NULL,'2025-12-10 14:04:26','2025-12-10 14:04:58');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (19,6,'2025-12-03','2025-12-05','2025-12-10',700000.00,'Selesai',NULL,NULL,'2025-12-10 14:05:48','2025-12-10 14:06:16');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (20,6,'2025-12-03','2025-12-05','2025-12-10',700000.00,'Selesai',NULL,NULL,'2025-12-10 15:11:04','2025-12-10 15:32:21');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (21,6,'2025-12-02','2025-12-06','2025-12-11',1400000.00,'Selesai',NULL,NULL,'2025-12-11 13:37:17','2025-12-11 13:38:24');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (22,6,'2025-12-12','2025-12-13','2025-12-13',350000.00,'Selesai',NULL,NULL,'2025-12-13 00:48:35','2025-12-13 01:34:38');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (23,6,'2025-12-03','2025-12-06','2025-12-13',1050000.00,'Selesai',NULL,NULL,'2025-12-13 01:35:03','2025-12-13 01:35:23');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (24,6,'2025-12-10','2025-12-12','2025-12-13',700000.00,'Selesai',NULL,NULL,'2025-12-13 03:18:39','2025-12-13 03:19:02');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (25,6,'2025-12-12','2025-12-13',NULL,350000.00,'Dibatalkan',NULL,'Dibatalkan oleh pelanggan','2025-12-13 03:41:32','2025-12-13 03:44:39');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (26,6,'2025-12-11','2025-12-13','2025-12-13',660000.00,'Selesai',NULL,NULL,'2025-12-13 04:01:06','2025-12-13 04:20:28');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (27,6,'2025-12-09','2025-12-11','2025-12-13',700000.00,'Selesai',NULL,NULL,'2025-12-13 08:17:49','2025-12-13 08:35:56');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (28,6,'2025-12-11','2025-12-13',NULL,1300000.00,'Dibatalkan',NULL,'Dibatalkan oleh pelanggan','2025-12-13 08:22:50','2025-12-13 08:23:16');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (29,6,'2025-12-10','2025-12-13','2025-12-13',2850000.00,'Selesai',NULL,NULL,'2025-12-13 08:31:53','2026-11-28 04:00:49');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (30,6,'2025-12-12','2025-12-14','2025-12-15',700000.00,'Selesai',NULL,NULL,'2025-12-15 20:17:10','2025-12-15 20:17:33');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (31,6,'2025-12-15','2025-12-16',NULL,650000.00,'Dibatalkan',NULL,'Dibatalkan oleh pelanggan','2025-12-15 20:25:39','2026-11-28 04:00:49');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (32,6,'2025-12-15','2025-12-16',NULL,650000.00,'Diproses',NULL,NULL,'2025-12-15 20:33:41','2026-11-28 04:00:49');
INSERT INTO `rental` (`id_rental`, `id_pelanggan`, `tanggal_mulai`, `tanggal_estimasi_kembali`, `tanggal_kembali_actual`, `total_biaya`, `status`, `keterangan`, `cancellation_reason`, `created_at`, `updated_at`) VALUES (33,6,'2025-12-15','2025-12-16',NULL,650000.00,'Berjalan',NULL,NULL,'2025-12-16 05:13:56','2025-12-16 05:14:47');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (1,1,1,1,350000.00,350000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-05 04:12:43');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (2,1,2,1,300000.00,300000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-05 04:12:43');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (3,2,6,3,700000.00,2100000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-05 04:21:48');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (4,2,7,3,270000.00,810000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-05 04:21:48');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (5,3,5,2,330000.00,660000.00,NULL,NULL,100000.00,0.00,'Sudah Dibayar','2025-12-05 09:24:31');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (6,4,3,2,650000.00,1300000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-05 15:44:01');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (7,5,1,4,350000.00,1400000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-06 05:46:46');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (8,6,1,1,350000.00,350000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-06 06:35:18');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (9,7,11,2,150000.00,300000.00,NULL,NULL,200000.00,0.00,'Sudah Dibayar','2025-12-07 08:21:02');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (10,8,1,1,350000.00,350000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-07 08:29:00');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (11,9,6,5,700000.00,3500000.00,NULL,NULL,700000.00,0.00,'Sudah Dibayar','2025-12-08 03:49:26');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (12,10,1,5,350000.00,1750000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-08 04:42:49');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (13,11,12,2,350000.00,700000.00,NULL,NULL,300000.00,0.00,'Sudah Dibayar','2025-12-08 04:44:26');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (14,12,1,1,350000.00,350000.00,NULL,NULL,400000.00,0.00,'Sudah Dibayar','2025-12-08 04:51:40');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (15,12,2,1,300000.00,300000.00,NULL,NULL,400000.00,0.00,'Sudah Dibayar','2025-12-08 04:51:40');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (16,13,1,2,350000.00,700000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-08 04:52:22');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (17,14,6,3,700000.00,2100000.00,NULL,NULL,875000.00,0.00,'Sudah Dibayar','2025-12-08 05:49:32');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (18,15,1,2,350000.00,700000.00,NULL,NULL,300000.00,0.00,'Sudah Dibayar','2025-12-09 05:25:02');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (19,16,1,1,350000.00,350000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-09 05:25:45');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (20,17,1,4,350000.00,1400000.00,NULL,NULL,200000.00,0.00,'Sudah Dibayar','2025-12-09 05:29:08');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (21,18,1,3,350000.00,1050000.00,NULL,NULL,400000.00,0.00,'Sudah Dibayar','2025-12-10 14:04:26');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (22,19,1,2,350000.00,700000.00,NULL,NULL,500000.00,0.00,'Sudah Dibayar','2025-12-10 14:05:48');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (23,20,1,2,350000.00,700000.00,NULL,NULL,500000.00,0.00,'Sudah Dibayar','2025-12-10 15:11:04');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (24,21,1,4,350000.00,1400000.00,NULL,NULL,2500000.00,0.00,'Sudah Dibayar','2025-12-11 13:37:17');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (25,22,1,1,350000.00,350000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-13 00:48:35');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (26,23,1,3,350000.00,1050000.00,NULL,NULL,3500000.00,0.00,'Sudah Dibayar','2025-12-13 01:35:03');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (27,24,1,2,350000.00,700000.00,NULL,NULL,500000.00,0.00,'Sudah Dibayar','2025-12-13 03:18:39');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (28,25,1,1,350000.00,350000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-13 03:41:32');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (29,26,5,2,330000.00,660000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-13 04:01:06');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (30,27,1,2,350000.00,700000.00,NULL,NULL,1000000.00,0.00,'Sudah Dibayar','2025-12-13 08:17:49');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (31,28,3,2,650000.00,1300000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-13 08:22:50');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (32,29,2,3,300000.00,900000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-13 08:31:53');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (33,29,3,3,650000.00,1950000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-13 08:31:53');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (34,30,1,2,350000.00,700000.00,NULL,NULL,500000.00,0.00,'Sudah Dibayar','2025-12-15 20:17:10');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (35,31,1,1,350000.00,350000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-15 20:25:39');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (36,31,2,1,300000.00,300000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-15 20:25:39');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (37,32,1,1,350000.00,350000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-15 20:33:41');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (38,32,2,1,300000.00,300000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-15 20:33:41');
INSERT INTO `rental_mobil` (`id_rental_mobil`, `id_rental`, `id_mobil`, `durasi_hari`, `tarif_harian`, `subtotal`, `kondisi_awal`, `kondisi_akhir`, `denda`, `biaya_kerusakan`, `status_denda`, `created_at`) VALUES (39,33,3,1,650000.00,650000.00,NULL,NULL,0.00,0.00,'Tidak ada Denda','2025-12-16 05:13:56');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (1,2,'2025-12-05 09:01:13',2910000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-05 09:01:13',NULL,'2025-12-05 09:01:13');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (2,3,'2025-12-05 09:25:06',660000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-05 09:25:06',NULL,'2025-12-05 09:25:06');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (3,1,'2025-12-05 13:58:08',200000.00,'Transfer','DP','Diterima','pelanggan',NULL,'2025-12-05 13:58:08',NULL,'2025-12-05 13:58:08');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (4,4,'2025-12-05 15:44:15',1300000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-05 15:44:15',NULL,'2025-12-05 15:44:15');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (5,6,'2025-12-06 06:35:48',150000.00,'Transfer','DP','Diterima','pelanggan',NULL,'2025-12-06 06:35:48',NULL,'2025-12-06 06:35:48');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (6,6,'2025-12-06 07:28:33',200000.00,'E-Wallet','Lunas','Diterima','pelanggan',NULL,'2025-12-06 07:28:33',NULL,'2025-12-06 07:28:33');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (7,7,'2025-12-07 08:21:26',300000.00,'E-Wallet','Lunas','Diterima','pelanggan',NULL,'2025-12-07 08:21:26',NULL,'2025-12-07 08:21:26');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (8,7,'2025-12-07 08:28:07',200000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-07 08:28:07',NULL,'2025-12-07 08:28:07');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (9,9,'2025-12-08 03:50:29',3500000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-08 03:50:29',NULL,'2025-12-08 03:50:29');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (10,10,'2025-12-08 04:43:01',1750000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-08 04:43:01',NULL,'2025-12-08 04:43:01');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (11,9,'2025-12-08 04:43:40',700000.00,'E-Wallet','Lunas','Diterima','pelanggan',NULL,'2025-12-08 04:43:40',NULL,'2025-12-08 04:43:40');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (12,11,'2025-12-08 04:44:50',700000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-08 04:44:50',NULL,'2025-12-08 04:44:50');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (13,11,'2025-12-08 04:46:34',300000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-08 04:46:34',NULL,'2025-12-08 04:46:34');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (14,3,'2025-12-08 04:49:54',100000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-08 04:49:54',NULL,'2025-12-08 04:49:54');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (15,12,'2025-12-08 04:51:55',650000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-08 04:51:55',NULL,'2025-12-08 04:51:55');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (16,14,'2025-12-08 05:50:08',2100000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-08 05:50:08',NULL,'2025-12-08 05:50:08');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (17,12,'2025-12-08 05:56:52',800000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-08 05:56:52',NULL,'2025-12-08 05:56:52');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (18,14,'2025-12-09 05:13:52',875000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-09 05:13:52',NULL,'2025-12-09 05:13:52');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (19,15,'2025-12-09 05:25:14',700000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-09 05:25:14',NULL,'2025-12-09 05:25:14');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (20,17,'2025-12-09 05:29:21',1400000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-09 05:29:21',NULL,'2025-12-09 05:29:21');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (21,15,'2025-12-09 05:32:45',300000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-09 05:32:45',NULL,'2025-12-09 05:32:45');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (22,17,'2025-12-09 05:42:55',200000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-09 05:42:55',NULL,'2025-12-09 05:42:55');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (23,3,'2025-12-10 12:27:33',100000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-10 12:27:33',NULL,'2025-12-10 12:27:33');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (24,3,'2025-12-10 12:27:49',100000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-10 12:27:49',NULL,'2025-12-10 12:27:49');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (25,3,'2025-12-10 12:31:16',100000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-10 12:31:16',NULL,'2025-12-10 12:31:16');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (26,3,'2025-12-10 12:38:09',100000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-10 12:38:09',NULL,'2025-12-10 12:38:09');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (27,3,'2025-12-10 12:42:12',100000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-10 12:42:12',NULL,'2025-12-10 12:42:12');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (28,3,'2025-12-10 12:43:06',100000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-10 12:43:06',NULL,'2025-12-10 12:43:06');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (29,18,'2025-12-10 14:04:44',1050000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-10 14:04:44',NULL,'2025-12-10 14:04:44');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (30,18,'2025-12-10 14:05:10',400000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-10 14:05:10',NULL,'2025-12-10 14:05:10');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (31,19,'2025-12-10 14:06:02',700000.00,'E-Wallet','Lunas','Diterima','pelanggan',NULL,'2025-12-10 14:06:02',NULL,'2025-12-10 14:06:02');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (32,19,'2025-12-10 14:06:32',500000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-10 14:06:32',NULL,'2025-12-10 14:06:32');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (33,20,'2025-12-10 15:15:30',700000.00,'E-Wallet','Lunas','Diterima','pelanggan',NULL,'2025-12-10 15:15:30',NULL,'2025-12-10 15:15:30');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (34,20,'2025-12-10 15:33:36',500000.00,'E-Wallet','Lunas','Diterima','pelanggan',NULL,'2025-12-10 15:33:36',NULL,'2025-12-10 15:33:36');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (35,21,'2025-12-11 13:38:01',1400000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-11 13:38:01',NULL,'2025-12-11 13:38:01');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (36,21,'2025-12-11 13:38:44',2500000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-11 13:38:44',NULL,'2025-12-11 13:38:44');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (37,22,'2025-12-13 01:20:42',350000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-13 01:20:42',NULL,'2025-12-13 01:20:42');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (38,23,'2025-12-13 01:35:17',1050000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-13 01:35:17',NULL,'2025-12-13 01:35:17');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (39,23,'2025-12-13 02:57:08',3500000.00,'E-Wallet','Lunas','Diterima','pelanggan',NULL,'2025-12-13 02:57:08',NULL,'2025-12-13 02:57:08');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (40,24,'2025-12-13 03:18:51',700000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-13 03:18:51',NULL,'2025-12-13 03:18:51');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (41,24,'2025-12-13 03:19:13',500000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-13 03:19:13',NULL,'2025-12-13 03:19:13');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (42,26,'2025-12-13 04:12:28',660000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-13 04:12:28',NULL,'2025-12-13 04:12:28');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (43,27,'2025-12-13 08:18:01',700000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-13 08:18:01',NULL,'2025-12-13 08:18:01');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (44,29,'2025-12-13 08:37:58',2850000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-13 08:37:58',NULL,'2025-12-13 08:37:58');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (45,27,'2025-12-13 08:52:58',1000000.00,'E-Wallet','Lunas','Diterima','pelanggan',NULL,'2025-12-13 08:52:58',NULL,'2025-12-13 08:52:58');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (46,30,'2025-12-15 20:17:24',700000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-15 20:17:24',NULL,'2025-12-15 20:17:24');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (47,30,'2025-12-15 20:18:54',500000.00,'Transfer','Lunas','Diterima','pelanggan',NULL,'2025-12-15 20:18:54',NULL,'2025-12-15 20:18:54');
INSERT INTO `pembayaran` (`id_pembayaran`, `id_rental`, `tanggal_bayar`, `jumlah_bayar`, `metode_pembayaran`, `status_pembayaran`, `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at`, `bukti_pembayaran`, `created_at`) VALUES (48,33,'2025-12-16 05:14:47',650000.00,'Tunai','Lunas','Diterima','pelanggan',NULL,'2025-12-16 05:14:47',NULL,'2025-12-16 05:14:47');
INSERT INTO `invoice` (`id_invoice`, `id_rental`, `tanggal_invoice`, `total_tagihan`, `file_invoice`, `created_at`) VALUES (1,2,'2025-12-05',2910000.00,'invoice_rental_2_1764926243.pdf','2025-12-05 09:17:23');
INSERT INTO `invoice` (`id_invoice`, `id_rental`, `tanggal_invoice`, `total_tagihan`, `file_invoice`, `created_at`) VALUES (2,3,'2025-12-11',660000.00,'invoice_rental_3_1765434451.pdf','2025-12-05 09:25:18');
INSERT INTO `invoice` (`id_invoice`, `id_rental`, `tanggal_invoice`, `total_tagihan`, `file_invoice`, `created_at`) VALUES (3,1,'2025-12-06',650000.00,'invoice_rental_1_1764997840.pdf','2025-12-05 13:57:31');
INSERT INTO `invoice` (`id_invoice`, `id_rental`, `tanggal_invoice`, `total_tagihan`, `file_invoice`, `created_at`) VALUES (5,6,'2025-12-06',350000.00,'invoice_rental_6_1765006727.pdf','2025-12-06 07:38:47');
INSERT INTO `invoice` (`id_invoice`, `id_rental`, `tanggal_invoice`, `total_tagihan`, `file_invoice`, `created_at`) VALUES (6,9,'2025-12-08',3500000.00,'invoice_rental_9_1765165837.pdf','2025-12-08 03:50:37');
INSERT INTO `invoice` (`id_invoice`, `id_rental`, `tanggal_invoice`, `total_tagihan`, `file_invoice`, `created_at`) VALUES (7,12,'2025-12-08',650000.00,'invoice_rental_12_1765173382.pdf','2025-12-08 05:56:22');
SET FOREIGN_KEY_CHECKS = 1;

COMMIT;

-- --------------------------------------------------------
-- TRIGGER
-- --------------------------------------------------------
DELIMITER $$

-- Hitung ulang total_biaya rental setiap ada mobil ditambahkan
CREATE TRIGGER `trg_update_total_biaya` AFTER INSERT ON `rental_mobil` FOR EACH ROW
BEGIN
    UPDATE rental
    SET total_biaya = (SELECT COALESCE(SUM(subtotal), 0) FROM rental_mobil WHERE id_rental = NEW.id_rental)
    WHERE id_rental = NEW.id_rental;
END$$

-- Sinkronkan status mobil dengan status rental:
--   * rental menjadi Berjalan        -> mobil Disewa
--   * rental Berjalan selesai/batal  -> mobil Tersedia
-- Rental yang masih Diproses TIDAK mengunci status mobil; ketersediaan
-- dicek berdasarkan bentrok tanggal di aplikasi.
CREATE TRIGGER `trg_rental_status_mobil` AFTER UPDATE ON `rental` FOR EACH ROW
BEGIN
    IF NEW.status = 'Berjalan' AND OLD.status <> 'Berjalan' THEN
        UPDATE mobil SET status = 'Disewa'
        WHERE id_mobil IN (SELECT id_mobil FROM rental_mobil WHERE id_rental = NEW.id_rental);
    ELSEIF OLD.status = 'Berjalan' AND NEW.status IN ('Selesai', 'Dibatalkan') THEN
        UPDATE mobil SET status = 'Tersedia'
        WHERE status = 'Disewa'
          AND id_mobil IN (SELECT id_mobil FROM rental_mobil WHERE id_rental = NEW.id_rental);
    END IF;
END$$

DELIMITER ;
