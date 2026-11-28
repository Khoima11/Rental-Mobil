<?php
require_once __DIR__ . '/includes/init.php';
require_login();

$id = (int)($_GET['id'] ?? $_GET['id_rental'] ?? 0);
$r = rental_get($id);
if (!$r || (!is_admin() && (int)$r['id_pelanggan'] !== my_pelanggan_id()) || $r['status'] === 'Dibatalkan') {
    flash('error', 'Invoice tidak tersedia.');
    redirect(is_admin() ? 'admin/rental_list.php' : 'rental_list.php');
}
$mobil = rental_mobil_list($id);
$bayar = array_filter(rental_pembayaran_list($id), fn($p) => $p['status_verifikasi'] === 'Diterima');

// Catat/update di tabel invoice
db_exec("INSERT INTO invoice (id_rental, tanggal_invoice, total_tagihan, file_invoice) VALUES (?, CURDATE(), ?, ?)
         ON DUPLICATE KEY UPDATE tanggal_invoice = CURDATE(), total_tagihan = VALUES(total_tagihan), file_invoice = VALUES(file_invoice)",
    [$id, $r['total_tagihan'], 'invoice.php?id=' . $id]);
$inv = db_one("SELECT * FROM invoice WHERE id_rental = ?", [$id]);
$no_invoice = 'INV/' . date('Y', strtotime($r['created_at'])) . '/' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);

$page_title = 'Invoice ' . kode_rental($id);
include __DIR__ . '/includes/header.php';
?>

<div class="page">
    <div class="wrap">
        <div class="btn-row no-print" style="justify-content:space-between;margin-bottom:16px;max-width:860px;margin-inline:auto">
            <a class="back-link on-light" style="margin:0" href="<?= url((is_admin() ? 'admin/' : '') . 'rental_detail.php?id=' . $id) ?>"><?= icon('arrow-left') ?>Kembali ke <?= kode_rental($id) ?></a>
            <button type="button" class="btn btn-primary" onclick="window.print()"><?= icon('printer') ?>Cetak / simpan PDF</button>
        </div>

        <article class="invoice">
            <header class="invoice-head">
                <div>
                    <a class="brand" href="<?= url('index.php') ?>"><span class="brand-plate">RM</span><span class="brand-name"><?= e(APP_NAME) ?></span></a>
                    <p class="small muted" style="margin:10px 0 0"><?= e(APP_ALAMAT) ?><br><?= e(APP_TELEPON) ?> | <?= e(APP_EMAIL) ?></p>
                </div>
                <div class="invoice-meta">
                    <h1>INVOICE</h1>
                    <div><b><?= e($no_invoice) ?></b></div>
                    <div>Tanggal: <?= e(tgl($inv['tanggal_invoice'])) ?></div>
                    <div>Penyewaan: <?= kode_rental($id) ?></div>
                </div>
            </header>

            <div class="grid grid-2" style="margin-bottom:24px">
                <div>
                    <div class="muted small">Ditagihkan kepada</div>
                    <div class="strong" style="font-size:1.05rem"><?= e($r['nama_pelanggan']) ?></div>
                    <div class="small"><?= e($r['no_hp']) ?><br><?= e($r['alamat']) ?></div>
                </div>
                <div>
                    <div class="muted small">Periode sewa</div>
                    <div class="strong"><?= e(tgl($r['tanggal_mulai'])) ?> – <?= e(tgl($r['tanggal_estimasi_kembali'])) ?></div>
                    <?php if ($r['tanggal_kembali_actual']): ?><div class="small">Dikembalikan <?= e(tgl($r['tanggal_kembali_actual'])) ?><?= $r['hari_telat'] ? ' (terlambat ' . $r['hari_telat'] . ' hari)' : '' ?></div><?php endif; ?>
                </div>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Mobil</th><th>Plat</th><th class="right">Hari</th><th class="right">Tarif</th><th class="right">Subtotal</th><th class="right">Denda/kerusakan</th></tr></thead>
                    <tbody>
                    <?php foreach ($mobil as $m): ?>
                        <tr>
                            <td><?= e(nama_mobil($m)) ?></td>
                            <td><?= plat($m['plat_nomor'], 'sm') ?></td>
                            <td class="right"><?= (int)$m['durasi_hari'] ?></td>
                            <td class="right nowrap"><?= rupiah($m['tarif_harian']) ?></td>
                            <td class="right nowrap"><?= rupiah($m['subtotal']) ?></td>
                            <td class="right nowrap"><?= rupiah($m['denda'] + $m['biaya_kerusakan']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="grid grid-2" style="margin-top:24px;align-items:end">
                <div>
                    <?php if ($bayar): ?>
                        <div class="muted small" style="margin-bottom:6px">Pembayaran diterima</div>
                        <table class="bill small">
                            <?php foreach ($bayar as $p): ?>
                                <tr><td><?= e(tgl($p['tanggal_bayar'])) ?>, <?= e($p['metode_pembayaran']) ?></td><td><?= rupiah($p['jumlah_bayar']) ?></td></tr>
                            <?php endforeach; ?>
                        </table>
                    <?php endif; ?>
                    <div style="margin-top:20px" class="<?= $r['sisa'] <= 0 ? 'text-green' : 'text-red' ?>">
                        <span class="invoice-stamp"><?= $r['sisa'] <= 0 ? 'LUNAS' : 'BELUM LUNAS' ?></span>
                    </div>
                </div>
                <table class="bill">
                    <tr><td>Biaya sewa</td><td><?= rupiah($r['biaya_sewa']) ?></td></tr>
                    <tr><td>Denda & kerusakan</td><td><?= rupiah($r['total_denda']) ?></td></tr>
                    <tr class="total"><td>Total tagihan</td><td><?= rupiah($r['total_tagihan']) ?></td></tr>
                    <tr><td>Sudah dibayar</td><td><?= rupiah($r['terbayar']) ?></td></tr>
                    <tr class="total due <?= $r['sisa'] <= 0 ? 'is-paid' : '' ?>"><td>Sisa tagihan</td><td><?= rupiah($r['sisa']) ?></td></tr>
                </table>
            </div>

            <p class="small muted" style="margin:32px 0 0">Pembayaran transfer ke <?= e(REKENING_BANK) ?> <?= e(REKENING_NO) ?> a.n. <?= e(REKENING_NAMA) ?>.
                Invoice ini dibuat otomatis oleh sistem pada <?= e(tgl_jam(date('Y-m-d H:i:s'))) ?>.</p>
        </article>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
