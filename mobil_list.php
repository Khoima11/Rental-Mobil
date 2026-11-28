<?php
require_once __DIR__ . '/includes/init.php';

$cari      = trim($_GET['q'] ?? '');
$merk      = trim($_GET['merk'] ?? '');
$transmisi = $_GET['transmisi'] ?? '';
$kursi     = $_GET['kursi'] ?? '';
$urut      = $_GET['urut'] ?? 'murah';
$mulai     = $_GET['mulai'] ?? '';
$kembali   = $_GET['kembali'] ?? '';

$where = '';
$params = [];
if ($cari !== '') {
    $where .= " AND (m.merk LIKE ? OR m.model LIKE ? OR m.warna LIKE ?)";
    array_push($params, "%$cari%", "%$cari%", "%$cari%");
}
if ($merk !== '') {
    $where .= " AND m.merk = ?";
    $params[] = $merk;
}
if (in_array($transmisi, ['Manual', 'Otomatis'], true)) {
    $where .= " AND m.transmisi = ?";
    $params[] = $transmisi;
}
if ($kursi === '5') { $where .= " AND m.jumlah_kursi <= 5"; }
if ($kursi === '7') { $where .= " AND m.jumlah_kursi >= 6"; }

$order = ['murah' => 'm.tarif_per_hari ASC', 'mahal' => 'm.tarif_per_hari DESC', 'baru' => 'm.tahun DESC, m.merk'][$urut] ?? 'm.tarif_per_hari ASC';
$mobil = mobil_aktif($where, $params, $order);

// Cek ketersediaan berdasarkan tanggal (jika diisi)
$pakai_tanggal = false;
$error_tanggal = null;
$bentrok = [];
if ($mulai !== '' || $kembali !== '') {
    $error_tanggal = validasi_tanggal_sewa($mulai, $kembali);
    if (!$error_tanggal) {
        $pakai_tanggal = true;
        $bentrok = mobil_bentrok(array_column($mobil, 'id_mobil'), $mulai, $kembali);
        // mobil yang kosong ditampilkan lebih dulu
        usort($mobil, fn($a, $b) => in_array((int)$a['id_mobil'], $bentrok) <=> in_array((int)$b['id_mobil'], $bentrok));
    }
}
// Daftar merk untuk filter lingkaran (pakai foto salah satu mobilnya)
$merk_list = [];
foreach (mobil_aktif() as $mm) {
    if (!isset($merk_list[$mm['merk']]) || (!empty($mm['foto']) && empty($merk_list[$mm['merk']]['foto']))) $merk_list[$mm['merk']] = $mm;
}
ksort($merk_list);
/** URL katalog dengan parameter sekarang, ditimpa $ubah */
$link = function (array $ubah) {
    $q = array_merge($_GET, $ubah);
    return url('mobil_list.php' . (($q = http_build_query(array_filter($q, fn($v) => $v !== '' && $v !== null))) ? '?' . $q : ''));
};

$q_tanggal = $pakai_tanggal ? '&mulai=' . urlencode($mulai) . '&kembali=' . urlencode($kembali) : '';
$jml_kosong = count($mobil) - count($bentrok);

$page_title = 'Armada';
$nav_active = 'armada';
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <div class="page-head">
            <div>
                <h1>Armada</h1>
                <?php if ($pakai_tanggal): ?>
                    <p><?= $jml_kosong ?> mobil kosong untuk <?= e(tgl($mulai)) ?> – <?= e(tgl($kembali)) ?>
                        (<?= hitung_durasi($mulai, $kembali) ?> hari).</p>
                <?php else: ?>
                    <p>Isi tanggal sewa untuk melihat mobil mana yang kosong.</p>
                <?php endif; ?>
            </div>
        </div>

        <form class="panel panel-body toolbar" method="get" style="margin-bottom:24px">
            <div class="field">
                <label for="f-mulai">Tanggal ambil</label>
                <input type="date" id="f-mulai" name="mulai" value="<?= e($mulai) ?>" min="<?= date('Y-m-d') ?>" data-date-start="f-kembali">
            </div>
            <div class="field">
                <label for="f-kembali">Tanggal kembali</label>
                <input type="date" id="f-kembali" name="kembali" value="<?= e($kembali) ?>">
            </div>
            <div class="field grow">
                <label for="f-q">Cari</label>
                <input type="search" id="f-q" name="q" value="<?= e($cari) ?>" placeholder="Merk, model, atau warna">
            </div>
            <div class="field">
                <label for="f-urut">Urutkan</label>
                <select id="f-urut" name="urut">
                    <option value="murah" <?= $urut === 'murah' ? 'selected' : '' ?>>Tarif termurah</option>
                    <option value="mahal" <?= $urut === 'mahal' ? 'selected' : '' ?>>Tarif termahal</option>
                    <option value="baru" <?= $urut === 'baru' ? 'selected' : '' ?>>Tahun terbaru</option>
                </select>
            </div>
            <?php foreach (['merk' => $merk, 'transmisi' => $transmisi, 'kursi' => $kursi] as $k => $v): if ($v !== ''): ?>
                <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
            <?php endif; endforeach; ?>
            <button class="btn btn-primary" type="submit"><?= icon('search') ?>Tampilkan</button>
            <?php if ($_GET): ?><a class="btn btn-ghost" href="<?= url('mobil_list.php') ?>">Reset</a><?php endif; ?>
        </form>

        <div class="circles" aria-label="Filter merk">
            <a class="circle-item <?= $merk === '' ? 'is-active' : '' ?>" href="<?= $link(['merk' => '']) ?>">
                <span class="circle"><?= icon('grid') ?></span><span>Semua</span></a>
            <?php foreach ($merk_list as $nm => $mm): ?>
                <a class="circle-item <?= $merk === $nm ? 'is-active' : '' ?>" href="<?= $link(['merk' => $nm]) ?>">
                    <span class="circle" style="background-image:url('<?= foto_mobil($mm) ?>')"></span><span><?= e($nm) ?></span></a>
            <?php endforeach; ?>
        </div>

        <div class="btn-row" style="margin-bottom:24px;gap:18px">
            <div class="chips" aria-label="Transmisi">
                <?php foreach (['' => 'Semua transmisi', 'Manual' => 'Manual', 'Otomatis' => 'Otomatis'] as $k => $l): ?>
                    <a class="chip <?= $transmisi === $k ? 'is-active' : '' ?>" href="<?= $link(['transmisi' => $k]) ?>"><?= $l ?></a>
                <?php endforeach; ?>
            </div>
            <div class="chips" aria-label="Jumlah kursi">
                <?php foreach (['' => 'Semua kursi', '5' => 'Sampai 5 kursi', '7' => '6 kursi atau lebih'] as $k => $l): ?>
                    <a class="chip <?= $kursi === (string)$k ? 'is-active' : '' ?>" href="<?= $link(['kursi' => $k]) ?>"><?= $l ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($error_tanggal): ?>
            <div class="callout callout-warning" style="margin-bottom:20px"><?= icon('alert-triangle') ?><div><?= e($error_tanggal) ?></div></div>
        <?php endif; ?>

        <?php if ($mobil): ?>
            <div class="car-grid">
                <?php foreach ($mobil as $m):
                    $tidak_tersedia = in_array((int)$m['id_mobil'], $bentrok, true);
                    include __DIR__ . '/includes/car_card.php';
                endforeach; ?>
            </div>
        <?php else: ?>
            <div class="panel"><?= empty_state('Tidak ada mobil yang cocok', 'Coba kurangi filter atau ubah kata pencarian.',
                '<a class="btn btn-secondary" href="' . url('mobil_list.php') . '">Hapus semua filter</a>', 'search') ?></div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
