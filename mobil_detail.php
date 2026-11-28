<?php
require_once __DIR__ . '/includes/init.php';

$id = (int)($_GET['id'] ?? $_GET['id_mobil'] ?? 0);
$m = db_one("SELECT * FROM mobil WHERE id_mobil = ? AND is_active = 1", [$id]);
if (!$m) {
    flash('error', 'Mobil tidak ditemukan.');
    redirect('mobil_list.php');
}
$bisa_disewa = in_array($m['status'], ['Tersedia', 'Disewa'], true);

// Jadwal yang sudah terpakai (tanpa menampilkan nama penyewa)
$jadwal = db_all(
    "SELECT r.tanggal_mulai, r.tanggal_estimasi_kembali, r.status
     FROM rental_mobil rm JOIN rental r ON r.id_rental = rm.id_rental
     WHERE rm.id_mobil = ? AND r.status IN ('Diproses','Berjalan')
       AND (r.tanggal_estimasi_kembali >= CURDATE() OR r.status = 'Berjalan')
     ORDER BY r.tanggal_mulai",
    [$id]
);

$mulai   = $_GET['mulai'] ?? date('Y-m-d', strtotime('+1 day'));
$kembali = $_GET['kembali'] ?? date('Y-m-d', strtotime($mulai . ' +1 day'));

$page_title = nama_mobil($m);
$nav_active = 'armada';
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <a class="back-link on-light" href="<?= url('mobil_list.php') ?>"><?= icon('arrow-left') ?>Kembali ke armada</a>

        <div class="layout-main-side">
            <div class="stack">
                <div class="detail-photo"><img src="<?= foto_mobil($m) ?>" alt="Foto <?= e(nama_mobil($m)) ?>"></div>

                <div class="panel">
                    <div class="panel-head"><h2>Spesifikasi</h2></div>
                    <div class="panel-body">
                        <table class="spec-table">
                            <tr><th>Merk</th><td><?= e($m['merk']) ?></td></tr>
                            <tr><th>Model</th><td><?= e($m['model']) ?></td></tr>
                            <tr><th>Tahun</th><td><?= e($m['tahun']) ?></td></tr>
                            <tr><th>Transmisi</th><td><?= e($m['transmisi'] ?: '–') ?></td></tr>
                            <tr><th>Jumlah kursi</th><td><?= (int)$m['jumlah_kursi'] ?></td></tr>
                            <tr><th>Warna</th><td><?= e($m['warna'] ?: '–') ?></td></tr>
                            <tr><th>Kondisi</th><td><?= e($m['kondisi']) ?></td></tr>
                        </table>
                    </div>
                </div>
            </div>

            <aside class="stack sticky">
                <div class="panel">
                    <div class="panel-body">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px">
                            <?= plat($m['plat_nomor']) ?>
                            <?= badge_mobil($m['status']) ?>
                        </div>
                        <h1 style="font-size:1.6rem;margin-bottom:4px"><?= e(nama_mobil($m)) ?></h1>
                        <div class="price" style="font-size:2.2rem;margin:10px 0 18px"><?= rupiah($m['tarif_per_hari']) ?><small>/hari</small></div>

                        <?php if ($bisa_disewa): ?>
                            <form method="get" action="<?= url('rental_buat.php') ?>" class="stack" style="--gap:12px">
                                <input type="hidden" name="mobil" value="<?= (int)$m['id_mobil'] ?>">
                                <div class="grid grid-2" style="gap:12px">
                                    <div class="field">
                                        <label for="d-mulai">Ambil</label>
                                        <input type="date" id="d-mulai" name="mulai" value="<?= e($mulai) ?>" min="<?= date('Y-m-d') ?>" data-date-start="d-kembali" required>
                                    </div>
                                    <div class="field">
                                        <label for="d-kembali">Kembali</label>
                                        <input type="date" id="d-kembali" name="kembali" value="<?= e($kembali) ?>" required>
                                    </div>
                                </div>
                                <button class="btn btn-primary btn-block btn-lg" type="submit">Sewa mobil ini</button>
                            </form>
                        <?php else: ?>
                            <div class="callout callout-warning"><?= icon('alert-triangle') ?><div>Mobil ini sedang <?= e(strtolower($m['status'])) ?> dan belum bisa disewa.</div></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-head"><h3>Tanggal yang sudah dipesan</h3></div>
                    <div class="panel-body">
                        <?php if ($jadwal): ?>
                            <ul class="summary-list" style="margin:0">
                                <?php foreach ($jadwal as $j): ?>
                                    <li><span><?= e(tgl($j['tanggal_mulai'])) ?> – <?= e(tgl($j['tanggal_estimasi_kembali'])) ?></span>
                                        <span><?= $j['status'] === 'Berjalan' ? 'Sedang dipakai' : 'Dipesan' ?></span></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p class="muted" style="margin:0">Belum ada pesanan. Semua tanggal masih kosong.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
