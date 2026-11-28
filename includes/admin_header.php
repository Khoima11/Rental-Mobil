<?php
/**
 * Layout panel admin (bagian atas) dengan sidebar.
 * Variabel: $page_title, $nav_active ('dashboard'|'rental'|'pembayaran'|'mobil'|'pelanggan'|'laporan')
 */
$page_title = $page_title ?? 'Panel admin';
$nav_active = $nav_active ?? '';

$jml_diproses = (int)db_val("SELECT COUNT(*) FROM rental WHERE status = 'Diproses'");
$jml_verif    = (int)db_val("SELECT COUNT(*) FROM pembayaran WHERE status_verifikasi = 'Menunggu'");

$side = [
    ['dashboard',  'admin/index.php',          'Ringkasan',            'home',    0],
    ['rental',     'admin/rental_list.php',    'Penyewaan',            'calendar', $jml_diproses],
    ['pembayaran', 'admin/pembayaran_list.php','Verifikasi pembayaran','wallet',  $jml_verif],
    ['mobil',      'admin/mobil_list.php',     'Armada',               'car',     0],
    ['pelanggan',  'admin/pelanggan_list.php', 'Pelanggan',            'users',   0],
    ['laporan',    'admin/laporan.php',        'Laporan',              'chart',   0],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title) ?> · Admin <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Nunito:wght@500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= url('assets/css/app.css') ?>?v=3">
    <link rel="icon" href="<?= url('assets/img/favicon.svg') ?>" type="image/svg+xml">
</head>
<body class="admin">
<a class="skip-link" href="#konten">Lewati ke konten</a>

<div class="admin-shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand brand-light" href="<?= url('admin/index.php') ?>">
            <span class="brand-plate">RM</span><span class="brand-name">Admin</span>
        </a>
        <nav class="side-nav" aria-label="Menu admin">
            <?php foreach ($side as [$key, $href, $label, $ic, $count]): ?>
                <a href="<?= url($href) ?>" class="<?= $nav_active === $key ? 'is-active' : '' ?>"
                   <?= $nav_active === $key ? 'aria-current="page"' : '' ?>>
                    <?= icon($ic) ?><span><?= e($label) ?></span>
                    <?php if ($count > 0): ?><span class="side-count" title="Perlu tindakan"><?= $count ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="side-foot">
            <a href="<?= url('index.php') ?>" target="_blank"><?= icon('external') ?><span>Lihat situs</span></a>
            <form method="post" action="<?= url('logout.php') ?>">
                <?= csrf_field() ?>
                <button type="submit"><?= icon('logout') ?><span>Keluar (<?= e(current_user()['username']) ?>)</span></button>
            </form>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <button class="nav-toggle side-toggle" type="button" aria-controls="sidebar" aria-expanded="false">
                <?= icon('menu') ?><span class="sr-only">Menu</span>
            </button>
            <span class="admin-date"><?= e(tgl(date('Y-m-d'), true)) ?></span>
        </header>
        <?= flash_render() ?>
        <main id="konten" class="admin-content">
