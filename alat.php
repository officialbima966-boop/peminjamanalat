<?php
require __DIR__ . '/config.php';
$user  = require_login();
$staff = is_staff($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_role('admin', 'petugas');
    csrf_verify();
    if (($_POST['aksi'] ?? '') === 'hapus') {
        $id = (int)($_POST['id_alat'] ?? 0);
        try {
            $s = db()->prepare('DELETE FROM alat WHERE id_alat = ?');
            $s->execute([$id]);
            set_flash($s->rowCount() ? 'ok' : 'error', $s->rowCount() ? 'Alat dihapus.' : 'Alat tidak ditemukan.');
        } catch (PDOException $e) {
            set_flash('error', 'Alat tidak bisa dihapus karena sudah punya riwayat peminjaman. Ubah stok atau kondisinya sebagai gantinya.');
        }
    }
    redirect('alat.php');
}

$q   = trim((string)($_GET['q'] ?? ''));
$kat = trim((string)($_GET['kategori'] ?? ''));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(v.nama_alat LIKE ? OR v.kode_alat LIKE ? OR v.barcode LIKE ? OR ? LIKE CONCAT(v.barcode, \'-%\'))';
    $like = '%' . like_escape($q) . '%';
    array_push($params, $like, $like, $like, $q);
}
if ($kat !== '') {
    $where[] = 'v.nama_kategori = ?';
    $params[] = $kat;
}
$rows = q_all(
    'SELECT v.* FROM v_inventaris_alat v' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY v.kode_alat',
    $params
);
$kategori = q_all('SELECT nama_kategori FROM kategori ORDER BY nama_kategori');

render_header('Katalog alat', 'alat');
?>
<div class="panel">
  <div class="panel-head">
    <form class="filters" method="get">
      <label>Cari
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Scan barcode atau ketik nama / kode">
      </label>
      <button class="btn" type="button" id="startBarcodeScan" data-scan-target="q" data-scan-submit="1" aria-haspopup="dialog">Pindai kamera</button>
      <label>Kategori
        <select name="kategori">
          <option value="">Semua kategori</option>
          <?php foreach ($kategori as $k): ?>
            <option value="<?= e($k['nama_kategori']) ?>" <?= $kat === $k['nama_kategori'] ? 'selected' : '' ?>><?= e($k['nama_kategori']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="btn" type="submit">Terapkan</button>
      <?php if ($q !== '' || $kat !== ''): ?><a class="btn" href="alat.php">Reset</a><?php endif; ?>
    </form>
    <?php if ($staff): ?>
      <div class="form-actions">
        <a class="btn" href="label_barcode.php">Cetak semua label</a>
        <a class="btn btn-amber" href="alat_form.php">Tambah alat</a>
      </div>
    <?php endif; ?>
  </div>

  <?php if (!$rows): ?>
    <div class="empty"><h2>Tidak ada alat yang cocok</h2><p>Ubah kata kunci pencarian atau pilih kategori lain.</p></div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Kode</th><th>Nama alat</th><th>Barcode (scan)</th><th>Kategori</th><th>Kondisi</th>
          <th>Tersedia</th><th class="num">Dicadangkan</th><th class="num">Dipinjam</th><th class="num">Total aset</th><th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r):
          $total = max(1, (int)$r['total_aset']);
          $pct   = (int)round(((int)$r['stok_tersedia'] / $total) * 100);
          $bisa  = (int)$r['stok_tersedia'] > 0 && $r['kondisi'] !== 'rusak berat';
      ?>
        <tr>
          <td><span class="tag"><?= e($r['kode_alat']) ?></span></td>
          <td>
            <strong><?= e($r['nama_alat']) ?></strong>
          </td>
          <td class="barcode-cell"><img src="barcode.php?id=<?= (int)$r['id_alat'] ?>" alt="Barcode <?= e($r['barcode']) ?>"><span><?= e($r['barcode']) ?></span></td>
          <td><?= e($r['nama_kategori']) ?></td>
          <td><?= badge($r['kondisi']) ?></td>
          <td>
            <div class="meter">
              <b><?= (int)$r['stok_tersedia'] ?></b>
              <span class="meter-bar"><i class="<?= (int)$r['stok_tersedia'] <= 2 ? 'low' : '' ?>" style="width:<?= $pct ?>%"></i></span>
            </div>
          </td>
          <td class="num"><?= (int)$r['menunggu_persetujuan'] ?></td>
          <td class="num"><?= (int)$r['sedang_dipinjam'] ?></td>
          <td class="num"><?= (int)$r['total_aset'] ?></td>
          <td class="actions">
            <?php if ($staff): ?><a class="btn btn-sm" href="label_barcode.php?id=<?= (int)$r['id_alat'] ?>" target="_blank" rel="noopener">Cetak label</a><?php endif; ?>
            <?php if ($user['role'] === 'peminjam'): ?>
              <?php if ($bisa): ?>
                <a class="btn btn-sm btn-primary" href="ajukan.php?id_alat=<?= (int)$r['id_alat'] ?>">Ajukan</a>
              <?php else: ?>
                <span class="muted"><?= (int)$r['stok_tersedia'] === 0 ? 'Stok habis' : 'Tidak bisa dipinjam' ?></span>
              <?php endif; ?>
            <?php elseif ($staff): ?>
              <a class="btn btn-sm" href="alat_form.php?id=<?= (int)$r['id_alat'] ?>">Ubah</a>
              <form method="post" data-confirm="Hapus alat <?= e($r['nama_alat']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id_alat" value="<?= (int)$r['id_alat'] ?>">
                <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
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
<?php require __DIR__ . '/includes/barcode_scanner.php'; ?>
<?php render_footer();
