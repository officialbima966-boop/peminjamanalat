<?php
require __DIR__ . '/config.php';
$user = require_login();
$staff = is_staff($user);
$kondisiList = ['baik', 'rusak ringan', 'rusak berat'];
$errors = [];
$selId = (int)($_GET['id'] ?? $_POST['id_peminjaman'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'ajukan') {
        require_role('peminjam');
        $idPinjam = (int)($_POST['id_peminjaman'] ?? 0);
        $catatan = post_str('catatan_peminjam', 255);
        try {
            $r = call_proc('CALL sp_ajukan_pengembalian(?,?,?)', [
                $idPinjam,
                $user['id_user'],
                $catatan !== '' ? $catatan : null,
            ]);
            set_flash('ok', 'Permintaan pengembalian alat terkirim. Serahkan alat kepada petugas untuk diperiksa.');
        } catch (PDOException $e) {
            set_flash('error', pdo_pesan($e, 'Permintaan pengembalian gagal dikirim.'));
        }
        redirect('pengembalian.php');
    }

    if ($aksi === 'setujui' || $aksi === 'tolak') {
        require_role('admin', 'petugas');
        $idPengajuan = (int)($_POST['id_pengajuan'] ?? 0);
        $catatan = post_str('catatan_petugas', 255);

        if ($aksi === 'tolak' && $catatan === '') {
            set_flash('error', 'Tulis alasan penolakan agar peminjam mengetahui penyebabnya.');
            redirect('pengembalian.php');
        }

        if ($aksi === 'setujui') {
            $tglKembali = parse_date((string)($_POST['tgl_kembali'] ?? ''));
            $kondisi = post_str('kondisi', 20);
            if (!$tglKembali || !in_array($kondisi, $kondisiList, true)) {
                set_flash('error', 'Tanggal atau kondisi pengembalian tidak valid.');
                redirect('pengembalian.php');
            }
        }

        try {
            if ($aksi === 'setujui') {
                $r = call_proc('CALL sp_setujui_pengembalian(?,?,?,?,?)', [
                    $idPengajuan,
                    $user['id_user'],
                    $tglKembali,
                    $kondisi,
                    $catatan !== '' ? $catatan : null,
                ]);
                $hari = (int)($r['hari_terlambat'] ?? 0);
                set_flash('ok', 'Pengembalian disetujui dan stok diperbarui. '
                    . ($hari > 0 ? 'Terlambat ' . $hari . ' hari, denda ' . rupiah($r['denda'] ?? 0) . '.' : 'Tidak ada denda keterlambatan.'));
            } else {
                $r = call_proc('CALL sp_tolak_pengembalian(?,?,?)', [$idPengajuan, $user['id_user'], $catatan]);
                $hasil = (string)($r['hasil'] ?? '');
                $ok = str_starts_with($hasil, 'PENGAJUAN DITOLAK');
                set_flash($ok ? 'ok' : 'error', $ok ? 'Permintaan pengembalian ditolak.' : 'Permintaan tidak ditemukan atau sudah diproses.');
            }
        } catch (PDOException $e) {
            set_flash('error', pdo_pesan($e, 'Permintaan pengembalian gagal diproses.'));
        }
        redirect('pengembalian.php');
    }

    require_role('admin', 'petugas');
    $kondisi = post_str('kondisi', 20);
    $catatan = post_str('catatan', 255);
    $tglKembali = parse_date((string)($_POST['tgl_kembali'] ?? ''));
    $pinjam = $selId ? q_one('SELECT id_peminjaman, tgl_pinjam, status FROM peminjaman WHERE id_peminjaman = ?', [$selId]) : null;

    if (!$pinjam) { $errors[] = 'Data peminjaman tidak ditemukan.'; }
    elseif ($pinjam['status'] !== 'disetujui') { $errors[] = 'Hanya peminjaman berstatus disetujui yang bisa dicatat kembali.'; }
    elseif ((int)q_val("SELECT COUNT(*) FROM pengajuan_pengembalian WHERE id_peminjaman = ? AND status = 'menunggu'", [$selId]) > 0) {
        $errors[] = 'Permintaan siswa sedang menunggu pemeriksaan. Proses melalui daftar permintaan pengembalian.';
    }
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

$sel = $staff && $selId ? q_one(
    "SELECT p.*, u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     WHERE p.id_peminjaman = ? AND p.status = 'disetujui'
       AND NOT EXISTS (
           SELECT 1 FROM pengajuan_pengembalian r
           WHERE r.id_peminjaman = p.id_peminjaman AND r.status = 'menunggu'
       )",
    [$selId]
) : null;

if ($staff) {
    $pengajuan = q_all(
        "SELECT r.*, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana, u.nama_lengkap AS peminjam,
                a.nama_alat, a.kode_alat
         FROM pengajuan_pengembalian r
         JOIN peminjaman p ON p.id_peminjaman = r.id_peminjaman
         JOIN users u ON u.id_user = r.id_user
         JOIN alat a ON a.id_alat = p.id_alat
         WHERE r.status = 'menunggu'
         ORDER BY r.tgl_pengajuan, r.id_pengajuan"
    );
    $berjalan = q_all(
        "SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
                u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat,
                GREATEST(DATEDIFF(CURDATE(), p.tgl_kembali_rencana), 0) AS hari_telat,
                fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS denda_berjalan,
                EXISTS (
                    SELECT 1 FROM pengajuan_pengembalian r
                    WHERE r.id_peminjaman = p.id_peminjaman AND r.status = 'menunggu'
                ) AS ada_pengajuan
         FROM peminjaman p
         JOIN users u ON u.id_user = p.id_user
         JOIN alat a ON a.id_alat = p.id_alat
         WHERE p.status = 'disetujui'
         ORDER BY p.tgl_kembali_rencana, p.id_peminjaman"
    );
    $riwayat = q_all(
        "SELECT pg.*, p.jumlah, p.tgl_kembali_rencana, u.nama_lengkap AS peminjam,
                a.nama_alat, pt.nama_lengkap AS petugas
         FROM pengembalian pg
         JOIN peminjaman p ON p.id_peminjaman = pg.id_peminjaman
         JOIN users u ON u.id_user = p.id_user
         JOIN alat a ON a.id_alat = p.id_alat
         JOIN users pt ON pt.id_user = pg.id_petugas
         ORDER BY pg.id_pengembalian DESC LIMIT 50"
    );
} else {
    $pinjamanAktif = q_all(
        "SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
                a.nama_alat, a.kode_alat,
                r.status AS status_pengajuan, r.catatan_petugas, r.tgl_pengajuan
         FROM peminjaman p
         JOIN alat a ON a.id_alat = p.id_alat
         LEFT JOIN pengajuan_pengembalian r ON r.id_pengajuan = (
             SELECT MAX(r2.id_pengajuan)
             FROM pengajuan_pengembalian r2
             WHERE r2.id_peminjaman = p.id_peminjaman
         )
         WHERE p.id_user = ? AND p.status = 'disetujui'
         ORDER BY p.tgl_kembali_rencana, p.id_peminjaman",
        [$user['id_user']]
    );
}

render_header($staff ? 'Pengembalian' : 'Ajukan pengembalian', 'pengembalian');
?>
<?php if (!$staff): ?>
<div class="panel">
  <div class="panel-head"><h2>Pinjaman yang belum dikembalikan</h2><span class="muted"><?= count($pinjamanAktif) ?> pinjaman</span></div>
  <?php if (!$pinjamanAktif): ?>
    <div class="empty"><p>Tidak ada pinjaman aktif yang perlu dikembalikan.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>No</th><th>Alat</th><th class="num">Jumlah</th><th>Rencana kembali</th><th>Status permintaan</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pinjamanAktif as $r): ?>
        <tr>
          <td>#<?= (int)$r['id_peminjaman'] ?></td>
          <td><strong><?= e($r['nama_alat']) ?></strong><div><span class="tag"><?= e($r['kode_alat']) ?></span></div></td>
          <td class="num"><?= (int)$r['jumlah'] ?></td>
          <td><?= tgl($r['tgl_kembali_rencana']) ?></td>
          <td>
            <?php if ($r['status_pengajuan'] === 'menunggu'): ?>
              <?= badge('menunggu') ?><div class="muted" style="font-size:.8rem">Menunggu pemeriksaan petugas</div>
            <?php elseif ($r['status_pengajuan'] === 'ditolak'): ?>
              <?= badge('ditolak') ?><div class="muted" style="font-size:.8rem"><?= e($r['catatan_petugas'] ?: 'Silakan ajukan kembali setelah berkoordinasi dengan petugas.') ?></div>
            <?php else: ?>Belum diajukan<?php endif; ?>
          </td>
          <td class="actions">
            <?php if ($r['status_pengajuan'] !== 'menunggu'): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="ajukan">
                <input type="hidden" name="id_peminjaman" value="<?= (int)$r['id_peminjaman'] ?>">
                <label class="field" style="margin:0 0 .5rem">Catatan untuk petugas (opsional)
                  <textarea name="catatan_peminjam" maxlength="255"></textarea>
                </label>
                <button class="btn btn-sm btn-primary" type="submit">Ajukan pengembalian</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php else: ?>
<?php if ($selId && !$sel && !$errors): ?>
  <div class="flash flash-error">Peminjaman #<?= $selId ?> tidak ditemukan atau sudah tidak berstatus disetujui.</div>
<?php endif; ?>

<?php foreach ($errors as $er): ?><div class="flash flash-error" role="alert"><?= e($er) ?></div><?php endforeach; ?>

<?php if ($sel): ?>
<div class="panel form-narrow">
  <div class="panel-head"><h2>Catat pengembalian #<?= (int)$sel['id_peminjaman'] ?></h2></div>
  <div class="panel-body">
    <p style="margin-top:0">
      <strong><?= e($sel['nama_alat']) ?></strong> <span class="tag"><?= e($sel['kode_alat']) ?></span><br>
      <?= (int)$sel['jumlah'] ?> unit · dipinjam <?= e($sel['peminjam']) ?> sejak <?= tgl($sel['tgl_pinjam']) ?> ·
      rencana kembali <?= tgl($sel['tgl_kembali_rencana']) ?>
    </p>
    <form method="post" id="formKembali"
          data-rencana="<?= e($sel['tgl_kembali_rencana']) ?>" data-jumlah="<?= (int)$sel['jumlah'] ?>" data-tarif="<?= DENDA_PER_HARI ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="catat">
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
  <div class="panel-head"><h2>Permintaan pengembalian siswa</h2><span class="muted"><?= count($pengajuan) ?> menunggu pemeriksaan</span></div>
  <?php if (!$pengajuan): ?>
    <div class="empty"><p>Tidak ada permintaan pengembalian yang menunggu.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>No</th><th>Peminjam</th><th>Alat</th><th class="num">Jumlah</th><th>Permintaan</th><th>Tindakan petugas</th></tr></thead>
      <tbody>
      <?php foreach ($pengajuan as $r): ?>
        <tr>
          <td>#<?= (int)$r['id_peminjaman'] ?></td>
          <td><?= e($r['peminjam']) ?></td>
          <td><strong><?= e($r['nama_alat']) ?></strong><div><span class="tag"><?= e($r['kode_alat']) ?></span></div></td>
          <td class="num"><?= (int)$r['jumlah'] ?></td>
          <td><?= tgl($r['tgl_pengajuan'], true) ?><?php if ($r['catatan_peminjam']): ?><div class="muted"><?= e($r['catatan_peminjam']) ?></div><?php endif; ?></td>
          <td class="actions">
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="setujui">
              <input type="hidden" name="id_pengajuan" value="<?= (int)$r['id_pengajuan'] ?>">
              <label class="field" style="margin:0 0 .5rem">Tanggal diterima
                <input type="date" name="tgl_kembali" min="<?= e($r['tgl_pinjam']) ?>" max="<?= e(date('Y-m-d')) ?>" required value="<?= e(date('Y-m-d')) ?>">
              </label>
              <label class="field" style="margin:0 0 .5rem">Kondisi alat
                <select name="kondisi" required>
                  <?php foreach ($kondisiList as $k): ?><option value="<?= e($k) ?>"><?= e(ucfirst($k)) ?></option><?php endforeach; ?>
                </select>
              </label>
              <label class="field" style="margin:0 0 .5rem">Catatan pemeriksaan (opsional)
                <textarea name="catatan_petugas" maxlength="255"></textarea>
              </label>
              <button class="btn btn-sm btn-ok" type="submit">Setujui &amp; catat kembali</button>
            </form>
            <details class="tolak">
              <summary class="btn btn-sm btn-danger">Tolak</summary>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="tolak">
                <input type="hidden" name="id_pengajuan" value="<?= (int)$r['id_pengajuan'] ?>">
                <label class="field" style="margin:0 0 .5rem">Alasan penolakan
                  <textarea name="catatan_petugas" maxlength="255" required></textarea>
                </label>
                <button class="btn btn-sm btn-danger" type="submit">Tolak permintaan</button>
              </form>
            </details>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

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
          <td class="actions">
            <?php if ((int)$r['ada_pengajuan']): ?><span class="muted">Menunggu pemeriksaan</span>
            <?php else: ?><a class="btn btn-sm btn-primary" href="pengembalian.php?id=<?= (int)$r['id_peminjaman'] ?>">Catat kembali</a><?php endif; ?>
          </td>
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
<?php endif; ?>
<?php render_footer();
