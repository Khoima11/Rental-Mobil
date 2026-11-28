<?php
/**
 * =====================================================================
 *  KONFIGURASI APLIKASI
 *  Ubah nilai di file ini sesuai kebutuhan. File lain tidak perlu diubah.
 * =====================================================================
 */

// ---------- Database ----------
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'rental_mobil');

// ---------- Identitas usaha ----------
define('APP_NAME',    'RentalMobil');
define('APP_KOTA',    'Palembang');
define('APP_ALAMAT',  'Jl. Ki Anwar Mangku, Talang Kemang, Palembang');
define('APP_TELEPON', '0812-0000-0000');
define('APP_JAM',     'Setiap hari, 07.00–21.00');
define('APP_EMAIL',   'halo@rentalmobil.local');

// Rekening tujuan transfer (ditampilkan di halaman pembayaran)
define('REKENING_BANK', 'BCA');
define('REKENING_NO',   '1234 5678 90');
define('REKENING_NAMA', 'RentalMobil Palembang');

// ---------- Aturan bisnis ----------
define('DP_PERSEN', 30);              // uang muka minimal (% dari biaya sewa) agar mobil bisa diserahkan
define('DENDA_PERSEN_PER_HARI', 100); // denda telat per mobil per hari = X% dari tarif harian mobil itu
define('MAKS_HARI_SEWA', 30);         // durasi sewa maksimal dalam satu pemesanan
define('REPUTASI_MAKS', 10);          // skala reputasi pelanggan 0..10
define('REPUTASI_MIN_SEWA', 2);       // pelanggan dengan reputasi di bawah ini tidak bisa memesan

// ---------- URL dasar ----------
// Biarkan null agar terdeteksi otomatis (mis. "/rentalmobil" di XAMPP).
// Isi manual jika deteksi otomatis salah, contoh: define('BASE_URL_MANUAL', '/rentalmobil');
define('BASE_URL_MANUAL', null);

date_default_timezone_set('Asia/Jakarta');
