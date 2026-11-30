<?php
declare(strict_types=1);

function icon(string $name): string
{
    static $p = [
        'home'   => 'M3 11l9-8 9 8M5 10v10h14V10',
        'box'    => 'M21 8l-9-5-9 5v8l9 5 9-5V8zM3 8l9 5 9-5M12 13v8',
        'plus'   => 'M12 5v14M5 12h14',
        'list'   => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
        'undo'   => 'M9 14L4 9l5-5M4 9h11a5 5 0 010 10h-3',
        'chart'  => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
        'tag'    => 'M20 12l-8 8-9-9V3h8l9 9zM7.5 7.5h.01',
        'barcode'=> 'M3 5v14M6 5v14M10 5v14M13 5v14M17 5v14M21 5v14',
        'users'  => 'M17 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9.5 11a4 4 0 100-8 4 4 0 000 8zM22 21v-2a4 4 0 00-3-3.9M16 3.1a4 4 0 010 7.8',
        'clock'  => 'M12 22a10 10 0 100-20 10 10 0 000 20zM12 6v6l4 2',
        'logout' => 'M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9',
        'menu'   => 'M3 6h18M3 12h18M3 18h18',
    ];
    $d = $p[$name] ?? $p['box'];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>';
}

function render_header(string $judul, string $aktif = ''): void
{
    $u    = current_user();
    $role = $u['role'] ?? '';
    $menunggu = 0;
    if ($u && in_array($role, ['admin', 'petugas'], true)) {
        $menunggu = (int)q_val("SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu'");
    }
    $semua = ['admin', 'petugas', 'peminjam'];
    $staff = ['admin', 'petugas'];
    $items = [
        ['index.php',        'Dashboard',          'home',  'dashboard',    $semua],
        ['alat.php',         'Katalog alat',       'box',   'alat',         $semua],
        ['label_barcode.php','Cetak label',        'barcode','barcode',     $semua],
        ['ajukan.php',       'Ajukan peminjaman',  'plus',  'ajukan',       ['peminjam']],
        ['peminjaman.php',   $role === 'peminjam' ? 'Peminjaman saya' : 'Peminjaman', 'list', 'peminjaman', $semua],
        ['pengembalian.php', 'Pengembalian',       'undo',  'pengembalian', $staff],
        ['laporan.php',      'Laporan',            'chart', 'laporan',      $staff],
        ['kategori.php',     'Kategori',           'tag',   'kategori',     ['admin']],
        ['users.php',        'Pengguna',           'users', 'users',        ['admin']],
        ['log.php',          'Log aktivitas',      'clock', 'log',          ['admin']],
    ];
    $ver = @filemtime(__DIR__ . '/../assets/style.css') ?: 1;
    ?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/style.css?v=<?= $ver ?>">
</head>
<body>
<div class="app">
<?php if ($u): ?>
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="index.php">
      <span class="brand-mark" aria-hidden="true"></span>
      <span class="brand-name"><?= e(APP_NAME) ?></span>
    </a>
    <nav class="nav" aria-label="Menu utama">
      <?php foreach ($items as [$href, $label, $ico, $key, $roles]):
          if (!in_array($role, $roles, true)) { continue; } ?>
        <a href="<?= $href ?>" class="<?= $aktif === $key ? 'active' : '' ?>">
          <?= icon($ico) ?><span><?= e($label) ?></span>
          <?php if ($key === 'peminjaman' && $menunggu > 0): ?>
            <b class="count" title="Menunggu persetujuan"><?= $menunggu ?></b>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="who">
      <div class="who-name"><?= e($u['nama_lengkap']) ?></div>
      <div class="who-role"><?= e(ucfirst($role)) ?></div>
      <form method="post" action="logout.php">
        <?= csrf_field() ?>
        <button class="who-out" type="submit"><?= icon('logout') ?> Keluar</button>
      </form>
    </div>
  </aside>
<?php endif; ?>
  <div class="main">
    <header class="topbar">
      <?php if ($u): ?>
        <button class="menu-btn" type="button" id="menuBtn" aria-label="Buka menu" aria-controls="sidebar"><?= icon('menu') ?></button>
      <?php endif; ?>
      <div class="topbar-title"><span class="topbar-kicker">SISTEM INVENTARIS</span><h1><?= e($judul) ?></h1></div>
      <?php if ($u): ?>
        <div class="topbar-context">
          <span class="topbar-date"><?= e(date('d/m/Y')) ?></span>
          <span class="topbar-avatar" aria-hidden="true"><?= e(strtoupper(substr($u['nama_lengkap'], 0, 1))) ?></span>
          <span class="topbar-user"><strong><?= e($u['nama_lengkap']) ?></strong><small><?= e(ucfirst($role)) ?></small></span>
        </div>
      <?php endif; ?>
    </header>
    <main class="content">
<?php foreach (take_flash() as $f): ?>
      <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['msg']) ?></div>
<?php endforeach;
}

function render_footer(): void
{
    $ver = @filemtime(__DIR__ . '/../assets/app.js') ?: 1;
    ?>
    </main>
  </div>
</div>
<script src="assets/app.js?v=<?= $ver ?>"></script>
</body>
</html>
<?php
}
