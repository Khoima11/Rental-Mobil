<?php
/**
 * =====================================================================
 *  LOGIKA BISNIS PENYEWAAN
 *  Semua perhitungan tagihan, ketersediaan mobil, denda, dan reputasi
 *  dipusatkan di sini supaya hasilnya sama di semua halaman.
 * =====================================================================
 *
 *  Alur penyewaan:
 *   1. Pelanggan memesan          -> rental 'Diproses'
 *   2. Pelanggan bayar DP/lunas   -> pembayaran 'Menunggu' (verifikasi admin)
 *   3. Admin verifikasi bayar     -> pembayaran 'Diterima'
 *   4. Admin serahkan mobil       -> rental 'Berjalan' (syarat: DP minimal diterima)
 *   5. Admin proses pengembalian  -> rental 'Selesai', denda telat & kerusakan dihitung
 *   6. Pelanggan lunasi sisa      -> tagihan lunas
 *   Pembatalan hanya saat 'Diproses'.
 */

/**
 * Potongan SQL untuk total pembayaran diterima / menunggu / denda per rental.
 * Dipakai sebagai subquery dengan alias tabel rental `r`.
 */
const SQL_TERBAYAR = "(SELECT COALESCE(SUM(pb.jumlah_bayar),0) FROM pembayaran pb WHERE pb.id_rental = r.id_rental AND pb.status_verifikasi = 'Diterima')";
const SQL_MENUNGGU = "(SELECT COALESCE(SUM(pb.jumlah_bayar),0) FROM pembayaran pb WHERE pb.id_rental = r.id_rental AND pb.status_verifikasi = 'Menunggu')";
const SQL_DENDA    = "(SELECT COALESCE(SUM(x.denda + x.biaya_kerusakan),0) FROM rental_mobil x WHERE x.id_rental = r.id_rental)";
const SQL_TAGIHAN  = "(CASE WHEN r.status = 'Dibatalkan' THEN 0 ELSE r.total_biaya + " . SQL_DENDA . " END)";

/** Jumlah hari sewa antara dua tanggal (minimal 1). */
function hitung_durasi(string $mulai, string $kembali): int
{
    $d = (new DateTime($mulai))->diff(new DateTime($kembali))->days;
    return max(1, (int)$d);
}

/** Uang muka minimal untuk sebuah biaya sewa. */
function dp_minimal($biaya_sewa): float
{
    return (float)(ceil(((float)$biaya_sewa * DP_PERSEN / 100) / 1000) * 1000); // dibulatkan ke atas per Rp1.000
}

/** Denda keterlambatan satu mobil. */
function hitung_denda_telat($tarif_harian, int $hari_telat): float
{
    return max(0, $hari_telat) * (float)$tarif_harian * DENDA_PERSEN_PER_HARI / 100;
}

/**
 * Ambil satu rental lengkap dengan ringkasan keuangannya.
 * Kembalikan null jika tidak ada.
 */
function rental_get(int $id_rental): ?array
{
    $r = db_one(
        "SELECT r.*, p.nama_pelanggan, p.no_hp, p.no_ktp, p.alamat, p.reputasi, p.id_user,
                " . SQL_TERBAYAR . " AS terbayar,
                " . SQL_MENUNGGU . " AS menunggu,
                " . SQL_DENDA . " AS total_denda
         FROM rental r JOIN pelanggan p ON p.id_pelanggan = r.id_pelanggan
         WHERE r.id_rental = ?",
        [$id_rental]
    );
    return $r ? rental_hitung($r) : null;
}

/**
 * Lengkapi baris rental (yang punya kolom total_biaya, status, terbayar, menunggu, total_denda)
 * dengan angka-angka turunan.
 */
function rental_hitung(array $r): array
{
    $batal = $r['status'] === 'Dibatalkan';
    $r['biaya_sewa']   = (float)$r['total_biaya'];
    $r['total_denda']  = $batal ? 0.0 : (float)($r['total_denda'] ?? 0);
    $r['total_tagihan'] = $batal ? 0.0 : $r['biaya_sewa'] + $r['total_denda'];
    $r['terbayar']     = (float)($r['terbayar'] ?? 0);
    $r['menunggu']     = (float)($r['menunggu'] ?? 0);
    $r['sisa']         = max(0, $r['total_tagihan'] - $r['terbayar']);
    $r['bisa_dibayar'] = max(0, $r['total_tagihan'] - $r['terbayar'] - $r['menunggu']);
    $r['dp_minimal']   = dp_minimal($r['biaya_sewa']);
    $r['dp_terpenuhi'] = $r['terbayar'] >= $r['dp_minimal'];

    if ($batal)                    $r['status_bayar'] = '–';
    elseif ($r['terbayar'] <= 0)   $r['status_bayar'] = 'Belum bayar';
    elseif ($r['sisa'] <= 0)       $r['status_bayar'] = 'Lunas';
    elseif ($r['status'] === 'Selesai') $r['status_bayar'] = 'Ada tunggakan';
    else                           $r['status_bayar'] = 'DP';

    // Keterlambatan (untuk rental yang masih berjalan)
    $r['hari_telat'] = 0;
    if ($r['status'] === 'Berjalan') {
        $today = new DateTime('today');
        $due = new DateTime($r['tanggal_estimasi_kembali']);
        if ($today > $due) $r['hari_telat'] = $due->diff($today)->days;
    } elseif ($r['status'] === 'Selesai' && $r['tanggal_kembali_actual']) {
        $due = new DateTime($r['tanggal_estimasi_kembali']);
        $act = new DateTime($r['tanggal_kembali_actual']);
        if ($act > $due) $r['hari_telat'] = $due->diff($act)->days;
    }
    return $r;
}

/** Daftar mobil dalam satu rental. */
function rental_mobil_list(int $id_rental): array
{
    return db_all(
        "SELECT rm.*, m.plat_nomor, m.merk, m.model, m.warna, m.foto, m.transmisi, m.jumlah_kursi, m.status AS status_mobil
         FROM rental_mobil rm JOIN mobil m ON m.id_mobil = rm.id_mobil
         WHERE rm.id_rental = ? ORDER BY rm.id_rental_mobil",
        [$id_rental]
    );
}

function rental_pembayaran_list(int $id_rental): array
{
    return db_all("SELECT * FROM pembayaran WHERE id_rental = ? ORDER BY tanggal_bayar, id_pembayaran", [$id_rental]);
}

/**
 * Cek mobil mana saja yang BENTROK jadwalnya pada rentang tanggal tertentu.
 * Bentrok = mobil ada di rental 'Diproses' atau 'Berjalan' yang tanggalnya beririsan.
 * Rental 'Berjalan' yang sudah lewat jatuh tempo dianggap masih memakai mobil sampai hari ini.
 * Mengembalikan array id_mobil.
 */
function mobil_bentrok(array $id_mobil, string $mulai, string $kembali, int $kecuali_rental = 0): array
{
    if (!$id_mobil) return [];
    $id_mobil = array_map('intval', $id_mobil);
    $ph = implode(',', array_fill(0, count($id_mobil), '?'));
    $rows = db_all(
        "SELECT DISTINCT rm.id_mobil
         FROM rental_mobil rm JOIN rental r ON r.id_rental = rm.id_rental
         WHERE rm.id_mobil IN ($ph)
           AND r.id_rental <> ?
           AND r.status IN ('Diproses','Berjalan')
           AND r.tanggal_mulai < ?
           AND (CASE WHEN r.status = 'Berjalan' THEN GREATEST(r.tanggal_estimasi_kembali, CURDATE())
                     ELSE r.tanggal_estimasi_kembali END) > ?",
        array_merge($id_mobil, [$kecuali_rental, $kembali, $mulai])
    );
    return array_map('intval', array_column($rows, 'id_mobil'));
}

/** Semua mobil yang bisa disewa (aktif, tidak maintenance/nonaktif). */
function mobil_aktif(string $where = '', array $params = [], string $order = 'm.merk, m.model'): array
{
    return db_all(
        "SELECT m.* FROM mobil m
         WHERE m.is_active = 1 AND m.status IN ('Tersedia','Disewa') $where
         ORDER BY $order",
        $params
    );
}

/**
 * Validasi rentang tanggal pemesanan. Mengembalikan pesan error atau null.
 */
function validasi_tanggal_sewa(string $mulai, string $kembali): ?string
{
    $fmt = fn($d) => DateTime::createFromFormat('Y-m-d', $d) !== false;
    if (!$mulai || !$kembali || !$fmt($mulai) || !$fmt($kembali)) return 'Isi tanggal ambil dan tanggal kembali.';
    if ($mulai < date('Y-m-d')) return 'Tanggal ambil tidak boleh sebelum hari ini.';
    if ($kembali <= $mulai) return 'Tanggal kembali harus setelah tanggal ambil (minimal 1 hari).';
    if (hitung_durasi($mulai, $kembali) > MAKS_HARI_SEWA) return 'Durasi sewa maksimal ' . MAKS_HARI_SEWA . ' hari per pemesanan.';
    return null;
}

/**
 * Tunggakan pelanggan: rental yang sudah selesai tetapi tagihannya belum lunas.
 */
function pelanggan_tunggakan(int $id_pelanggan): array
{
    $rows = db_all(
        "SELECT r.*, " . SQL_TERBAYAR . " AS terbayar, " . SQL_MENUNGGU . " AS menunggu, " . SQL_DENDA . " AS total_denda
         FROM rental r WHERE r.id_pelanggan = ? AND r.status = 'Selesai'",
        [$id_pelanggan]
    );
    $hasil = [];
    foreach ($rows as $r) {
        $r = rental_hitung($r);
        if ($r['sisa'] > 0) $hasil[] = $r;
    }
    return $hasil;
}

/**
 * Setelah ada pembayaran diterima: tandai denda sudah dibayar bila tagihan lunas.
 */
function sinkron_status_denda(int $id_rental): void
{
    $r = rental_get($id_rental);
    if (!$r || $r['status'] !== 'Selesai') return;
    if ($r['sisa'] <= 0) {
        db_exec("UPDATE rental_mobil SET status_denda = 'Sudah Dibayar'
                 WHERE id_rental = ? AND (denda + biaya_kerusakan) > 0", [$id_rental]);
    } else {
        db_exec("UPDATE rental_mobil SET status_denda = 'Belum Dibayar'
                 WHERE id_rental = ? AND (denda + biaya_kerusakan) > 0", [$id_rental]);
    }
}

/** Ubah reputasi pelanggan (dibatasi 0..REPUTASI_MAKS) dan catat lognya. */
function ubah_reputasi(int $id_pelanggan, int $perubahan, string $alasan): void
{
    if ($perubahan === 0) return;
    $lama = (int)db_val("SELECT reputasi FROM pelanggan WHERE id_pelanggan = ?", [$id_pelanggan]);
    $baru = max(0, min(REPUTASI_MAKS, $lama + $perubahan));
    if ($baru === $lama) return;
    db_exec("UPDATE pelanggan SET reputasi = ? WHERE id_pelanggan = ?", [$baru, $id_pelanggan]);
    db_exec("INSERT INTO log_reputasi (id_pelanggan, perubahan, reputasi_baru, alasan) VALUES (?, ?, ?, ?)",
        [$id_pelanggan, $baru - $lama, $baru, $alasan]);
}

/** Langkah-langkah penyewaan untuk ditampilkan sebagai progres. */
function rental_langkah(array $r): array
{
    $s = $r['status'];
    return [
        ['judul' => 'Dipesan',            'ket' => tgl($r['created_at']),
         'done' => true],
        ['judul' => 'DP ' . DP_PERSEN . '% diterima', 'ket' => $r['dp_terpenuhi'] ? rupiah($r['terbayar']) . ' masuk' : 'Minimal ' . rupiah($r['dp_minimal']),
         'done' => $r['dp_terpenuhi'] || in_array($s, ['Berjalan', 'Selesai'])],
        ['judul' => 'Mobil diserahkan',   'ket' => tgl($r['tanggal_mulai']),
         'done' => in_array($s, ['Berjalan', 'Selesai'])],
        ['judul' => 'Mobil dikembalikan', 'ket' => $r['tanggal_kembali_actual'] ? tgl($r['tanggal_kembali_actual']) : 'Jadwal ' . tgl($r['tanggal_estimasi_kembali']),
         'done' => $s === 'Selesai'],
        ['judul' => 'Lunas',              'ket' => $r['sisa'] > 0 ? 'Sisa ' . rupiah($r['sisa']) : ($s === 'Selesai' ? 'Tagihan selesai' : 'Sudah dibayar penuh'),
         'done' => $s === 'Selesai' && $r['sisa'] <= 0],
    ];
}
