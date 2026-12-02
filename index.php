<?php
require __DIR__ . '/config.php';
$user  = require_login();
$staff = is_staff($user);

render_header('Dashboard', 'dashboard');

if ($staff):
    $s = q_one(
        "SELECT
           (SELECT COUNT(*) FROM alat) AS jenis,
           (SELECT COALESCE(SUM(stok), 0) FROM alat) AS tersedia,
           (SELECT COALESCE(SUM(jumlah), 0) FROM peminjaman WHERE status = 'disetujui') AS dipinjam,
           (SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu') AS menunggu,
           (SELECT COUNT(*) FROM peminjaman WHERE status = 'disetujui' AND tgl_kembali_rencana < CURDATE()) AS terlambat,
           (SELECT COALESCE(SUM(denda), 0) FROM pengembalian) AS denda"
    );
    $menunggu = q_all(
        "SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, u.nama_lengkap AS peminjam, a.nama_alat, a.stok
         FROM peminjaman p JOIN users u ON u.id_user = p.id_user JOIN alat a ON a.id_alat = p.id_alat
         WHERE p.status = 'menunggu' ORDER BY p.tgl_pengajuan LIMIT 5"
    );
    $terlambat = q_all(
        "SELECT p.id_peminjaman, p.jumlah, p.tgl_kembali_rencana, u.nama_lengkap AS peminjam, a.nama_alat,
                DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS hari_telat,
                fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS denda_berjalan
         FROM peminjaman p JOIN users u ON u.id_user = p.id_user JOIN alat a ON a.id_alat = p.id_alat
         WHERE p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE()
         ORDER BY p.tgl_kembali_rencana LIMIT 5"
    );
    $menipis = q_all(
        "SELECT kode_alat, nama_alat, nama_kategori, stok_tersedia, sedang_dipinjam
         FROM v_inventaris_alat WHERE stok_tersedia <= 2 ORDER BY stok_tersedia, nama_alat LIMIT 6"
    );
    $trendRows = q_all(
        "SELECT DATE(tgl_pengajuan) AS hari, COUNT(*) AS jumlah FROM peminjaman
         WHERE tgl_pengajuan >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
           AND tgl_pengajuan < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
         GROUP BY DATE(tgl_pengajuan) ORDER BY hari"
    );
    $trendMap = [];
    foreach ($trendRows as $trendRow) $trendMap[$trendRow['hari']] = (int)$trendRow['jumlah'];
    $hariNama = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
    $trend = [];
    for ($offset = 6; $offset >= 0; $offset--) {
        $hari = date('Y-m-d', strtotime('-' . $offset . ' days'));
        $trend[] = ['label' => $hariNama[(int)date('N', strtotime($hari))], 'jumlah' => $trendMap[$hari] ?? 0, 'tanggal' => $hari];
    }
    $trendMax = max(1, max(array_column($trend, 'jumlah')));
    $log = $user['role'] === 'admin' ? q_all(
        "SELECT l.*, u.nama_lengkap FROM log_aktivitas l LEFT JOIN users u ON u.id_user = l.id_user ORDER BY l.id_log DESC LIMIT 6"
    ) : [];
?>
<section class="welcome-banner">
  <div class="welcome-copy">
    <span class="welcome-kicker">PUSAT KENDALI INVENTARIS</span>
    <h2>Halo, <?= e(explode(' ', trim($user['nama_lengkap']))[0]) ?> 👋</h2>
    <p>Pantau kondisi alat, proses pengajuan, dan kelola aktivitas peminjaman dari satu tempat.</p>
  </div>
  <div class="welcome-actions">
    <a class="btn btn-light" href="alat.php">Lihat katalog</a>
    <a class="btn btn-glass" href="peminjaman.php?status=menunggu">Tinjau pengajuan <span class="welcome-count"><?= (int)$s['menunggu'] ?></span></a>
  </div>
</section>
<div class="readout">
  <div><div class="v"><?= (int)$s['jenis'] ?></div><div class="l">Jenis alat</div></div>
  <div><div class="v"><?= (int)$s['tersedia'] ?></div><div class="l">Unit tersedia</div></div>
  <div><div class="v"><?= (int)$s['dipinjam'] ?></div><div class="l">Unit sedang dipinjam</div></div>
  <div class="<?= (int)$s['menunggu'] > 0 ? 'attn' : '' ?>"><div class="v"><?= (int)$s['menunggu'] ?></div><div class="l">Menunggu persetujuan</div></div>
  <div class="<?= (int)$s['terlambat'] > 0 ? 'alert' : '' ?>"><div class="v"><?= (int)$s['terlambat'] ?></div><div class="l">Pinjaman terlambat</div></div>
  <div><div class="v" style="font-size:1.5rem;padding-top:.45rem"><?= rupiah($s['denda']) ?></div><div class="l">Denda terkumpul</div></div>
</div>

<section class="panel trend-panel">
  <div class="panel-head"><div><h2>Aktivitas peminjaman</h2><span class="muted">Pengajuan selama 7 hari terakhir</span></div><span class="trend-total"><?= array_sum(array_column($trend, 'jumlah')) ?> pengajuan</span></div>
  <div class="trend-chart" role="img" aria-label="Grafik pengajuan peminjaman selama tujuh hari terakhir">
    <?php foreach ($trend as $hari): $tinggi = $hari['jumlah'] ? max(8, (int)round($hari['jumlah'] / $trendMax * 100)) : 3; ?>
      <div class="trend-day" title="<?= e(tgl($hari['tanggal'])) ?>: <?= (int)$hari['jumlah'] ?> pengajuan">
        <strong><?= (int)$hari['jumlah'] ?></strong><div class="trend-track"><i style="height:<?= $tinggi ?>%"></i></div><span><?= e($hari['label']) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<div class="panel">
  <div class="panel-head"><h2>Pengajuan menunggu</h2><a class="btn btn-sm" href="peminjaman.php?status=menunggu">Tinjau semua</a></div>
  <?php if (!$menunggu): ?>
    <div class="empty"><p>Tidak ada pengajuan yang menunggu. Semua sudah diproses.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>No</th><th>Peminjam</th><th>Alat</th><th class="num">Jumlah</th><th class="num">Stok</th><th>Tanggal pinjam</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php foreach ($menunggu as $r): ?>
      <tr>
        <td>#<?= (int)$r['id_peminjaman'] ?></td><td><?= e($r['peminjam']) ?></td><td><?= e($r['nama_alat']) ?></td>
        <td class="num"><?= (int)$r['jumlah'] ?></td>
        <td class="num"><?= (int)$r['stok'] < (int)$r['jumlah'] ? '<span class="badge badge-danger">' . (int)$r['stok'] . ' (kurang)</span>' : (int)$r['stok'] ?></td>
        <td><?= tgl($r['tgl_pinjam']) ?></td>
        <td class="actions">
          <form method="post" action="peminjaman.php">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="setujui">
            <input type="hidden" name="id_peminjaman" value="<?= (int)$r['id_peminjaman'] ?>">
            <input type="hidden" name="return_to" value="index.php">
            <button class="btn btn-sm btn-ok" type="submit" title="Setujui pengajuan dan cetak struk">Setujui</button>
          </form>
          <details class="tolak">
            <summary class="btn btn-sm btn-danger">Tolak</summary>
            <form method="post" action="peminjaman.php">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="tolak">
              <input type="hidden" name="id_peminjaman" value="<?= (int)$r['id_peminjaman'] ?>">
              <input type="hidden" name="return_to" value="index.php">
              <label class="field" style="margin:0 0 .5rem">Alasan penolakan
                <textarea name="catatan" maxlength="255" required></textarea>
              </label>
              <button class="btn btn-sm btn-danger" type="submit">Tolak pengajuan</button>
            </form>
          </details>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="panel">
  <div class="panel-head"><h2>Pinjaman terlambat</h2><a class="btn btn-sm" href="pengembalian.php">Pengembalian</a></div>
  <?php if (!$terlambat): ?>
    <div class="empty"><p>Tidak ada pinjaman yang melewati tanggal kembali.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>No</th><th>Peminjam</th><th>Alat</th><th class="num">Jumlah</th><th>Seharusnya kembali</th><th>Terlambat</th><th class="num">Denda berjalan</th></tr></thead>
    <tbody>
    <?php foreach ($terlambat as $r): ?>
      <tr class="row-late">
        <td>#<?= (int)$r['id_peminjaman'] ?></td><td><?= e($r['peminjam']) ?></td><td><?= e($r['nama_alat']) ?></td>
        <td class="num"><?= (int)$r['jumlah'] ?></td><td><?= tgl($r['tgl_kembali_rencana']) ?></td>
        <td><?= (int)$r['hari_telat'] ?> hari</td><td class="num"><?= rupiah($r['denda_berjalan']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="panel">
  <div class="panel-head"><h2>Stok menipis</h2><a class="btn btn-sm" href="alat.php">Katalog</a></div>
  <?php if (!$menipis): ?>
    <div class="empty"><p>Semua alat punya stok lebih dari 2 unit.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Kode</th><th>Alat</th><th>Kategori</th><th class="num">Tersedia</th><th class="num">Dipinjam</th></tr></thead>
    <tbody>
    <?php foreach ($menipis as $r): ?>
      <tr><td><span class="tag"><?= e($r['kode_alat']) ?></span></td><td><?= e($r['nama_alat']) ?></td><td><?= e($r['nama_kategori']) ?></td>
        <td class="num"><?= (int)$r['stok_tersedia'] ?></td><td class="num"><?= (int)$r['sedang_dipinjam'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<?php if ($log): ?>
<div class="panel">
  <div class="panel-head"><h2>Aktivitas terbaru</h2><a class="btn btn-sm" href="log.php">Semua log</a></div>
  <div class="table-wrap"><table>
    <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Keterangan</th></tr></thead>
    <tbody>
    <?php foreach ($log as $r): ?>
      <tr><td><?= tgl($r['waktu'], true) ?></td><td><?= e($r['nama_lengkap'] ?? '—') ?></td><td><?= e($r['aktivitas']) ?></td><td><?= e($r['keterangan']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<?php else:
    $uid   = (int)$user['id_user'];
    $aktif = (int)q_val('SELECT fn_pinjam_aktif(?)', [$uid]);
    $c = q_one(
        "SELECT COALESCE(SUM(status = 'menunggu'), 0) AS menunggu,
                COALESCE(SUM(status = 'disetujui'), 0) AS dipinjam,
                COALESCE(SUM(status = 'dikembalikan'), 0) AS selesai
         FROM peminjaman WHERE id_user = ?", [$uid]
    );
    $dendaTotal = (float)q_val(
        'SELECT COALESCE(SUM(pg.denda), 0) FROM pengembalian pg JOIN peminjaman p ON p.id_peminjaman = pg.id_peminjaman WHERE p.id_user = ?', [$uid]
    );
    $berjalan = q_all(
        "SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana, a.nama_alat, a.kode_alat,
                GREATEST(DATEDIFF(CURDATE(), p.tgl_kembali_rencana), 0) AS hari_telat,
                fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS denda_berjalan
         FROM peminjaman p JOIN alat a ON a.id_alat = p.id_alat
         WHERE p.id_user = ? AND p.status IN ('menunggu', 'disetujui')
         ORDER BY p.tgl_kembali_rencana", [$uid]
    );
    $adaTelat = false;
    foreach ($berjalan as $b) { if ((int)$b['hari_telat'] > 0) { $adaTelat = true; } }
?>
<section class="welcome-banner welcome-student">
  <div class="welcome-copy">
    <span class="welcome-kicker">RUANG PEMINJAM</span>
    <h2>Hai, <?= e(explode(' ', trim($user['nama_lengkap']))[0]) ?> 👋</h2>
    <p>Lihat status pinjamanmu dan temukan alat yang siap digunakan.</p>
  </div>
  <div class="welcome-actions">
    <a class="btn btn-light" href="ajukan.php">+ Ajukan peminjaman</a>
    <a class="btn btn-glass" href="alat.php">Jelajahi katalog</a>
  </div>
</section>
<?php if ($adaTelat): ?>
  <div class="flash flash-error">Ada alat yang belum dikembalikan dan sudah lewat tanggal kembali. Segera serahkan ke petugas agar denda tidak bertambah.</div>
<?php endif; ?>
<div class="readout">
  <div><div class="v"><?= $aktif ?> / <?= MAKS_PINJAM_AKTIF ?></div><div class="l">Pinjaman aktif</div></div>
  <div><div class="v"><?= (int)$c['menunggu'] ?></div><div class="l">Menunggu persetujuan</div></div>
  <div><div class="v"><?= (int)$c['dipinjam'] ?></div><div class="l">Sedang dipinjam</div></div>
  <div><div class="v"><?= (int)$c['selesai'] ?></div><div class="l">Sudah dikembalikan</div></div>
  <div><div class="v" style="font-size:1.5rem;padding-top:.45rem"><?= rupiah($dendaTotal) ?></div><div class="l">Total denda</div></div>
</div>

<div class="panel">
  <div class="panel-head">
    <h2>Pinjaman berjalan</h2>
    <a class="btn btn-amber btn-sm" href="ajukan.php">Ajukan peminjaman</a>
  </div>
  <?php if (!$berjalan): ?>
    <div class="empty"><h2>Belum ada pinjaman berjalan</h2><p>Pilih alat dari katalog untuk mulai meminjam.</p><a class="btn btn-primary" href="alat.php">Buka katalog alat</a></div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>No</th><th>Alat</th><th class="num">Jumlah</th><th>Pinjam</th><th>Kembali paling lambat</th><th>Keterangan</th></tr></thead>
    <tbody>
    <?php foreach ($berjalan as $r): $late = (int)$r['hari_telat'] > 0; ?>
      <tr class="<?= $late ? 'row-late' : '' ?>">
        <td>#<?= (int)$r['id_peminjaman'] ?></td>
        <td><strong><?= e($r['nama_alat']) ?></strong> <span class="tag"><?= e($r['kode_alat']) ?></span></td>
        <td class="num"><?= (int)$r['jumlah'] ?></td><td><?= tgl($r['tgl_pinjam']) ?></td><td><?= tgl($r['tgl_kembali_rencana']) ?></td>
        <td><?= $late ? '<span class="badge badge-danger">Terlambat ' . (int)$r['hari_telat'] . ' hari · denda ' . rupiah($r['denda_berjalan']) . '</span>' : '<span class="muted">Sesuai jadwal</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php render_footer();
