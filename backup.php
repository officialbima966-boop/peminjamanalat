<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/includes/backup.php';
$user = require_role('admin', 'petugas');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (function_exists('set_time_limit')) {
        set_time_limit(0);
    }
    $actionValue = $_POST['action'] ?? '';
    $action = is_string($actionValue) ? $actionValue : '';
    try {
        if ($action === 'backup') {
            $archive = backup_create_archive();
            $filename = 'peminjaman-alat-' . date('Ymd-His') . '.pabackup';
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($archive));
            header('Cache-Control: no-store, private');
            readfile($archive);
            @unlink($archive);
            exit;
        }
        if ($action === 'restore') {
            if (($_POST['restore_confirmation'] ?? '') !== 'PULIHKAN') {
                throw new RuntimeException('Ketik PULIHKAN dengan benar untuk mengonfirmasi restore.');
            }
            $file = $_FILES['backup_file'] ?? null;
            if (!is_array($file)) {
                throw new RuntimeException('Pilih file backup terlebih dahulu. Jika unggahan terlalu besar, periksa batas upload PHP.');
            }
            $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($uploadError !== UPLOAD_ERR_OK) {
                if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
                    throw new RuntimeException('File backup melebihi batas unggahan PHP. Naikkan upload_max_filesize dan post_max_size.');
                }
                if ($uploadError === UPLOAD_ERR_NO_FILE) {
                    throw new RuntimeException('Pilih file backup terlebih dahulu.');
                }
                throw new RuntimeException('File backup gagal diunggah. Silakan coba kembali.');
            }
            $temporaryUpload = $file['tmp_name'] ?? null;
            if (!is_string($temporaryUpload) || !is_uploaded_file($temporaryUpload)) {
                throw new RuntimeException('File unggahan tidak valid.');
            }
            $size = filesize($temporaryUpload);
            if ($size === false || $size < 1 || $size > 536870912) {
                throw new RuntimeException('Ukuran file backup kosong atau melebihi batas 512 MB.');
            }
            backup_restore_archive($temporaryUpload);
            set_flash('ok', 'Database berhasil dipulihkan dari file backup.');
        } elseif ($action === 'delete_database') {
            if (($_POST['delete_confirmation'] ?? '') !== 'HAPUS DATABASE') {
                throw new RuntimeException('Ketik HAPUS DATABASE dengan benar untuk mengonfirmasi penghapusan.');
            }
            backup_clear_application_data((int)$user['id_user']);
            set_flash('ok', 'Seluruh data aplikasi telah dihapus. Struktur database dan akun admin yang sedang digunakan tetap tersedia.');
        } else {
            throw new RuntimeException('Aksi backup atau restore tidak dikenal.');
        }
    } catch (Throwable $e) {
        error_log('Backup/restore error for user ' . (int)$user['id_user'] . ': ' . $e->getMessage());
        set_flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Aksi gagal diproses. Periksa log aplikasi.');
    }
    redirect('backup.php');
}

render_header('Backup & restore', 'backup');
?>
<section class="backup-intro">
  <span class="backup-kicker">KEAMANAN DATA</span>
  <h2>Backup dan pemulihan database</h2>
  <p>Simpan salinan data inventaris secara berkala. Jika diperlukan, pulihkan database dari arsip backup yang dibuat oleh instalasi aplikasi ini.</p>
</section>

<div class="backup-grid">
  <section class="panel backup-card">
    <div class="backup-card-icon backup-icon-save" aria-hidden="true">↓</div>
    <div class="panel-body">
      <span class="backup-step">01 · SIMPAN</span>
      <h2>Buat backup</h2>
      <p class="muted">Unduh salinan database lengkap, termasuk struktur tabel, data, trigger, dan prosedur.</p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="backup">
        <button class="btn btn-primary" type="submit">Unduh backup database</button>
      </form>
    </div>
  </section>

  <section class="panel backup-card backup-card-restore">
    <div class="backup-card-icon backup-icon-restore" aria-hidden="true">↻</div>
    <div class="panel-body">
      <span class="backup-step">02 · PULIHKAN</span>
      <h2>Restore backup</h2>
      <p class="muted">Restore akan mengganti data database saat ini. Buat backup terbaru terlebih dahulu sebelum melanjutkan.</p>
      <form method="post" enctype="multipart/form-data" data-confirm="PERINGATAN: Restore akan mengganti database saat ini dan perubahan tidak dapat dibatalkan. Lanjutkan hanya jika Anda sudah memiliki backup terbaru.">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="restore">
        <label class="field">File backup aplikasi
          <input type="file" name="backup_file" accept=".pabackup,application/zip" required>
          <small>Gunakan file .pabackup yang diunduh dari instalasi aplikasi ini, maksimal 512 MB.</small>
        </label>
        <label class="field">Konfirmasi restore
          <input type="text" name="restore_confirmation" required autocomplete="off" placeholder="Ketik PULIHKAN">
          <small>Restore hanya berjalan setelah Anda mengetik PULIHKAN.</small>
        </label>
        <button class="btn btn-danger" type="submit">Pulihkan database</button>
      </form>
    </div>
  </section>
</div>

<?php if (in_array(($user['role'] ?? ''), ['admin', 'petugas'], true)): ?>
<section class="panel backup-card" style="margin-top:1rem;border-color:#efc2c2">
  <div class="panel-body">
    <span class="backup-step">03 · HAPUS</span>
    <h2>Hapus seluruh data aplikasi</h2>
    <p class="muted">Menghapus data peminjaman, pengembalian, log, alat, kategori, serta semua akun selain akun admin yang sedang digunakan. Struktur database tetap ada. Buat backup sebelum melanjutkan.</p>
    <form method="post" data-confirm="Penghapusan ini tidak dapat dibatalkan. Pastikan Anda sudah mengunduh backup. Lanjutkan menghapus seluruh data aplikasi?">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete_database">
      <label class="field">Konfirmasi penghapusan
        <input type="text" name="delete_confirmation" required autocomplete="off" placeholder="Ketik HAPUS DATABASE">
        <small>Aksi ini tersedia untuk admin dan petugas. Pastikan backup sudah diunduh sebelum menghapus.</small>
      </label>
      <button class="btn btn-danger" type="submit">Hapus seluruh data aplikasi</button>
    </form>
  </div>
</section>
<?php endif; ?>

<div class="hint-box backup-notice">
  File backup ditandatangani agar file SQL sembarang tidak dapat dipakai untuk mengubah database. Simpan file unduhan di lokasi aman di luar komputer ini juga.
</div>
<?php render_footer();
