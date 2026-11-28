<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();

$tab  = $_GET['status'] ?? '';
$cari = trim($_GET['q'] ?? '');
$valid = ['Tersedia', 'Disewa', 'Maintenance', 'Nonaktif'];

$where = 'm.is_active = 1';
$params = [];
if (in_array($tab, $valid, true)) { $where .= " AND m.status = ?"; $params[] = $tab; }
if ($cari !== '') { $where .= " AND (m.plat_nomor LIKE ? OR m.merk LIKE ? OR m.model LIKE ?)"; array_push($params, "%$cari%", "%$cari%", "%$cari%"); }

$mobil = db_all(
    "SELECT m.*,
            (SELECT COUNT(*) FROM rental_mobil rm JOIN rental r ON r.id_rental = rm.id_rental WHERE rm.id_mobil = m.id_mobil AND r.status = 'Selesai') AS jml_sewa,
            (SELECT r.id_rental FROM rental_mobil rm JOIN rental r ON r.id_rental = rm.id_rental WHERE rm.id_mobil = m.id_mobil AND r.status = 'Berjalan' LIMIT 1) AS rental_aktif,
            (SELECT MIN(r.tanggal_mulai) FROM rental_mobil rm JOIN rental r ON r.id_rental = rm.id_rental WHERE rm.id_mobil = m.id_mobil AND r.status = 'Diproses' AND r.tanggal_mulai >= CURDATE()) AS pesanan_berikut
     FROM mobil m WHERE $where ORDER BY m.merk, m.model",
    $params
);
$hitung = [];
foreach (db_all("SELECT status, COUNT(*) n FROM mobil WHERE is_active = 1 GROUP BY status") as $h) $hitung[$h['status']] = (int)$h['n'];

$page_title = 'Armada';
$nav_active = 'mobil';
include __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-head">
    <div><h1>Armada</h1><p><?= array_sum($hitung) ?> mobil terdaftar.</p></div>
    <a class="btn btn-primary" href="<?= url('admin/mobil_form.php') ?>"><?= icon('plus') ?>Tambah mobil</a>
</div>

<nav class="tabs" aria-label="Filter status">
    <a href="<?= url('admin/mobil_list.php') ?>" class="<?= $tab === '' ? 'is-active' : '' ?>">Semua<span class="count"><?= array_sum($hitung) ?></span></a>
    <?php foreach ($valid as $s): ?>
        <a href="<?= url('admin/mobil_list.php?status=' . $s) ?>" class="<?= $tab === $s ? 'is-active' : '' ?>"><?= $s ?><span class="count"><?= $hitung[$s] ?? 0 ?></span></a>
    <?php endforeach; ?>
</nav>

<form class="toolbar" method="get">
    <input type="hidden" name="status" value="<?= e($tab) ?>">
    <div class="field grow"><label for="q">Cari</label><input type="search" id="q" name="q" value="<?= e($cari) ?>" placeholder="Plat, merk, atau model"></div>
    <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Cari</button>
</form>

<div class="panel">
    <?php if ($mobil): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Mobil</th><th>Plat</th><th>Spesifikasi</th><th class="right">Tarif/hari</th><th>Status</th><th>Jadwal</th><th class="right"></th></tr></thead>
                <tbody>
                <?php foreach ($mobil as $m): ?>
                    <tr>
                        <td><div class="cell-car"><img src="<?= foto_mobil($m) ?>" alt=""><div><span class="strong"><?= e(nama_mobil($m)) ?></span><span class="cell-sub"><?= (int)$m['jml_sewa'] ?>× disewa</span></div></div></td>
                        <td><?= plat($m['plat_nomor'], 'sm') ?></td>
                        <td class="small"><?= e($m['tahun']) ?>, <?= e($m['transmisi'] ?: '–') ?>, <?= (int)$m['jumlah_kursi'] ?> kursi<span class="cell-sub"><?= e($m['warna'] ?: '–') ?>, kondisi <?= e(strtolower($m['kondisi'])) ?></span></td>
                        <td class="right nowrap strong"><?= rupiah($m['tarif_per_hari']) ?></td>
                        <td><?= badge_mobil($m['status']) ?></td>
                        <td class="small nowrap">
                            <?php if ($m['rental_aktif']): ?><a href="<?= url('admin/rental_detail.php?id=' . $m['rental_aktif']) ?>">Dipakai <?= kode_rental($m['rental_aktif']) ?></a><br><?php endif; ?>
                            <?php if ($m['pesanan_berikut']): ?><span class="muted">Dipesan mulai <?= e(tgl($m['pesanan_berikut'])) ?></span><?php endif; ?>
                            <?php if (!$m['rental_aktif'] && !$m['pesanan_berikut']): ?><span class="muted">–</span><?php endif; ?>
                        </td>
                        <td class="right nowrap">
                            <a class="btn btn-secondary btn-sm" href="<?= url('admin/mobil_form.php?id=' . $m['id_mobil']) ?>"><?= icon('edit') ?>Ubah</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?= empty_state('Tidak ada mobil', 'Tambahkan mobil pertama Anda.', '<a class="btn btn-primary" href="' . url('admin/mobil_form.php') . '">Tambah mobil</a>') ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
