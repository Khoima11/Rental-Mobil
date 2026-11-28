<?php
require_once __DIR__ . '/includes/init.php';
require_pelanggan();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$r = rental_get($id);
if (!$r || (int)$r['id_pelanggan'] !== my_pelanggan_id()) {
    flash('error', 'Penyewaan tidak ditemukan.');
    redirect('rental_list.php');
}
if ($r['status'] === 'Dibatalkan') {
    flash('error', 'Pesanan yang dibatalkan tidak bisa dibayar.');
    redirect('rental_detail.php?id=' . $id);
}
if ($r['bisa_dibayar'] <= 0) {
    flash('info', $r['menunggu'] > 0 ? 'Pembayaran Anda sedang diverifikasi admin.' : 'Tagihan ini sudah lunas.');
    redirect('rental_detail.php?id=' . $id);
}

// Nominal minimal: sisa DP jika DP belum terpenuhi saat pesanan masih diproses
$kurang_dp = max(0, $r['dp_minimal'] - $r['terbayar'] - $r['menunggu']);
$minimal = ($r['status'] === 'Diproses' && $kurang_dp > 0) ? min($kurang_dp, $r['bisa_dibayar']) : min(10000, $r['bisa_dibayar']);

$errors = [];
if (is_post()) {
    csrf_check();
    $jumlah = (float)preg_replace('/[^\d]/', '', $_POST['jumlah_bayar'] ?? '');
    $metode = $_POST['metode_pembayaran'] ?? '';

    if (!in_array($metode, ['Transfer', 'E-Wallet'], true)) $errors[] = 'Pilih metode pembayaran.';
    if ($jumlah < $minimal) $errors[] = 'Nominal minimal ' . rupiah($minimal) . '.';
    if ($jumlah > $r['bisa_dibayar']) $errors[] = 'Nominal melebihi sisa tagihan (' . rupiah($r['bisa_dibayar']) . ').';
    if (($_FILES['bukti']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) $errors[] = 'Unggah foto atau PDF bukti transfer.';

    $bukti = null;
    if (!$errors) {
        [$bukti, $err] = simpan_upload($_FILES['bukti'], 'uploads/bukti', 'bukti_' . $id, true);
        if ($err) $errors[] = $err;
    }

    if (!$errors) {
        $status_bayar = ($r['terbayar'] + $r['menunggu'] + $jumlah >= $r['total_tagihan']) ? 'Lunas' : 'DP';
        $id_bayar = db_exec(
            "INSERT INTO pembayaran (id_rental, jumlah_bayar, metode_pembayaran, status_pembayaran, status_verifikasi, dicatat_oleh, bukti_pembayaran)
             VALUES (?, ?, ?, ?, 'Menunggu', 'pelanggan', ?)",
            [$id, $jumlah, $metode, $status_bayar, $bukti]
        );
        flash('success', 'Pembayaran ' . kode_bayar($id_bayar) . ' sebesar ' . rupiah($jumlah) . ' terkirim dan menunggu verifikasi admin.');
        redirect('rental_detail.php?id=' . $id);
    }
}

$page_title = 'Bayar ' . kode_rental($id);
$nav_active = 'pembayaran';
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <a class="back-link" href="<?= url('rental_detail.php?id=' . $id) ?>"><?= icon('arrow-left') ?><?= kode_rental($id) ?></a>
        <div class="page-head">
            <div><h1>Bayar penyewaan</h1>
                <p>Transfer ke rekening di bawah, lalu unggah buktinya. Admin akan memverifikasi pembayaran Anda.</p></div>
        </div>

        <div class="layout-main-side">
            <form method="post" enctype="multipart/form-data" class="panel" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <div class="panel-body stack">
                    <?php if ($errors): ?>
                        <div class="form-errors" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
                    <?php endif; ?>

                    <div class="callout callout-info"><?= icon('wallet') ?>
                        <div><strong><?= e(REKENING_BANK) ?> <?= e(REKENING_NO) ?></strong>a.n. <?= e(REKENING_NAMA) ?></div>
                    </div>

                    <div class="field">
                        <label for="jumlah_bayar">Nominal yang dibayar</label>
                        <div class="input-group">
                            <span class="prefix">Rp</span>
                            <input type="number" id="jumlah_bayar" name="jumlah_bayar" min="<?= (int)$minimal ?>" max="<?= (int)$r['bisa_dibayar'] ?>" step="1000"
                                   value="<?= e(old('jumlah_bayar', (int)$r['bisa_dibayar'])) ?>" inputmode="numeric" required>
                        </div>
                        <div class="btn-row" style="margin-top:4px">
                            <?php if ($r['status'] === 'Diproses' && $kurang_dp > 0 && $kurang_dp < $r['bisa_dibayar']): ?>
                                <button type="button" class="btn btn-secondary btn-sm" data-amount="<?= (int)$kurang_dp ?>">DP <?= DP_PERSEN ?>% (<?= rupiah($kurang_dp) ?>)</button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-secondary btn-sm" data-amount="<?= (int)$r['bisa_dibayar'] ?>">Lunasi (<?= rupiah($r['bisa_dibayar']) ?>)</button>
                        </div>
                        <span class="hint">Minimal <?= rupiah($minimal) ?>, maksimal <?= rupiah($r['bisa_dibayar']) ?>.</span>
                    </div>

                    <fieldset class="field" style="border:0;padding:0;margin:0">
                        <legend class="label" style="margin-bottom:6px">Metode</legend>
                        <div class="choice-group">
                            <label class="choice"><input type="radio" name="metode_pembayaran" value="Transfer" <?= old('metode_pembayaran', 'Transfer') === 'Transfer' ? 'checked' : '' ?>><span>Transfer bank<small>ke rekening di atas</small></span></label>
                            <label class="choice"><input type="radio" name="metode_pembayaran" value="E-Wallet" <?= old('metode_pembayaran') === 'E-Wallet' ? 'checked' : '' ?>><span>E-Wallet<small>DANA, OVO, GoPay</small></span></label>
                        </div>
                        <span class="hint">Ingin bayar tunai atau kartu? Datang ke kantor, petugas yang akan mencatat pembayaran Anda.</span>
                    </fieldset>

                    <div class="field">
                        <label for="bukti">Bukti pembayaran</label>
                        <input type="file" id="bukti" name="bukti" accept=".jpg,.jpeg,.png,.webp,.pdf" data-preview="bukti-preview" required>
                        <span class="hint">Foto/tangkapan layar atau PDF, maksimal 5 MB.</span>
                        <img id="bukti-preview" class="file-preview" alt="Pratinjau bukti" hidden>
                    </div>
                </div>
                <div class="panel-foot btn-row" style="justify-content:flex-end">
                    <a class="btn btn-ghost" href="<?= url('rental_detail.php?id=' . $id) ?>">Batal</a>
                    <button type="submit" class="btn btn-primary"><?= icon('upload') ?>Kirim pembayaran</button>
                </div>
            </form>

            <aside class="panel sticky">
                <div class="panel-head"><h2><?= kode_rental($id) ?></h2><?= badge_rental($r['status']) ?></div>
                <div class="panel-body">
                    <table class="bill">
                        <tr><td>Biaya sewa</td><td><?= rupiah($r['biaya_sewa']) ?></td></tr>
                        <?php if ($r['total_denda'] > 0): ?><tr><td>Denda & kerusakan</td><td><?= rupiah($r['total_denda']) ?></td></tr><?php endif; ?>
                        <tr class="total"><td>Total tagihan</td><td><?= rupiah($r['total_tagihan']) ?></td></tr>
                        <tr><td>Sudah diterima</td><td class="text-green">− <?= rupiah($r['terbayar']) ?></td></tr>
                        <?php if ($r['menunggu'] > 0): ?><tr><td>Menunggu verifikasi</td><td>− <?= rupiah($r['menunggu']) ?></td></tr><?php endif; ?>
                        <tr class="total due"><td>Bisa dibayar</td><td><?= rupiah($r['bisa_dibayar']) ?></td></tr>
                    </table>
                </div>
            </aside>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
