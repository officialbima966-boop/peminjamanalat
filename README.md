# Peminjaman Alat

Aplikasi web PHP + MySQL/MariaDB untuk peminjaman alat laboratorium, dibuat mengikuti database `db_peminjaman_alat`.

## Cara memasang (XAMPP)

1. Salin folder `peminjaman_alat` ke `C:\xampp\htdocs\`.
2. Buka phpMyAdmin, buat database kosong bernama `db_peminjaman_alat`, lalu impor `database/db_peminjaman_alat.sql`.
3. Jika perlu, ubah kredensial di `config.php` (bawaan: host `127.0.0.1`, user `root`, tanpa password).
4. Buka `http://localhost/peminjaman_alat/`.

Kebutuhan: PHP 8.0 atau lebih baru dengan ekstensi `pdo_mysql`, serta MariaDB 10.4 / MySQL 5.7 atau lebih baru.

## Akun contoh (dari database)

| Peran | Username | Password |
|---|---|---|
| Admin | `admin` | `admin123` |
| Petugas | `petugas1` | `petugas123` |
| Peminjam | `siswa1`, `siswa2` | `siswa123` |

Hash SHA-256 pada tabel `users` tetap diterima. Setelah login berhasil, hash akun itu otomatis diganti dengan bcrypt. Segera ganti password contoh di menu Pengguna.

## Hak akses per peran

| Menu | Admin | Petugas | Peminjam |
|---|---|---|---|
| Dashboard | ✔ | ✔ | ✔ (ringkasan pribadi) |
| Katalog alat (lihat) | ✔ | ✔ | ✔ |
| Tambah / ubah / hapus alat | ✔ | ✔ | – |
| Ajukan peminjaman | – | – | ✔ |
| Setujui / tolak peminjaman | ✔ | ✔ | – |
| Catat pengembalian | ✔ | ✔ | – |
| Laporan + ekspor CSV | ✔ | ✔ | – |
| Kategori, Pengguna, Log aktivitas | ✔ | – | – |

## Keselarasan dengan database

| Fitur aplikasi | Objek database yang dipakai |
|---|---|
| Ajukan peminjaman (maks. 3 aktif) | `sp_ajukan_peminjaman`, `fn_pinjam_aktif` |
| Setujui peminjaman (stok berkurang) | `sp_setujui_peminjaman` |
| Tolak peminjaman dengan alasan | `sp_tolak_peminjaman` |
| Pengembalian, denda, stok bertambah | `sp_proses_pengembalian`, `fn_hitung_denda`, trigger `trg_pengembalian_ai` |
| Denda berjalan untuk pinjaman terlambat | `fn_hitung_denda` (Rp 2.000 per hari per unit) |
| Katalog dan stok | view `v_inventaris_alat` |
| Laporan | view `v_laporan_peminjaman` |
| Log aktivitas | tabel `log_aktivitas`, diisi trigger `trg_peminjaman_ai_log` dan `trg_peminjaman_au_log` |
| Barcode otomatis | trigger `trg_alat_bi_barcode` |

Aturan bisnis tetap dijaga di database. Aplikasi hanya menambah validasi di sisi form dan menampilkan pesan dari prosedur dengan bahasa yang mudah dipahami.

## Catatan

- Semua query memakai prepared statement, form dilindungi token CSRF, dan peran diperiksa di setiap halaman.
- Dump phpMyAdmin tidak menyertakan constraint `CHECK` pada tabel `alat`, `peminjaman`, dan `pengembalian` (ditandai dengan `) ;`). Validasi stok, jumlah, dan tanggal di aplikasi menutup celah ini. Jika constraint aslinya masih ada di database Anda, tidak ada yang perlu diubah.
- Kunci tabel `pengembalian` bersifat unik per peminjaman, sehingga satu peminjaman hanya bisa dikembalikan sekali.
