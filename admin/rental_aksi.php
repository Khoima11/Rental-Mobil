<?php
/**
 * Aksi admin terhadap satu penyewaan:
 *   serahkan     Diproses -> Berjalan (catat kondisi awal)
 *   kembali      Berjalan -> Selesai  (hitung denda telat, kerusakan, reputasi)
 *   batal        Diproses -> Dibatalkan
 *   catat_bayar  catat pembayaran di kantor (langsung diterima)
 */
require_once __DIR__ . '/../includes/init.php';
require_admin();
if (!is_post()) redirect('admin/rental_list.php');
csrf_check();

$id   = (int)($_POST['id'] ?? 0);
$aksi = $_POST['aksi'] ?? '';
$r = rental_get($id);
if (!$r) {
    flash('error', 'Penyewaan tidak ditemukan.');
    redirect('admin/rental_list.php');
}
$balik = 'admin/rental_detail.php?id=' . $id;
$mobil = rental_mobil_list($id);

try {
    switch ($aksi) {

        // ------------------------------------------------------------------
        case 'serahkan':
            if ($r['status'] !== 'Diproses') throw new RuntimeException('Hanya pesanan berstatus Diproses yang bisa diserahkan.');
            if (!$r['dp_terpenuhi']) throw new RuntimeException('DP minimal ' . rupiah($r['dp_minimal']) . ' belum diterima.');
            if (date('Y-m-d') < $r['tanggal_mulai']) throw new RuntimeException('Mobil baru bisa diserahkan mulai ' . tgl($r['tanggal_mulai']) . '.');
            foreach ($mobil as $m) {
                if ($m['status_mobil'] !== 'Tersedia') {
                    throw new RuntimeException(nama_mobil($m) . ' berstatus ' . $m['status_mobil'] . ', belum bisa diserahkan.');
                }
            }
            $kondisi = (array)($_POST['kondisi_awal'] ?? []);
            $conn->begin_transaction();
            foreach ($mobil as $m) {
                $k = trim($kondisi[$m['id_rental_mobil']] ?? '') ?: 'Baik';
                db_exec("UPDATE rental_mobil SET kondisi_awal = ? WHERE id_rental_mobil = ?", [mb_substr($k, 0, 200), (int)$m['id_rental_mobil']]);
            }
            // trigger trg_rental_status_mobil mengubah status mobil menjadi 'Disewa'
            db_exec("UPDATE rental SET status = 'Berjalan' WHERE id_rental = ? AND status = 'Diproses'", [$id]);
            $conn->commit();
            flash('success', 'Mobil diserahkan. ' . kode_rental($id) . ' sekarang berjalan sampai ' . tgl($r['tanggal_estimasi_kembali']) . '.');
            break;

        // ------------------------------------------------------------------
        case 'kembali':
            if ($r['status'] !== 'Berjalan') throw new RuntimeException('Hanya penyewaan yang berjalan yang bisa dikembalikan.');
            $tgl = $_POST['tanggal_kembali'] ?? date('Y-m-d');
            if (!DateTime::createFromFormat('Y-m-d', $tgl) || $tgl < $r['tanggal_mulai'] || $tgl > date('Y-m-d')) {
                throw new RuntimeException('Tanggal kembali harus antara tanggal ambil dan hari ini.');
            }
            $telat = 0;
            if ($tgl > $r['tanggal_estimasi_kembali']) {
                $telat = (new DateTime($r['tanggal_estimasi_kembali']))->diff(new DateTime($tgl))->days;
            }
            $kondisi_in = (array)($_POST['kondisi'] ?? []);
            $biaya_in   = (array)($_POST['biaya_kerusakan'] ?? []);
            $catatan_in = (array)($_POST['catatan'] ?? []);
            $valid_kondisi = ['Baik', 'Rusak Ringan', 'Rusak Berat'];

            $conn->begin_transaction();
            $total_denda = 0;
            foreach ($mobil as $m) {
                $k = (int)$m['id_rental_mobil'];
                $kondisi = in_array($kondisi_in[$k] ?? '', $valid_kondisi, true) ? $kondisi_in[$k] : 'Baik';
                $biaya   = max(0, (float)($biaya_in[$k] ?? 0));
                $catatan = trim($catatan_in[$k] ?? '');
                $denda   = hitung_denda_telat($m['tarif_harian'], $telat);
                $total_denda += $denda + $biaya;
                db_exec(
                    "UPDATE rental_mobil SET kondisi_akhir = ?, denda = ?, biaya_kerusakan = ?, status_denda = ? WHERE id_rental_mobil = ?",
                    [mb_substr($kondisi . ($catatan !== '' ? ': ' . $catatan : ''), 0, 255), $denda, $biaya,
                     ($denda + $biaya) > 0 ? 'Belum Dibayar' : 'Tidak ada Denda', $k]
                );
            }
            // trigger trg_rental_status_mobil mengembalikan status mobil menjadi 'Tersedia'
            db_exec("UPDATE rental SET status = 'Selesai', tanggal_kembali_actual = ? WHERE id_rental = ? AND status = 'Berjalan'", [$tgl, $id]);

            // Perbarui kondisi mobil; yang rusak masuk perawatan
            foreach ($mobil as $m) {
                $kondisi = in_array($kondisi_in[$m['id_rental_mobil']] ?? '', $valid_kondisi, true) ? $kondisi_in[$m['id_rental_mobil']] : 'Baik';
                db_exec("UPDATE mobil SET kondisi = ?, status = IF(? = 'Baik', status, 'Maintenance') WHERE id_mobil = ?",
                    [$kondisi, $kondisi, (int)$m['id_mobil']]);
            }

            // Reputasi
            if ($telat === 0) {
                ubah_reputasi((int)$r['id_pelanggan'], +1, 'Mengembalikan ' . kode_rental($id) . ' tepat waktu');
            } else {
                $turun = $telat === 1 ? 1 : ($telat <= 3 ? 2 : 3);
                ubah_reputasi((int)$r['id_pelanggan'], -$turun, 'Terlambat ' . $telat . ' hari mengembalikan ' . kode_rental($id));
            }
            sinkron_status_denda($id);
            $conn->commit();

            $r2 = rental_get($id);
            $pesan = 'Penyewaan selesai.';
            if ($total_denda > 0) $pesan .= ' Denda & kerusakan ' . rupiah($total_denda) . '.';
            $pesan .= $r2['sisa'] > 0 ? ' Sisa tagihan pelanggan ' . rupiah($r2['sisa']) . '.' : ' Tagihan sudah lunas.';
            flash($r2['sisa'] > 0 ? 'warning' : 'success', $pesan);
            break;

        // ------------------------------------------------------------------
        case 'batal':
            if ($r['status'] !== 'Diproses') throw new RuntimeException('Hanya pesanan berstatus Diproses yang bisa dibatalkan.');
            $alasan = trim($_POST['alasan'] ?? '');
            if ($alasan === '') throw new RuntimeException('Isi alasan pembatalan.');
            if ($r['terbayar'] > 0 && empty($_POST['setuju_refund'])) throw new RuntimeException('Centang konfirmasi pengembalian dana.');
            $conn->begin_transaction();
            db_exec("UPDATE rental SET status = 'Dibatalkan', cancellation_reason = ? WHERE id_rental = ?",
                ['Dibatalkan admin: ' . mb_substr($alasan, 0, 200), $id]);
            db_exec("UPDATE pembayaran SET status_verifikasi = 'Ditolak', catatan_verifikasi = 'Pesanan dibatalkan', diverifikasi_at = NOW()
                     WHERE id_rental = ? AND status_verifikasi = 'Menunggu'", [$id]);
            $conn->commit();
            flash('success', kode_rental($id) . ' dibatalkan.' . ($r['terbayar'] > 0 ? ' Jangan lupa kembalikan dana ' . rupiah($r['terbayar']) . '.' : ''));
            break;

        // ------------------------------------------------------------------
        case 'catat_bayar':
            if ($r['status'] === 'Dibatalkan') throw new RuntimeException('Pesanan dibatalkan.');
            $jumlah = (float)($_POST['jumlah_bayar'] ?? 0);
            $metode = $_POST['metode_pembayaran'] ?? '';
            if (!in_array($metode, ['Tunai', 'Transfer', 'E-Wallet', 'Kartu'], true)) throw new RuntimeException('Pilih metode pembayaran.');
            if ($jumlah <= 0 || $jumlah > $r['bisa_dibayar']) throw new RuntimeException('Nominal harus antara Rp1 dan ' . rupiah($r['bisa_dibayar']) . '.');
            [$bukti, $err] = simpan_upload($_FILES['bukti'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'uploads/bukti', 'kantor_' . $id, true);
            if ($err) throw new RuntimeException($err);
            $status_bayar = ($r['terbayar'] + $jumlah >= $r['total_tagihan']) ? 'Lunas' : 'DP';
            db_exec(
                "INSERT INTO pembayaran (id_rental, jumlah_bayar, metode_pembayaran, status_pembayaran, status_verifikasi, dicatat_oleh, diverifikasi_at, bukti_pembayaran)
                 VALUES (?, ?, ?, ?, 'Diterima', 'admin', NOW(), ?)",
                [$id, $jumlah, $metode, $status_bayar, $bukti]
            );
            sinkron_status_denda($id);
            flash('success', 'Pembayaran ' . rupiah($jumlah) . ' (' . $metode . ') dicatat.');
            break;

        default:
            throw new RuntimeException('Aksi tidak dikenal.');
    }
} catch (RuntimeException $ex) {
    try { $conn->rollback(); } catch (Throwable $t) {}
    flash('error', $ex->getMessage());
}
redirect($balik);
