<?php
require __DIR__ . '/config.php';

if (current_user()) {
    redirect('index.php');
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $row = $username !== '' ? q_one('SELECT * FROM users WHERE username = ?', [$username]) : null;
    $ok  = $row && verify_password($password, $row['password']);

    if ($ok && $row['status'] !== 'aktif') {
        $error = 'Akun ini nonaktif. Hubungi administrator untuk mengaktifkannya.';
    } elseif ($ok) {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id_user'      => (int)$row['id_user'],
            'nama_lengkap' => $row['nama_lengkap'],
            'username'     => $row['username'],
            'role'         => $row['role'],
        ];
        // Naikkan hash lama (SHA-256) ke bcrypt saat login berhasil.
        if (!is_modern_hash($row['password'])) {
            q_exec('UPDATE users SET password = ? WHERE id_user = ?', [hash_password($password), $row['id_user']]);
        }
        redirect('index.php');
    } else {
        usleep(400000);
        $error = 'Username atau password salah.';
    }
}
$ver = @filemtime(__DIR__ . '/assets/style.css') ?: 1;
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/style.css?v=<?= $ver ?>">
</head>
<body class="login-body">
<main class="login">
  <section class="login-side" aria-label="Informasi sistem inventaris">
    <a class="login-brand" href="login.php" aria-label="<?= e(APP_NAME) ?>">
      <span class="login-brand-mark" aria-hidden="true"><i></i></span>
      <span class="login-brand-name"><?= e(APP_NAME) ?><small>INVENTARIS & PEMINJAMAN</small></span>
    </a>
    <div class="login-intro">
      <span class="login-eyebrow">RUANG INVENTARIS</span>
      <h2>Semua alat<br><span>lebih tertata.</span></h2>
      <p>Kelola inventaris dan pantau proses peminjaman dengan mudah dalam satu tempat.</p>
    </div>
    <div class="login-art" aria-hidden="true">
      <span class="login-art-orbit"></span>
      <div class="login-art-card">
        <div class="login-art-heading"><span>INVENTARIS SEKOLAH</span><i>ALT-001</i></div>
        <span class="login-art-barcode"></span>
        <div class="login-art-meta"><strong>ALAT TERDATA</strong><small>PEMINJAMAN TERKONTROL</small></div>
      </div>
      <div class="login-art-chip"><i></i> Sistem aktif</div>
    </div>
    <p class="login-side-footer">Rapi dalam pencatatan. Mudah dalam peminjaman.</p>
  </section>
  <section class="login-form">
    <div class="login-form-inner">
      <p class="login-eyebrow login-form-eyebrow">AKSES AKUN</p>
      <h1>Selamat datang</h1>
      <p class="login-subtitle">Masuk menggunakan akun yang diberikan oleh administrator.</p>
      <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <label class="field">Username
          <input type="text" name="username" value="<?= e($username) ?>" required autofocus autocomplete="username">
        </label>
        <label class="field">Password
          <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button class="btn btn-primary btn-block" type="submit">Masuk ke akun</button>
      </form>
      <div class="login-form-note">
        <span aria-hidden="true">i</span>
        <p>Gunakan akun pribadi Anda. Hubungi administrator jika membutuhkan bantuan akses.</p>
      </div>
    </div>
  </section>
</main>
</body>
</html>
