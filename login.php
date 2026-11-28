<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) redirect(is_admin() ? 'admin/index.php' : 'dashboard.php');

$error = null;
if (is_post()) {
    csrf_check();
    $input = trim($_POST['user'] ?? '');
    $pass  = $_POST['password'] ?? '';

    $user = $input !== '' ? db_one("SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1", [$input, $input]) : null;

    if ($input === '' || $pass === '') {
        $error = 'Isi username/email dan kata sandi.';
    } elseif (!$user || !password_verify($pass, $user['password_hash'])) {
        $error = 'Username/email atau kata sandi salah.';
    } elseif ($user['status'] === 'banned') {
        $error = 'Akun ini diblokir. Hubungi admin di ' . APP_TELEPON . '.';
    } elseif ($user['status'] !== 'aktif') {
        $error = 'Akun ini sedang tidak aktif. Hubungi admin di ' . APP_TELEPON . '.';
    } elseif ($user['role'] === 'pelanggan' && !db_val("SELECT 1 FROM pelanggan WHERE id_user = ?", [(int)$user['id_user']])) {
        $error = 'Data pelanggan untuk akun ini belum ada. Hubungi admin.';
    } else {
        login_user($user);
        $tujuan = $_SESSION['after_login'] ?? '';
        unset($_SESSION['after_login']);
        flash('success', 'Selamat datang, ' . $_SESSION['user']['nama'] . '.');
        if ($tujuan && str_starts_with($tujuan, base_url() . '/')) {
            header('Location: ' . $tujuan);
            exit;
        }
        redirect($user['role'] === 'admin' ? 'admin/index.php' : 'dashboard.php');
    }
}

$page_title = 'Masuk';
$body_class = 'auth-page';
include __DIR__ . '/includes/header.php';
?>

<div class="auth">
    <div class="auth-side">
        <div class="blob-frame"><img src="<?= url('assets/img/car_blue.jpg') ?>" alt=""></div>
        <h2>Pesanan, pembayaran, dan invoice Anda ada di satu tempat.</h2>
        <p>Masuk untuk memesan mobil, mengunggah bukti bayar, dan memantau status penyewaan.</p>
    </div>
    <div class="auth-main">
        <div class="auth-box">
            <h1>Halo lagi!</h1>
            <p>Senang melihat Anda kembali. Masuk dengan username atau email dan kata sandi.</p>

            <?php if ($error): ?><div class="form-errors" role="alert"><?= e($error) ?></div><?php endif; ?>

            <form method="post" class="stack" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <label for="user">Username atau email</label>
                    <input type="text" id="user" name="user" value="<?= e(old('user')) ?>" autocomplete="username" required autofocus>
                </div>
                <div class="field">
                    <label for="password">Kata sandi</label>
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Masuk</button>
            </form>

            <div class="auth-or">atau</div>
            <div class="grid" style="gap:10px">
                <a class="btn btn-dark btn-block" href="<?= url('register.php') ?>">Buat akun pelanggan</a>
                <a class="btn btn-secondary btn-block" href="<?= url('mobil_list.php') ?>">Lihat armada tanpa masuk</a>
            </div>
            <p class="auth-alt" style="margin-top:4px">Lupa kata sandi? Hubungi admin di <?= e(APP_TELEPON) ?>.</p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
