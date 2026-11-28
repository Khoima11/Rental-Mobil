<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) redirect(is_admin() ? 'admin/index.php' : 'dashboard.php');

$errors = [];
if (is_post()) {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $pass     = $_POST['password'] ?? '';
    $pass2    = $_POST['password2'] ?? '';
    $nama     = trim($_POST['nama_pelanggan'] ?? '');
    $ktp      = preg_replace('/\D/', '', $_POST['no_ktp'] ?? '');
    $hp       = preg_replace('/[^\d+]/', '', $_POST['no_hp'] ?? '');
    $alamat   = trim($_POST['alamat'] ?? '');

    if (!preg_match('/^[A-Za-z0-9_.]{4,30}$/', $username)) $errors[] = 'Username 4–30 karakter, hanya huruf, angka, titik, atau garis bawah.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))        $errors[] = 'Format email belum benar.';
    if (strlen($pass) < 6)                                 $errors[] = 'Kata sandi minimal 6 karakter.';
    if ($pass !== $pass2)                                  $errors[] = 'Konfirmasi kata sandi tidak sama.';
    if (mb_strlen($nama) < 3)                              $errors[] = 'Isi nama lengkap sesuai KTP.';
    if (strlen($ktp) < 8 || strlen($ktp) > 20)             $errors[] = 'Nomor KTP berisi 8–20 digit angka.';
    if (strlen($hp) < 9 || strlen($hp) > 15)               $errors[] = 'Nomor HP berisi 9–15 digit.';
    if (mb_strlen($alamat) < 5)                            $errors[] = 'Isi alamat lengkap.';

    if (!$errors && db_val("SELECT 1 FROM users WHERE username = ?", [$username])) $errors[] = 'Username sudah dipakai. Pilih yang lain.';
    if (!$errors && db_val("SELECT 1 FROM users WHERE email = ?", [$email]))       $errors[] = 'Email sudah terdaftar. Silakan masuk.';

    if (!$errors) {
        $conn->begin_transaction();
        try {
            $id_user = db_exec("INSERT INTO users (username, email, password_hash, no_hp, role, status) VALUES (?, ?, ?, ?, 'pelanggan', 'aktif')",
                [$username, $email, password_hash($pass, PASSWORD_DEFAULT), $hp]);
            db_exec("INSERT INTO pelanggan (id_user, nama_pelanggan, no_ktp, no_hp, alamat, reputasi) VALUES (?, ?, ?, ?, ?, 5)",
                [$id_user, $nama, $ktp, $hp, $alamat]);
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            $errors[] = 'Pendaftaran gagal disimpan. Coba lagi.';
        }
        if (!$errors) {
            login_user(db_one("SELECT * FROM users WHERE id_user = ?", [$id_user]));
            flash('success', 'Akun berhasil dibuat. Sekarang Anda bisa memesan mobil.');
            $tujuan = $_SESSION['after_login'] ?? '';
            unset($_SESSION['after_login']);
            if ($tujuan && str_starts_with($tujuan, base_url() . '/')) { header('Location: ' . $tujuan); exit; }
            redirect('dashboard.php');
        }
    }
}

$page_title = 'Daftar';
$body_class = 'auth-page';
include __DIR__ . '/includes/header.php';
?>

<div class="auth">
    <div class="auth-side">
        <div class="blob-frame"><img src="<?= url('assets/img/car_orange.jpg') ?>" alt=""></div>
        <h2>Daftar sekali, pesan mobil kapan saja.</h2>
        <p>Data KTP dan nomor HP dipakai untuk mencocokkan identitas saat Anda mengambil mobil di kantor kami.</p>
    </div>
    <div class="auth-main">
        <div class="auth-box wide">
            <h1>Buat akun pelanggan</h1>
            <p>Semua kolom wajib diisi.</p>

            <?php if ($errors): ?>
                <div class="form-errors" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>

            <form method="post" class="form-grid" novalidate>
                <?= csrf_field() ?>
                <p class="form-section-title span-2">Akun</p>
                <div class="field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" value="<?= e(old('username')) ?>" autocomplete="username" required>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required>
                </div>
                <div class="field">
                    <label for="password">Kata sandi</label>
                    <input type="password" id="password" name="password" autocomplete="new-password" minlength="6" required>
                    <span class="hint">Minimal 6 karakter.</span>
                </div>
                <div class="field">
                    <label for="password2">Ulangi kata sandi</label>
                    <input type="password" id="password2" name="password2" autocomplete="new-password" required>
                </div>

                <p class="form-section-title span-2">Data diri</p>
                <div class="field span-2">
                    <label for="nama_pelanggan">Nama lengkap (sesuai KTP)</label>
                    <input type="text" id="nama_pelanggan" name="nama_pelanggan" value="<?= e(old('nama_pelanggan')) ?>" autocomplete="name" required>
                </div>
                <div class="field">
                    <label for="no_ktp">Nomor KTP</label>
                    <input type="text" id="no_ktp" name="no_ktp" value="<?= e(old('no_ktp')) ?>" inputmode="numeric" required>
                </div>
                <div class="field">
                    <label for="no_hp">Nomor HP / WhatsApp</label>
                    <input type="tel" id="no_hp" name="no_hp" value="<?= e(old('no_hp')) ?>" autocomplete="tel" required>
                </div>
                <div class="field span-2">
                    <label for="alamat">Alamat</label>
                    <textarea id="alamat" name="alamat" rows="2" required><?= e(old('alamat')) ?></textarea>
                </div>
                <div class="span-2">
                    <button type="submit" class="btn btn-primary btn-block btn-lg">Buat akun</button>
                </div>
            </form>

            <p class="auth-alt">Sudah punya akun? <a href="<?= url('login.php') ?>">Masuk</a></p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
