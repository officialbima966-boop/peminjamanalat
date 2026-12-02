<?php
declare(strict_types=1);

/**
 * Konfigurasi aplikasi Peminjaman Alat.
 * Sesuaikan kredensial database dengan server Anda (default XAMPP: root tanpa password).
 */
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'db_peminjaman_alat');
define('DB_USER', 'root');
define('DB_PASS', '');

define('APP_NAME', 'Peminjaman Alat');
define('MAKS_PINJAM_AKTIF', 3);     // jumlah transaksi aktif yang ditampilkan pada ringkasan
define('MAKS_BARANG_DIPINJAM', 3);  // jumlah unit menunggu + disetujui per peminjam
define('DENDA_PER_HARI', 2000);     // sama dengan fn_hitung_denda (per hari per unit)

date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/layout.php';
