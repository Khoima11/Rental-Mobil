<?php
require_once __DIR__ . '/includes/init.php';

$jumlah_armada = (int)db_val("SELECT COUNT(*) FROM mobil WHERE is_active = 1 AND status IN ('Tersedia','Disewa')");
$tarif_min     = (float)db_val("SELECT MIN(tarif_per_hari) FROM mobil WHERE is_active = 1 AND status IN ('Tersedia','Disewa')");
$pilihan       = mobil_aktif("AND m.status = 'Tersedia'", [], 'm.tarif_per_hari ASC LIMIT 6');

$besok = date('Y-m-d', strtotime('+1 day'));
$lusa  = date('Y-m-d', strtotime('+2 day'));

$page_title = 'Sewa mobil harian di ' . APP_KOTA;
$nav_active = 'beranda';
$body_class = 'home';
include __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <div class="wrap hero-grid">
        <div>
            <h1>Sewa mobil harian di <span class="hl"><?= e(APP_KOTA) ?></span>, siap jalan besok pagi.</h1>
            <p class="hero-lead">Pilih tanggal, cek mobil yang kosong, lalu pesan dengan DP <?= DP_PERSEN ?>%.
                Mobil diambil di kantor kami dan sisa pembayaran dilunasi saat dikembalikan.</p>

            <form class="booking-bar" method="get" action="<?= url('mobil_list.php') ?>">
                <div class="field">
                    <label for="b-mulai">Tanggal ambil</label>
                    <input type="date" id="b-mulai" name="mulai" value="<?= $besok ?>" min="<?= date('Y-m-d') ?>" data-date-start="b-kembali" required>
                </div>
                <div class="field">
                    <label for="b-kembali">Tanggal kembali</label>
                    <input type="date" id="b-kembali" name="kembali" value="<?= $lusa ?>" required>
                </div>
                <button class="btn btn-dark" type="submit"><?= icon('search') ?>Cek mobil kosong</button>
            </form>

            <ul class="hero-facts">
                <li><b><?= $jumlah_armada ?> mobil</b><span>siap disewa</span></li>
                <li><b><?= rupiah($tarif_min) ?></b><span>tarif harian termurah</span></li>
                <li><b>DP <?= DP_PERSEN ?>%</b><span>untuk mengunci pesanan</span></li>
            </ul>
        </div>
        <div class="hero-photo">
            <div class="blob-frame"><img src="<?= url('assets/img/hero.jpg') ?>" alt="Mobil sedan abu-abu terparkir di jalan"></div>
            <div class="sticker"><span><small>mulai</small><b><?= e(number_format($tarif_min / 1000, 0, ',', '.')) ?>rb</b><small>per hari</small></span></div>
            <?= plat('BG 2026 RM', 'lg') ?>
        </div>
    </div>
</section>
<div class="hero-drip" aria-hidden="true"></div>

<section class="section">
    <div class="wrap">
        <div class="section-head">
            <div>
                <h2>Mobil yang kosong hari ini</h2>
                <p>Diurutkan dari tarif termurah. Tarif dihitung per mobil per hari.</p>
            </div>
            <a class="btn btn-secondary" href="<?= url('mobil_list.php') ?>">Lihat semua armada</a>
        </div>
        <?php if ($pilihan): ?>
            <div class="car-grid">
                <?php foreach ($pilihan as $m): include __DIR__ . '/includes/car_card.php'; endforeach; ?>
            </div>
        <?php else: ?>
            <div class="panel"><?= empty_state('Semua mobil sedang disewa', 'Coba pilih tanggal lain lewat pencarian di atas.') ?></div>
        <?php endif; ?>
    </div>
</section>

<section class="section" style="padding-top:0">
    <div class="wrap">
        <div class="section-head">
            <div>
                <h2>Cara menyewa</h2>
                <p>Empat langkah dari pesan sampai kunci kembali ke kami.</p>
            </div>
        </div>
        <ol class="road">
            <li>
                <h3>Pesan online</h3>
                <p>Pilih tanggal dan satu atau beberapa mobil. Sistem hanya menampilkan mobil yang kosong di tanggal itu.</p>
            </li>
            <li>
                <h3>Bayar DP <?= DP_PERSEN ?>%</h3>
                <p>Transfer atau bayar tunai, lalu unggah bukti. Admin memverifikasi dan pesanan Anda terkunci.</p>
            </li>
            <li>
                <h3>Ambil mobil</h3>
                <p>Datang di tanggal ambil membawa KTP dan SIM A. Kondisi mobil dicatat bersama petugas.</p>
            </li>
            <li>
                <h3>Kembalikan & lunasi</h3>
                <p>Kembalikan tepat waktu, lunasi sisa tagihan, dan unduh invoice dari akun Anda.</p>
            </li>
        </ol>
    </div>
</section>

<section class="dark-section">
    <div class="wrap">
        <div class="section-head"><div><h2>Ketentuan singkat</h2></div></div>
        <div class="terms">
            <div>
                <span class="big"><?= DP_PERSEN ?>%</span>
                <p>Uang muka minimal dari biaya sewa. Mobil baru diserahkan setelah DP diterima.</p>
            </div>
            <div>
                <span class="big"><?= DENDA_PERSEN_PER_HARI ?>%</span>
                <p>Denda telat per hari per mobil, dihitung dari tarif harian mobil tersebut.</p>
            </div>
            <div>
                <span class="big"><?= MAKS_HARI_SEWA ?> hari</span>
                <p>Durasi terpanjang untuk satu pemesanan. Butuh lebih lama? Hubungi <?= e(APP_TELEPON) ?>.</p>
            </div>
        </div>
    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
