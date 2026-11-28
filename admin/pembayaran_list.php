<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();

$tab = $_GET['status'] ?? 'Menunggu';
$valid = ['Menunggu', 'Diterima', 'Ditolak', 'semua'];
if (!in_array($tab, $valid, true)) $tab = 'Menunggu';
$cari = trim($_GET['q'] ?? '');

$where = '1=1';
$params = [];
if ($tab !== 'semua') { $where .= " AND pb.status_verifikasi = ?"; $params[] = $tab; }
if ($cari !== '') {
    $where .= " AND (p.nama_pelanggan LIKE ? OR pb.id_rental = ? OR pb.id_pembayaran = ?)";
    $n = (int)preg_replace('/\D/', '', $cari);
    array_push($params, "%$cari%", $n, $n);
}

$list = db_all(
    "SELECT pb.*, p.nama_pelanggan, r.status AS status_rental FROM pembayaran pb
     JOIN rental r ON r.id_rental = pb.id_rental JOIN pelanggan p ON p.id_pelanggan = r.id_pelanggan
     WHERE $where ORDER BY " . ($tab === 'Menunggu' ? 'pb.tanggal_bayar ASC' : 'pb.tanggal_bayar DESC') . " LIMIT 300",
    $params
);
$hitung = [];
foreach (db_all("SELECT status_verifikasi s, COUNT(*) n FROM pembayaran GROUP BY s") as $h) $hitung[$h['s']] = (int)$h['n'];

$page_title = 'Verifikasi pembayaran';
$nav_active = 'pembayaran';
include __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-head">
    <div><h1>Pembayaran</h1><p>Periksa bukti transfer dari pelanggan. Hanya pembayaran yang diterima yang mengurangi tagihan.</p></div>
</div>

<nav class="tabs" aria-label="Filter status">
    <?php foreach (['Menunggu' => 'Menunggu verifikasi', 'Diterima' => 'Diterima', 'Ditolak' => 'Ditolak', 'semua' => 'Semua'] as $k => $label): ?>
        <a href="<?= url('admin/pembayaran_list.php?status=' . $k) ?>" class="<?= $tab === $k ? 'is-active' : '' ?>"><?= $label ?>
            <span class="count"><?= $k === 'semua' ? array_sum($hitung) : ($hitung[$k] ?? 0) ?></span></a>
    <?php endforeach; ?>
</nav>

<form class="toolbar" method="get">
    <input type="hidden" name="status" value="<?= e($tab) ?>">
    <div class="field grow"><label for="q">Cari</label><input type="search" id="q" name="q" value="<?= e($cari) ?>" placeholder="Nama pelanggan, no. pesanan, atau no. pembayaran"></div>
    <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Cari</button>
</form>

<div class="panel">
    <?php if ($list): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>No.</th><th>Pelanggan</th><th>Penyewaan</th><th>Dikirim</th><th>Metode</th><th>Status</th><th class="right">Jumlah</th><th class="right">Tindakan</th></tr></thead>
                <tbody>
                <?php foreach ($list as $p): ?>
                    <tr>
                        <td class="nowrap strong"><?= kode_bayar($p['id_pembayaran']) ?></td>
                        <td><?= e($p['nama_pelanggan']) ?></td>
                        <td class="nowrap"><a href="<?= url('admin/rental_detail.php?id=' . $p['id_rental']) ?>"><?= kode_rental($p['id_rental']) ?></a><span class="cell-sub"><?= e($p['status_rental']) ?></span></td>
                        <td class="nowrap"><?= e(tgl_jam($p['tanggal_bayar'])) ?></td>
                        <td><?= e($p['metode_pembayaran']) ?><span class="cell-sub"><?= $p['dicatat_oleh'] === 'admin' ? 'dicatat admin' : 'dari pelanggan' ?></span></td>
                        <td><?= badge_verifikasi($p['status_verifikasi']) ?><?php if ($p['catatan_verifikasi']): ?><span class="cell-sub"><?= e($p['catatan_verifikasi']) ?></span><?php endif; ?></td>
                        <td class="right nowrap strong"><?= rupiah($p['jumlah_bayar']) ?></td>
                        <td class="right nowrap">
                            <?php if ($p['bukti_pembayaran']): ?><a class="btn btn-ghost btn-sm" href="<?= url('bukti.php?id=' . $p['id_pembayaran']) ?>" target="_blank"><?= icon('eye') ?>Bukti</a><?php endif; ?>
                            <?php if ($p['status_verifikasi'] === 'Menunggu'): ?>
                                <form method="post" action="<?= url('admin/pembayaran_aksi.php') ?>" style="display:inline">
                                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id_pembayaran'] ?>"><input type="hidden" name="keputusan" value="terima">
                                    <button class="btn btn-success btn-sm" type="submit"><?= icon('check') ?>Terima</button>
                                </form>
                                <button class="btn btn-danger btn-sm" type="button" data-open="dlg-tolak-<?= $p['id_pembayaran'] ?>">Tolak</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?= empty_state($tab === 'Menunggu' ? 'Semua pembayaran sudah diperiksa' : 'Tidak ada pembayaran', '', '', 'check-circle') ?>
    <?php endif; ?>
</div>

<?php foreach ($list as $p): if ($p['status_verifikasi'] !== 'Menunggu') continue; ?>
<dialog class="modal" id="dlg-tolak-<?= $p['id_pembayaran'] ?>">
    <form method="post" action="<?= url('admin/pembayaran_aksi.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id_pembayaran'] ?>"><input type="hidden" name="keputusan" value="tolak">
        <div class="modal-head"><h2>Tolak <?= kode_bayar($p['id_pembayaran']) ?>?</h2><button type="button" class="modal-close" data-close aria-label="Tutup"><?= icon('x') ?></button></div>
        <div class="modal-body field">
            <label for="cat-<?= $p['id_pembayaran'] ?>">Alasan (ditampilkan ke pelanggan)</label>
            <input type="text" id="cat-<?= $p['id_pembayaran'] ?>" name="catatan" required maxlength="200" placeholder="Mis. nominal di bukti tidak sesuai">
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Kembali</button><button class="btn btn-danger" type="submit">Tolak pembayaran</button></div>
    </form>
</dialog>
<?php endforeach; ?>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
