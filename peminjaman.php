<?php
require __DIR__ . '/config.php';
$user  = require_login();
$staff = is_staff($user);
$statusList = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];

/* ---------- Aksi petugas: setujui / tolak ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = require_role('admin', 'petugas');
    csrf_verify();
    $id   = (int)($_POST['id_peminjaman'] ?? 0);
    $aksi = $_POST['aksi'] ?? '';
    $statusFilter = in_array($_POST['status'] ?? '', $statusList, true) ? $_POST['status'] : '';
    $returnTo = ($_POST['return_to'] ?? '') === 'index.php' ? 'index.php' : 'peminjaman.php';
    $back = $returnTo === 'index.php' ? '' : ($statusFilter !== '' ? '?status=' . $statusFilter : '');

    try {
        if ($aksi === 'setujui') {
            $r = call_proc('CALL sp_setujui_peminjaman(?, ?)', [$id, $u['id_user']]);
            $hasil = (string)($r['hasil'] ?? '');
            $ok = str_starts_with($hasil, 'BERHASIL');
            $pesan = ucfirst(strtolower(preg_replace('/^(BERHASIL|GAGAL):\s*/', '', $hasil)));
            set_flash($ok ? 'ok' : 'error', $ok
                ? 'Pengajuan #' . $id . ' disetujui. Cetak dan serahkan struk peminjaman ini kepada peminjam.'
                : 'Pengajuan #' . $id . ' tidak disetujui. ' . $pesan . '.');
            if ($ok) {
                $strukUrl = 'struk.php?id=' . $id . '&cetak=1' . ($statusFilter !== '' ? '&status=' . $statusFilter : '');
                redirect($strukUrl);
            }
        } elseif ($aksi === 'tolak') {
            $catatan = post_str('catatan', 255);
            if ($catatan === '') {
                set_flash('error', 'Tulis alasan penolakan agar peminjam tahu penyebabnya.');
            } else {
                $r = call_proc('CALL sp_tolak_peminjaman(?, ?, ?)', [$id, $u['id_user'], $catatan]);
                $hasil = (string)($r['hasil'] ?? '');
                $ok = str_starts_with($hasil, 'BERHASIL');
                set_flash($ok ? 'ok' : 'error', $ok
                    ? 'Pengajuan #' . $id . ' ditolak dan stok dikembalikan ke tersedia.'
                    : ucfirst(strtolower(preg_replace('/^GAGAL:\s*/', '', $hasil))) . '.');
            }
        }
    } catch (PDOException $e) {
        set_flash('error', pdo_pesan($e, 'Aksi gagal diproses.'));
    }
    redirect($returnTo . $back);
}

/* ---------- Daftar ---------- */
$status = in_array($_GET['status'] ?? '', $statusList, true) ? $_GET['status'] : '';
$q      = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];
if (!$staff) {
    $where[] = 'p.id_user = ?';
    $params[] = $user['id_user'];
}
if ($status !== '') {
    $where[] = 'p.status = ?';
    $params[] = $status;
}
if ($staff && $q !== '') {
    $where[] = '(u.nama_lengkap LIKE ? OR a.nama_alat LIKE ? OR a.kode_alat LIKE ?)';
    $like = '%' . like_escape($q) . '%';
    array_push($params, $like, $like, $like);
}

$rows = q_all(
    "SELECT p.*, u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat, a.stok AS stok_alat,
            pt.nama_lengkap AS petugas, pg.tgl_kembali AS tgl_dikembalikan, pg.denda AS denda_final,
            CASE WHEN p.status = 'disetujui' THEN GREATEST(DATEDIFF(CURDATE(), p.tgl_kembali_rencana), 0) ELSE 0 END AS hari_telat,
            CASE WHEN p.status = 'disetujui' THEN fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) ELSE 0 END AS denda_berjalan
     FROM peminjaman p
     JOIN users u  ON u.id_user = p.id_user
     JOIN alat a   ON a.id_alat = p.id_alat
     LEFT JOIN users pt ON pt.id_user = p.id_petugas
     LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman"
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY FIELD(p.status, 'menunggu', 'disetujui', 'dikembalikan', 'ditolak'), p.id_peminjaman DESC",
    $params
);

render_header($staff ? 'Peminjaman' : 'Peminjaman saya', 'peminjaman');
?>
<div class="panel">
  <div class="panel-head">
    <form class="filters" method="get">
      <label>Status
        <select name="status">
          <option value="">Semua status</option>
          <?php foreach ($statusList as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php if ($staff): ?>
      <label>Cari
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Peminjam atau alat">
      </label>
      <?php endif; ?>
      <button class="btn" type="submit">Terapkan</button>
      <?php if ($status !== '' || $q !== ''): ?><a class="btn" href="peminjaman.php">Reset</a><?php endif; ?>
    </form>
    <?php if ($user['role'] === 'peminjam'): ?><a class="btn btn-amber" href="ajukan.php">Ajukan peminjaman</a><?php endif; ?>
  </div>

  <?php if (!$rows): ?>
    <div class="empty">
      <h2>Belum ada data peminjaman</h2>
      <p><?= $user['role'] === 'peminjam' ? 'Pilih alat dari katalog untuk mengajukan peminjaman pertama Anda.' : 'Tidak ada peminjaman yang cocok dengan filter.' ?></p>
      <?php if ($user['role'] === 'peminjam'): ?><a class="btn btn-primary" href="alat.php">Buka katalog alat</a><?php endif; ?>
    </div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>No</th><?php if ($staff): ?><th>Peminjam</th><?php endif; ?><th>Alat</th><th class="num">Jumlah</th>
          <th>Pinjam</th><th>Rencana kembali</th><th>Status</th><th>Keterangan</th><?php if (!$staff): ?><th>Bukti</th><?php endif; ?><?php if ($staff): ?><th>Aksi</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): $late = (int)$r['hari_telat'] > 0; ?>
        <tr class="<?= $late ? 'row-late' : '' ?>">
          <td>#<?= (int)$r['id_peminjaman'] ?></td>
          <?php if ($staff): ?><td><?= e($r['peminjam']) ?></td><?php endif; ?>
          <td><strong><?= e($r['nama_alat']) ?></strong><div><span class="tag"><?= e($r['kode_alat']) ?></span></div></td>
          <td class="num"><?= (int)$r['jumlah'] ?></td>
          <td><?= tgl($r['tgl_pinjam']) ?><div class="muted" style="font-size:.8rem">diajukan <?= tgl($r['tgl_pengajuan'], true) ?></div></td>
          <td><?= tgl($r['tgl_kembali_rencana']) ?></td>
          <td><?= badge($r['status']) ?><?php if ($r['petugas']): ?><div class="muted" style="font-size:.8rem">oleh <?= e($r['petugas']) ?></div><?php endif; ?></td>
          <td>
            <?php if ($r['status'] === 'disetujui' && $late): ?>
              <span class="badge badge-danger">Terlambat <?= (int)$r['hari_telat'] ?> hari</span>
              <div class="muted" style="font-size:.8rem">Denda berjalan <?= rupiah($r['denda_berjalan']) ?></div>
            <?php elseif ($r['status'] === 'dikembalikan'): ?>
              Kembali <?= tgl($r['tgl_dikembalikan']) ?>
              <?php if ((float)$r['denda_final'] > 0): ?><div class="muted" style="font-size:.8rem">Denda <?= rupiah($r['denda_final']) ?></div><?php endif; ?>
            <?php elseif ($r['status'] === 'ditolak' && $r['catatan']): ?>
              <?= e($r['catatan']) ?>
            <?php elseif ($r['status'] === 'menunggu'): ?>
              <span class="muted">Menunggu petugas</span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <?php if ($staff): ?>
          <td class="actions">
            <?php if ($r['status'] === 'menunggu'): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="setujui">
                <input type="hidden" name="id_peminjaman" value="<?= (int)$r['id_peminjaman'] ?>">
                <input type="hidden" name="status" value="<?= e($status) ?>">
                <button class="btn btn-sm btn-ok" type="submit" title="Stok tersisa setelah jumlah pengajuan dicadangkan: <?= (int)$r['stok_alat'] ?>">Setujui</button>
              </form>
              <details class="tolak">
                <summary class="btn btn-sm btn-danger">Tolak</summary>
                <form method="post">
                  <?= csrf_field() ?>
                  <input type="hidden" name="aksi" value="tolak">
                  <input type="hidden" name="id_peminjaman" value="<?= (int)$r['id_peminjaman'] ?>">
                  <input type="hidden" name="status" value="<?= e($status) ?>">
                  <label class="field" style="margin:0 0 .5rem">Alasan penolakan
                    <textarea name="catatan" maxlength="255" required></textarea>
                  </label>
                  <button class="btn btn-sm btn-danger" type="submit">Tolak pengajuan</button>
                </form>
              </details>
            <?php elseif ($r['status'] === 'disetujui'): ?>
              <a class="btn btn-sm" href="struk.php?id=<?= (int)$r['id_peminjaman'] ?><?= $status !== '' ? '&amp;status=' . e($status) : '' ?>">Cetak struk</a>
              <a class="btn btn-sm btn-primary" href="pengembalian.php?id=<?= (int)$r['id_peminjaman'] ?>">Proses pengembalian</a>
            <?php else: ?>
              <a class="btn btn-sm" href="struk.php?id=<?= (int)$r['id_peminjaman'] ?><?= $status !== '' ? '&amp;status=' . e($status) : '' ?>">Lihat struk</a>
            <?php endif; ?>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php render_footer();
