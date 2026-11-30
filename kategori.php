<?php
require __DIR__ . '/config.php';
$user = require_role('admin');

$editId = (int)($_GET['edit'] ?? 0);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $aksi = $_POST['aksi'] ?? '';
    $id   = (int)($_POST['id_kategori'] ?? 0);

    if ($aksi === 'hapus') {
        try {
            $s = db()->prepare('DELETE FROM kategori WHERE id_kategori = ?');
            $s->execute([$id]);
            set_flash($s->rowCount() ? 'ok' : 'error', $s->rowCount() ? 'Kategori dihapus.' : 'Kategori tidak ditemukan.');
        } catch (PDOException $e) {
            set_flash('error', 'Kategori tidak bisa dihapus karena masih dipakai oleh alat.');
        }
        redirect('kategori.php');
    }

    if ($aksi === 'simpan') {
        $nama = post_str('nama_kategori', 50);
        $desk = post_str('deskripsi', 255);
        if ($nama === '') {
            $errors[] = 'Nama kategori wajib diisi.';
        } else {
            try {
                if ($id) {
                    q_exec('UPDATE kategori SET nama_kategori = ?, deskripsi = ? WHERE id_kategori = ?', [$nama, $desk === '' ? null : $desk, $id]);
                    set_flash('ok', 'Kategori disimpan.');
                } else {
                    q_exec('INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?, ?)', [$nama, $desk === '' ? null : $desk]);
                    set_flash('ok', 'Kategori ditambahkan.');
                }
                redirect('kategori.php');
            } catch (PDOException $e) {
                $errors[] = pdo_pesan($e, 'Kategori gagal disimpan.');
            }
        }
        $editId = $id;
    }
}

$edit = $editId ? q_one('SELECT * FROM kategori WHERE id_kategori = ?', [$editId]) : null;
$rows = q_all('SELECT k.*, (SELECT COUNT(*) FROM alat a WHERE a.id_kategori = k.id_kategori) AS jumlah_alat FROM kategori k ORDER BY k.nama_kategori');

render_header('Kategori', 'kategori');
?>
<div class="panel form-narrow">
  <div class="panel-head"><h2><?= $edit ? 'Ubah kategori' : 'Tambah kategori' ?></h2></div>
  <div class="panel-body">
    <?php foreach ($errors as $er): ?><div class="flash flash-error" role="alert"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id_kategori" value="<?= (int)($edit['id_kategori'] ?? 0) ?>">
      <label class="field">Nama kategori
        <input type="text" name="nama_kategori" maxlength="50" required value="<?= e($_POST['nama_kategori'] ?? ($edit['nama_kategori'] ?? '')) ?>">
      </label>
      <label class="field">Deskripsi
        <input type="text" name="deskripsi" maxlength="255" value="<?= e($_POST['deskripsi'] ?? ($edit['deskripsi'] ?? '')) ?>">
      </label>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">Simpan kategori</button>
        <?php if ($edit): ?><a class="btn" href="kategori.php">Batal</a><?php endif; ?>
      </div>
    </form>
  </div>
</div>

<div class="panel">
  <div class="table-wrap">
    <table>
      <thead><tr><th>Kategori</th><th>Deskripsi</th><th class="num">Jenis alat</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><strong><?= e($r['nama_kategori']) ?></strong></td>
          <td><?= e($r['deskripsi'] ?? '—') ?></td>
          <td class="num"><?= (int)$r['jumlah_alat'] ?></td>
          <td class="actions">
            <a class="btn btn-sm" href="kategori.php?edit=<?= (int)$r['id_kategori'] ?>">Ubah</a>
            <form method="post" data-confirm="Hapus kategori <?= e($r['nama_kategori']) ?>?">
              <?= csrf_field() ?>
              <input type="hidden" name="aksi" value="hapus">
              <input type="hidden" name="id_kategori" value="<?= (int)$r['id_kategori'] ?>">
              <button class="btn btn-sm btn-danger" type="submit" <?= (int)$r['jumlah_alat'] > 0 ? 'disabled title="Masih dipakai alat"' : '' ?>>Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php render_footer();
