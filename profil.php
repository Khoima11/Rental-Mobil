<?php
require_once __DIR__ . '/includes/init.php';
require_pelanggan();

$id_user = (int)current_user()['id_user'];
$id_pel = my_pelanggan_id();
$data = db_one("SELECT u.username, u.email, p.* FROM users u JOIN pelanggan p ON p.id_user = u.id_user WHERE u.id_user = ?", [$id_user]);
$log = db_all("SELECT * FROM log_reputasi WHERE id_pelanggan = ? ORDER BY created_at DESC LIMIT 10", [$id_pel]);

$errors = [];
$form = $_POST['form'] ?? '';
if (is_post()) {
    csrf_check();
    if ($form === 'profil') {
        $nama   = trim($_POST['nama_pelanggan'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $hp     = preg_replace('/[^\d+]/', '', $_POST['no_hp'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        if (mb_strlen($nama) < 3) $errors[] = 'Isi nama lengkap.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email belum benar.';
        elseif (db_val("SELECT 1 FROM users WHERE email = ? AND id_user <> ?", [$email, $id_user])) $errors[] = 'Email sudah dipakai akun lain.';
        if (strlen($hp) < 9 || strlen($hp) > 15) $errors[] = 'Nomor HP berisi 9–15 digit.';
        if (mb_strlen($alamat) < 5) $errors[] = 'Isi alamat lengkap.';
        if (!$errors) {
            db_exec("UPDATE users SET email = ?, no_hp = ? WHERE id_user = ?", [$email, $hp, $id_user]);
            db_exec("UPDATE pelanggan SET nama_pelanggan = ?, no_hp = ?, alamat = ? WHERE id_pelanggan = ?", [$nama, $hp, $alamat, $id_pel]);
            $_SESSION['user']['nama'] = $nama;
            flash('success', 'Profil disimpan.');
            redirect('profil.php');
        }
    } elseif ($form === 'sandi') {
        $lama = $_POST['sandi_lama'] ?? '';
        $baru = $_POST['sandi_baru'] ?? '';
        $hash = db_val("SELECT password_hash FROM users WHERE id_user = ?", [$id_user]);
        if (!password_verify($lama, $hash)) $errors[] = 'Kata sandi lama salah.';
        if (strlen($baru) < 6) $errors[] = 'Kata sandi baru minimal 6 karakter.';
        if ($baru !== ($_POST['sandi_baru2'] ?? '')) $errors[] = 'Konfirmasi kata sandi baru tidak sama.';
        if (!$errors) {
            db_exec("UPDATE users SET password_hash = ? WHERE id_user = ?", [password_hash($baru, PASSWORD_DEFAULT), $id_user]);
            flash('success', 'Kata sandi diganti.');
            redirect('profil.php');
        }
    }
}

$page_title = 'Profil';
$nav_active = 'profil';
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <div class="page-head"><div><h1>Profil</h1><p>Username <b><?= e($data['username']) ?></b> dan nomor KTP hanya bisa diubah oleh admin.</p></div></div>

        <?php if ($errors): ?>
            <div class="form-errors" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>

        <div class="layout-main-side">
            <div class="stack">
                <form method="post" class="panel" novalidate>
                    <?= csrf_field() ?><input type="hidden" name="form" value="profil">
                    <div class="panel-head"><h2>Data diri</h2></div>
                    <div class="panel-body form-grid">
                        <div class="field span-2">
                            <label for="nama_pelanggan">Nama lengkap</label>
                            <input type="text" id="nama_pelanggan" name="nama_pelanggan" value="<?= e($form === 'profil' ? old('nama_pelanggan') : $data['nama_pelanggan']) ?>" required>
                        </div>
                        <div class="field">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" value="<?= e($form === 'profil' ? old('email') : $data['email']) ?>" required>
                        </div>
                        <div class="field">
                            <label for="no_hp">Nomor HP</label>
                            <input type="tel" id="no_hp" name="no_hp" value="<?= e($form === 'profil' ? old('no_hp') : $data['no_hp']) ?>" required>
                        </div>
                        <div class="field span-2">
                            <label for="alamat">Alamat</label>
                            <textarea id="alamat" name="alamat" rows="2" required><?= e($form === 'profil' ? old('alamat') : $data['alamat']) ?></textarea>
                        </div>
                        <div class="field span-2">
                            <span class="label">Nomor KTP</span>
                            <span><?= e($data['no_ktp'] ?: '–') ?></span>
                        </div>
                    </div>
                    <div class="panel-foot btn-row" style="justify-content:flex-end"><button class="btn btn-primary" type="submit">Simpan profil</button></div>
                </form>

                <form method="post" class="panel" novalidate>
                    <?= csrf_field() ?><input type="hidden" name="form" value="sandi">
                    <div class="panel-head"><h2>Ganti kata sandi</h2></div>
                    <div class="panel-body form-grid">
                        <div class="field span-2">
                            <label for="sandi_lama">Kata sandi saat ini</label>
                            <input type="password" id="sandi_lama" name="sandi_lama" autocomplete="current-password" required>
                        </div>
                        <div class="field">
                            <label for="sandi_baru">Kata sandi baru</label>
                            <input type="password" id="sandi_baru" name="sandi_baru" autocomplete="new-password" minlength="6" required>
                        </div>
                        <div class="field">
                            <label for="sandi_baru2">Ulangi kata sandi baru</label>
                            <input type="password" id="sandi_baru2" name="sandi_baru2" autocomplete="new-password" required>
                        </div>
                    </div>
                    <div class="panel-foot btn-row" style="justify-content:flex-end"><button class="btn btn-secondary" type="submit"><?= icon('key') ?>Ganti kata sandi</button></div>
                </form>
            </div>

            <aside class="panel">
                <div class="panel-head"><h2>Reputasi</h2><?= reputasi_meter($data['reputasi']) ?></div>
                <div class="panel-body">
                    <p class="small muted">Reputasi naik 1 poin setiap mengembalikan mobil tepat waktu, dan turun saat terlambat.
                        Di bawah <?= REPUTASI_MIN_SEWA ?> poin, pemesanan online dinonaktifkan.</p>
                    <?php if ($log): ?>
                        <ul class="summary-list" style="margin:0">
                            <?php foreach ($log as $l): ?>
                                <li><span><?= e($l['alasan']) ?><span class="cell-sub"><?= e(tgl($l['created_at'])) ?></span></span>
                                    <span class="<?= $l['perubahan'] > 0 ? 'text-green' : 'text-red' ?>"><?= $l['perubahan'] > 0 ? '+' : '' ?><?= (int)$l['perubahan'] ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="small" style="margin:0">Belum ada perubahan reputasi.</p>
                    <?php endif; ?>
                </div>
            </aside>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
