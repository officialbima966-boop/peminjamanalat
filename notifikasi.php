<?php
require __DIR__ . '/config.php';
$user = require_role('admin', 'petugas');

$menungguPinjam = (int)q_val("SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu'");
$menungguKembali = (int)q_val("SELECT COUNT(*) FROM pengajuan_pengembalian WHERE status = 'menunggu'");
$rows = q_all(
    "SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_pengajuan,
            u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     WHERE p.status = 'menunggu'
     ORDER BY p.id_peminjaman DESC
     LIMIT 8"
);

$items = [];
foreach ($rows as $r) {
    $items[] = [
        'id_peminjaman' => (int)$r['id_peminjaman'],
        'peminjam'      => (string)$r['peminjam'],
        'nama_alat'     => (string)$r['nama_alat'],
        'kode_alat'     => (string)$r['kode_alat'],
        'jumlah'        => (int)$r['jumlah'],
        'tgl_pinjam'    => tgl($r['tgl_pinjam']),
        'tgl_pengajuan' => tgl($r['tgl_pengajuan'], true),
    ];
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode([
    'menunggu_pinjam'  => $menungguPinjam,
    'menunggu_kembali' => $menungguKembali,
    'items'            => $items,
]);
