<?php
require __DIR__ . '/config.php';
$user = require_role('peminjam');
$uid  = (int)$user['id_user'];

$barangTerpakai = (int)q_val(
    "SELECT COALESCE(SUM(jumlah), 0) FROM peminjaman WHERE id_user = ? AND status IN ('menunggu', 'disetujui')",
    [$uid]
);
$sisaKuota = max(0, MAKS_BARANG_DIPINJAM - $barangTerpakai);
$menunggu = (int)q_val("SELECT COUNT(*) FROM peminjaman WHERE id_user = ? AND status = 'menunggu'", [$uid]);
$penuh  = $sisaKuota === 0;
$today  = date('Y-m-d');
$errors = [];

$alatList = q_all(
    "SELECT id_alat, kode_alat, nama_alat, stok, kondisi FROM alat WHERE stok > 0 AND kondisi <> 'rusak berat' ORDER BY nama_alat"
);
$stokMap = [];
foreach ($alatList as $a) {
    $stokMap[(int)$a['id_alat']] = (int)$a['stok'];
}

$f = [
    'id_alat'      => (int)($_GET['id_alat'] ?? 0),
    'jumlah'       => 1,
    'tgl_pinjam'   => $today,
    'tgl_kembali'  => date('Y-m-d', strtotime('+3 days')),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $f = [
        'id_alat'     => (int)($_POST['id_alat'] ?? 0),
        'jumlah'      => $_POST['jumlah'] ?? '',
        'tgl_pinjam'  => (string)($_POST['tgl_pinjam'] ?? ''),
        'tgl_kembali' => (string)($_POST['tgl_kembali'] ?? ''),
    ];
    $jumlah = filter_var($f['jumlah'], FILTER_VALIDATE_INT);
    $tp = parse_date($f['tgl_pinjam']);
    $tk = parse_date($f['tgl_kembali']);

    if (!isset($stokMap[$f['id_alat']])) { $errors[] = 'Pilih alat yang tersedia.'; }
    if ($jumlah === false || $jumlah <= 0) {
        $errors[] = 'Jumlah harus lebih dari 0.';
    } elseif ($jumlah > $sisaKuota) {
        $errors[] = 'Pengajuan melebihi sisa kuota. Maksimal ' . MAKS_BARANG_DIPINJAM . ' unit dihitung dari pengajuan menunggu dan pinjaman aktif; sisa kuota Anda ' . $sisaKuota . ' unit.';
    } elseif (isset($stokMap[$f['id_alat']]) && $jumlah > $stokMap[$f['id_alat']]) {
        $errors[] = 'Jumlah melebihi stok tersedia (' . $stokMap[$f['id_alat']] . ' unit).';
    }
    if (!$tp) { $errors[] = 'Tanggal pinjam tidak valid.'; }
    elseif ($tp < $today) { $errors[] = 'Tanggal pinjam tidak boleh sebelum hari ini.'; }
    if (!$tk) { $errors[] = 'Tanggal kembali tidak valid.'; }
    elseif ($tp && $tk < $tp) { $errors[] = 'Tanggal kembali harus sama atau setelah tanggal pinjam.'; }

    if (!$errors) {
        try {
            $r = call_proc('CALL sp_ajukan_peminjaman(?,?,?,?,?)', [$uid, $f['id_alat'], $jumlah, $tp, $tk]);
            $idPeminjaman = (int)($r['id_peminjaman_baru'] ?? 0);
            if ($idPeminjaman > 0) {
                set_flash('ok', 'Pengajuan peminjaman #' . $idPeminjaman . ' berhasil dikirim dan menunggu persetujuan petugas.');
                redirect('peminjaman.php');
            }
            set_flash('ok', 'Pengajuan terkirim. Buka riwayat peminjaman untuk melihat struk.');
            redirect('peminjaman.php');
        } catch (PDOException $e) {
            $errors[] = pdo_pesan($e, 'Pengajuan gagal dikirim.');
        }
    }
}

render_header('Ajukan peminjaman', 'ajukan');
?>
<div class="panel form-narrow">
  <div class="panel-body">
    <div class="hint-box">
      Barang yang sedang diajukan atau dipinjam: <strong><?= $barangTerpakai ?> dari <?= MAKS_BARANG_DIPINJAM ?> unit</strong>.
      <?php if ($menunggu > 0): ?> Ada <?= $menunggu ?> pengajuan menunggu; jumlahnya sudah dihitung dalam batas.<?php endif; ?>
      Kuota tersedia kembali setelah pengajuan ditolak atau pengembalian disetujui petugas. Stok alat dicadangkan saat pengajuan dikirim. Keterlambatan dikenakan denda <?= rupiah(DENDA_PER_HARI) ?> per hari per unit.
    </div>
    <?php if ($penuh): ?>
      <div class="flash flash-error" role="alert">
        Batas maksimal <?= MAKS_BARANG_DIPINJAM ?> unit sudah tercapai. Tunggu pengembalian disetujui atau minta petugas menolak pengajuan menunggu yang tidak diperlukan.
        <a href="peminjaman.php">Lihat status peminjaman</a>
      </div>
    <?php endif; ?>
    <?php foreach ($errors as $er): ?><div class="flash flash-error" role="alert"><?= e($er) ?></div><?php endforeach; ?>

    <?php if (!$alatList): ?>
      <div class="empty"><h2>Belum ada alat yang bisa dipinjam</h2><p>Semua alat sedang habis atau rusak berat.</p></div>
    <?php else: ?>
    <form method="post">
      <?= csrf_field() ?>
      <label class="field">Alat
        <select name="id_alat" required <?= $penuh ? 'disabled' : '' ?>>
          <option value="">Pilih alat</option>
          <?php foreach ($alatList as $a): ?>
            <option value="<?= (int)$a['id_alat'] ?>" <?= $f['id_alat'] === (int)$a['id_alat'] ? 'selected' : '' ?>>
              <?= e($a['kode_alat'] . ' · ' . $a['nama_alat']) ?> (tersedia <?= (int)$a['stok'] ?>, <?= e($a['kondisi']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">Jumlah unit
        <input type="number" name="jumlah" min="1" max="<?= $sisaKuota ?>" step="1" required value="<?= e($f['jumlah']) ?>" <?= $penuh ? 'disabled' : '' ?>>
      </label>
      <div class="grid-2">
        <label class="field">Tanggal pinjam
          <input type="date" name="tgl_pinjam" min="<?= $today ?>" required value="<?= e($f['tgl_pinjam']) ?>" <?= $penuh ? 'disabled' : '' ?>>
        </label>
        <label class="field">Tanggal kembali
          <input type="date" name="tgl_kembali" min="<?= $today ?>" required value="<?= e($f['tgl_kembali']) ?>" <?= $penuh ? 'disabled' : '' ?>>
        </label>
      </div>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit" <?= $penuh ? 'disabled' : '' ?>>Kirim pengajuan</button>
        <a class="btn" href="alat.php">Lihat katalog</a>
      </div>
    </form>
    <?php endif; ?>
  </div>
</div>
<?php render_footer();
