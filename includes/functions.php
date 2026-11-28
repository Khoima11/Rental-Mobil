<?php
/**
 * Fungsi bantu umum: URL, format, sesi, CSRF, flash message, upload, tampilan.
 * Di-include oleh includes/init.php.
 */

// =====================================================================
// URL
// =====================================================================
function base_url(): string
{
    static $base = null;
    if ($base !== null) return $base;

    if (BASE_URL_MANUAL !== null) {
        return $base = rtrim(BASE_URL_MANUAL, '/');
    }
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $appRoot = realpath(__DIR__ . '/..');
    $docRoot = str_replace('\\', '/', $docRoot);
    $appRoot = str_replace('\\', '/', $appRoot);
    if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
        $base = substr($appRoot, strlen($docRoot));
    } else {
        $base = '/rentalmobil';
    }
    return $base = rtrim($base, '/');
}

function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . (preg_match('~^https?://~', $path) ? $path : url($path)));
    exit;
}

/** Redirect kembali ke halaman sebelumnya (jika dari situs ini) atau ke $fallback. */
function redirect_back(string $fallback = 'index.php'): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($ref && $host && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
        header('Location: ' . $ref);
        exit;
    }
    redirect($fallback);
}

// =====================================================================
// Format tampilan
// =====================================================================
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp' . number_format((float)$angka, 0, ',', '.');
}

const BULAN_PENDEK = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const BULAN_PANJANG = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

/** 2025-12-05 -> "5 Des 2025" (atau "Jumat, 5 Desember 2025" jika $panjang) */
function tgl(?string $tanggal, bool $panjang = false): string
{
    if (!$tanggal || str_starts_with($tanggal, '0000')) return '–';
    $t = strtotime($tanggal);
    $bulan = $panjang ? BULAN_PANJANG[(int)date('n', $t)] : BULAN_PENDEK[(int)date('n', $t)];
    $s = date('j', $t) . ' ' . $bulan . ' ' . date('Y', $t);
    return $panjang ? HARI[(int)date('w', $t)] . ', ' . $s : $s;
}

function tgl_jam(?string $waktu): string
{
    if (!$waktu) return '–';
    return tgl($waktu) . ', ' . date('H.i', strtotime($waktu));
}

/** Nomor penyewaan yang mudah dibaca, mis. RM-00032 */
function kode_rental($id): string
{
    return 'RM-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

function kode_bayar($id): string
{
    return 'PAY-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

// =====================================================================
// Sesi & hak akses
// =====================================================================
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool { return isset($_SESSION['user']); }
function is_admin(): bool     { return (current_user()['role'] ?? null) === 'admin'; }
function is_pelanggan(): bool { return (current_user()['role'] ?? null) === 'pelanggan'; }

function require_login(): void
{
    if (!is_logged_in()) {
        flash('info', 'Masuk dulu untuk melanjutkan.');
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login.php');
    }
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        flash('error', 'Halaman itu khusus admin.');
        redirect('dashboard.php');
    }
}

function require_pelanggan(): void
{
    require_login();
    if (!is_pelanggan()) {
        flash('info', 'Halaman itu untuk akun pelanggan. Anda masuk sebagai admin.');
        redirect('admin/index.php');
    }
}

/** Simpan data user ke sesi setelah berhasil masuk/daftar. */
function login_user(array $user): void
{
    session_regenerate_id(true);
    $p = db_one("SELECT id_pelanggan, nama_pelanggan FROM pelanggan WHERE id_user = ?", [(int)$user['id_user']]);
    $_SESSION['user'] = [
        'id_user'      => (int)$user['id_user'],
        'username'     => $user['username'],
        'role'         => $user['role'],
        'id_pelanggan' => $p ? (int)$p['id_pelanggan'] : 0,
        'nama'         => $p['nama_pelanggan'] ?? $user['username'],
    ];
}

/** id_pelanggan milik user yang sedang login */
function my_pelanggan_id(): int
{
    return (int)(current_user()['id_pelanggan'] ?? 0);
}

// =====================================================================
// CSRF (melindungi semua form POST)
// =====================================================================
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        flash('error', 'Sesi formulir kedaluwarsa. Silakan ulangi.');
        redirect_back();
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

// =====================================================================
// Flash message & input lama
// =====================================================================
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_render(): string
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    if (!$items) return '';
    $icon = ['success' => 'check-circle', 'error' => 'alert-circle', 'info' => 'info', 'warning' => 'alert-triangle'];
    $html = '<div class="toasts" role="status">';
    foreach ($items as $f) {
        $t = $f['type'];
        $html .= '<div class="toast toast-' . e($t) . '">' . icon($icon[$t] ?? 'info')
               . '<span>' . e($f['message']) . '</span>'
               . '<button type="button" class="toast-close" aria-label="Tutup">' . icon('x') . '</button></div>';
    }
    return $html . '</div>';
}

function old(string $key, $default = '')
{
    return $_POST[$key] ?? $default;
}

// =====================================================================
// Upload gambar / bukti
// =====================================================================
/**
 * Simpan file upload. Mengembalikan [path_relatif|null, pesan_error|null].
 * $folder relatif terhadap root aplikasi, mis. 'uploads/cars'.
 */
function simpan_upload(array $file, string $folder, string $prefix, bool $boleh_pdf = false, int $maks_mb = 5): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($file['error'] !== UPLOAD_ERR_OK) return [null, 'File gagal diunggah (kode ' . $file['error'] . ').'];
    if ($file['size'] > $maks_mb * 1024 * 1024) return [null, "Ukuran file maksimal {$maks_mb} MB."];

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $izin = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if ($boleh_pdf) $izin['application/pdf'] = 'pdf';
    if (!isset($izin[$mime])) {
        return [null, $boleh_pdf ? 'Format file harus JPG, PNG, WEBP, atau PDF.' : 'Format gambar harus JPG, PNG, atau WEBP.'];
    }

    $dir = __DIR__ . '/../' . trim($folder, '/');
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nama = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $izin[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $nama)) {
        return [null, 'File tidak bisa disimpan. Periksa izin folder ' . $folder . '.'];
    }
    return [trim($folder, '/') . '/' . $nama, null];
}

function hapus_file(?string $path_relatif): void
{
    if (!$path_relatif || !str_starts_with($path_relatif, 'uploads/')) return;
    $full = __DIR__ . '/../' . $path_relatif;
    if (is_file($full)) @unlink($full);
}

// =====================================================================
// Komponen tampilan
// =====================================================================
/** URL foto mobil, dengan cadangan gambar berdasarkan warna. */
function foto_mobil(array $m): string
{
    if (!empty($m['foto']) && is_file(__DIR__ . '/../' . ltrim($m['foto'], '/'))) {
        return url($m['foto']);
    }
    $map = ['hitam' => 'car_dark.jpg', 'merah' => 'car_red.jpg', 'biru' => 'car_blue.jpg',
            'abu-abu' => 'car_gray.jpg', 'silver' => 'car_gray.jpg', 'putih' => 'car_gray.jpg',
            'kuning' => 'car_orange.jpg', 'oranye' => 'car_orange.jpg', 'orange' => 'car_orange.jpg'];
    $w = strtolower(trim(explode(' ', $m['warna'] ?? '')[0]));
    return url('assets/img/' . ($map[$w] ?? 'car_gray.jpg'));
}

function nama_mobil(array $m): string
{
    return trim(($m['merk'] ?? '') . ' ' . ($m['model'] ?? ''));
}

/** Plat nomor bergaya pelat kendaraan Indonesia */
function plat(?string $nomor, string $size = ''): string
{
    return '<span class="plat ' . e($size) . '">' . e($nomor) . '</span>';
}

function badge(string $text, string $tone): string
{
    return '<span class="badge badge-' . e($tone) . '">' . e($text) . '</span>';
}

function badge_rental(string $status): string
{
    $tone = ['Diproses' => 'blue', 'Berjalan' => 'yellow', 'Selesai' => 'green', 'Dibatalkan' => 'gray'][$status] ?? 'gray';
    return badge($status, $tone);
}

function badge_mobil(string $status): string
{
    $tone = ['Tersedia' => 'green', 'Disewa' => 'yellow', 'Maintenance' => 'red', 'Nonaktif' => 'gray'][$status] ?? 'gray';
    return badge($status, $tone);
}

function badge_verifikasi(string $status): string
{
    $label = ['Menunggu' => 'Menunggu verifikasi', 'Diterima' => 'Diterima', 'Ditolak' => 'Ditolak'][$status] ?? $status;
    $tone = ['Menunggu' => 'yellow', 'Diterima' => 'green', 'Ditolak' => 'red'][$status] ?? 'gray';
    return badge($label, $tone);
}

function badge_bayar(string $status): string
{
    $tone = ['Belum bayar' => 'gray', 'DP' => 'yellow', 'Lunas' => 'green', 'Ada tunggakan' => 'red'][$status] ?? 'gray';
    return badge($status, $tone);
}

/** Tampilan reputasi 0..10 */
function reputasi_meter($nilai): string
{
    $n = max(0, min(REPUTASI_MAKS, (int)$nilai));
    $tone = $n >= 7 ? 'good' : ($n >= 4 ? 'mid' : 'low');
    return '<span class="rep rep-' . $tone . '" title="Reputasi ' . $n . ' dari ' . REPUTASI_MAKS . '">'
         . '<span class="rep-bar"><span style="width:' . ($n / REPUTASI_MAKS * 100) . '%"></span></span>'
         . '<b>' . $n . '</b>/' . REPUTASI_MAKS . '</span>';
}

/** Ikon SVG inline (gaya garis), tanpa library luar. */
function icon(string $name, string $class = ''): string
{
    static $paths = [
        'car'            => '<path d="M5 17h14M5 17a2 2 0 1 1-4 0v-4l2.5-6A2 2 0 0 1 5.4 6h13.2a2 2 0 0 1 1.9 1l2.5 6v4a2 2 0 1 1-4 0"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/><path d="M3 12h18"/>',
        'calendar'       => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'users'          => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user'           => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'wallet'         => '<path d="M20 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h15v4"/><path d="M3 5v14a2 2 0 0 0 2 2h15v-4"/><path d="M18 12a2 2 0 0 0 0 4h4v-4z"/>',
        'receipt'        => '<path d="M4 2v20l3-2 3 2 2-2 2 2 3-2 3 2V2l-3 2-3-2-2 2-2-2-3 2z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        'chart'          => '<path d="M3 3v18h18"/><path d="M7 15v3M12 10v8M17 6v12"/>',
        'home'           => '<path d="M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        'grid'           => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'logout'         => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'plus'           => '<path d="M12 5v14M5 12h14"/>',
        'x'              => '<path d="M18 6 6 18M6 6l12 12"/>',
        'check'          => '<path d="M20 6 9 17l-5-5"/>',
        'check-circle'   => '<circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/>',
        'alert-circle'   => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/>',
        'alert-triangle' => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'info'           => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
        'clock'          => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'search'         => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'edit'           => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'trash'          => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>',
        'printer'        => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'download'       => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        'upload'         => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
        'key'            => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>',
        'gear'           => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'seat'           => '<path d="M7 18v3M17 18v3M5 11V6a3 3 0 0 1 3-3h4a3 3 0 0 1 3 3v6"/><path d="M4 12h13a2 2 0 0 1 2 2v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/>',
        'gearbox'        => '<circle cx="5" cy="5" r="2"/><circle cx="12" cy="5" r="2"/><circle cx="19" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="12" cy="19" r="2"/><path d="M5 7v10M12 7v10M19 7v5H5"/>',
        'menu'           => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'chevron-down'   => '<path d="m6 9 6 6 6-6"/>',
        'chevron-left'   => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right'  => '<path d="m9 18 6-6-6-6"/>',
        'arrow-left'     => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
        'key-handover'   => '<path d="M15 7h3a5 5 0 0 1 0 10h-3M9 17H6A5 5 0 0 1 6 7h3M8 12h8"/>',
        'return'         => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
        'shield'         => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'phone'          => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'map-pin'        => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/>',
        'eye'            => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'filter'         => '<path d="M22 3H2l8 9.5V19l4 2v-8.5z"/>',
        'external'       => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3"/>',
        'id-card'        => '<rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="12" r="2"/><path d="M14 10h4M14 14h4M5 16c.5-1.2 1.6-2 3-2s2.5.8 3 2"/>',
        'fuel'           => '<path d="M3 22h12M4 9h10M14 22V4a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v18M14 13h2a2 2 0 0 1 2 2v2a2 2 0 0 0 4 0V9.8a2 2 0 0 0-.6-1.4L18 5"/>',
    ];
    $p = $paths[$name] ?? $paths['info'];
    return '<svg class="ico ' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

/** Tampilan saat daftar kosong */
function empty_state(string $judul, string $teks = '', string $aksi_html = '', string $ikon = 'car'): string
{
    return '<div class="empty">' . icon($ikon) . '<h3>' . e($judul) . '</h3>'
         . ($teks ? '<p>' . e($teks) . '</p>' : '') . $aksi_html . '</div>';
}
