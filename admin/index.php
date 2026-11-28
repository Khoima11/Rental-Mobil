<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();

$today = date('Y-m-d');

// ---------- Angka utama ----------
$jml_baru     = (int)db_val("SELECT COUNT(*) FROM rental WHERE status = 'Diproses'");
$jml_verif    = (int)db_val("SELECT COUNT(*) FROM pembayaran WHERE status_verifikasi = 'Menunggu'");
$nilai_verif  = (float)db_val("SELECT COALESCE(SUM(jumlah_bayar),0) FROM pembayaran WHERE status_verifikasi = 'Menunggu'");
$armada       = db_one("SELECT COUNT(*) total, SUM(status='Disewa') disewa, SUM(status='Tersedia') tersedia, SUM(status='Maintenance') maint
                        FROM mobil WHERE is_active = 1 AND status <> 'Nonaktif'");
$pendapatan_bulan = (float)db_val("SELECT COALESCE(SUM(jumlah_bayar),0) FROM pembayaran
                                   WHERE status_verifikasi = 'Diterima' AND DATE_FORMAT(tanggal_bayar,'%Y-%m') = DATE_FORMAT(CURDATE(),'%Y-%m')");

// ---------- Daftar tindakan ----------
$aktif = array_map('rental_hitung', db_all(
    "SELECT r.*, p.nama_pelanggan, p.no_hp, " . SQL_TERBAYAR . " AS terbayar, " . SQL_MENUNGGU . " AS menunggu, " . SQL_DENDA . " AS total_denda,
            (SELECT COUNT(*) FROM rental_mobil rm WHERE rm.id_rental = r.id_rental) AS jml_mobil
     FROM rental r JOIN pelanggan p ON p.id_pelanggan = r.id_pelanggan
     WHERE r.status IN ('Diproses','Berjalan') ORDER BY r.tanggal_mulai"
));
$siap_serah = array_filter($aktif, fn($r) => $r['status'] === 'Diproses' && $r['dp_terpenuhi'] && $r['tanggal_mulai'] <= $today);
$terlambat  = array_filter($aktif, fn($r) => $r['status'] === 'Berjalan' && $r['tanggal_estimasi_kembali'] < $today);
$kembali_hari_ini = array_filter($aktif, fn($r) => $r['status'] === 'Berjalan' && $r['tanggal_estimasi_kembali'] === $today);
$tanpa_dp   = array_filter($aktif, fn($r) => $r['status'] === 'Diproses' && !$r['dp_terpenuhi'] && $r['menunggu'] <= 0 && $r['tanggal_mulai'] < $today);

$tunggakan_total = 0;
foreach (db_all("SELECT r.*, " . SQL_TERBAYAR . " AS terbayar, 0 AS menunggu, " . SQL_DENDA . " AS total_denda FROM rental r WHERE r.status = 'Selesai'") as $row) {
    $tunggakan_total += rental_hitung($row)['sisa'];
}

// ---------- Grafik 6 bulan ----------
$grafik = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("first day of -$i month"));
    $grafik[$ym] = 0;
}
foreach (db_all("SELECT DATE_FORMAT(tanggal_bayar,'%Y-%m') ym, SUM(jumlah_bayar) total FROM pembayaran
                 WHERE status_verifikasi = 'Diterima' AND tanggal_bayar >= ? GROUP BY ym", [array_key_first($grafik) . '-01']) as $g) {
    if (isset($grafik[$g['ym']])) $grafik[$g['ym']] = (float)$g['total'];
}
$grafik_max = max(1, max($grafik));

$terbaru = db_all("SELECT r.id_rental, r.status, r.tanggal_mulai, r.created_at, p.nama_pelanggan FROM rental r
                   JOIN pelanggan p ON p.id_pelanggan = r.id_pelanggan ORDER BY r.id_rental DESC LIMIT 6");

function baris_tindakan(array $r, string $badge, string $ket, string $tombol): string
{
    return '<li>' . $badge . '<div class="grow"><b>' . kode_rental($r['id_rental']) . ', ' . e($r['nama_pelanggan']) . '</b>'
         . '<span class="small muted">' . $ket . '</span></div>'
         . '<a class="btn btn-secondary btn-sm" href="' . url('admin/rental_detail.php?id=' . $r['id_rental']) . '">' . e($tombol) . '</a></li>';
}

$page_title = 'Ringkasan';
$nav_active = 'dashboard';
include __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-head">
    <div><h1>Ringkasan</h1><p>Yang perlu ditangani hari ini dan kondisi usaha bulan ini.</p></div>
</div>

<div class="grid grid-4" style="margin-bottom:24px">
    <a class="stat <?= $jml_baru ? 'is-alert' : '' ?>" href="<?= url('admin/rental_list.php?status=Diproses') ?>">
        <span class="stat-label"><?= icon('calendar') ?>Pesanan diproses</span>
        <span class="stat-value"><?= $jml_baru ?></span>
        <span class="stat-note">belum diserahkan</span>
    </a>
    <a class="stat <?= $jml_verif ? 'is-alert' : '' ?>" href="<?= url('admin/pembayaran_list.php') ?>">
        <span class="stat-label"><?= icon('wallet') ?>Menunggu verifikasi</span>
        <span class="stat-value"><?= $jml_verif ?></span>
        <span class="stat-note"><?= rupiah($nilai_verif) ?></span>
    </a>
    <a class="stat" href="<?= url('admin/mobil_list.php') ?>">
        <span class="stat-label"><?= icon('car') ?>Mobil disewa</span>
        <span class="stat-value"><?= (int)$armada['disewa'] ?><small class="muted" style="font-size:1.1rem"> / <?= (int)$armada['total'] ?></small></span>
        <span class="stat-note"><?= (int)$armada['tersedia'] ?> tersedia<?= $armada['maint'] ? ', ' . (int)$armada['maint'] . ' perawatan' : '' ?></span>
    </a>
    <a class="stat" href="<?= url('admin/laporan.php') ?>">
        <span class="stat-label"><?= icon('chart') ?>Uang masuk <?= BULAN_PENDEK[(int)date('n')] ?></span>
        <span class="stat-value"><?= rupiah($pendapatan_bulan) ?></span>
        <span class="stat-note">tunggakan pelanggan <?= rupiah($tunggakan_total) ?></span>
    </a>
</div>

<div class="layout-main-side">
    <div class="stack">
        <div class="panel">
            <div class="panel-head"><h2>Perlu tindakan</h2></div>
            <?php if (!$siap_serah && !$terlambat && !$kembali_hari_ini && !$tanpa_dp && !$jml_verif): ?>
                <?= empty_state('Tidak ada yang mendesak', 'Pesanan baru, pembayaran, dan pengembalian akan muncul di sini.', '', 'check-circle') ?>
            <?php else: ?>
                <ul class="todo-list">
                    <?php if ($jml_verif): ?>
                        <li><span class="badge badge-yellow">Verifikasi</span>
                            <div class="grow"><b><?= $jml_verif ?> pembayaran menunggu dicek</b><span class="small muted">Total <?= rupiah($nilai_verif) ?></span></div>
                            <a class="btn btn-primary btn-sm" href="<?= url('admin/pembayaran_list.php') ?>">Periksa</a></li>
                    <?php endif; ?>
                    <?php foreach ($terlambat as $r): ?>
                        <?= baris_tindakan($r, badge('Terlambat', 'red'), 'Seharusnya kembali ' . tgl($r['tanggal_estimasi_kembali']) . ', telat ' . $r['hari_telat'] . ' hari. HP ' . e($r['no_hp']), 'Proses pengembalian') ?>
                    <?php endforeach; ?>
                    <?php foreach ($kembali_hari_ini as $r): ?>
                        <?= baris_tindakan($r, badge('Kembali hari ini', 'blue'), $r['jml_mobil'] . ' mobil dijadwalkan kembali hari ini', 'Proses pengembalian') ?>
                    <?php endforeach; ?>
                    <?php foreach ($siap_serah as $r): ?>
                        <?= baris_tindakan($r, badge('Siap diserahkan', 'green'), 'Ambil ' . tgl($r['tanggal_mulai']) . ', DP ' . rupiah($r['terbayar']) . ' sudah diterima', 'Serahkan mobil') ?>
                    <?php endforeach; ?>
                    <?php foreach ($tanpa_dp as $r): ?>
                        <?= baris_tindakan($r, badge('Tanpa DP', 'gray'), 'Tanggal ambil ' . tgl($r['tanggal_mulai']) . ' sudah lewat dan belum ada DP', 'Tinjau / batalkan') ?>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="panel">
            <div class="panel-head"><h2>Uang masuk 6 bulan terakhir</h2><span class="small muted">pembayaran diterima</span></div>
            <div class="panel-body">
                <div class="bars" role="img" aria-label="Grafik uang masuk per bulan">
                    <?php foreach ($grafik as $ym => $v): $bln = (int)substr($ym, 5, 2); ?>
                        <div class="bar <?= $ym === date('Y-m') ? 'is-now' : '' ?>" title="<?= BULAN_PANJANG[$bln] . ' ' . substr($ym, 0, 4) ?>: <?= rupiah($v) ?>">
                            <b><?= $v > 0 ? number_format($v / 1000000, 1, ',', '.') . ' jt' : '0' ?></b>
                            <span class="fill" style="height:<?= round($v / $grafik_max * 100) ?>%"></span>
                            <small><?= BULAN_PENDEK[$bln] ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <aside class="panel">
        <div class="panel-head"><h2>Pesanan terbaru</h2><a class="small" href="<?= url('admin/rental_list.php') ?>">Semua</a></div>
        <ul class="todo-list">
            <?php foreach ($terbaru as $t): ?>
                <li>
                    <div class="grow"><b><a href="<?= url('admin/rental_detail.php?id=' . $t['id_rental']) ?>"><?= kode_rental($t['id_rental']) ?></a> <?= e($t['nama_pelanggan']) ?></b>
                        <span class="small muted">Ambil <?= e(tgl($t['tanggal_mulai'])) ?></span></div>
                    <?= badge_rental($t['status']) ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </aside>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
