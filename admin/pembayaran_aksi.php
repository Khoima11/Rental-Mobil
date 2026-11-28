<?php
/** Verifikasi pembayaran dari pelanggan: terima atau tolak. */
require_once __DIR__ . '/../includes/init.php';
require_admin();
if (!is_post()) redirect('admin/pembayaran_list.php');
csrf_check();

$id = (int)($_POST['id'] ?? 0);
$keputusan = $_POST['keputusan'] ?? '';
$catatan = trim($_POST['catatan'] ?? '');

$p = db_one("SELECT * FROM pembayaran WHERE id_pembayaran = ?", [$id]);
if (!$p) {
    flash('error', 'Pembayaran tidak ditemukan.');
    redirect_back('admin/pembayaran_list.php');
}
if ($p['status_verifikasi'] !== 'Menunggu') {
    flash('info', kode_bayar($id) . ' sudah ' . strtolower($p['status_verifikasi']) . ' sebelumnya.');
    redirect_back('admin/pembayaran_list.php');
}

if ($keputusan === 'terima') {
    $r = rental_get((int)$p['id_rental']);
    if ($r['status'] === 'Dibatalkan') {
        flash('error', 'Pesanan sudah dibatalkan. Tolak pembayaran ini dan kembalikan dananya.');
        redirect_back('admin/pembayaran_list.php');
    }
    if ((float)$p['jumlah_bayar'] > $r['sisa'] + 0.01) {
        flash('error', 'Nominal ' . rupiah($p['jumlah_bayar']) . ' melebihi sisa tagihan ' . rupiah($r['sisa']) . '. Tolak dan minta pelanggan mengirim ulang.');
        redirect_back('admin/pembayaran_list.php');
    }
    db_exec("UPDATE pembayaran SET status_verifikasi = 'Diterima', status_pembayaran = ?, catatan_verifikasi = ?, diverifikasi_at = NOW() WHERE id_pembayaran = ?",
        [($r['terbayar'] + (float)$p['jumlah_bayar'] >= $r['total_tagihan']) ? 'Lunas' : 'DP', $catatan ?: null, $id]);
    sinkron_status_denda((int)$p['id_rental']);
    flash('success', kode_bayar($id) . ' sebesar ' . rupiah($p['jumlah_bayar']) . ' diterima.');
} elseif ($keputusan === 'tolak') {
    if ($catatan === '') {
        flash('error', 'Isi alasan penolakan agar pelanggan tahu apa yang harus diperbaiki.');
        redirect_back('admin/pembayaran_list.php');
    }
    db_exec("UPDATE pembayaran SET status_verifikasi = 'Ditolak', catatan_verifikasi = ?, diverifikasi_at = NOW() WHERE id_pembayaran = ?",
        [mb_substr($catatan, 0, 200), $id]);
    flash('success', kode_bayar($id) . ' ditolak.');
} else {
    flash('error', 'Keputusan tidak dikenal.');
}
redirect_back('admin/pembayaran_list.php');
