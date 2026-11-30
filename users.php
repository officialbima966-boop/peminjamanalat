<?php
require __DIR__ . '/config.php';
$user = require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $aksi = $_POST['aksi'] ?? '';
    $id   = (int)($_POST['id_user'] ?? 0);

    if ($id === (int)$user['id_user'] && in_array($aksi, ['hapus', 'toggle'], true)) {
        set_flash('error', 'Anda tidak bisa menonaktifkan atau menghapus akun yang sedang dipakai.');
        redirect('users.php');
    }
    if ($aksi === 'toggle') {
        q_exec("UPDATE users SET status = IF(status = 'aktif', 'nonaktif', 'aktif') WHERE id_user = ?", [$id]);
        set_flash('ok', 'Status akun diperbarui.');
    } elseif ($aksi === 'hapus') {
        try {
            $s = db()->prepare('DELETE FROM users WHERE id_user = ?');
            $s->execute([$id]);
            set_flash($s->rowCount() ? 'ok' : 'error', $s->rowCount() ? 'Pengguna dihapus.' : 'Pengguna tidak ditemukan.');
        } catch (PDOException $e) {
            set_flash('error', 'Pengguna tidak bisa dihapus karena punya riwayat peminjaman atau pengembalian. Nonaktifkan akunnya sebagai gantinya.');
        }
    }
    redirect('users.php');
}

$rows = q_all(
    'SELECT u.*, fn_pinjam_aktif(u.id_user) AS aktif FROM users u ORDER BY FIELD(u.role, "admin", "petugas", "peminjam"), u.nama_lengkap'
);

render_header('Pengguna', 'users');
?>
<div class="panel">
  <div class="panel-head">
    <span class="muted"><?= count($rows) ?> akun terdaftar</span>
    <a class="btn btn-amber" href="users_form.php">Tambah pengguna</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Telepon</th><th>Status</th><th class="num">Pinjaman aktif</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $self = (int)$r['id_user'] === (int)$user['id_user']; ?>
        <tr>
          <td><strong><?= e($r['nama_lengkap']) ?></strong><?= $self ? ' <span class="muted">(Anda)</span>' : '' ?></td>
          <td><?= e($r['username']) ?></td>
          <td><?= badge($r['role']) ?></td>
          <td><?= e($r['no_telp'] ?? '—') ?></td>
          <td><?= badge($r['status']) ?></td>
          <td class="num"><?= $r['role'] === 'peminjam' ? (int)$r['aktif'] . ' / ' . MAKS_PINJAM_AKTIF : '—' ?></td>
          <td class="actions">
            <a class="btn btn-sm" href="users_form.php?id=<?= (int)$r['id_user'] ?>">Ubah</a>
            <?php if (!$self): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="toggle">
                <input type="hidden" name="id_user" value="<?= (int)$r['id_user'] ?>">
                <button class="btn btn-sm" type="submit"><?= $r['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?></button>
              </form>
              <form method="post" data-confirm="Hapus pengguna <?= e($r['nama_lengkap']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id_user" value="<?= (int)$r['id_user'] ?>">
                <button class="btn btn-sm btn-danger" type="submit">Hapus</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php render_footer();
