<?php
require __DIR__ . '/config.php';
$user = require_role('peminjam');
$uid  = (int)$user['id_user'];

$aktif  = (int)q_val('SELECT fn_pinjam_aktif(?)', [$uid]);
$penuh  = $aktif >= MAKS_PINJAM_AKTIF;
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

    if ($penuh) { $errors[] = 'Batas ' . MAKS_PINJAM_AKTIF . ' peminjaman aktif sudah tercapai. Kembalikan alat atau tunggu pengajuan diproses.'; }
    if (!isset($stokMap[$f['id_alat']])) { $errors[] = 'Pilih alat yang tersedia.'; }
    if ($jumlah === false || $jumlah <= 0) {
        $errors[] = 'Jumlah harus lebih dari 0.';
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
            set_flash('ok', 'Pengajuan #' . (int)($r['id_peminjaman_baru'] ?? 0) . ' terkirim. Tunggu persetujuan petugas.');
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
      Pinjaman aktif Anda: <strong><?= $aktif ?> dari <?= MAKS_PINJAM_AKTIF ?></strong>.
      Keterlambatan dikenakan denda <?= rupiah(DENDA_PER_HARI) ?> per hari per unit.
    </div>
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
        <input type="number" name="jumlah" min="1" step="1" required value="<?= e($f['jumlah']) ?>" <?= $penuh ? 'disabled' : '' ?>>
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
