<?php
require __DIR__ . '/config.php';
$user = require_role('admin');

$q      = trim((string)($_GET['q'] ?? ''));
$idUser = (int)($_GET['user'] ?? 0);
$dari   = parse_date($_GET['dari'] ?? null);
$sampai = parse_date($_GET['sampai'] ?? null);
$page   = max(1, (int)($_GET['page'] ?? 1));
$per    = 50;

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(l.aktivitas LIKE ? OR l.keterangan LIKE ?)';
    $like = '%' . like_escape($q) . '%';
    array_push($params, $like, $like);
}
if ($idUser) { $where[] = 'l.id_user = ?'; $params[] = $idUser; }
if ($dari)   { $where[] = 'DATE(l.waktu) >= ?'; $params[] = $dari; }
if ($sampai) { $where[] = 'DATE(l.waktu) <= ?'; $params[] = $sampai; }
$w = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$total = (int)q_val('SELECT COUNT(*) FROM log_aktivitas l' . $w, $params);
$pages = max(1, (int)ceil($total / $per));
$page  = min($page, $pages);
$rows  = q_all(
    'SELECT l.*, u.nama_lengkap, u.role FROM log_aktivitas l LEFT JOIN users u ON u.id_user = l.id_user' . $w
    . ' ORDER BY l.id_log DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per),
    $params
);
$users = q_all('SELECT id_user, nama_lengkap FROM users ORDER BY nama_lengkap');

$base = ['q' => $q, 'user' => $idUser ?: '', 'dari' => $dari, 'sampai' => $sampai];
$link = static fn(int $p): string => 'log.php?' . http_build_query(array_filter($base + ['page' => $p], static fn($v) => $v !== '' && $v !== null));

render_header('Log aktivitas', 'log');
?>
<div class="panel">
  <div class="panel-head">
    <form class="filters" method="get">
      <label>Cari <input type="text" name="q" value="<?= e($q) ?>" placeholder="Aktivitas atau keterangan"></label>
      <label>Pengguna
        <select name="user">
          <option value="">Semua</option>
          <?php foreach ($users as $u): ?><option value="<?= (int)$u['id_user'] ?>" <?= $idUser === (int)$u['id_user'] ? 'selected' : '' ?>><?= e($u['nama_lengkap']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Dari <input type="date" name="dari" value="<?= e($dari) ?>"></label>
      <label>Sampai <input type="date" name="sampai" value="<?= e($sampai) ?>"></label>
      <button class="btn" type="submit">Terapkan</button>
      <?php if ($q !== '' || $idUser || $dari || $sampai): ?><a class="btn" href="log.php">Reset</a><?php endif; ?>
    </form>
    <span class="muted"><?= $total ?> catatan</span>
  </div>
  <?php if (!$rows): ?>
    <div class="empty"><h2>Tidak ada log</h2><p>Tidak ada aktivitas yang cocok dengan filter.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Keterangan</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td style="white-space:nowrap"><?= tgl($r['waktu'], true) ?></td>
        <td><?= $r['nama_lengkap'] ? e($r['nama_lengkap']) . ' ' . badge($r['role']) : '<span class="muted">Pengguna dihapus</span>' ?></td>
        <td><strong><?= e($r['aktivitas']) ?></strong></td>
        <td><?= e($r['keterangan']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($pages > 1): ?>
  <div class="pager">
    <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= e($link($page - 1)) ?>">Sebelumnya</a><?php endif; ?>
    <span class="muted">Halaman <?= $page ?> dari <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= e($link($page + 1)) ?>">Berikutnya</a><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php render_footer();
