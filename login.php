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
  <section class="login-side" aria-hidden="true">
    <div class="login-tag">
      <span class="barcode"></span>
      <span class="login-tag-code">ALT-001</span>
    </div>
    <p class="login-lead">Setiap alat punya kode. Setiap pinjaman punya catatan.</p>
  </section>
  <section class="login-form">
    <h1>Masuk ke <?= e(APP_NAME) ?></h1>
    <p class="muted">Gunakan akun yang diberikan oleh administrator.</p>
    <?php if ($error): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" autocomplete="on">
      <?= csrf_field() ?>
      <label class="field">Username
        <input type="text" name="username" value="<?= e($username) ?>" required autofocus autocomplete="username">
      </label>
      <label class="field">Password
        <input type="password" name="password" required autocomplete="current-password">
      </label>
      <button class="btn btn-primary btn-block" type="submit">Masuk</button>
    </form>
  </section>
</main>
</body>
</html>
