<?php
require_once __DIR__ . '/includes/init.php';
require_pelanggan();

$id_pel = my_pelanggan_id();
$tab = $_GET['status'] ?? '';
$status_valid = ['Diproses', 'Berjalan', 'Selesai', 'Dibatalkan'];

$hitung = [];
foreach (db_all("SELECT status, COUNT(*) n FROM rental WHERE id_pelanggan = ? GROUP BY status", [$id_pel]) as $row) {
    $hitung[$row['status']] = (int)$row['n'];
}

$where = "r.id_pelanggan = ?";
$params = [$id_pel];
if (in_array($tab, $status_valid, true)) { $where .= " AND r.status = ?"; $params[] = $tab; }

$rentals = array_map('rental_hitung', db_all(
    "SELECT r.*, " . SQL_TERBAYAR . " AS terbayar, " . SQL_MENUNGGU . " AS menunggu, " . SQL_DENDA . " AS total_denda,
            (SELECT GROUP_CONCAT(CONCAT(m.merk,' ',m.model) SEPARATOR ', ') FROM rental_mobil rm JOIN mobil m ON m.id_mobil = rm.id_mobil WHERE rm.id_rental = r.id_rental) AS daftar_mobil
     FROM rental r WHERE $where ORDER BY r.id_rental DESC",
    $params
));

$page_title = 'Penyewaan saya';
$nav_active = 'riwayat';
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <div class="page-head">
            <div><h1>Penyewaan saya</h1><p>Semua pesanan beserta status dan sisa tagihannya.</p></div>
            <a href="<?= url('rental_buat.php') ?>" class="btn btn-primary"><?= icon('plus') ?>Sewa mobil</a>
        </div>

        <nav class="tabs" aria-label="Filter status">
            <a href="<?= url('rental_list.php') ?>" class="<?= $tab === '' ? 'is-active' : '' ?>">Semua<span class="count"><?= array_sum($hitung) ?></span></a>
            <?php foreach ($status_valid as $s): ?>
                <a href="<?= url('rental_list.php?status=' . $s) ?>" class="<?= $tab === $s ? 'is-active' : '' ?>"><?= $s ?><span class="count"><?= $hitung[$s] ?? 0 ?></span></a>
            <?php endforeach; ?>
        </nav>

        <div class="panel">
            <?php if ($rentals): ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>No.</th><th>Mobil</th><th>Tanggal sewa</th><th>Status</th><th>Pembayaran</th><th class="right">Total</th><th class="right">Sisa</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($rentals as $r): ?>
                            <tr>
                                <td class="nowrap strong"><?= kode_rental($r['id_rental']) ?><span class="cell-sub">dipesan <?= e(tgl($r['created_at'])) ?></span></td>
                                <td><?= e($r['daftar_mobil']) ?></td>
                                <td class="nowrap"><?= e(tgl($r['tanggal_mulai'])) ?> – <?= e(tgl($r['tanggal_estimasi_kembali'])) ?>
                                    <?php if ($r['hari_telat'] && $r['status'] === 'Berjalan'): ?><span class="cell-sub text-red">Terlambat <?= $r['hari_telat'] ?> hari</span><?php endif; ?></td>
                                <td><?= badge_rental($r['status']) ?></td>
                                <td><?= $r['status'] === 'Dibatalkan' ? '<span class="muted">–</span>' : badge_bayar($r['status_bayar']) ?>
                                    <?php if ($r['menunggu'] > 0): ?><span class="cell-sub">Menunggu verifikasi <?= rupiah($r['menunggu']) ?></span><?php endif; ?></td>
                                <td class="right nowrap"><?= rupiah($r['total_tagihan']) ?></td>
                                <td class="right nowrap <?= $r['sisa'] > 0 ? 'text-red strong' : 'muted' ?>"><?= rupiah($r['sisa']) ?></td>
                                <td class="right"><a class="btn btn-secondary btn-sm" href="<?= url('rental_detail.php?id=' . $r['id_rental']) ?>">Detail</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <?= empty_state($tab ? "Tidak ada penyewaan berstatus $tab" : 'Belum ada penyewaan', 'Pesanan yang Anda buat akan tercatat di sini.',
                    '<a class="btn btn-primary" href="' . url('rental_buat.php') . '">Sewa mobil</a>', 'calendar') ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
