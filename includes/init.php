<?php
/**
 * Dipanggil di baris pertama setiap halaman:
 *   require_once __DIR__ . '/includes/init.php';
 */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/rental.php';

// Akun yang dinonaktifkan/diblokir admin langsung keluar dari sesi
if (is_logged_in()) {
    $status_akun = db_val("SELECT status FROM users WHERE id_user = ?", [(int)$_SESSION['user']['id_user']]);
    if ($status_akun !== 'aktif') {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('error', $status_akun === 'banned' ? 'Akun Anda diblokir. Hubungi admin.' : 'Akun Anda tidak aktif.');
        redirect('login.php');
    }
}
