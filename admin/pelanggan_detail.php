<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$p = db_one("SELECT p.*, u.username, u.email, u.status AS status_akun, u.created_at AS terdaftar
             FROM pelanggan p JOIN users u ON u.id_user = p.id_user WHERE p.id_pelanggan = ?", [$id]);
if (!$p) {
    flash('error', 'Pelanggan tidak ditemukan.');
    redirect('admin/pelanggan_list.php');
}

// ---------- Aksi ----------
if (is_post()) {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'reputasi') {
        $n = (int)($_POST['perubahan'] ?? 0);
        $alasan = trim($_POST['alasan'] ?? '');
        if ($n === 0 || abs($n) > REPUTASI_MAKS || $alasan === '') {
            flash('error', 'Isi perubahan (selain 0) dan alasannya.');
        } else {
            ubah_reputasi($id, $n, 'Admin: ' . mb_substr($alasan, 0, 200));
            flash('success', 'Reputasi diperbarui.');
        }
    } elseif ($aksi === 'status_akun') {
        $s = $_POST['status'] ?? '';
        if (in_array($s, ['aktif', 'nonaktif', 'banned'], true)) {
            db_exec("UPDATE users SET status = ? WHERE id_user = ?", [$s, (int)$p['id_user']]);
            flash('success', 'Status akun menjadi ' . ['aktif' => 'aktif', 'nonaktif' => 'nonaktif', 'banned' => 'diblokir'][$s] . '.');
        }
    } elseif ($aksi === 'data') {
        $nama = trim($_POST['nama_pelanggan'] ?? '');
        $ktp  = preg_replace('/\D/', '', $_POST['no_ktp'] ?? '');
        $hp   = preg_replace('/[^\d+]/', '', $_POST['no_hp'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        if (mb_strlen($nama) < 3) {
            flash('error', 'Nama minimal 3 karakter.');
        } else {
            db_exec("UPDATE pelanggan SET nama_pelanggan = ?, no_ktp = ?, no_hp = ?, alamat = ? WHERE id_pelanggan = ?", [$nama, $ktp, $hp, $alamat, $id]);
            db_exec("UPDATE users SET no_hp = ? WHERE id_user = ?", [$hp, (int)$p['id_user']]);
            flash('success', 'Data pelanggan disimpan.');
        }
    } elseif ($aksi === 'reset_sandi') {
        $baru = $_POST['sandi_baru'] ?? '';
        if (strlen($baru) < 6) {
            flash('error', 'Kata sandi baru minimal 6 karakter.');
        } else {
            db_exec("UPDATE users SET password_hash = ? WHERE id_user = ?", [password_hash($baru, PASSWORD_DEFAULT), (int)$p['id_user']]);
            flash('success', 'Kata sandi pelanggan diganti. Beritahukan kata sandi baru kepada pelanggan.');
        }
    }
    redirect('admin/pelanggan_detail.php?id=' . $id);
}

$rentals = array_map('rental_hitung', db_all(
    "SELECT r.*, " . SQL_TERBAYAR . " AS terbayar, " . SQL_MENUNGGU . " AS menunggu, " . SQL_DENDA . " AS total_denda,
            (SELECT GROUP_CONCAT(CONCAT(m.merk,' ',m.model) SEPARATOR ', ') FROM rental_mobil rm JOIN mobil m ON m.id_mobil = rm.id_mobil WHERE rm.id_rental = r.id_rental) AS daftar_mobil
     FROM rental r WHERE r.id_pelanggan = ? ORDER BY r.id_rental DESC",
    [$id]
));
$log = db_all("SELECT * FROM log_reputasi WHERE id_pelanggan = ? ORDER BY created_at DESC LIMIT 20", [$id]);
$total_bayar = array_sum(array_column($rentals, 'terbayar'));
$tunggakan = array_sum(array_map(fn($r) => $r['status'] === 'Selesai' ? $r['sisa'] : 0, $rentals));
$jml_telat = count(array_filter($rentals, fn($r) => $r['status'] === 'Selesai' && $r['hari_telat'] > 0));

$page_title = $p['nama_pelanggan'];
$nav_active = 'pelanggan';
include __DIR__ . '/../includes/admin_header.php';
?>

<a class="back-link" href="<?= url('admin/pelanggan_list.php') ?>"><?= icon('arrow-left') ?>Pelanggan</a>
<div class="page-head">
    <div><h1><?= e($p['nama_pelanggan']) ?></h1><p>@<?= e($p['username']) ?>, terdaftar <?= e(tgl($p['terdaftar'])) ?></p></div>
    <form method="post" class="btn-row">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="status_akun">
        <label for="st" class="label">Status akun</label>
        <select id="st" name="status" style="width:auto">
            <?php foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'banned' => 'Diblokir'] as $k => $l): ?><option value="<?= $k ?>" <?= $p['status_akun'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
        </select>
        <button class="btn btn-secondary" type="submit">Simpan</button>
    </form>
</div>

<div class="grid grid-4" style="margin-bottom:24px">
    <div class="stat"><span class="stat-label">Penyewaan</span><span class="stat-value"><?= count(array_filter($rentals, fn($r) => $r['status'] !== 'Dibatalkan')) ?></span><span class="stat-note"><?= $jml_telat ?> kali terlambat</span></div>
    <div class="stat"><span class="stat-label">Total dibayar</span><span class="stat-value"><?= rupiah($total_bayar) ?></span></div>
    <div class="stat <?= $tunggakan > 0 ? 'is-alert' : '' ?>"><span class="stat-label">Tunggakan</span><span class="stat-value <?= $tunggakan > 0 ? 'text-red' : '' ?>"><?= rupiah($tunggakan) ?></span></div>
    <div class="stat"><span class="stat-label">Reputasi</span><span class="stat-value"><?= (int)$p['reputasi'] ?><small class="muted" style="font-size:1rem">/<?= REPUTASI_MAKS ?></small></span>
        <span class="stat-note"><?= (int)$p['reputasi'] < REPUTASI_MIN_SEWA ? 'tidak bisa pesan online' : 'boleh memesan' ?></span></div>
</div>

<div class="layout-main-side">
    <div class="stack">
        <div class="panel">
            <div class="panel-head"><h2>Riwayat penyewaan</h2></div>
            <?php if ($rentals): ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>No.</th><th>Mobil</th><th>Jadwal</th><th>Status</th><th class="right">Sisa</th></tr></thead>
                        <tbody>
                        <?php foreach ($rentals as $r): ?>
                            <tr>
                                <td class="nowrap"><a class="strong" href="<?= url('admin/rental_detail.php?id=' . $r['id_rental']) ?>"><?= kode_rental($r['id_rental']) ?></a></td>
                                <td><?= e($r['daftar_mobil']) ?></td>
                                <td class="nowrap"><?= e(tgl($r['tanggal_mulai'])) ?> – <?= e(tgl($r['tanggal_estimasi_kembali'])) ?>
                                    <?php if ($r['hari_telat']): ?><span class="cell-sub text-red">telat <?= $r['hari_telat'] ?> hari</span><?php endif; ?></td>
                                <td><?= badge_rental($r['status']) ?></td>
                                <td class="right nowrap <?= $r['sisa'] > 0 ? 'text-red strong' : 'muted' ?>"><?= rupiah($r['sisa']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <?= empty_state('Belum pernah menyewa', '', '', 'calendar') ?>
            <?php endif; ?>
        </div>

        <form method="post" class="panel">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="data">
            <div class="panel-head"><h2>Data pelanggan</h2></div>
            <div class="panel-body form-grid">
                <div class="field span-2"><label for="nama_pelanggan">Nama</label><input type="text" id="nama_pelanggan" name="nama_pelanggan" value="<?= e($p['nama_pelanggan']) ?>" required></div>
                <div class="field"><label for="no_ktp">No. KTP</label><input type="text" id="no_ktp" name="no_ktp" value="<?= e($p['no_ktp']) ?>"></div>
                <div class="field"><label for="no_hp">No. HP</label><input type="tel" id="no_hp" name="no_hp" value="<?= e($p['no_hp']) ?>"></div>
                <div class="field span-2"><label for="alamat">Alamat</label><textarea id="alamat" name="alamat" rows="2"><?= e($p['alamat']) ?></textarea></div>
                <div class="field span-2"><span class="label">Email</span><span><?= e($p['email']) ?></span></div>
            </div>
            <div class="panel-foot btn-row" style="justify-content:flex-end"><button class="btn btn-primary" type="submit">Simpan data</button></div>
        </form>
    </div>

    <aside class="stack">
        <div class="panel">
            <div class="panel-head"><h2>Reputasi</h2><?= reputasi_meter($p['reputasi']) ?></div>
            <form method="post" class="panel-body stack">
                <?= csrf_field() ?><input type="hidden" name="aksi" value="reputasi">
                <div class="grid" style="grid-template-columns:110px 1fr;gap:10px">
                    <div class="field"><label for="perubahan">Ubah</label><input type="number" id="perubahan" name="perubahan" min="-10" max="10" value="1" required></div>
                    <div class="field"><label for="alasan">Alasan</label><input type="text" id="alasan" name="alasan" maxlength="200" placeholder="Mis. mobil dikembalikan bersih" required></div>
                </div>
                <button class="btn btn-secondary btn-sm" type="submit">Terapkan</button>
            </form>
            <?php if ($log): ?>
                <ul class="todo-list" style="border-top:1px solid var(--line-2)">
                    <?php foreach ($log as $l): ?>
                        <li><div class="grow small"><?= e($l['alasan']) ?><span class="cell-sub"><?= e(tgl_jam($l['created_at'])) ?>, menjadi <?= (int)$l['reputasi_baru'] ?></span></div>
                            <b class="<?= $l['perubahan'] > 0 ? 'text-green' : 'text-red' ?>"><?= $l['perubahan'] > 0 ? '+' : '' ?><?= (int)$l['perubahan'] ?></b></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <form method="post" class="panel" data-confirm="Ganti kata sandi pelanggan ini?">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="reset_sandi">
            <div class="panel-head"><h2>Atur ulang kata sandi</h2></div>
            <div class="panel-body field">
                <label for="sandi_baru">Kata sandi baru</label>
                <input type="text" id="sandi_baru" name="sandi_baru" minlength="6" required autocomplete="off">
                <span class="hint">Untuk pelanggan yang lupa kata sandi.</span>
            </div>
            <div class="panel-foot btn-row" style="justify-content:flex-end"><button class="btn btn-secondary btn-sm" type="submit"><?= icon('key') ?>Ganti</button></div>
        </form>
    </aside>
</div>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
