<?php
require_once __DIR__ . '/includes/init.php';
require_login();
if (is_admin()) redirect('admin/rental_detail.php?id=' . (int)($_GET['id'] ?? 0));

$id = (int)($_GET['id'] ?? 0);
$r = rental_get($id);
if (!$r || (int)$r['id_pelanggan'] !== my_pelanggan_id()) {
    flash('error', 'Penyewaan tidak ditemukan.');
    redirect('rental_list.php');
}
$mobil = rental_mobil_list($id);
$bayar = rental_pembayaran_list($id);
$ada_pembayaran = (bool)array_filter($bayar, fn($p) => $p['status_verifikasi'] !== 'Ditolak');
$bisa_batal = $r['status'] === 'Diproses' && !$ada_pembayaran;
$bisa_bayar = $r['status'] !== 'Dibatalkan' && $r['bisa_dibayar'] > 0;

$page_title = 'Penyewaan ' . kode_rental($id);
$nav_active = 'riwayat';
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <a class="back-link" href="<?= url('rental_list.php') ?>"><?= icon('arrow-left') ?>Semua penyewaan</a>
        <div class="page-head">
            <div>
                <h1 style="display:flex;align-items:center;gap:12px;flex-wrap:wrap"><?= kode_rental($id) ?> <?= badge_rental($r['status']) ?></h1>
                <p>Dipesan <?= e(tgl_jam($r['created_at'])) ?></p>
            </div>
            <div class="btn-row">
                <?php if ($bisa_batal): ?>
                    <button type="button" class="btn btn-danger" data-open="dlg-batal"><?= icon('x') ?>Batalkan pesanan</button>
                <?php endif; ?>
                <?php if ($r['status'] !== 'Dibatalkan'): ?>
                    <a class="btn btn-secondary" href="<?= url('invoice.php?id=' . $id) ?>"><?= icon('receipt') ?>Invoice</a>
                <?php endif; ?>
                <?php if ($bisa_bayar): ?>
                    <a class="btn btn-primary" href="<?= url('pembayaran_form.php?id=' . $id) ?>"><?= icon('wallet') ?>Bayar</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($r['status'] === 'Dibatalkan'): ?>
            <div class="callout callout-info" style="margin-bottom:20px"><?= icon('info') ?>
                <div><strong>Pesanan ini dibatalkan</strong><?= e($r['cancellation_reason'] ?: 'Tanpa keterangan.') ?></div></div>
        <?php else: ?>
            <div class="panel panel-body" style="margin-bottom:20px">
                <ol class="steps">
                    <?php foreach (rental_langkah($r) as $l): ?>
                        <li class="<?= $l['done'] ? 'done' : '' ?>"><b><?= e($l['judul']) ?></b><span><?= e($l['ket']) ?></span></li>
                    <?php endforeach; ?>
                </ol>
            </div>

            <?php // Pesan sesuai tahap
            if ($r['status'] === 'Diproses' && !$r['dp_terpenuhi'] && $r['menunggu'] <= 0): ?>
                <div class="callout callout-warning" style="margin-bottom:20px"><?= icon('wallet') ?>
                    <div><strong>Langkah berikutnya: bayar DP minimal <?= rupiah($r['dp_minimal']) ?></strong>
                        Mobil baru bisa diserahkan setelah DP diterima. Anda juga boleh langsung melunasi <?= rupiah($r['bisa_dibayar']) ?>.</div></div>
            <?php elseif ($r['menunggu'] > 0): ?>
                <div class="callout callout-info" style="margin-bottom:20px"><?= icon('clock') ?>
                    <div><strong>Pembayaran <?= rupiah($r['menunggu']) ?> sedang diperiksa admin</strong>
                        Biasanya selesai dalam beberapa jam pada jam kerja. Status akan berubah otomatis.</div></div>
            <?php elseif ($r['status'] === 'Diproses' && $r['dp_terpenuhi']): ?>
                <div class="callout callout-success" style="margin-bottom:20px"><?= icon('check-circle') ?>
                    <div><strong>Mobil siap diambil <?= e(tgl($r['tanggal_mulai'], true)) ?></strong>
                        Datang ke kantor kami (<?= e(APP_ALAMAT) ?>) membawa KTP dan SIM A asli.</div></div>
            <?php elseif ($r['status'] === 'Berjalan' && $r['hari_telat'] > 0): ?>
                <div class="callout callout-danger" style="margin-bottom:20px"><?= icon('alert-triangle') ?>
                    <div><strong>Terlambat <?= $r['hari_telat'] ?> hari dari jadwal kembali</strong>
                        Denda berjalan <?= DENDA_PERSEN_PER_HARI ?>% dari tarif harian per mobil per hari, dihitung saat mobil dikembalikan.
                        Segera kembalikan ke kantor kami.</div></div>
            <?php elseif ($r['status'] === 'Berjalan'): ?>
                <div class="callout callout-info" style="margin-bottom:20px"><?= icon('calendar') ?>
                    <div><strong>Kembalikan mobil paling lambat <?= e(tgl($r['tanggal_estimasi_kembali'], true)) ?></strong>
                        Pengembalian dicatat oleh petugas di kantor. Keterlambatan dikenai denda <?= DENDA_PERSEN_PER_HARI ?>% dari tarif harian per hari.</div></div>
            <?php elseif ($r['status'] === 'Selesai' && $r['sisa'] > 0): ?>
                <div class="callout callout-danger" style="margin-bottom:20px"><?= icon('alert-circle') ?>
                    <div><strong>Sisa tagihan <?= rupiah($r['sisa']) ?></strong>
                        Lunasi agar Anda bisa memesan lagi.</div></div>
            <?php elseif ($r['status'] === 'Selesai'): ?>
                <div class="callout callout-success" style="margin-bottom:20px"><?= icon('check-circle') ?>
                    <div><strong>Penyewaan selesai dan lunas</strong> Terima kasih sudah menyewa di <?= e(APP_NAME) ?>.</div></div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="layout-main-side">
            <div class="stack">
                <div class="panel">
                    <div class="panel-head"><h2>Mobil (<?= count($mobil) ?>)</h2></div>
                    <div class="panel-body">
                        <?php foreach ($mobil as $m): ?>
                            <div class="car-row">
                                <img src="<?= foto_mobil($m) ?>" alt="">
                                <div>
                                    <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
                                        <h3 style="margin:0"><?= e(nama_mobil($m)) ?></h3>
                                        <?= plat($m['plat_nomor'], 'sm') ?>
                                    </div>
                                    <p class="muted small" style="margin:4px 0 0"><?= (int)$m['durasi_hari'] ?> hari × <?= rupiah($m['tarif_harian']) ?> = <b><?= rupiah($m['subtotal']) ?></b></p>
                                    <?php if ($m['kondisi_awal'] || $m['kondisi_akhir']): ?>
                                        <p class="small" style="margin:6px 0 0">
                                            <?php if ($m['kondisi_awal']): ?>Saat diambil: <?= e($m['kondisi_awal']) ?><br><?php endif; ?>
                                            <?php if ($m['kondisi_akhir']): ?>Saat kembali: <?= e($m['kondisi_akhir']) ?><?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($m['denda'] > 0 || $m['biaya_kerusakan'] > 0): ?>
                                        <p class="small text-red" style="margin:6px 0 0"><?= e(implode(', ', array_filter([
                                            $m['denda'] > 0 ? 'Denda telat ' . rupiah($m['denda']) : '',
                                            $m['biaya_kerusakan'] > 0 ? 'Biaya kerusakan ' . rupiah($m['biaya_kerusakan']) : '',
                                        ]))) ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-head"><h2>Riwayat pembayaran</h2></div>
                    <?php if ($bayar): ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead><tr><th>No.</th><th>Tanggal</th><th>Metode</th><th>Status</th><th class="right">Jumlah</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($bayar as $p): ?>
                                    <tr>
                                        <td class="nowrap"><?= kode_bayar($p['id_pembayaran']) ?></td>
                                        <td class="nowrap"><?= e(tgl_jam($p['tanggal_bayar'])) ?></td>
                                        <td><?= e($p['metode_pembayaran']) ?></td>
                                        <td><?= badge_verifikasi($p['status_verifikasi']) ?>
                                            <?php if ($p['status_verifikasi'] === 'Ditolak' && $p['catatan_verifikasi']): ?><span class="cell-sub"><?= e($p['catatan_verifikasi']) ?></span><?php endif; ?></td>
                                        <td class="right nowrap strong"><?= rupiah($p['jumlah_bayar']) ?></td>
                                        <td class="right"><?php if ($p['bukti_pembayaran']): ?><a class="small" href="<?= url('bukti.php?id=' . $p['id_pembayaran']) ?>" target="_blank">Bukti</a><?php endif; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <?= empty_state('Belum ada pembayaran', $bisa_bayar ? 'Bayar DP untuk mengamankan pesanan Anda.' : '', $bisa_bayar ? '<a class="btn btn-primary" href="' . url('pembayaran_form.php?id=' . $id) . '">Bayar</a>' : '', 'wallet') ?>
                    <?php endif; ?>
                </div>
            </div>

            <aside class="stack sticky">
                <div class="panel">
                    <div class="panel-head"><h2>Tagihan</h2><?= $r['status'] !== 'Dibatalkan' ? badge_bayar($r['status_bayar']) : '' ?></div>
                    <div class="panel-body">
                        <table class="bill">
                            <tr><td>Biaya sewa</td><td><?= rupiah($r['biaya_sewa']) ?></td></tr>
                            <?php if ($r['total_denda'] > 0): ?><tr><td>Denda & kerusakan</td><td><?= rupiah($r['total_denda']) ?></td></tr><?php endif; ?>
                            <tr class="total"><td>Total tagihan</td><td><?= rupiah($r['total_tagihan']) ?></td></tr>
                            <tr><td>Sudah diterima</td><td class="text-green">− <?= rupiah($r['terbayar']) ?></td></tr>
                            <?php if ($r['menunggu'] > 0): ?><tr class="sub"><td>Menunggu verifikasi</td><td><?= rupiah($r['menunggu']) ?></td></tr><?php endif; ?>
                            <tr class="total due <?= $r['sisa'] <= 0 ? 'is-paid' : '' ?>"><td>Sisa</td><td><?= rupiah($r['sisa']) ?></td></tr>
                        </table>
                        <?php if ($bisa_bayar): ?>
                            <a class="btn btn-primary btn-block" style="margin-top:16px" href="<?= url('pembayaran_form.php?id=' . $id) ?>">Bayar sekarang</a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="panel">
                    <div class="panel-head"><h2>Jadwal</h2></div>
                    <div class="panel-body">
                        <dl class="kv">
                            <dt>Ambil</dt><dd><?= e(tgl($r['tanggal_mulai'], true)) ?></dd>
                            <dt>Kembali</dt><dd><?= e(tgl($r['tanggal_estimasi_kembali'], true)) ?></dd>
                            <?php if ($r['tanggal_kembali_actual']): ?><dt>Dikembalikan</dt><dd><?= e(tgl($r['tanggal_kembali_actual'], true)) ?></dd><?php endif; ?>
                            <?php if ($r['keterangan']): ?><dt>Catatan</dt><dd style="font-weight:500"><?= e($r['keterangan']) ?></dd><?php endif; ?>
                        </dl>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</div>

<?php if ($bisa_batal): ?>
<dialog class="modal" id="dlg-batal" aria-labelledby="dlg-batal-title">
    <form method="post" action="<?= url('rental_batal.php') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="modal-head"><h2 id="dlg-batal-title">Batalkan <?= kode_rental($id) ?>?</h2>
            <button type="button" class="modal-close" data-close aria-label="Tutup"><?= icon('x') ?></button></div>
        <div class="modal-body stack">
            <p style="margin:0">Mobil yang Anda pesan akan dilepas dan bisa dipesan orang lain. Tindakan ini tidak bisa dibatalkan.</p>
            <div class="field">
                <label for="alasan">Alasan pembatalan</label>
                <select id="alasan" name="alasan" required>
                    <option value="Rencana perjalanan berubah">Rencana perjalanan berubah</option>
                    <option value="Salah memilih tanggal atau mobil">Salah memilih tanggal atau mobil</option>
                    <option value="Menemukan pilihan lain">Menemukan pilihan lain</option>
                    <option value="Lainnya">Lainnya</option>
                </select>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" data-close>Kembali</button>
            <button type="submit" class="btn btn-danger">Ya, batalkan pesanan</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
