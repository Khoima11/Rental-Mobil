# RentalMobil (versi perbaikan)

Aplikasi rental mobil berbasis **PHP native + MySQL/MariaDB**, tanpa framework
(tanpa Laravel, tanpa Bootstrap, tanpa jQuery). CSS dan JavaScript ditulis sendiri.

## Cara menjalankan (XAMPP)

1. Salin folder `rentalmobil` ke `C:\xampp\htdocs\`.
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin`, buat database `rental_mobil`
   (jika sudah ada versi lama, sebaiknya di-*backup* lalu dikosongkan).
4. Pilih database itu, buka tab **Import**, pilih `database/rental_mobil.sql`, klik **Go**.
   File ini membuat ulang semua tabel dan mengisi kembali data lama yang sudah dirapikan.
5. Buka `http://localhost/rentalmobil/`.

Login admin: **admin / admin123**. Akun pelanggan lama tetap bisa masuk dengan kata sandi lamanya.

Pengaturan (koneksi database, nama usaha, rekening, persentase DP, denda) ada di
`includes/config.php`. Butuh PHP 8.0 atau lebih baru.

## Alur kerja

```
Pelanggan pesan ──► Diproses ──► bayar DP 30% (unggah bukti)
                                     │
                     admin verifikasi pembayaran (terima / tolak + alasan)
                                     │
             admin "Serahkan mobil" (catat kondisi awal) ──► Berjalan
                                     │
   admin "Proses pengembalian" (tanggal, kondisi, biaya kerusakan) ──► Selesai
        └─ denda telat dihitung otomatis, reputasi pelanggan naik/turun
                                     │
                    pelanggan melunasi sisa ──► Lunas, invoice siap cetak
```

- **Diproses**: pelanggan bisa membatalkan selama belum ada pembayaran. Admin bisa membatalkan kapan saja (dengan alasan).
- **Ketersediaan mobil** dicek berdasarkan bentrok tanggal, bukan hanya status mobil. Mobil yang dipesan untuk minggu depan tetap bisa disewa orang lain hari ini.
- **Pembayaran** dari pelanggan berstatus *Menunggu* sampai diverifikasi admin. Pembayaran tunai/kartu di kantor dicatat admin dan langsung diterima. Hanya pembayaran *Diterima* yang mengurangi tagihan.
- **Denda telat** = jumlah hari telat × tarif harian mobil × `DENDA_PERSEN_PER_HARI` (bawaan 100%), per mobil.
- **Tunggakan**: pelanggan yang masih punya sisa tagihan dari penyewaan selesai tidak bisa membuat pesanan baru.
- **Reputasi** (0–10): +1 jika tepat waktu, −1 s/d −3 jika terlambat. Di bawah 2, pemesanan online diblokir. Admin bisa mengubah manual (tercatat di log).

## Struktur folder

```
rentalmobil/
├── index.php, mobil_list.php, mobil_detail.php        halaman publik
├── login.php, register.php, logout.php
├── dashboard.php, rental_buat.php, rental_list.php,   halaman pelanggan
│   rental_detail.php, rental_batal.php,
│   pembayaran_form.php, pembayaran_list.php, profil.php
├── invoice.php, bukti.php                             dipakai pelanggan & admin
├── admin/
│   ├── index.php              ringkasan & daftar tindakan
│   ├── rental_list.php        semua penyewaan (filter status, terlambat)
│   ├── rental_detail.php      serah terima, pengembalian, pembatalan, catat bayar
│   ├── rental_aksi.php        proses aksi di atas
│   ├── pembayaran_list.php    antrean verifikasi
│   ├── pembayaran_aksi.php
│   ├── mobil_list.php, mobil_form.php
│   ├── pelanggan_list.php, pelanggan_detail.php
│   └── laporan.php            laporan periode + unduh CSV (Excel)
├── includes/
│   ├── config.php             PENGATURAN
│   ├── init.php               dipanggil di setiap halaman
│   ├── db.php                 koneksi + fungsi db_all/db_one/db_exec
│   ├── functions.php          format rupiah/tanggal, CSRF, flash, upload, ikon
│   ├── rental.php             LOGIKA BISNIS (tagihan, ketersediaan, denda, reputasi)
│   └── header/footer, admin_header/admin_footer, car_card.php
├── assets/css/app.css, assets/js/app.js, assets/img/
├── uploads/cars/              foto mobil
├── uploads/bukti/             bukti pembayaran (tidak bisa diakses langsung)
└── database/rental_mobil.sql
```

## Perubahan database

| Tabel | Perubahan |
|---|---|
| `pembayaran` | + `status_verifikasi`, `dicatat_oleh`, `catatan_verifikasi`, `diverifikasi_at` |
| `rental_mobil` | + `biaya_kerusakan`; nilai `status_denda` kosong diperbaiki |
| `mobil` | + `jumlah_kursi`; nilai `kondisi` kosong diperbaiki |
| `log_reputasi` | tabel baru |
| Trigger | `trg_update_total_biaya` (tetap) dan `trg_rental_status_mobil` (baru, menggantikan 4 trigger lama) |

## Keamanan yang ditambahkan

- Semua query memakai *prepared statement* (sebelumnya ada SQL injection di ekspor laporan).
- Token CSRF di semua form; aksi yang mengubah data hanya lewat POST.
- Cek kepemilikan data: pelanggan tidak bisa membuka penyewaan, invoice, atau bukti bayar milik orang lain.
- Upload dicek berdasarkan isi file (MIME), bukan ekstensi; folder upload tidak bisa menjalankan PHP.
- `session_regenerate_id` saat login; akun yang diblokir admin langsung keluar.
- Semua output di-*escape* dengan `htmlspecialchars`.
