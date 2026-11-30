<?php
require __DIR__ . '/config.php';
$user = require_role('admin', 'petugas');
$kondisiList = ['baik', 'rusak ringan', 'rusak berat'];
$errors = [];

$selId = (int)($_GET['id'] ?? $_POST['id_peminjaman'] ?? 0);

/* ---------- Proses pengembalian ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $kondisi = post_str('kondisi', 20);
    $catatan = post_str('catatan', 255);
    $tglKembali = parse_date((string)($_POST['tgl_kembali'] ?? ''));
    $pinjam = $selId ? q_one('SELECT id_peminjaman, tgl_pinjam, status FROM peminjaman WHERE id_peminjaman = ?', [$selId]) : null;

    if (!$pinjam) { $errors[] = 'Data peminjaman tidak ditemukan.'; }
    elseif ($pinjam['status'] !== 'disetujui') { $errors[] = 'Hanya peminjaman berstatus disetujui yang bisa dikembalikan.'; }
    if (!$tglKembali) { $errors[] = 'Tanggal kembali tidak valid.'; }
    elseif ($pinjam && $tglKembali < $pinjam['tgl_pinjam']) { $errors[] = 'Tanggal kembali tidak boleh sebelum tanggal pinjam (' . tgl($pinjam['tgl_pinjam']) . ').'; }
    if (!in_array($kondisi, $kondisiList, true)) { $errors[] = 'Pilih kondisi alat saat kembali.'; }

    if (!$errors) {
        try {
            $r = call_proc('CALL sp_proses_pengembalian(?,?,?,?)', [$selId, $user['id_user'], $tglKembali, $kondisi]);
            if ($catatan !== '') {
                q_exec('UPDATE pengembalian SET catatan = ? WHERE id_peminjaman = ?', [$catatan, $selId]);
            }
            $hari = (int)($r['hari_terlambat'] ?? 0);
            set_flash('ok', 'Pengembalian #' . $selId . ' dicatat dan stok bertambah. '
                . ($hari > 0 ? 'Terlambat ' . $hari . ' hari, denda ' . rupiah($r['denda'] ?? 0) . '.' : 'Tepat waktu, tanpa denda.'));
            redirect('pengembalian.php');
        } catch (PDOException $e) {
            $errors[] = pdo_pesan($e, 'Pengembalian gagal diproses.');
        }
    }
}

$sel = $selId ? q_one(
    "SELECT p.*, u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat
     FROM peminjaman p JOIN users u ON u.id_user = p.id_user JOIN alat a ON a.id_alat = p.id_alat
     WHERE p.id_peminjaman = ? AND p.status = 'disetujui'", [$selId]) : null;

$berjalan = q_all(
    "SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana, u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat,
            GREATEST(DATEDIFF(CURDATE(), p.tgl_kembali_rencana), 0) AS hari_telat,
            fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS denda_berjalan
     FROM peminjaman p JOIN users u ON u.id_user = p.id_user JOIN alat a ON a.id_alat = p.id_alat
     WHERE p.status = 'disetujui'
     ORDER BY p.tgl_kembali_rencana, p.id_peminjaman"
);
$riwayat = q_all(
    "SELECT pg.*, p.jumlah, p.tgl_kembali_rencana, u.nama_lengkap AS peminjam, a.nama_alat, pt.nama_lengkap AS petugas
     FROM pengembalian pg
     JOIN peminjaman p ON p.id_peminjaman = pg.id_peminjaman
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     JOIN users pt ON pt.id_user = pg.id_petugas
     ORDER BY pg.id_pengembalian DESC LIMIT 50"
);

render_header('Pengembalian', 'pengembalian');
?>
<?php if ($selId && !$sel && !$errors): ?>
  <div class="flash flash-error">Peminjaman #<?= $selId ?> tidak ditemukan atau sudah tidak berstatus disetujui.</div>
<?php endif; ?>

<?php if ($sel): ?>
<div class="panel form-narrow">
  <div class="panel-head"><h2>Catat pengembalian #<?= (int)$sel['id_peminjaman'] ?></h2></div>
  <div class="panel-body">
    <?php foreach ($errors as $er): ?><div class="flash flash-error" role="alert"><?= e($er) ?></div><?php endforeach; ?>
    <p style="margin-top:0">
      <strong><?= e($sel['nama_alat']) ?></strong> <span class="tag"><?= e($sel['kode_alat']) ?></span><br>
      <?= (int)$sel['jumlah'] ?> unit · dipinjam <?= e($sel['peminjam']) ?> sejak <?= tgl($sel['tgl_pinjam']) ?> ·
      rencana kembali <?= tgl($sel['tgl_kembali_rencana']) ?>
    </p>
    <form method="post" id="formKembali"
          data-rencana="<?= e($sel['tgl_kembali_rencana']) ?>" data-jumlah="<?= (int)$sel['jumlah'] ?>" data-tarif="<?= DENDA_PER_HARI ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="id_peminjaman" value="<?= (int)$sel['id_peminjaman'] ?>">
      <div class="grid-2">
        <label class="field">Tanggal kembali
          <input type="date" name="tgl_kembali" min="<?= e($sel['tgl_pinjam']) ?>" required value="<?= e($_POST['tgl_kembali'] ?? date('Y-m-d')) ?>">
        </label>
        <label class="field">Kondisi saat kembali
          <select name="kondisi">
            <?php foreach ($kondisiList as $k): ?>
              <option value="<?= e($k) ?>" <?= ($_POST['kondisi'] ?? 'baik') === $k ? 'selected' : '' ?>><?= e(ucfirst($k)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <div class="est">Perkiraan denda: <span id="perkiraanDenda">—</span></div>
      <label class="field">Catatan
        <textarea name="catatan" maxlength="255"><?= e($_POST['catatan'] ?? '') ?></textarea>
      </label>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">Catat pengembalian</button>
        <a class="btn" href="pengembalian.php">Batal</a>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="panel">
  <div class="panel-head"><h2>Menunggu pengembalian</h2><span class="muted"><?= count($berjalan) ?> peminjaman</span></div>
  <?php if (!$berjalan): ?>
    <div class="empty"><p>Tidak ada alat yang sedang dipinjam.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>No</th><th>Peminjam</th><th>Alat</th><th class="num">Jumlah</th><th>Rencana kembali</th><th>Keterlambatan</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($berjalan as $r): $late = (int)$r['hari_telat'] > 0; ?>
        <tr class="<?= $late ? 'row-late' : '' ?>">
          <td>#<?= (int)$r['id_peminjaman'] ?></td>
          <td><?= e($r['peminjam']) ?></td>
          <td><strong><?= e($r['nama_alat']) ?></strong> <span class="tag"><?= e($r['kode_alat']) ?></span></td>
          <td class="num"><?= (int)$r['jumlah'] ?></td>
          <td><?= tgl($r['tgl_kembali_rencana']) ?></td>
          <td><?= $late ? '<span class="badge badge-danger">' . (int)$r['hari_telat'] . ' hari · ' . rupiah($r['denda_berjalan']) . '</span>' : '<span class="muted">Belum jatuh tempo</span>' ?></td>
          <td class="actions"><a class="btn btn-sm btn-primary" href="pengembalian.php?id=<?= (int)$r['id_peminjaman'] ?>">Catat kembali</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="panel">
  <div class="panel-head"><h2>Riwayat pengembalian</h2><span class="muted">50 terbaru</span></div>
  <?php if (!$riwayat): ?>
    <div class="empty"><p>Belum ada pengembalian tercatat.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>No</th><th>Peminjam</th><th>Alat</th><th class="num">Jumlah</th><th>Kembali</th><th>Kondisi</th><th class="num">Terlambat</th><th class="num">Denda</th><th>Petugas</th></tr></thead>
      <tbody>
      <?php foreach ($riwayat as $r): ?>
        <tr>
          <td>#<?= (int)$r['id_peminjaman'] ?></td>
          <td><?= e($r['peminjam']) ?></td>
          <td><?= e($r['nama_alat']) ?><?php if ($r['catatan']): ?><div class="muted" style="font-size:.8rem"><?= e($r['catatan']) ?></div><?php endif; ?></td>
          <td class="num"><?= (int)$r['jumlah'] ?></td>
          <td><?= tgl($r['tgl_kembali']) ?></td>
          <td><?= badge($r['kondisi_kembali']) ?></td>
          <td class="num"><?= (int)$r['hari_terlambat'] ?> hari</td>
          <td class="num"><?= rupiah($r['denda']) ?></td>
          <td><?= e($r['petugas']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php render_footer();
