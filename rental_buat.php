<?php
require_once __DIR__ . '/includes/init.php';
require_pelanggan();

$id_pel = my_pelanggan_id();
$pel = db_one("SELECT * FROM pelanggan WHERE id_pelanggan = ?", [$id_pel]);

// ---------- Hal yang menghalangi pemesanan ----------
$tunggakan = pelanggan_tunggakan($id_pel);
$reputasi_rendah = (int)$pel['reputasi'] < REPUTASI_MIN_SEWA;
$terblokir = $tunggakan || $reputasi_rendah;

$mulai   = $_POST['mulai']   ?? $_GET['mulai']   ?? date('Y-m-d', strtotime('+1 day'));
$kembali = $_POST['kembali'] ?? $_GET['kembali'] ?? date('Y-m-d', strtotime($mulai . ' +1 day'));
$pilih   = array_map('intval', (array)($_POST['mobil'] ?? (isset($_GET['mobil']) ? [$_GET['mobil']] : [])));
$errors  = [];

// ---------- Simpan pesanan ----------
if (is_post() && !$terblokir) {
    csrf_check();
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($e = validasi_tanggal_sewa($mulai, $kembali)) $errors[] = $e;
    if (!$pilih) $errors[] = 'Pilih minimal satu mobil.';
    if (count($pilih) > 5) $errors[] = 'Maksimal 5 mobil dalam satu pesanan.';
    if (mb_strlen($keterangan) > 255) $errors[] = 'Catatan maksimal 255 karakter.';

    if (!$errors) {
        $conn->begin_transaction();
        try {
            // Kunci baris mobil yang dipilih agar tidak dipesan bersamaan oleh orang lain
            $ph = implode(',', array_fill(0, count($pilih), '?'));
            $mobil = db_all("SELECT * FROM mobil WHERE id_mobil IN ($ph) AND is_active = 1 AND status IN ('Tersedia','Disewa') FOR UPDATE", $pilih);
            if (count($mobil) !== count(array_unique($pilih))) {
                throw new RuntimeException('Ada mobil yang sudah tidak bisa disewa. Muat ulang halaman.');
            }
            $bentrok = mobil_bentrok($pilih, $mulai, $kembali);
            if ($bentrok) {
                $nama = array_map(fn($m) => nama_mobil($m), array_filter($mobil, fn($m) => in_array((int)$m['id_mobil'], $bentrok)));
                throw new RuntimeException('Baru saja dipesan orang lain di tanggal itu: ' . implode(', ', $nama) . '.');
            }

            $durasi = hitung_durasi($mulai, $kembali);
            $id_rental = db_exec(
                "INSERT INTO rental (id_pelanggan, tanggal_mulai, tanggal_estimasi_kembali, status, keterangan) VALUES (?, ?, ?, 'Diproses', ?)",
                [$id_pel, $mulai, $kembali, $keterangan !== '' ? $keterangan : null]
            );
            foreach ($mobil as $m) {
                // trigger trg_update_total_biaya menghitung ulang rental.total_biaya
                db_exec(
                    "INSERT INTO rental_mobil (id_rental, id_mobil, durasi_hari, tarif_harian, subtotal) VALUES (?, ?, ?, ?, ?)",
                    [$id_rental, (int)$m['id_mobil'], $durasi, (float)$m['tarif_per_hari'], $durasi * (float)$m['tarif_per_hari']]
                );
            }
            $conn->commit();
            $r = rental_get($id_rental);
            flash('success', 'Pesanan ' . kode_rental($id_rental) . ' dibuat. Bayar DP minimal ' . rupiah($r['dp_minimal']) . ' agar mobil bisa diserahkan.');
            redirect('rental_detail.php?id=' . $id_rental);
        } catch (RuntimeException $ex) {
            $conn->rollback();
            $errors[] = $ex->getMessage();
        }
    }
}

// ---------- Data untuk tampilan ----------
$error_tanggal = validasi_tanggal_sewa($mulai, $kembali);
$durasi = $error_tanggal ? 0 : hitung_durasi($mulai, $kembali);
$tersedia = [];
$jml_terpakai = 0;
if (!$error_tanggal && !$terblokir) {
    $semua = mobil_aktif('', [], 'm.tarif_per_hari ASC');
    $bentrok = mobil_bentrok(array_column($semua, 'id_mobil'), $mulai, $kembali);
    foreach ($semua as $m) {
        if (in_array((int)$m['id_mobil'], $bentrok, true)) $jml_terpakai++;
        else $tersedia[] = $m;
    }
}

$page_title = 'Sewa mobil';
$nav_active = 'sewa';
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <div class="page-head">
            <div>
                <h1>Sewa mobil</h1>
                <p>Pilih tanggal, lalu centang mobil yang ingin disewa. Satu pesanan boleh lebih dari satu mobil.</p>
            </div>
        </div>

        <?php if ($terblokir): ?>
            <div class="panel panel-body">
                <?php if ($tunggakan): ?>
                    <div class="callout callout-danger"><?= icon('alert-circle') ?>
                        <div>
                            <strong>Lunasi tagihan sebelumnya dulu</strong>
                            Anda masih punya tagihan sebesar <?= rupiah(array_sum(array_column($tunggakan, 'sisa'))) ?>
                            dari <?= count($tunggakan) ?> penyewaan yang sudah selesai.
                            <div class="btn-row">
                                <?php foreach ($tunggakan as $t): ?>
                                    <a class="btn btn-sm btn-primary" href="<?= url('rental_detail.php?id=' . $t['id_rental']) ?>">Lihat <?= kode_rental($t['id_rental']) ?></a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="callout callout-danger"><?= icon('shield') ?>
                        <div><strong>Pemesanan online belum bisa dilakukan</strong>
                            Reputasi akun Anda <?= (int)$pel['reputasi'] ?>/<?= REPUTASI_MAKS ?>. Silakan hubungi admin di <?= e(APP_TELEPON) ?>.</div>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>

            <form method="get" class="panel panel-body toolbar" style="margin-bottom:24px">
                <div class="field">
                    <label for="s-mulai">Tanggal ambil</label>
                    <input type="date" id="s-mulai" name="mulai" value="<?= e($mulai) ?>" min="<?= date('Y-m-d') ?>" data-date-start="s-kembali" required>
                </div>
                <div class="field">
                    <label for="s-kembali">Tanggal kembali</label>
                    <input type="date" id="s-kembali" name="kembali" value="<?= e($kembali) ?>" required>
                </div>
                <?php foreach ($pilih as $p): ?><input type="hidden" name="mobil" value="<?= $p ?>"><?php endforeach; ?>
                <button type="submit" class="btn btn-secondary"><?= icon('search') ?>Cek mobil kosong</button>
                <?php if (!$error_tanggal): ?>
                    <span class="muted small" style="align-self:center"><?= $durasi ?> hari sewa, <?= count($tersedia) ?> mobil kosong</span>
                <?php endif; ?>
            </form>

            <?php if ($errors): ?>
                <div class="form-errors" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>

            <?php if ($error_tanggal): ?>
                <div class="callout callout-warning"><?= icon('calendar') ?><div><?= e($error_tanggal) ?></div></div>
            <?php elseif (!$tersedia): ?>
                <div class="panel"><?= empty_state('Semua mobil terpakai di tanggal ini', 'Coba geser tanggal ambil atau kembali.', '', 'calendar') ?></div>
            <?php else: ?>
                <form method="post" id="form-sewa" data-durasi="<?= $durasi ?>" data-dp="<?= DP_PERSEN ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="mulai" value="<?= e($mulai) ?>">
                    <input type="hidden" name="kembali" value="<?= e($kembali) ?>">

                    <div class="layout-main-side">
                        <div>
                            <div class="car-grid">
                                <?php foreach ($tersedia as $m): $id = (int)$m['id_mobil']; ?>
                                    <label class="car-card pick-card">
                                        <input type="checkbox" name="mobil[]" value="<?= $id ?>" <?= in_array($id, $pilih, true) ? 'checked' : '' ?>
                                               data-tarif="<?= (float)$m['tarif_per_hari'] ?>" data-nama="<?= e(nama_mobil($m)) ?>">
                                        <span class="pick-mark"><?= icon('check') ?></span>
                                        <span class="car-photo"><img src="<?= foto_mobil($m) ?>" alt="" loading="lazy"><?= plat($m['plat_nomor'], 'sm') ?></span>
                                        <span class="car-body">
                                            <span class="car-title"><?= e(nama_mobil($m)) ?></span>
                                            <span class="car-specs">
                                                <span><?= icon('gearbox') ?><?= e($m['transmisi'] ?: '–') ?></span>
                                                <span><?= icon('seat') ?><?= (int)$m['jumlah_kursi'] ?> kursi</span>
                                                <span><?= icon('calendar') ?><?= e($m['tahun']) ?></span>
                                            </span>
                                            <span class="car-foot">
                                                <span class="price"><?= rupiah($m['tarif_per_hari']) ?><small>/hari</small></span>
                                                <span class="muted small"><?= rupiah($m['tarif_per_hari'] * $durasi) ?> total</span>
                                            </span>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($jml_terpakai): ?>
                                <p class="muted small" style="margin-top:16px"><?= $jml_terpakai ?> mobil lain sudah dipesan di tanggal ini dan tidak ditampilkan.</p>
                            <?php endif; ?>
                        </div>

                        <aside class="panel sticky">
                            <div class="panel-head"><h2>Ringkasan pesanan</h2></div>
                            <div class="panel-body">
                                <dl class="kv" style="margin-bottom:14px">
                                    <dt>Ambil</dt><dd><?= e(tgl($mulai, true)) ?></dd>
                                    <dt>Kembali</dt><dd><?= e(tgl($kembali, true)) ?></dd>
                                    <dt>Durasi</dt><dd><?= $durasi ?> hari</dd>
                                </dl>
                                <p id="ringkasan-kosong" class="muted small">Belum ada mobil dipilih.</p>
                                <ul class="summary-list" id="ringkasan-list"></ul>
                                <div class="summary-total"><span class="strong">Total sewa</span><span class="price" id="ringkasan-total">Rp0</span></div>
                                <p class="muted small" style="margin:4px 0 16px">DP minimal <?= DP_PERSEN ?>%: <b id="ringkasan-dp">Rp0</b></p>

                                <div class="field" style="margin-bottom:16px">
                                    <label for="keterangan">Catatan untuk admin <span class="muted">(opsional)</span></label>
                                    <textarea id="keterangan" name="keterangan" rows="2" maxlength="255" placeholder="Mis. ambil sekitar jam 08.00"><?= e(old('keterangan')) ?></textarea>
                                </div>
                                <button type="submit" id="btn-pesan" class="btn btn-primary btn-block btn-lg">Buat pesanan</button>
                                <p class="muted small" style="margin:10px 0 0">Setelah pesanan dibuat, Anda bisa langsung membayar DP. Pesanan bisa dibatalkan selama belum ada pembayaran.</p>
                            </div>
                        </aside>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
