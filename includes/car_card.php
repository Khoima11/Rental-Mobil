<?php
/**
 * Kartu mobil untuk katalog.
 * Variabel: $m (baris mobil), $q_tanggal (query string tanggal, opsional), $tidak_tersedia (bool, opsional)
 */
$q_tanggal = $q_tanggal ?? '';
$tidak_tersedia = $tidak_tersedia ?? false;
$link_detail = url('mobil_detail.php?id=' . (int)$m['id_mobil'] . $q_tanggal);
?>
<article class="car-card <?= $tidak_tersedia ? 'is-unavailable' : '' ?>">
    <a class="car-photo" href="<?= $link_detail ?>" tabindex="-1" aria-hidden="true">
        <img src="<?= foto_mobil($m) ?>" alt="" loading="lazy">
        <?= plat($m['plat_nomor'], 'sm') ?>
    </a>
    <div class="car-body">
        <h3 class="car-title"><a href="<?= $link_detail ?>"><?= e(nama_mobil($m)) ?></a></h3>
        <ul class="car-specs">
            <li><?= icon('gearbox') ?><?= e($m['transmisi'] ?: '–') ?></li>
            <li><?= icon('seat') ?><?= (int)$m['jumlah_kursi'] ?> kursi</li>
            <li><?= icon('calendar') ?><?= e($m['tahun']) ?></li>
        </ul>
        <div class="car-foot">
            <div>
                <div class="price"><?= rupiah($m['tarif_per_hari']) ?><small>/hari</small></div>
                <?php if ($tidak_tersedia): ?><div class="unavail-note">Sudah dipesan di tanggal ini</div><?php endif; ?>
            </div>
            <?php if (!$tidak_tersedia): ?>
                <a class="btn btn-primary btn-sm" href="<?= url('rental_buat.php?mobil=' . (int)$m['id_mobil'] . $q_tanggal) ?>">Sewa</a>
            <?php endif; ?>
        </div>
    </div>
</article>
