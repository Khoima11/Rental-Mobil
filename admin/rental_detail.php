<?php
require_once __DIR__ . '/../includes/init.php';
require_admin();

$id = (int)($_GET['id'] ?? $_GET['id_rental'] ?? 0);
$r = rental_get($id);
if (!$r) {
    flash('error', 'Penyewaan tidak ditemukan.');
    redirect('admin/rental_list.php');
}
$mobil = rental_mobil_list($id);
$bayar = rental_pembayaran_list($id);
$today = date('Y-m-d');

// Mobil yang masih dipakai rental lain / tidak siap (menghalangi serah terima)
$penghalang = [];
if ($r['status'] === 'Diproses') {
    foreach ($mobil as $m) {
        if (in_array($m['status_mobil'], ['Maintenance', 'Nonaktif'], true)) {
            $penghalang[] = nama_mobil($m) . ' sedang ' . strtolower($m['status_mobil']);
        } elseif ($m['status_mobil'] === 'Disewa') {
            $penghalang[] = nama_mobil($m) . ' masih dipakai penyewa lain';
        }
    }
}

// Perkiraan denda jika dikembalikan hari ini
$telat_hari_ini = 0;
if ($r['status'] === 'Berjalan' && $today > $r['tanggal_estimasi_kembali']) {
    $telat_hari_ini = (new DateTime($r['tanggal_estimasi_kembali']))->diff(new DateTime($today))->days;
}
$perkiraan_denda = 0;
foreach ($mobil as $m) $perkiraan_denda += hitung_denda_telat($m['tarif_harian'], $telat_hari_ini);

$ada_diterima = $r['terbayar'] > 0;
$belum_waktunya = $r['status'] === 'Diproses' && $today < $r['tanggal_mulai'];
$dialog_buka = $_GET['aksi'] ?? '';

$page_title = kode_rental($id);
$nav_active = 'rental';
include __DIR__ . '/../includes/admin_header.php';
?>

<a class="back-link" href="<?= url('admin/rental_list.php') ?>"><?= icon('arrow-left') ?>Semua penyewaan</a>
<div class="page-head">
    <div>
        <h1 style="display:flex;align-items:center;gap:12px;flex-wrap:wrap"><?= kode_rental($id) ?> <?= badge_rental($r['status']) ?>
            <?php if ($r['status'] !== 'Dibatalkan'): ?><?= badge_bayar($r['status_bayar']) ?><?php endif; ?></h1>
        <p>Dipesan <?= e(tgl_jam($r['created_at'])) ?> oleh <?= e($r['nama_pelanggan']) ?></p>
    </div>
    <div class="btn-row">
        <?php if ($r['status'] !== 'Dibatalkan'): ?>
            <a class="btn btn-secondary" href="<?= url('invoice.php?id=' . $id) ?>"><?= icon('receipt') ?>Invoice</a>
        <?php endif; ?>
        <?php if ($r['status'] === 'Diproses'): ?>
            <button type="button" class="btn btn-danger" data-open="dlg-batal"><?= icon('x') ?>Batalkan</button>
        <?php endif; ?>
        <?php if ($r['status'] !== 'Dibatalkan' && $r['bisa_dibayar'] > 0): ?>
            <button type="button" class="btn btn-secondary" data-open="dlg-bayar"><?= icon('wallet') ?>Catat pembayaran</button>
        <?php endif; ?>
        <?php if ($r['status'] === 'Diproses'): ?>
            <button type="button" class="btn btn-primary" data-open="dlg-serah" <?= (!$r['dp_terpenuhi'] || $penghalang || $belum_waktunya) ? 'disabled' : '' ?>><?= icon('key-handover') ?>Serahkan mobil</button>
        <?php elseif ($r['status'] === 'Berjalan'): ?>
            <button type="button" class="btn btn-primary" data-open="dlg-kembali"><?= icon('return') ?>Proses pengembalian</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($r['status'] === 'Dibatalkan'): ?>
    <div class="callout callout-info" style="margin-bottom:20px"><?= icon('info') ?><div><strong>Dibatalkan</strong><?= e($r['cancellation_reason'] ?: '–') ?></div></div>
<?php else: ?>
    <div class="panel panel-body" style="margin-bottom:20px">
        <ol class="steps">
            <?php foreach (rental_langkah($r) as $l): ?>
                <li class="<?= $l['done'] ? 'done' : '' ?>"><b><?= e($l['judul']) ?></b><span><?= e($l['ket']) ?></span></li>
            <?php endforeach; ?>
        </ol>
    </div>
<?php endif; ?>

<?php if ($r['menunggu'] > 0): ?>
    <div class="callout callout-warning" style="margin-bottom:20px"><?= icon('clock') ?>
        <div><strong>Ada pembayaran <?= rupiah($r['menunggu']) ?> yang menunggu verifikasi</strong>Periksa bukti di tabel pembayaran di bawah, lalu terima atau tolak.</div></div>
<?php endif; ?>
<?php if ($r['status'] === 'Diproses' && !$r['dp_terpenuhi']): ?>
    <div class="callout callout-info" style="margin-bottom:20px"><?= icon('wallet') ?>
        <div><strong>Mobil belum bisa diserahkan</strong>DP minimal <?= rupiah($r['dp_minimal']) ?>, baru diterima <?= rupiah($r['terbayar']) ?>.
            Jika pelanggan membayar di kantor, gunakan tombol Catat pembayaran.</div></div>
<?php endif; ?>
<?php if ($belum_waktunya && $r['dp_terpenuhi']): ?>
    <div class="callout callout-success" style="margin-bottom:20px"><?= icon('check-circle') ?>
        <div><strong>DP sudah diterima</strong>Mobil bisa diserahkan mulai <?= e(tgl($r['tanggal_mulai'], true)) ?>.</div></div>
<?php endif; ?>
<?php if ($penghalang): ?>
    <div class="callout callout-danger" style="margin-bottom:20px"><?= icon('alert-triangle') ?>
        <div><strong>Serah terima tertahan</strong><?= e(implode('; ', $penghalang)) ?>.</div></div>
<?php endif; ?>
<?php if ($r['status'] === 'Berjalan' && $telat_hari_ini): ?>
    <div class="callout callout-danger" style="margin-bottom:20px"><?= icon('alert-triangle') ?>
        <div><strong>Terlambat <?= $telat_hari_ini ?> hari</strong>Jika dikembalikan hari ini, denda keterlambatan <?= rupiah($perkiraan_denda) ?>. Hubungi pelanggan di <?= e($r['no_hp']) ?>.</div></div>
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
                                <h3 style="margin:0"><a href="<?= url('admin/mobil_form.php?id=' . $m['id_mobil']) ?>"><?= e(nama_mobil($m)) ?></a></h3>
                                <span class="btn-row"><?= badge_mobil($m['status_mobil']) ?><?= plat($m['plat_nomor'], 'sm') ?></span>
                            </div>
                            <p class="muted small" style="margin:4px 0 0"><?= (int)$m['durasi_hari'] ?> hari × <?= rupiah($m['tarif_harian']) ?> = <b><?= rupiah($m['subtotal']) ?></b></p>
                            <?php if ($m['kondisi_awal']): ?><p class="small" style="margin:4px 0 0">Saat diserahkan: <?= e($m['kondisi_awal']) ?></p><?php endif; ?>
                            <?php if ($m['kondisi_akhir']): ?><p class="small" style="margin:2px 0 0">Saat kembali: <?= e($m['kondisi_akhir']) ?></p><?php endif; ?>
                            <?php if ($m['denda'] > 0 || $m['biaya_kerusakan'] > 0): ?>
                                <p class="small text-red" style="margin:4px 0 0">Denda telat <?= rupiah($m['denda']) ?>, kerusakan <?= rupiah($m['biaya_kerusakan']) ?> (<?= e($m['status_denda']) ?>)</p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h2>Pembayaran</h2></div>
            <?php if ($bayar): ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>No.</th><th>Tanggal</th><th>Metode</th><th>Status</th><th class="right">Jumlah</th><th class="right">Tindakan</th></tr></thead>
                        <tbody>
                        <?php foreach ($bayar as $p): ?>
                            <tr>
                                <td class="nowrap"><?= kode_bayar($p['id_pembayaran']) ?><span class="cell-sub"><?= $p['dicatat_oleh'] === 'admin' ? 'dicatat admin' : 'dari pelanggan' ?></span></td>
                                <td class="nowrap"><?= e(tgl_jam($p['tanggal_bayar'])) ?></td>
                                <td><?= e($p['metode_pembayaran']) ?></td>
                                <td><?= badge_verifikasi($p['status_verifikasi']) ?><?php if ($p['catatan_verifikasi']): ?><span class="cell-sub"><?= e($p['catatan_verifikasi']) ?></span><?php endif; ?></td>
                                <td class="right nowrap strong"><?= rupiah($p['jumlah_bayar']) ?></td>
                                <td class="right nowrap">
                                    <?php if ($p['bukti_pembayaran']): ?><a class="btn btn-ghost btn-sm" href="<?= url('bukti.php?id=' . $p['id_pembayaran']) ?>" target="_blank"><?= icon('eye') ?>Bukti</a><?php endif; ?>
                                    <?php if ($p['status_verifikasi'] === 'Menunggu'): ?>
                                        <form method="post" action="<?= url('admin/pembayaran_aksi.php') ?>" style="display:inline">
                                            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id_pembayaran'] ?>"><input type="hidden" name="keputusan" value="terima">
                                            <button class="btn btn-success btn-sm" type="submit"><?= icon('check') ?>Terima</button>
                                        </form>
                                        <button class="btn btn-danger btn-sm" type="button" data-open="dlg-tolak-<?= $p['id_pembayaran'] ?>">Tolak</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <?= empty_state('Belum ada pembayaran', '', '', 'wallet') ?>
            <?php endif; ?>
        </div>
    </div>

    <aside class="stack sticky">
        <div class="panel">
            <div class="panel-head"><h2>Tagihan</h2></div>
            <div class="panel-body">
                <table class="bill">
                    <tr><td>Biaya sewa</td><td><?= rupiah($r['biaya_sewa']) ?></td></tr>
                    <tr class="sub"><td>DP minimal <?= DP_PERSEN ?>%</td><td><?= rupiah($r['dp_minimal']) ?></td></tr>
                    <?php if ($r['total_denda'] > 0): ?><tr><td>Denda & kerusakan</td><td><?= rupiah($r['total_denda']) ?></td></tr><?php endif; ?>
                    <tr class="total"><td>Total tagihan</td><td><?= rupiah($r['total_tagihan']) ?></td></tr>
                    <tr><td>Diterima</td><td class="text-green">− <?= rupiah($r['terbayar']) ?></td></tr>
                    <?php if ($r['menunggu'] > 0): ?><tr class="sub"><td>Menunggu verifikasi</td><td><?= rupiah($r['menunggu']) ?></td></tr><?php endif; ?>
                    <tr class="total due <?= $r['sisa'] <= 0 ? 'is-paid' : '' ?>"><td>Sisa</td><td><?= rupiah($r['sisa']) ?></td></tr>
                </table>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h2>Pelanggan</h2><a class="small" href="<?= url('admin/pelanggan_detail.php?id=' . $r['id_pelanggan']) ?>">Profil</a></div>
            <div class="panel-body">
                <dl class="kv">
                    <dt>Nama</dt><dd><?= e($r['nama_pelanggan']) ?></dd>
                    <dt>HP</dt><dd><?= e($r['no_hp']) ?></dd>
                    <dt>KTP</dt><dd><?= e($r['no_ktp']) ?></dd>
                    <dt>Reputasi</dt><dd><?= reputasi_meter($r['reputasi']) ?></dd>
                </dl>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h2>Jadwal</h2></div>
            <div class="panel-body">
                <dl class="kv">
                    <dt>Ambil</dt><dd><?= e(tgl($r['tanggal_mulai'], true)) ?></dd>
                    <dt>Kembali</dt><dd><?= e(tgl($r['tanggal_estimasi_kembali'], true)) ?></dd>
                    <?php if ($r['tanggal_kembali_actual']): ?><dt>Dikembalikan</dt><dd><?= e(tgl($r['tanggal_kembali_actual'], true)) ?><?= $r['hari_telat'] ? ' <span class="text-red">(telat ' . $r['hari_telat'] . ' hari)</span>' : '' ?></dd><?php endif; ?>
                    <?php if ($r['keterangan']): ?><dt>Catatan</dt><dd style="font-weight:500"><?= e($r['keterangan']) ?></dd><?php endif; ?>
                </dl>
            </div>
        </div>
    </aside>
</div>

<?php /* ======================= DIALOG ======================= */ ?>

<?php foreach ($bayar as $p): if ($p['status_verifikasi'] !== 'Menunggu') continue; ?>
<dialog class="modal" id="dlg-tolak-<?= $p['id_pembayaran'] ?>">
    <form method="post" action="<?= url('admin/pembayaran_aksi.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id_pembayaran'] ?>"><input type="hidden" name="keputusan" value="tolak">
        <div class="modal-head"><h2>Tolak <?= kode_bayar($p['id_pembayaran']) ?>?</h2><button type="button" class="modal-close" data-close aria-label="Tutup"><?= icon('x') ?></button></div>
        <div class="modal-body field">
            <label for="cat-<?= $p['id_pembayaran'] ?>">Alasan (ditampilkan ke pelanggan)</label>
            <input type="text" id="cat-<?= $p['id_pembayaran'] ?>" name="catatan" required maxlength="200" placeholder="Mis. nominal di bukti tidak sesuai">
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Kembali</button><button class="btn btn-danger" type="submit">Tolak pembayaran</button></div>
    </form>
</dialog>
<?php endforeach; ?>

<?php if ($r['status'] !== 'Dibatalkan' && $r['bisa_dibayar'] > 0): ?>
<dialog class="modal" id="dlg-bayar">
    <form method="post" action="<?= url('admin/rental_aksi.php') ?>" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="catat_bayar">
        <div class="modal-head"><h2>Catat pembayaran di kantor</h2><button type="button" class="modal-close" data-close aria-label="Tutup"><?= icon('x') ?></button></div>
        <div class="modal-body stack">
            <p class="muted small" style="margin:0">Pembayaran yang dicatat admin langsung berstatus diterima.</p>
            <div class="field">
                <label for="ab-jumlah">Nominal</label>
                <div class="input-group"><span class="prefix">Rp</span>
                    <input type="number" id="ab-jumlah" name="jumlah_bayar" min="1000" step="1000" max="<?= (int)$r['bisa_dibayar'] ?>" value="<?= (int)$r['bisa_dibayar'] ?>" required></div>
                <div class="btn-row" style="margin-top:4px">
                    <?php $kurang_dp = max(0, $r['dp_minimal'] - $r['terbayar'] - $r['menunggu']); if ($r['status'] === 'Diproses' && $kurang_dp > 0 && $kurang_dp < $r['bisa_dibayar']): ?>
                        <button type="button" class="btn btn-secondary btn-sm" data-amount="<?= (int)$kurang_dp ?>" data-target="ab-jumlah">Kekurangan DP (<?= rupiah($kurang_dp) ?>)</button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-secondary btn-sm" data-amount="<?= (int)$r['bisa_dibayar'] ?>" data-target="ab-jumlah">Lunas (<?= rupiah($r['bisa_dibayar']) ?>)</button>
                </div>
            </div>
            <div class="field">
                <label for="ab-metode">Metode</label>
                <select id="ab-metode" name="metode_pembayaran"><option>Tunai</option><option>Transfer</option><option>E-Wallet</option><option>Kartu</option></select>
            </div>
            <div class="field">
                <label for="ab-bukti">Bukti / struk <span class="muted">(opsional)</span></label>
                <input type="file" id="ab-bukti" name="bukti" accept=".jpg,.jpeg,.png,.webp,.pdf">
            </div>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Batal</button><button class="btn btn-primary" type="submit">Simpan pembayaran</button></div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($r['status'] === 'Diproses'): ?>
<dialog class="modal wide" id="dlg-serah" <?= $dialog_buka === 'serah' ? 'data-autoopen' : '' ?>>
    <form method="post" action="<?= url('admin/rental_aksi.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="serahkan">
        <div class="modal-head"><h2>Serahkan mobil ke <?= e($r['nama_pelanggan']) ?></h2><button type="button" class="modal-close" data-close aria-label="Tutup"><?= icon('x') ?></button></div>
        <div class="modal-body">
            <p class="muted small">Cocokkan KTP <b><?= e($r['no_ktp']) ?></b> dan SIM A pelanggan. Catat kondisi tiap mobil saat diserahkan.</p>
            <?php foreach ($mobil as $m): ?>
                <div class="car-row">
                    <img src="<?= foto_mobil($m) ?>" alt="">
                    <div class="field">
                        <label for="ka-<?= $m['id_rental_mobil'] ?>"><?= e(nama_mobil($m)) ?> <?= plat($m['plat_nomor'], 'sm') ?></label>
                        <input type="text" id="ka-<?= $m['id_rental_mobil'] ?>" name="kondisi_awal[<?= $m['id_rental_mobil'] ?>]" maxlength="200"
                               value="Baik, BBM penuh" required>
                        <span class="hint">Mis. lecet kecil di bumper belakang, BBM 3/4.</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Batal</button><button class="btn btn-primary" type="submit"><?= icon('key-handover') ?>Serahkan, mulai sewa</button></div>
    </form>
</dialog>

<dialog class="modal" id="dlg-batal">
    <form method="post" action="<?= url('admin/rental_aksi.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="batal">
        <div class="modal-head"><h2>Batalkan <?= kode_rental($id) ?>?</h2><button type="button" class="modal-close" data-close aria-label="Tutup"><?= icon('x') ?></button></div>
        <div class="modal-body stack">
            <div class="field">
                <label for="b-alasan">Alasan pembatalan</label>
                <input type="text" id="b-alasan" name="alasan" required maxlength="200" placeholder="Mis. tidak ada DP sampai tanggal ambil">
            </div>
            <?php if ($ada_diterima): ?>
                <div class="callout callout-warning"><?= icon('alert-triangle') ?>
                    <div><strong>Sudah ada uang masuk <?= rupiah($r['terbayar']) ?></strong>Pengembalian dana ke pelanggan dilakukan di luar sistem.
                        <label class="check" style="margin-top:8px"><input type="checkbox" name="setuju_refund" value="1" required>Saya akan mengurus pengembalian dana</label></div>
                </div>
            <?php endif; ?>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Kembali</button><button class="btn btn-danger" type="submit">Batalkan pesanan</button></div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($r['status'] === 'Berjalan'): ?>
<dialog class="modal wide" id="dlg-kembali" <?= $dialog_buka === 'kembali' ? 'data-autoopen' : '' ?>>
    <form method="post" action="<?= url('admin/rental_aksi.php') ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="kembali">
        <div class="modal-head"><h2>Proses pengembalian</h2><button type="button" class="modal-close" data-close aria-label="Tutup"><?= icon('x') ?></button></div>
        <div class="modal-body stack">
            <div class="field" style="max-width:240px">
                <label for="k-tgl">Tanggal dikembalikan</label>
                <input type="date" id="k-tgl" name="tanggal_kembali" value="<?= $today ?>" min="<?= e($r['tanggal_mulai']) ?>" max="<?= $today ?>" required>
                <span class="hint">Jadwal: <?= e(tgl($r['tanggal_estimasi_kembali'])) ?>. Denda telat <?= DENDA_PERSEN_PER_HARI ?>% tarif harian per hari, dihitung otomatis.</span>
            </div>
            <?php foreach ($mobil as $m): $k = $m['id_rental_mobil']; ?>
                <div class="car-row">
                    <img src="<?= foto_mobil($m) ?>" alt="">
                    <div class="form-grid">
                        <div class="span-2"><b><?= e(nama_mobil($m)) ?></b> <?= plat($m['plat_nomor'], 'sm') ?>
                            <?php if ($m['kondisi_awal']): ?><span class="cell-sub">Saat diserahkan: <?= e($m['kondisi_awal']) ?></span><?php endif; ?></div>
                        <div class="field">
                            <label for="kk-<?= $k ?>">Kondisi</label>
                            <select id="kk-<?= $k ?>" name="kondisi[<?= $k ?>]">
                                <option value="Baik">Baik</option>
                                <option value="Rusak Ringan">Rusak ringan</option>
                                <option value="Rusak Berat">Rusak berat</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="kb-<?= $k ?>">Biaya kerusakan</label>
                            <div class="input-group"><span class="prefix">Rp</span><input type="number" id="kb-<?= $k ?>" name="biaya_kerusakan[<?= $k ?>]" min="0" step="1000" value="0"></div>
                        </div>
                        <div class="field span-2">
                            <label for="kc-<?= $k ?>">Catatan kondisi</label>
                            <input type="text" id="kc-<?= $k ?>" name="catatan[<?= $k ?>]" maxlength="150" placeholder="Mis. BBM 1/2, interior bersih">
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            <p class="small muted" style="margin:0">Mobil berkondisi rusak otomatis berstatus <b>Maintenance</b>. Reputasi pelanggan naik 1 poin jika tepat waktu, turun 1–3 poin jika terlambat.</p>
        </div>
        <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Batal</button><button class="btn btn-primary" type="submit"><?= icon('return') ?>Selesaikan penyewaan</button></div>
    </form>
</dialog>
<?php endif; ?>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
