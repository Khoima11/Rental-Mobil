<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();

$dari   = $_GET['dari']   ?? date('Y-m-01');
$sampai = $_GET['sampai'] ?? date('Y-m-t');
$valid = fn($d) => DateTime::createFromFormat('Y-m-d', $d) !== false;
if (!$valid($dari)) $dari = date('Y-m-01');
if (!$valid($sampai)) $sampai = date('Y-m-t');
if ($sampai < $dari) [$dari, $sampai] = [$sampai, $dari];

// Penyewaan yang dimulai dalam periode (tidak termasuk yang dibatalkan)
$rentals = array_map('rental_hitung', db_all(
    "SELECT r.*, p.nama_pelanggan, " . SQL_TERBAYAR . " AS terbayar, 0 AS menunggu, " . SQL_DENDA . " AS total_denda,
            (SELECT GROUP_CONCAT(m.plat_nomor SEPARATOR ', ') FROM rental_mobil rm JOIN mobil m ON m.id_mobil = rm.id_mobil WHERE rm.id_rental = r.id_rental) AS plat_list
     FROM rental r JOIN pelanggan p ON p.id_pelanggan = r.id_pelanggan
     WHERE r.status <> 'Dibatalkan' AND r.tanggal_mulai BETWEEN ? AND ?
     ORDER BY r.tanggal_mulai, r.id_rental",
    [$dari, $sampai]
));
$jml_batal = (int)db_val("SELECT COUNT(*) FROM rental WHERE status = 'Dibatalkan' AND tanggal_mulai BETWEEN ? AND ?", [$dari, $sampai]);

$sum = fn($k) => array_sum(array_column($rentals, $k));
$uang_masuk = (float)db_val("SELECT COALESCE(SUM(jumlah_bayar),0) FROM pembayaran WHERE status_verifikasi = 'Diterima' AND DATE(tanggal_bayar) BETWEEN ? AND ?", [$dari, $sampai]);
$per_metode = db_all("SELECT metode_pembayaran, COUNT(*) n, SUM(jumlah_bayar) total FROM pembayaran
                      WHERE status_verifikasi = 'Diterima' AND DATE(tanggal_bayar) BETWEEN ? AND ? GROUP BY metode_pembayaran ORDER BY total DESC", [$dari, $sampai]);

$per_mobil = db_all(
    "SELECT m.id_mobil, m.plat_nomor, m.merk, m.model, COUNT(*) AS kali, SUM(rm.durasi_hari) AS hari,
            SUM(rm.subtotal) AS pendapatan, SUM(rm.denda + rm.biaya_kerusakan) AS denda
     FROM rental_mobil rm JOIN rental r ON r.id_rental = rm.id_rental JOIN mobil m ON m.id_mobil = rm.id_mobil
     WHERE r.status <> 'Dibatalkan' AND r.tanggal_mulai BETWEEN ? AND ?
     GROUP BY m.id_mobil ORDER BY pendapatan DESC",
    [$dari, $sampai]
);
$hari_periode = hitung_durasi($dari, $sampai) + 1;

// ---------- Ekspor CSV (dibuka dengan Excel) ----------
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-rental_' . $dari . '_' . $sampai . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
    fputcsv($out, ['No. Penyewaan', 'Pelanggan', 'Plat', 'Tanggal Ambil', 'Jadwal Kembali', 'Dikembalikan', 'Status', 'Biaya Sewa', 'Denda & Kerusakan', 'Total Tagihan', 'Diterima', 'Sisa'], ';');
    foreach ($rentals as $r) {
        fputcsv($out, [kode_rental($r['id_rental']), $r['nama_pelanggan'], $r['plat_list'], $r['tanggal_mulai'], $r['tanggal_estimasi_kembali'],
            $r['tanggal_kembali_actual'] ?: '', $r['status'], $r['biaya_sewa'], $r['total_denda'], $r['total_tagihan'], $r['terbayar'], $r['sisa']], ';');
    }
    fputcsv($out, [], ';');
    fputcsv($out, ['TOTAL', '', '', '', '', '', '', $sum('biaya_sewa'), $sum('total_denda'), $sum('total_tagihan'), $sum('terbayar'), $sum('sisa')], ';');
    fclose($out);
    exit;
}

$qs = http_build_query(['dari' => $dari, 'sampai' => $sampai]);
$page_title = 'Laporan';
$nav_active = 'laporan';
include __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-head">
    <div><h1>Laporan</h1><p>Periode <?= e(tgl($dari)) ?> – <?= e(tgl($sampai)) ?>, berdasarkan tanggal ambil mobil.</p></div>
    <div class="btn-row no-print">
        <a class="btn btn-secondary" href="?<?= $qs ?>&export=csv"><?= icon('download') ?>Unduh Excel (CSV)</a>
        <button class="btn btn-secondary" type="button" onclick="window.print()"><?= icon('printer') ?>Cetak</button>
    </div>
</div>

<form class="toolbar no-print" method="get">
    <div class="field"><label for="dari">Dari</label><input type="date" id="dari" name="dari" value="<?= e($dari) ?>"></div>
    <div class="field"><label for="sampai">Sampai</label><input type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>"></div>
    <button class="btn btn-primary" type="submit">Tampilkan</button>
    <span class="btn-row">
        <a class="btn btn-ghost btn-sm" href="?dari=<?= date('Y-m-01') ?>&sampai=<?= date('Y-m-t') ?>">Bulan ini</a>
        <a class="btn btn-ghost btn-sm" href="?dari=<?= date('Y-m-01', strtotime('first day of last month')) ?>&sampai=<?= date('Y-m-t', strtotime('last day of last month')) ?>">Bulan lalu</a>
        <a class="btn btn-ghost btn-sm" href="?dari=<?= date('Y-01-01') ?>&sampai=<?= date('Y-12-31') ?>">Tahun ini</a>
    </span>
</form>

<div class="grid grid-4" style="margin-bottom:24px">
    <div class="stat"><span class="stat-label">Penyewaan</span><span class="stat-value"><?= count($rentals) ?></span><span class="stat-note"><?= $jml_batal ?> dibatalkan</span></div>
    <div class="stat"><span class="stat-label">Nilai sewa</span><span class="stat-value"><?= rupiah($sum('biaya_sewa')) ?></span><span class="stat-note">+ denda & kerusakan <?= rupiah($sum('total_denda')) ?></span></div>
    <div class="stat"><span class="stat-label">Uang masuk</span><span class="stat-value"><?= rupiah($uang_masuk) ?></span><span class="stat-note">pembayaran diterima di periode ini</span></div>
    <div class="stat"><span class="stat-label">Belum terbayar</span><span class="stat-value <?= $sum('sisa') > 0 ? 'text-red' : '' ?>"><?= rupiah($sum('sisa')) ?></span><span class="stat-note">dari penyewaan periode ini</span></div>
</div>

<div class="grid grid-2" style="margin-bottom:24px;align-items:start">
    <div class="panel">
        <div class="panel-head"><h2>Per mobil</h2><span class="small muted"><?= $hari_periode ?> hari periode</span></div>
        <?php if ($per_mobil): ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Mobil</th><th class="right">Disewa</th><th class="right">Hari</th><th class="right">Pemakaian</th><th class="right">Pendapatan</th></tr></thead>
                    <tbody>
                    <?php foreach ($per_mobil as $pm): ?>
                        <tr>
                            <td><?= e(nama_mobil($pm)) ?><span class="cell-sub"><?= e($pm['plat_nomor']) ?></span></td>
                            <td class="right"><?= (int)$pm['kali'] ?>×</td>
                            <td class="right"><?= (int)$pm['hari'] ?></td>
                            <td class="right"><?= min(100, round($pm['hari'] / $hari_periode * 100)) ?>%</td>
                            <td class="right nowrap strong"><?= rupiah($pm['pendapatan']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <?= empty_state('Tidak ada data', '', '', 'car') ?>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-head"><h2>Uang masuk per metode</h2></div>
        <div class="panel-body">
            <?php if ($per_metode): ?>
                <table class="bill">
                    <?php foreach ($per_metode as $pm): ?>
                        <tr><td><?= e($pm['metode_pembayaran']) ?> <span class="muted small">(<?= (int)$pm['n'] ?> transaksi)</span></td><td><?= rupiah($pm['total']) ?></td></tr>
                    <?php endforeach; ?>
                    <tr class="total"><td>Total</td><td><?= rupiah($uang_masuk) ?></td></tr>
                </table>
            <?php else: ?>
                <p class="muted" style="margin:0">Belum ada pembayaran diterima di periode ini.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head"><h2>Rincian penyewaan</h2></div>
    <?php if ($rentals): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>No.</th><th>Pelanggan</th><th>Plat</th><th>Jadwal</th><th>Status</th><th class="right">Sewa</th><th class="right">Denda</th><th class="right">Diterima</th><th class="right">Sisa</th></tr></thead>
                <tbody>
                <?php foreach ($rentals as $r): ?>
                    <tr>
                        <td class="nowrap"><a href="<?= url('admin/rental_detail.php?id=' . $r['id_rental']) ?>"><?= kode_rental($r['id_rental']) ?></a></td>
                        <td><?= e($r['nama_pelanggan']) ?></td>
                        <td class="small"><?= e($r['plat_list']) ?></td>
                        <td class="nowrap small"><?= e(tgl($r['tanggal_mulai'])) ?> – <?= e(tgl($r['tanggal_estimasi_kembali'])) ?></td>
                        <td><?= badge_rental($r['status']) ?></td>
                        <td class="right nowrap"><?= rupiah($r['biaya_sewa']) ?></td>
                        <td class="right nowrap"><?= rupiah($r['total_denda']) ?></td>
                        <td class="right nowrap"><?= rupiah($r['terbayar']) ?></td>
                        <td class="right nowrap <?= $r['sisa'] > 0 ? 'text-red strong' : 'muted' ?>"><?= rupiah($r['sisa']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td colspan="5" class="strong">Total</td>
                    <td class="right nowrap strong"><?= rupiah($sum('biaya_sewa')) ?></td>
                    <td class="right nowrap strong"><?= rupiah($sum('total_denda')) ?></td>
                    <td class="right nowrap strong"><?= rupiah($sum('terbayar')) ?></td>
                    <td class="right nowrap strong"><?= rupiah($sum('sisa')) ?></td>
                </tr>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?= empty_state('Tidak ada penyewaan di periode ini', 'Pilih rentang tanggal lain.', '', 'chart') ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
