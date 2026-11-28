<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();

$cari = trim($_GET['q'] ?? '');
$akun = $_GET['akun'] ?? '';
$urut = $_GET['urut'] ?? 'nama';

$where = '1=1';
$params = [];
if ($cari !== '') {
    $where .= " AND (p.nama_pelanggan LIKE ? OR p.no_hp LIKE ? OR p.no_ktp LIKE ? OR u.email LIKE ? OR u.username LIKE ?)";
    array_push($params, "%$cari%", "%$cari%", "%$cari%", "%$cari%", "%$cari%");
}
if (in_array($akun, ['aktif', 'nonaktif', 'banned'], true)) { $where .= " AND u.status = ?"; $params[] = $akun; }
$order = ['nama' => 'p.nama_pelanggan', 'reputasi' => 'p.reputasi ASC, p.nama_pelanggan', 'sewa' => 'jml_sewa DESC', 'baru' => 'p.created_at DESC'][$urut] ?? 'p.nama_pelanggan';

$list = db_all(
    "SELECT p.*, u.username, u.email, u.status AS status_akun,
            (SELECT COUNT(*) FROM rental r WHERE r.id_pelanggan = p.id_pelanggan AND r.status <> 'Dibatalkan') AS jml_sewa,
            (SELECT MAX(r.created_at) FROM rental r WHERE r.id_pelanggan = p.id_pelanggan) AS terakhir
     FROM pelanggan p JOIN users u ON u.id_user = p.id_user
     WHERE $where ORDER BY $order",
    $params
);
foreach ($list as &$row) {
    $row['tunggakan'] = array_sum(array_column(pelanggan_tunggakan((int)$row['id_pelanggan']), 'sisa'));
}
unset($row);

$page_title = 'Pelanggan';
$nav_active = 'pelanggan';
include __DIR__ . '/../includes/admin_header.php';
?>

<div class="page-head">
    <div><h1>Pelanggan</h1><p><?= count($list) ?> pelanggan<?= $cari || $akun ? ' sesuai filter' : ' terdaftar' ?>.</p></div>
</div>

<form class="toolbar" method="get">
    <div class="field grow"><label for="q">Cari</label><input type="search" id="q" name="q" value="<?= e($cari) ?>" placeholder="Nama, HP, KTP, email, atau username"></div>
    <div class="field"><label for="akun">Status akun</label>
        <select id="akun" name="akun"><option value="">Semua</option>
            <?php foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'banned' => 'Diblokir'] as $k => $l): ?><option value="<?= $k ?>" <?= $akun === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
        </select></div>
    <div class="field"><label for="urut">Urutkan</label>
        <select id="urut" name="urut">
            <?php foreach (['nama' => 'Nama', 'reputasi' => 'Reputasi terendah', 'sewa' => 'Paling sering sewa', 'baru' => 'Terbaru daftar'] as $k => $l): ?><option value="<?= $k ?>" <?= $urut === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
        </select></div>
    <button class="btn btn-secondary" type="submit"><?= icon('search') ?>Tampilkan</button>
</form>

<div class="panel">
    <?php if ($list): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Nama</th><th>Kontak</th><th>KTP</th><th>Reputasi</th><th class="right">Sewa</th><th class="right">Tunggakan</th><th>Akun</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($list as $p): ?>
                    <tr>
                        <td class="strong"><?= e($p['nama_pelanggan']) ?><span class="cell-sub">@<?= e($p['username']) ?></span></td>
                        <td><?= e($p['no_hp']) ?><span class="cell-sub"><?= e($p['email']) ?></span></td>
                        <td class="nowrap"><?= e($p['no_ktp']) ?></td>
                        <td><?= reputasi_meter($p['reputasi']) ?></td>
                        <td class="right"><?= (int)$p['jml_sewa'] ?><?php if ($p['terakhir']): ?><span class="cell-sub"><?= e(tgl($p['terakhir'])) ?></span><?php endif; ?></td>
                        <td class="right nowrap <?= $p['tunggakan'] > 0 ? 'text-red strong' : 'muted' ?>"><?= rupiah($p['tunggakan']) ?></td>
                        <td><?= badge(['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'banned' => 'Diblokir'][$p['status_akun']], ['aktif' => 'green', 'nonaktif' => 'gray', 'banned' => 'red'][$p['status_akun']]) ?></td>
                        <td class="right"><a class="btn btn-secondary btn-sm" href="<?= url('admin/pelanggan_detail.php?id=' . $p['id_pelanggan']) ?>">Detail</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <?= empty_state('Tidak ada pelanggan', 'Ubah kata pencarian atau filter.', '', 'users') ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
