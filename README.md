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
| Cetak label barcode | ✔ | ✔ | – |
| Tambah / ubah / hapus alat | ✔ | ✔ | – |
| Ajukan peminjaman | – | – | ✔ |
| Cetak struk peminjaman | ✔ | ✔ | – |
| Setujui / tolak peminjaman | ✔ | ✔ | – |
| Ajukan pengembalian | – | – | ✔ |
| Periksa / setujui pengembalian | ✔ | ✔ | – |
| Laporan + ekspor CSV | ✔ | ✔ | – |
| Backup / restore database | ✔ | ✔ | – |
| Kategori, Pengguna, Log aktivitas | ✔ | – | – |

## Keselarasan dengan database

| Fitur aplikasi | Objek database yang dipakai |
|---|---|
| Ajukan peminjaman (stok langsung dicadangkan; maks. 3 unit total dalam pengajuan menunggu dan pinjaman aktif) | `sp_ajukan_peminjaman`, `fn_pinjam_aktif` |
| Setujui peminjaman (stok yang dicadangkan dipertahankan) | `sp_setujui_peminjaman` |
| Tolak peminjaman dengan alasan (stok dikembalikan) | `sp_tolak_peminjaman` |
| Permintaan pengembalian siswa dan persetujuan petugas | `pengajuan_pengembalian`, `sp_ajukan_pengembalian`, `sp_setujui_pengembalian`, `sp_tolak_pengembalian` |
| Catat pengembalian, denda, stok bertambah | `sp_proses_pengembalian`, `fn_hitung_denda`, trigger `trg_pengembalian_ai` |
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
- Jika database sudah terpasang, jalankan `database/migrations/20261202_pengajuan_menunggu.sql` satu kali melalui phpMyAdmin → pilih database `db_peminjaman_alat` → tab SQL. Migrasi ini memperbarui prosedur agar pengajuan berstatus menunggu tidak menghalangi siswa mengajukan lagi; petugas tetap tidak dapat menyetujui lebih dari 3 pinjaman aktif per siswa.
- Untuk permintaan pengembalian siswa, jalankan `database/migrations/20261202_pengajuan_pengembalian.sql` satu kali dengan cara yang sama. Siswa mengajukan lewat menu **Ajukan pengembalian**; petugas memeriksa kondisi alat lalu menyetujui atau menolak. Stok baru bertambah setelah petugas menyetujui.
- Untuk mencadangkan stok sejak pengajuan pinjaman dikirim, jalankan `database/migrations/20261202_cadangkan_stok_peminjaman.sql` satu kali. Migrasi ini juga mencadangkan stok untuk pengajuan lama yang masih berstatus menunggu; jika stok alat tidak cukup untuk semua pengajuan itu, migrasi akan berhenti tanpa mengubah stok.
- Untuk membatasi jumlah barang yang menunggu dan sedang dipinjam menjadi maksimal 3 unit per siswa, jalankan `database/migrations/20261202_batas_3_barang.sql` satu kali. Pengajuan lama tidak dihapus atau diubah; jika jumlahnya sudah melebihi batas, petugas perlu menolak pengajuan menunggu yang berlebih dan/atau peminjam perlu mengembalikan alat sebelum kuota tersedia kembali.
- Jika persetujuan tertahan oleh pengajuan lama yang berlebih, jalankan `database/migrations/20261202_perbaiki_persetujuan_kuota.sql` satu kali. Petugas dapat menyetujui pengajuan yang jumlahnya masih muat dalam batas 3 unit aktif; pengajuan yang akan melewati batas tetap perlu ditolak.
- Menu **Backup & restore** hanya tersedia untuk admin dan petugas. Backup diunduh sebagai arsip `.pabackup` yang mencakup data, struktur, trigger, dan prosedur; restore hanya menerima arsip bertanda tangan yang dibuat oleh instalasi aplikasi yang sama. Kunci tanda tangan berada di folder `peminjaman_alat_backups` pada root XAMPP; simpan kunci `signing.key` secara aman bersama backup jika aplikasi dipindahkan ke server lain. Restore mengganti database aktif, sehingga buat dan simpan backup terbaru sebelum memulihkan. Pastikan PHP mengaktifkan ekstensi `zip`, `proc_open`, dan batas `upload_max_filesize` / `post_max_size` cukup besar untuk file backup.
- Setelah pengajuan peminjaman berhasil, siswa diarahkan ke riwayat peminjaman untuk melihat status. Cetak struk hanya tersedia untuk admin dan petugas.
