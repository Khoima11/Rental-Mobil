<?php
require_once __DIR__ . '/includes/init.php';
require_pelanggan();
if (!is_post()) redirect('rental_list.php');
csrf_check();

$id = (int)($_POST['id'] ?? 0);
$alasan_valid = ['Rencana perjalanan berubah', 'Salah memilih tanggal atau mobil', 'Menemukan pilihan lain', 'Lainnya'];
$alasan = in_array($_POST['alasan'] ?? '', $alasan_valid, true) ? $_POST['alasan'] : 'Lainnya';

$r = rental_get($id);
if (!$r || (int)$r['id_pelanggan'] !== my_pelanggan_id()) {
    flash('error', 'Penyewaan tidak ditemukan.');
    redirect('rental_list.php');
}
$ada_bayar = (int)db_val("SELECT COUNT(*) FROM pembayaran WHERE id_rental = ? AND status_verifikasi <> 'Ditolak'", [$id]);

if ($r['status'] !== 'Diproses') {
    flash('error', 'Pesanan berstatus ' . $r['status'] . ' tidak bisa dibatalkan.');
} elseif ($ada_bayar) {
    flash('error', 'Pesanan yang sudah dibayar hanya bisa dibatalkan oleh admin. Hubungi ' . APP_TELEPON . '.');
} else {
    db_exec("UPDATE rental SET status = 'Dibatalkan', cancellation_reason = ? WHERE id_rental = ? AND status = 'Diproses'",
        ['Dibatalkan oleh pelanggan: ' . $alasan, $id]);
    flash('success', 'Pesanan ' . kode_rental($id) . ' dibatalkan.');
}
redirect('rental_detail.php?id=' . $id);
