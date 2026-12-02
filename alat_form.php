<?php
require __DIR__ . '/config.php';
$user = require_role('admin', 'petugas');
$returnToLabels = (($_GET['return_to'] ?? $_POST['return_to'] ?? '') === 'label_barcode.php');
$afterSave = $returnToLabels ? 'label_barcode.php' : 'alat.php';

$id   = (int)($_GET['id'] ?? $_POST['id_alat'] ?? 0);
$alat = $id ? q_one('SELECT * FROM alat WHERE id_alat = ?', [$id]) : null;
if ($id && !$alat) {
    set_flash('error', 'Alat tidak ditemukan.');
    redirect('alat.php');
}

$kondisiList = ['baik', 'rusak ringan', 'rusak berat'];
$kategori = q_all('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori');
$f = $alat ?? ['id_kategori' => '', 'kode_alat' => '', 'barcode' => '', 'nama_alat' => '', 'stok' => 0, 'kondisi' => 'baik', 'keterangan' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $f = [
        'id_kategori' => (int)($_POST['id_kategori'] ?? 0),
        'kode_alat'   => post_str('kode_alat', 20),
        'barcode'     => post_str('barcode', 30),
        'nama_alat'   => post_str('nama_alat', 100),
        'stok'        => $_POST['stok'] ?? '',
        'kondisi'     => post_str('kondisi', 20),
        'keterangan'  => post_str('keterangan', 255),
    ];
    $barcodeDipindai = ($_POST['barcode_dipindai'] ?? '') === '1';
    $sinkronkanKode = $f['barcode'] !== '' && (!$alat || $barcodeDipindai);
    if ($sinkronkanKode) {
        if (strlen($f['barcode']) > 20) {
            $errors[] = 'Barcode yang dijadikan kode alat maksimal 20 karakter.';
        } else {
            $f['kode_alat'] = $f['barcode'];
        }
    }
    if (!in_array($f['id_kategori'], array_map('intval', array_column($kategori, 'id_kategori')), true)) {
        $errors[] = 'Pilih kategori.';
    }
    if ($f['kode_alat'] === '') { $errors[] = 'Kode alat wajib diisi.'; }
    if ($f['barcode'] !== '' && !preg_match('/^[A-Za-z0-9. $\/+%-]{1,30}$/', $f['barcode'])) {
        $errors[] = 'Barcode hanya boleh berisi huruf, angka, spasi, tanda titik, -, $, /, +, atau % (maks. 30 karakter).';
    }
    if ($f['nama_alat'] === '') { $errors[] = 'Nama alat wajib diisi.'; }
    if (filter_var($f['stok'], FILTER_VALIDATE_INT) === false || (int)$f['stok'] < 0) {
        $errors[] = 'Stok harus berupa bilangan bulat 0 atau lebih.';
    }
    if (!in_array($f['kondisi'], $kondisiList, true)) { $errors[] = 'Pilih kondisi alat.'; }

    if (!$errors) {
        $barcode = $f['barcode'] === '' ? $f['kode_alat'] : $f['barcode'];
        $ket     = $f['keterangan'] === '' ? null : $f['keterangan'];
        try {
            if ($alat) {
                q_exec(
                    'UPDATE alat SET id_kategori=?, kode_alat=?, barcode=?, nama_alat=?, stok=?, kondisi=?, keterangan=? WHERE id_alat=?',
                    [$f['id_kategori'], $f['kode_alat'], $barcode, $f['nama_alat'], (int)$f['stok'], $f['kondisi'], $ket, $id]
                );
                set_flash('ok', 'Data alat disimpan.');
            } else {
                q_exec(
                    'INSERT INTO alat (id_kategori, kode_alat, barcode, nama_alat, stok, kondisi, keterangan) VALUES (?,?,?,?,?,?,?)',
                    [$f['id_kategori'], $f['kode_alat'], $barcode, $f['nama_alat'], (int)$f['stok'], $f['kondisi'], $ket]
                );
                set_flash('ok', 'Alat ditambahkan.');
            }
            redirect($afterSave);
        } catch (PDOException $e) {
            $errors[] = pdo_pesan($e, 'Data alat gagal disimpan.');
        }
    }
}

render_header($alat ? 'Ubah alat' : 'Tambah alat', 'alat');
?>
<div class="panel form-narrow">
  <div class="panel-body">
    <?php foreach ($errors as $er): ?><div class="flash flash-error" role="alert"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" data-new-item="<?= $alat ? '0' : '1' ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="id_alat" value="<?= (int)$id ?>">
      <?php if ($returnToLabels): ?><input type="hidden" name="return_to" value="label_barcode.php"><?php endif; ?>
      <div class="grid-2">
        <label class="field">Kode alat
          <input type="text" id="kodeAlat" name="kode_alat" maxlength="20" required value="<?= e($f['kode_alat']) ?>" placeholder="ALT-010">
          <small>Terisi otomatis dengan kode yang dipindai.</small>
        </label>
        <div class="field">
          <label for="barcodeAlat">Barcode</label>
          <div class="scan-field-row">
            <input type="text" id="barcodeAlat" name="barcode" maxlength="30" value="<?= e($f['barcode']) ?>">
            <button class="btn btn-sm scan-form-button" type="button" id="startBarcodeScan" data-scan-target="barcode" aria-haspopup="dialog">Pindai kamera</button>
          </div>
          <input type="hidden" id="barcodeDipindai" name="barcode_dipindai" value="0">
          <small>Saat menambah alat, barcode otomatis mengikuti kode alat. Anda juga bisa memindai barcode untuk mengisi kode otomatis.</small>
        </div>
      </div>
      <label class="field">Nama alat
        <input type="text" name="nama_alat" maxlength="100" required value="<?= e($f['nama_alat']) ?>">
      </label>
      <div class="grid-2">
        <label class="field">Kategori
          <select name="id_kategori" required>
            <option value="">Pilih kategori</option>
            <?php foreach ($kategori as $k): ?>
              <option value="<?= (int)$k['id_kategori'] ?>" <?= (int)$f['id_kategori'] === (int)$k['id_kategori'] ? 'selected' : '' ?>><?= e($k['nama_kategori']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Kondisi
          <select name="kondisi">
            <?php foreach ($kondisiList as $k): ?>
              <option value="<?= e($k) ?>" <?= $f['kondisi'] === $k ? 'selected' : '' ?>><?= e(ucfirst($k)) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <label class="field">Stok tersedia
        <input type="number" name="stok" min="0" step="1" required value="<?= e($f['stok']) ?>">
        <small>Stok berkurang saat peminjaman disetujui dan bertambah saat alat dikembalikan.</small>
      </label>
      <label class="field">Keterangan
        <textarea name="keterangan" maxlength="255"><?= e($f['keterangan']) ?></textarea>
      </label>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">Simpan alat</button>
        <a class="btn" href="alat.php">Batal</a>
      </div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/includes/barcode_scanner.php'; ?>
<?php render_footer();
