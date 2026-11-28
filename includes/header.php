<?php
/**
 * Layout halaman publik & pelanggan (bagian atas).
 * Variabel opsional sebelum include:
 *   $page_title  judul tab
 *   $nav_active  'beranda' | 'armada' | 'dashboard' | 'sewa' | 'riwayat' | 'pembayaran' | 'profil'
 *   $body_class  kelas tambahan untuk <body>
 */
$page_title = $page_title ?? APP_NAME;
$nav_active = $nav_active ?? '';
$u = current_user();

$menu = [['beranda', 'index.php', 'Beranda'], ['armada', 'mobil_list.php', 'Armada']];
if (is_pelanggan()) {
    $menu[] = ['dashboard', 'dashboard.php', 'Dashboard'];
    $menu[] = ['riwayat', 'rental_list.php', 'Penyewaan'];
    $menu[] = ['pembayaran', 'pembayaran_list.php', 'Pembayaran'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title) ?> · <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Nunito:wght@500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= url('assets/css/app.css') ?>?v=3">
    <link rel="icon" href="<?= url('assets/img/favicon.svg') ?>" type="image/svg+xml">
</head>
<body class="<?= e(($body_class ?? '') . (!is_admin() ? ' has-bottom-nav' : '')) ?>">
<a class="skip-link" href="#konten">Lewati ke konten</a>

<header class="topbar">
    <div class="wrap topbar-inner">
        <a class="brand" href="<?= url('index.php') ?>" aria-label="<?= e(APP_NAME) ?> beranda">
            <span class="brand-plate">RM</span>
            <span class="brand-name"><?= e(APP_NAME) ?></span>
        </a>

        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="nav-utama">
            <?= icon('menu') ?><span class="sr-only">Menu</span>
        </button>

        <nav class="nav" id="nav-utama">
            <ul class="nav-links">
                <?php foreach ($menu as [$key, $href, $label]): ?>
                    <li><a href="<?= url($href) ?>" class="<?= $nav_active === $key ? 'is-active' : '' ?>"
                           <?= $nav_active === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a></li>
                <?php endforeach; ?>
            </ul>

            <div class="nav-actions">
                <?php if (!$u): ?>
                    <a href="<?= url('login.php') ?>" class="btn btn-ghost btn-sm">Masuk</a>
                    <a href="<?= url('register.php') ?>" class="btn btn-primary btn-sm">Daftar</a>
                <?php else: ?>
                    <?php if (is_pelanggan()): ?>
                        <a href="<?= url('rental_buat.php') ?>" class="btn btn-primary btn-sm"><?= icon('plus') ?>Sewa mobil</a>
                    <?php else: ?>
                        <a href="<?= url('admin/index.php') ?>" class="btn btn-primary btn-sm"><?= icon('grid') ?>Panel admin</a>
                    <?php endif; ?>
                    <div class="dropdown">
                        <button type="button" class="user-chip" data-dropdown aria-expanded="false">
                            <span class="avatar"><?= e(mb_strtoupper(mb_substr($u['nama'] ?? $u['username'], 0, 1))) ?></span>
                            <span class="user-chip-name"><?= e($u['nama'] ?? $u['username']) ?></span>
                            <?= icon('chevron-down') ?>
                        </button>
                        <div class="dropdown-menu">
                            <?php if (is_pelanggan()): ?>
                                <a href="<?= url('profil.php') ?>"><?= icon('user') ?>Profil & kata sandi</a>
                            <?php endif; ?>
                            <form method="post" action="<?= url('logout.php') ?>">
                                <?= csrf_field() ?>
                                <button type="submit"><?= icon('logout') ?>Keluar</button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </nav>
    </div>
</header>
<div class="drip-top" aria-hidden="true"></div>

<?php if (!is_admin()): ?>
<nav class="bottom-nav" aria-label="Navigasi cepat">
    <a href="<?= url('index.php') ?>" class="<?= $nav_active === 'beranda' ? 'is-active' : '' ?>"><?= icon('home') ?>Beranda</a>
    <a href="<?= url('mobil_list.php') ?>" class="<?= $nav_active === 'armada' ? 'is-active' : '' ?>"><?= icon('car') ?>Armada</a>
    <?php if (is_pelanggan()): ?>
        <a href="<?= url('rental_buat.php') ?>" class="fab" aria-label="Sewa mobil"><?= icon('plus') ?></a>
        <a href="<?= url('rental_list.php') ?>" class="<?= in_array($nav_active, ['riwayat', 'dashboard'], true) ? 'is-active' : '' ?>"><?= icon('calendar') ?>Sewa saya</a>
        <a href="<?= url('profil.php') ?>" class="<?= $nav_active === 'profil' ? 'is-active' : '' ?>"><?= icon('user') ?>Profil</a>
    <?php else: ?>
        <a href="<?= url('login.php') ?>" class="fab" aria-label="Masuk untuk menyewa"><?= icon('plus') ?></a>
        <a href="<?= url('login.php') ?>"><?= icon('user') ?>Masuk</a>
        <a href="<?= url('register.php') ?>"><?= icon('id-card') ?>Daftar</a>
    <?php endif; ?>
</nav>
<?php endif; ?>

<?= flash_render() ?>

<main id="konten">
