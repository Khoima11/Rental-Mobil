<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();

$tab  = $_GET['status'] ?? '';
$cari = trim($_GET['q'] ?? '');
$dari = $_GET['dari'] ?? '';
$sampai = $_GET['sampai'] ?? '';
$status_valid = ['Diproses', 'Berjalan', 'Selesai', 'Dibatalkan'];

$hitung = [];
foreach (db_all("SELECT status, COUNT(*) n FROM rental GROUP BY status") as $row) $hitung[$row['status']] = (int)$row['n'];
$jml_telat = (int)db_val("SELECT COUNT(*) FROM rental WHERE status = 'Berjalan' AND tanggal_estimasi_kembali < CURDATE()");

$where = '1=1';
$params = [];
if (in_array($tab, $status_valid, true)) { $where .= " AND r.status = ?"; $params[] = $tab; }
if ($tab === 'terlambat') { $where .= " AND r.status = 'Berjalan' AND r.tanggal_estimasi_kembali < CURDATE()"; }
if ($cari !== '') {
    $id_cari = (int)preg_replace('/\D/', '', $cari);
    $where .= " AND (p.nama_pelanggan LIKE ? OR p.no_hp LIKE ? OR r.id_rental = ?
                OR EXISTS (SELECT 1 FROM rental_mobil rm2 JOIN mobil m2 ON m2.id_mobil = rm2.id_mobil WHERE rm2.id_rental = r.id_rental AND (m2.plat_nomor LIKE ? OR m2.model LIKE ?)))";
    array_push($params, "%$cari%", "%$cari%", $id_cari, "%$cari%", "%$cari%");
}
if ($dari !== '')   { $where .= " AND r.tanggal_mulai >= ?"; $params[] = $dari; }
if ($sampai !== '') { $where .= " AND r.tanggal_mulai <= ?"; $params[] = $sampai; }

$rentals = array_map('rental_hitung', db_all(
    "SELECT r.*, p.nama_pelanggan, p.no_hp, " . SQL_TERBAYAR . " AS terbayar, " . SQL_MENUNGGU . " AS menunggu, " . SQL_DENDA . " AS total_denda,
            (SELECT GROUP_CONCAT(m.plat_nomor SEPARATOR ', ') FROM rental_mobil rm JOIN mobil m ON m.id_mobil = rm.id_mobil WHERE rm.id_rental = r.id_rental) AS plat_list,
            (SELECT GROUP_CONCAT(CONCAT(m.merk,' ',m.model) SEPARATOR ', ') FROM rental_mobil rm JOIN mobil m ON m.id_mobil = rm.id_mobil WHERE rm.id_rental = r.id_rental) AS mobil_list
     FROM rental r JOIN pelanggan p ON p.id_pelanggan = r.id_pelanggan
     WHERE $where ORDER BY FIELD(r.status,'Diproses','Berjalan','Selesai','Dibatalkan'), r.tanggal_mulai DESC, r.id_rental DESC",
    $params
));

$qs = fn($s) => url('admin/rental_list.php?' . http_build_query(array_filter(['status' => $s, 'q' => $cari, 'dari' => $dari, 'sampai' => $sampai])));

$page_title = 'Penyewaan';
$nav_active = 'rental';
include __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-head">
    <div><h1>Penyewaan</h1><p>Kelola pesanan dari dipesan sampai lunas.</p></div>
</div>

<nav class="tabs" aria-label="Filter status">
    <a href="<?= $qs('') ?>" class="<?= $tab === '' ? 'is-active' : '' ?>">Semua<span class="count"><?= array_sum($hitung) ?></span></a>
    <?php foreach ($status_valid as $s): ?>
        <a href="<?= $qs($s) ?>" class="<?= $tab === $s ? 'is-active' : '' ?>"><?= $s ?><span class="count"><?= $hitung[$s] ?? 0 ?></span></a>
    <?php endforeach; ?>
    <a href="<?= $qs('terlambat') ?>" class="<?= $tab === 'terlambat' ? 'is-active' : '' ?>">Terlambat<span class="count"><?= $jml_telat ?></span></a>
</nav>

<form class="toolbar" method="get">
    <input type="hidden" name="status" value="<?= e($tab) ?>">
    <div class="field grow"><label for="q">Cari</label>
        <input type="search" id="q" name="q" value="<?= e($cari) ?>" placeholder="No. pesanan, nama, HP, plat, atau model"></div>
    <div class="field"><label for="dari">Tanggal ambil dari</label><input type="date" id="dari" name="dari" value="<?= e($dari) ?>"></div>
    <div class="field"><label for="sampai">sampai</label><input type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>"></div>
    <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Cari</button>
    <?php if ($cari || $dari || $sampai): ?><a class="btn btn-ghost" href="<?= url('admin/rental_list.php' . ($tab ? '?status=' . urlencode($tab) : '')) ?>">Reset</a><?php endif; ?>
</form>

<div class="panel">
    <?php if ($rentals): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>No.</th><th>Pelanggan</th><th>Mobil</th><th>Jadwal</th><th>Status</th><th>Pembayaran</th><th class="right">Tagihan</th><th class="right">Sisa</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rentals as $r): ?>
                    <tr>
                        <td class="nowrap strong"><?= kode_rental($r['id_rental']) ?></td>
                        <td><?= e($r['nama_pelanggan']) ?><span class="cell-sub"><?= e($r['no_hp']) ?></span></td>
                        <td><?= e($r['mobil_list']) ?><span class="cell-sub"><?= e($r['plat_list']) ?></span></td>
                        <td class="nowrap"><?= e(tgl($r['tanggal_mulai'])) ?> – <?= e(tgl($r['tanggal_estimasi_kembali'])) ?>
                            <?php if ($r['status'] === 'Berjalan' && $r['hari_telat']): ?><span class="cell-sub text-red strong">Telat <?= $r['hari_telat'] ?> hari</span><?php endif; ?></td>
                        <td><?= badge_rental($r['status']) ?></td>
                        <td><?= $r['status'] === 'Dibatalkan' ? '<span class="muted">–</span>' : badge_bayar($r['status_bayar']) ?>
                            <?php if ($r['menunggu'] > 0): ?><span class="cell-sub">Cek <?= rupiah($r['menunggu']) ?></span><?php endif; ?></td>
                        <td class="right nowrap"><?= rupiah($r['total_tagihan']) ?></td>
                        <td class="right nowrap <?= $r['sisa'] > 0 ? 'text-red strong' : 'muted' ?>"><?= rupiah($r['sisa']) ?></td>
                        <td class="right"><a class="btn btn-secondary btn-sm" href="<?= url('admin/rental_detail.php?id=' . $r['id_rental']) ?>">Kelola</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?= empty_state('Tidak ada penyewaan', 'Ubah filter atau kata pencarian.', '', 'calendar') ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
