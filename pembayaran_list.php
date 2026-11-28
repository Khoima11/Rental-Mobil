<?php
require_once __DIR__ . '/includes/init.php';
require_pelanggan();

$id_pel = my_pelanggan_id();
$tab = $_GET['status'] ?? '';
$valid = ['Menunggu', 'Diterima', 'Ditolak'];

$where = "r.id_pelanggan = ?";
$params = [$id_pel];
if (in_array($tab, $valid, true)) { $where .= " AND pb.status_verifikasi = ?"; $params[] = $tab; }

$list = db_all(
    "SELECT pb.*, r.tanggal_mulai, r.tanggal_estimasi_kembali FROM pembayaran pb
     JOIN rental r ON r.id_rental = pb.id_rental WHERE $where ORDER BY pb.tanggal_bayar DESC, pb.id_pembayaran DESC",
    $params
);
$hitung = [];
$total_diterima = 0;
foreach (db_all("SELECT pb.status_verifikasi s, COUNT(*) n, SUM(pb.jumlah_bayar) t FROM pembayaran pb JOIN rental r ON r.id_rental = pb.id_rental WHERE r.id_pelanggan = ? GROUP BY s", [$id_pel]) as $h) {
    $hitung[$h['s']] = (int)$h['n'];
    if ($h['s'] === 'Diterima') $total_diterima = (float)$h['t'];
}

$page_title = 'Pembayaran saya';
$nav_active = 'pembayaran';
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <div class="page-head">
            <div><h1>Pembayaran saya</h1><p>Total pembayaran diterima: <b class="text-green"><?= rupiah($total_diterima) ?></b></p></div>
        </div>

        <nav class="tabs" aria-label="Filter status">
            <a href="<?= url('pembayaran_list.php') ?>" class="<?= $tab === '' ? 'is-active' : '' ?>">Semua<span class="count"><?= array_sum($hitung) ?></span></a>
            <?php foreach (['Menunggu' => 'Menunggu verifikasi', 'Diterima' => 'Diterima', 'Ditolak' => 'Ditolak'] as $k => $label): ?>
                <a href="<?= url('pembayaran_list.php?status=' . $k) ?>" class="<?= $tab === $k ? 'is-active' : '' ?>"><?= $label ?><span class="count"><?= $hitung[$k] ?? 0 ?></span></a>
            <?php endforeach; ?>
        </nav>

        <div class="panel">
            <?php if ($list): ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>No.</th><th>Penyewaan</th><th>Tanggal bayar</th><th>Metode</th><th>Status</th><th class="right">Jumlah</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($list as $p): ?>
                            <tr>
                                <td class="nowrap strong"><?= kode_bayar($p['id_pembayaran']) ?></td>
                                <td class="nowrap"><a href="<?= url('rental_detail.php?id=' . $p['id_rental']) ?>"><?= kode_rental($p['id_rental']) ?></a>
                                    <span class="cell-sub"><?= e(tgl($p['tanggal_mulai'])) ?> – <?= e(tgl($p['tanggal_estimasi_kembali'])) ?></span></td>
                                <td class="nowrap"><?= e(tgl_jam($p['tanggal_bayar'])) ?></td>
                                <td><?= e($p['metode_pembayaran']) ?><?= $p['dicatat_oleh'] === 'admin' ? '<span class="cell-sub">dicatat petugas</span>' : '' ?></td>
                                <td><?= badge_verifikasi($p['status_verifikasi']) ?>
                                    <?php if ($p['status_verifikasi'] === 'Ditolak' && $p['catatan_verifikasi']): ?><span class="cell-sub"><?= e($p['catatan_verifikasi']) ?></span><?php endif; ?></td>
                                <td class="right nowrap strong"><?= rupiah($p['jumlah_bayar']) ?></td>
                                <td class="right"><?php if ($p['bukti_pembayaran']): ?><a class="small" href="<?= url('bukti.php?id=' . $p['id_pembayaran']) ?>" target="_blank">Bukti</a><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <?= empty_state('Belum ada pembayaran', 'Pembayaran untuk pesanan Anda akan tercatat di sini.', '', 'wallet') ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
