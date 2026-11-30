<?php
require __DIR__ . '/config.php';
$user = require_role('admin');

$id  = (int)($_GET['id'] ?? $_POST['id_user'] ?? 0);
$row = $id ? q_one('SELECT * FROM users WHERE id_user = ?', [$id]) : null;
if ($id && !$row) {
    set_flash('error', 'Pengguna tidak ditemukan.');
    redirect('users.php');
}

$f = $row ?? ['nama_lengkap' => '', 'username' => '', 'role' => 'peminjam', 'no_telp' => '', 'status' => 'aktif'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $f = [
        'nama_lengkap' => post_str('nama_lengkap', 100),
        'username'     => post_str('username', 50),
        'role'         => post_str('role', 20),
        'no_telp'      => post_str('no_telp', 15),
        'status'       => post_str('status', 20),
    ];
    $password = (string)($_POST['password'] ?? '');

    if ($f['nama_lengkap'] === '') { $errors[] = 'Nama lengkap wajib diisi.'; }
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $f['username'])) {
        $errors[] = 'Username 3–50 karakter: huruf, angka, titik, garis bawah, atau strip.';
    }
    if (!in_array($f['role'], ['admin', 'petugas', 'peminjam'], true)) { $errors[] = 'Pilih peran.'; }
    if (!in_array($f['status'], ['aktif', 'nonaktif'], true)) { $errors[] = 'Pilih status.'; }
    if ($f['no_telp'] !== '' && !preg_match('/^[0-9+\- ]{6,15}$/', $f['no_telp'])) {
        $errors[] = 'Nomor telepon hanya boleh berisi angka, spasi, + dan -.';
    }
    if (!$row && strlen($password) < 6) { $errors[] = 'Password minimal 6 karakter.'; }
    if ($row && $password !== '' && strlen($password) < 6) { $errors[] = 'Password baru minimal 6 karakter.'; }
    if ($row && (int)$row['id_user'] === (int)$user['id_user'] && ($f['role'] !== 'admin' || $f['status'] !== 'aktif')) {
        $errors[] = 'Anda tidak bisa mengubah peran atau menonaktifkan akun Anda sendiri.';
    }

    if (!$errors) {
        $tel = $f['no_telp'] === '' ? null : $f['no_telp'];
        try {
            if ($row) {
                if ($password !== '') {
                    q_exec('UPDATE users SET nama_lengkap=?, username=?, role=?, no_telp=?, status=?, password=? WHERE id_user=?',
                        [$f['nama_lengkap'], $f['username'], $f['role'], $tel, $f['status'], hash_password($password), $id]);
                } else {
                    q_exec('UPDATE users SET nama_lengkap=?, username=?, role=?, no_telp=?, status=? WHERE id_user=?',
                        [$f['nama_lengkap'], $f['username'], $f['role'], $tel, $f['status'], $id]);
                }
                set_flash('ok', 'Data pengguna disimpan.');
            } else {
                q_exec('INSERT INTO users (nama_lengkap, username, password, role, no_telp, status) VALUES (?,?,?,?,?,?)',
                    [$f['nama_lengkap'], $f['username'], hash_password($password), $f['role'], $tel, $f['status']]);
                set_flash('ok', 'Pengguna ditambahkan.');
            }
            redirect('users.php');
        } catch (PDOException $e) {
            $errors[] = pdo_pesan($e, 'Data pengguna gagal disimpan.');
        }
    }
}

render_header($row ? 'Ubah pengguna' : 'Tambah pengguna', 'users');
?>
<div class="panel form-narrow">
  <div class="panel-body">
    <?php foreach ($errors as $er): ?><div class="flash flash-error" role="alert"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="id_user" value="<?= (int)$id ?>">
      <label class="field">Nama lengkap
        <input type="text" name="nama_lengkap" maxlength="100" required value="<?= e($f['nama_lengkap']) ?>">
      </label>
      <div class="grid-2">
        <label class="field">Username
          <input type="text" name="username" maxlength="50" required value="<?= e($f['username']) ?>">
        </label>
        <label class="field">Password
          <input type="password" name="password" autocomplete="new-password" <?= $row ? '' : 'required' ?>>
          <?php if ($row): ?><small>Kosongkan jika tidak diganti.</small><?php endif; ?>
        </label>
      </div>
      <div class="grid-2">
        <label class="field">Peran
          <select name="role">
            <?php foreach (['admin', 'petugas', 'peminjam'] as $r): ?>
              <option value="<?= $r ?>" <?= $f['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Status
          <select name="status">
            <?php foreach (['aktif', 'nonaktif'] as $s): ?>
              <option value="<?= $s ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <label class="field">Nomor telepon
        <input type="text" name="no_telp" maxlength="15" value="<?= e($f['no_telp']) ?>">
      </label>
      <div class="form-actions">
        <button class="btn btn-primary" type="submit">Simpan pengguna</button>
        <a class="btn" href="users.php">Batal</a>
      </div>
    </form>
  </div>
</div>
<?php render_footer();
