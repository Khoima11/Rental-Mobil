<?php
require_once __DIR__ . '/includes/init.php';
require_pelanggan();

$id_pel = my_pelanggan_id();
$pel = db_one("SELECT * FROM pelanggan WHERE id_pelanggan = ?", [$id_pel]);

$rows = db_all(
    "SELECT r.*, " . SQL_TERBAYAR . " AS terbayar, " . SQL_MENUNGGU . " AS menunggu, " . SQL_DENDA . " AS total_denda,
            (SELECT GROUP_CONCAT(CONCAT(m.merk,' ',m.model) SEPARATOR ', ') FROM rental_mobil rm JOIN mobil m ON m.id_mobil = rm.id_mobil WHERE rm.id_rental = r.id_rental) AS daftar_mobil
     FROM rental r WHERE r.id_pelanggan = ? ORDER BY r.id_rental DESC",
    [$id_pel]
);
$rentals = array_map('rental_hitung', $rows);

$aktif      = array_filter($rentals, fn($r) => in_array($r['status'], ['Diproses', 'Berjalan']));
$tunggakan  = array_filter($rentals, fn($r) => $r['status'] === 'Selesai' && $r['sisa'] > 0);
$perlu_dp   = array_filter($aktif, fn($r) => $r['status'] === 'Diproses' && !$r['dp_terpenuhi'] && $r['menunggu'] <= 0);
$jml_selesai = count(array_filter($rentals, fn($r) => $r['status'] === 'Selesai'));
$total_bayar = array_sum(array_column($rentals, 'terbayar'));

$ditolak = db_all(
    "SELECT pb.*, r.id_rental FROM pembayaran pb JOIN rental r ON r.id_rental = pb.id_rental
     WHERE r.id_pelanggan = ? AND pb.status_verifikasi = 'Ditolak' AND pb.diverifikasi_at >= NOW() - INTERVAL 7 DAY
     ORDER BY pb.diverifikasi_at DESC",
    [$id_pel]
);

$page_title = 'Dashboard';
$nav_active = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <div class="page-head">
            <div>
                <h1>Halo, <?= e($pel['nama_pelanggan']) ?></h1>
                <p>Ringkasan penyewaan dan tagihan Anda.</p>
            </div>
            <?php if (!$tunggakan): ?>
                <a href="<?= url('rental_buat.php') ?>" class="btn btn-primary"><?= icon('plus') ?>Sewa mobil</a>
            <?php endif; ?>
        </div>

        <div class="stack" style="margin-bottom:24px">
            <?php foreach ($tunggakan as $t): ?>
                <div class="callout callout-danger"><?= icon('alert-circle') ?>
                    <div>
                        <strong>Tagihan <?= kode_rental($t['id_rental']) ?> belum lunas: <?= rupiah($t['sisa']) ?></strong>
                        <?= $t['total_denda'] > 0 ? 'Termasuk denda/biaya kerusakan ' . rupiah($t['total_denda']) . '. ' : '' ?>
                        Lunasi dulu agar bisa membuat pesanan baru.
                        <?php if ($t['bisa_dibayar'] > 0): ?>
                            <div><a class="btn btn-sm btn-primary" href="<?= url('pembayaran_form.php?id=' . $t['id_rental']) ?>">Bayar sekarang</a></div>
                        <?php else: ?>
                            <div class="small">Pembayaran Anda sedang menunggu verifikasi admin.</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php foreach ($perlu_dp as $t): ?>
                <div class="callout callout-warning"><?= icon('wallet') ?>
                    <div>
                        <strong>Pesanan <?= kode_rental($t['id_rental']) ?> menunggu DP</strong>
                        Bayar minimal <?= rupiah($t['dp_minimal']) ?> sebelum <?= e(tgl($t['tanggal_mulai'])) ?> supaya mobil bisa diserahkan.
                        <div><a class="btn btn-sm btn-primary" href="<?= url('pembayaran_form.php?id=' . $t['id_rental']) ?>">Bayar DP</a></div>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php foreach ($ditolak as $d): ?>
                <div class="callout callout-danger"><?= icon('x') ?>
                    <div>
                        <strong>Pembayaran <?= kode_bayar($d['id_pembayaran']) ?> sebesar <?= rupiah($d['jumlah_bayar']) ?> ditolak</strong>
                        <?= $d['catatan_verifikasi'] ? 'Alasan: ' . e($d['catatan_verifikasi']) . '. ' : '' ?>
                        <a href="<?= url('rental_detail.php?id=' . $d['id_rental']) ?>">Lihat penyewaan</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="grid grid-4" style="margin-bottom:24px">
            <div class="stat"><span class="stat-label"><?= icon('car') ?>Sedang berjalan</span><span class="stat-value"><?= count($aktif) ?></span><span class="stat-note">pesanan diproses atau dipakai</span></div>
            <div class="stat"><span class="stat-label"><?= icon('check-circle') ?>Selesai</span><span class="stat-value"><?= $jml_selesai ?></span><span class="stat-note">penyewaan</span></div>
            <div class="stat"><span class="stat-label"><?= icon('wallet') ?>Total dibayar</span><span class="stat-value"><?= rupiah($total_bayar) ?></span><span class="stat-note">pembayaran diterima</span></div>
            <div class="stat"><span class="stat-label"><?= icon('shield') ?>Reputasi</span><span class="stat-value"><?= (int)$pel['reputasi'] ?><small class="muted" style="font-size:1rem">/<?= REPUTASI_MAKS ?></small></span><span class="stat-note">naik jika selalu tepat waktu</span></div>
        </div>

        <div class="layout-main-side">
            <div class="panel">
                <div class="panel-head">
                    <h2>Penyewaan terbaru</h2>
                    <a href="<?= url('rental_list.php') ?>" class="small">Lihat semua</a>
                </div>
                <?php if ($rentals): ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>No.</th><th>Mobil</th><th>Tanggal</th><th>Status</th><th class="right">Sisa tagihan</th></tr></thead>
                            <tbody>
                            <?php foreach (array_slice($rentals, 0, 6) as $r): ?>
                                <tr>
                                    <td class="nowrap"><a class="strong" href="<?= url('rental_detail.php?id=' . $r['id_rental']) ?>"><?= kode_rental($r['id_rental']) ?></a></td>
                                    <td><?= e($r['daftar_mobil']) ?></td>
                                    <td class="nowrap"><?= e(tgl($r['tanggal_mulai'])) ?><span class="cell-sub">s/d <?= e(tgl($r['tanggal_estimasi_kembali'])) ?></span></td>
                                    <td><?= badge_rental($r['status']) ?></td>
                                    <td class="right nowrap <?= $r['sisa'] > 0 ? 'text-red strong' : 'muted' ?>"><?= $r['status'] === 'Dibatalkan' ? '–' : rupiah($r['sisa']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <?= empty_state('Belum ada penyewaan', 'Pesanan pertama Anda akan muncul di sini.',
                        '<a class="btn btn-primary" href="' . url('rental_buat.php') . '">Sewa mobil</a>') ?>
                <?php endif; ?>
            </div>

            <aside class="panel">
                <div class="panel-head">
                    <h2>Profil</h2>
                    <a href="<?= url('profil.php') ?>" class="small">Ubah</a>
                </div>
                <div class="panel-body">
                    <dl class="kv">
                        <dt>Nama</dt><dd><?= e($pel['nama_pelanggan']) ?></dd>
                        <dt>No. HP</dt><dd><?= e($pel['no_hp'] ?: '–') ?></dd>
                        <dt>No. KTP</dt><dd><?= e($pel['no_ktp'] ?: '–') ?></dd>
                        <dt>Alamat</dt><dd style="font-weight:500"><?= e($pel['alamat'] ?: '–') ?></dd>
                        <dt>Reputasi</dt><dd><?= reputasi_meter($pel['reputasi']) ?></dd>
                    </dl>
                </div>
            </aside>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
