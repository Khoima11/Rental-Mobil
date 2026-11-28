<?php
/** Tambah / ubah / hapus mobil */
require_once __DIR__ . '/../includes/init.php';
require_admin();

$id = (int)($_GET['id'] ?? $_GET['id_mobil'] ?? 0);
$m = $id ? db_one("SELECT * FROM mobil WHERE id_mobil = ? AND is_active = 1", [$id]) : null;
if ($id && !$m) {
    flash('error', 'Mobil tidak ditemukan.');
    redirect('admin/mobil_list.php');
}
$edit = (bool)$m;
$sedang_disewa = $edit && db_val("SELECT 1 FROM rental_mobil rm JOIN rental r ON r.id_rental = rm.id_rental WHERE rm.id_mobil = ? AND r.status = 'Berjalan'", [$id]);
$ada_riwayat = $edit && db_val("SELECT 1 FROM rental_mobil WHERE id_mobil = ?", [$id]);
$ada_pesanan = $edit && db_val("SELECT 1 FROM rental_mobil rm JOIN rental r ON r.id_rental = rm.id_rental WHERE rm.id_mobil = ? AND r.status IN ('Diproses','Berjalan')", [$id]);

$errors = [];

// ---------- Hapus ----------
if (is_post() && ($_POST['aksi'] ?? '') === 'hapus' && $edit) {
    csrf_check();
    if ($ada_pesanan) {
        flash('error', 'Mobil masih punya pesanan aktif. Selesaikan atau batalkan pesanan itu dulu.');
        redirect('admin/mobil_form.php?id=' . $id);
    }
    if ($ada_riwayat) {
        // Riwayat sewa tetap disimpan, mobil hanya disembunyikan
        db_exec("UPDATE mobil SET is_active = 0, status = 'Nonaktif' WHERE id_mobil = ?", [$id]);
        flash('success', nama_mobil($m) . ' dihapus dari armada. Riwayat sewanya tetap tersimpan.');
    } else {
        db_exec("DELETE FROM mobil WHERE id_mobil = ?", [$id]);
        hapus_file($m['foto']);
        flash('success', nama_mobil($m) . ' dihapus.');
    }
    redirect('admin/mobil_list.php');
}

// ---------- Simpan ----------
$val = $m ?? ['plat_nomor' => '', 'merk' => '', 'model' => '', 'tahun' => date('Y'), 'tarif_per_hari' => '', 'status' => 'Tersedia',
              'kondisi' => 'Baik', 'warna' => '', 'jumlah_kursi' => 5, 'transmisi' => 'Manual', 'foto' => null];

if (is_post() && ($_POST['aksi'] ?? '') === 'simpan') {
    csrf_check();
    $val = array_merge($val, [
        'plat_nomor'     => strtoupper(preg_replace('/\s+/', ' ', trim($_POST['plat_nomor'] ?? ''))),
        'merk'           => trim($_POST['merk'] ?? ''),
        'model'          => trim($_POST['model'] ?? ''),
        'tahun'          => (int)($_POST['tahun'] ?? 0),
        'tarif_per_hari' => (float)($_POST['tarif_per_hari'] ?? 0),
        'status'         => $_POST['status'] ?? 'Tersedia',
        'kondisi'        => $_POST['kondisi'] ?? 'Baik',
        'warna'          => trim($_POST['warna'] ?? ''),
        'jumlah_kursi'   => (int)($_POST['jumlah_kursi'] ?? 5),
        'transmisi'      => $_POST['transmisi'] ?? 'Manual',
    ]);

    if (!preg_match('/^[A-Z]{1,2} \d{1,4} [A-Z]{0,3}$/', $val['plat_nomor'])) $errors[] = 'Format plat nomor seperti "BG 1234 AB".';
    elseif (db_val("SELECT 1 FROM mobil WHERE plat_nomor = ? AND id_mobil <> ?", [$val['plat_nomor'], $id])) $errors[] = 'Plat nomor sudah terdaftar.';
    if ($val['merk'] === '') $errors[] = 'Isi merk.';
    if ($val['model'] === '') $errors[] = 'Isi model.';
    if ($val['tahun'] < 1990 || $val['tahun'] > (int)date('Y') + 1) $errors[] = 'Tahun tidak valid.';
    if ($val['tarif_per_hari'] < 50000) $errors[] = 'Tarif per hari minimal Rp50.000.';
    if ($val['jumlah_kursi'] < 2 || $val['jumlah_kursi'] > 20) $errors[] = 'Jumlah kursi 2–20.';
    if (!in_array($val['transmisi'], ['Manual', 'Otomatis'], true)) $errors[] = 'Pilih transmisi.';
    if (!in_array($val['kondisi'], ['Baik', 'Rusak Ringan', 'Rusak Berat'], true)) $errors[] = 'Pilih kondisi.';

    // Status 'Disewa' hanya diatur sistem saat serah terima
    $status_pilihan = $sedang_disewa ? ['Disewa'] : ['Tersedia', 'Maintenance', 'Nonaktif'];
    if (!in_array($val['status'], $status_pilihan, true)) $val['status'] = $sedang_disewa ? 'Disewa' : 'Tersedia';

    $foto_baru = null;
    if (!$errors) {
        [$foto_baru, $err] = simpan_upload($_FILES['foto'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'uploads/cars', 'car');
        if ($err) $errors[] = $err;
    }

    if (!$errors) {
        $foto = $foto_baru ?? $val['foto'];
        if (!empty($_POST['hapus_foto']) && !$foto_baru) $foto = null;
        $data = [$val['plat_nomor'], $val['merk'], $val['model'], $val['tahun'], $val['tarif_per_hari'], $val['status'],
                 $val['kondisi'], $val['warna'] ?: null, $val['jumlah_kursi'], $val['transmisi'], $foto];
        if ($edit) {
            db_exec("UPDATE mobil SET plat_nomor=?, merk=?, model=?, tahun=?, tarif_per_hari=?, status=?, kondisi=?, warna=?, jumlah_kursi=?, transmisi=?, foto=? WHERE id_mobil=?",
                array_merge($data, [$id]));
            if ($foto !== $m['foto']) hapus_file($m['foto']);
            flash('success', 'Perubahan ' . $val['merk'] . ' ' . $val['model'] . ' disimpan.');
        } else {
            $id = db_exec("INSERT INTO mobil (plat_nomor, merk, model, tahun, tarif_per_hari, status, kondisi, warna, jumlah_kursi, transmisi, foto)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?)", $data);
            flash('success', $val['merk'] . ' ' . $val['model'] . ' ditambahkan ke armada.');
        }
        redirect('admin/mobil_list.php');
    } elseif ($foto_baru) {
        hapus_file($foto_baru);
    }
}

$page_title = $edit ? 'Ubah ' . nama_mobil($m) : 'Tambah mobil';
$nav_active = 'mobil';
include __DIR__ . '/../includes/admin_header.php';
?>

<a class="back-link" href="<?= url('admin/mobil_list.php') ?>"><?= icon('arrow-left') ?>Armada</a>
<div class="page-head">
    <div><h1><?= $edit ? 'Ubah mobil' : 'Tambah mobil' ?></h1>
        <?php if ($edit): ?><p><?= e(nama_mobil($m)) ?>, <?= e($m['plat_nomor']) ?></p><?php endif; ?></div>
    <?php if ($edit): ?>
        <form method="post" data-confirm="Hapus <?= e(nama_mobil($m)) ?> dari armada?">
            <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus">
            <button class="btn btn-danger" type="submit" <?= $ada_pesanan ? 'disabled title="Masih ada pesanan aktif"' : '' ?>><?= icon('trash') ?>Hapus mobil</button>
        </form>
    <?php endif; ?>
</div>

<?php if ($errors): ?>
    <div class="form-errors" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="layout-main-side" novalidate>
    <?= csrf_field() ?><input type="hidden" name="aksi" value="simpan">
    <div class="panel">
        <div class="panel-head"><h2>Data mobil</h2></div>
        <div class="panel-body form-grid">
            <div class="field">
                <label for="plat_nomor">Plat nomor <span class="req">*</span></label>
                <input type="text" id="plat_nomor" name="plat_nomor" value="<?= e($val['plat_nomor']) ?>" placeholder="BG 1234 AB" required style="text-transform:uppercase">
            </div>
            <div class="field">
                <label for="tarif_per_hari">Tarif per hari <span class="req">*</span></label>
                <div class="input-group"><span class="prefix">Rp</span><input type="number" id="tarif_per_hari" name="tarif_per_hari" min="50000" step="5000" value="<?= e($val['tarif_per_hari'] !== '' ? (int)$val['tarif_per_hari'] : '') ?>" required></div>
            </div>
            <div class="field">
                <label for="merk">Merk <span class="req">*</span></label>
                <input type="text" id="merk" name="merk" value="<?= e($val['merk']) ?>" placeholder="Toyota" required>
            </div>
            <div class="field">
                <label for="model">Model <span class="req">*</span></label>
                <input type="text" id="model" name="model" value="<?= e($val['model']) ?>" placeholder="Avanza" required>
            </div>
            <div class="field">
                <label for="tahun">Tahun</label>
                <input type="number" id="tahun" name="tahun" min="1990" max="<?= date('Y') + 1 ?>" value="<?= e($val['tahun']) ?>">
            </div>
            <div class="field">
                <label for="warna">Warna</label>
                <input type="text" id="warna" name="warna" value="<?= e($val['warna']) ?>" placeholder="Hitam">
            </div>
            <div class="field">
                <label for="transmisi">Transmisi</label>
                <select id="transmisi" name="transmisi">
                    <?php foreach (['Manual', 'Otomatis'] as $o): ?><option <?= $val['transmisi'] === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="jumlah_kursi">Jumlah kursi</label>
                <input type="number" id="jumlah_kursi" name="jumlah_kursi" min="2" max="20" value="<?= (int)$val['jumlah_kursi'] ?>">
            </div>
            <div class="field">
                <label for="status">Status</label>
                <?php if ($sedang_disewa): ?>
                    <input type="hidden" name="status" value="Disewa">
                    <input type="text" id="status" value="Disewa (sedang dipakai)" disabled>
                    <span class="hint">Berubah otomatis saat mobil dikembalikan.</span>
                <?php else: ?>
                    <select id="status" name="status">
                        <?php foreach (['Tersedia' => 'Tersedia', 'Maintenance' => 'Maintenance (perawatan)', 'Nonaktif' => 'Nonaktif (tidak disewakan)'] as $k => $o): ?>
                            <option value="<?= $k ?>" <?= $val['status'] === $k ? 'selected' : '' ?>><?= $o ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="hint">Mobil Maintenance/Nonaktif tidak tampil di katalog.</span>
                <?php endif; ?>
            </div>
            <div class="field">
                <label for="kondisi">Kondisi</label>
                <select id="kondisi" name="kondisi">
                    <?php foreach (['Baik', 'Rusak Ringan', 'Rusak Berat'] as $o): ?><option <?= $val['kondisi'] === $o ? 'selected' : '' ?>><?= $o ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="panel-foot btn-row" style="justify-content:flex-end">
            <a class="btn btn-ghost" href="<?= url('admin/mobil_list.php') ?>">Batal</a>
            <button class="btn btn-primary" type="submit"><?= $edit ? 'Simpan perubahan' : 'Tambah mobil' ?></button>
        </div>
    </div>

    <aside class="panel">
        <div class="panel-head"><h2>Foto</h2></div>
        <div class="panel-body stack">
            <img id="foto-preview" class="file-preview" style="width:100%;max-height:220px;object-fit:cover;margin:0"
                 src="<?= $edit ? foto_mobil($m) : '' ?>" alt="Foto mobil" <?= $edit ? '' : 'hidden' ?>>
            <div class="field">
                <label for="foto"><?= $edit && $m['foto'] ? 'Ganti foto' : 'Unggah foto' ?></label>
                <input type="file" id="foto" name="foto" accept=".jpg,.jpeg,.png,.webp" data-preview="foto-preview">
                <span class="hint">JPG, PNG, atau WEBP, maksimal 5 MB. Tanpa foto, dipakai gambar contoh sesuai warna.</span>
            </div>
            <?php if ($edit && $m['foto']): ?>
                <label class="check"><input type="checkbox" name="hapus_foto" value="1">Hapus foto saat ini</label>
            <?php endif; ?>
        </div>
    </aside>
</form>

<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
