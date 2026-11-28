<?php
/**
 * Menampilkan file bukti pembayaran dengan pengecekan hak akses.
 * Folder uploads/bukti dikunci dari akses langsung (lihat .htaccess di sana).
 */
require_once __DIR__ . '/includes/init.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$p = db_one("SELECT pb.bukti_pembayaran, r.id_pelanggan FROM pembayaran pb JOIN rental r ON r.id_rental = pb.id_rental WHERE pb.id_pembayaran = ?", [$id]);

if (!$p || !$p['bukti_pembayaran'] || (!is_admin() && (int)$p['id_pelanggan'] !== my_pelanggan_id())) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

// Data lama hanya menyimpan nama file; data baru menyimpan path "uploads/bukti/..."
$rel = str_contains($p['bukti_pembayaran'], '/') ? $p['bukti_pembayaran'] : 'uploads/bukti_pembayaran/' . $p['bukti_pembayaran'];
$path = realpath(__DIR__ . '/' . $rel);
$uploads = realpath(__DIR__ . '/uploads');
if (!$path || !$uploads || !str_starts_with($path, $uploads) || !is_file($path)) {
    http_response_code(404);
    exit('File bukti tidak ada di server.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
    http_response_code(415);
    exit('Jenis file tidak didukung.');
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . basename($path) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
