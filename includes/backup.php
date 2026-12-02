<?php
declare(strict_types=1);

function backup_private_directory(): string
{
    $directory = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'peminjaman_alat_backups';
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan kunci backup tidak dapat dibuat.');
    }
    if (!is_writable($directory)) {
        throw new RuntimeException('Folder penyimpanan backup tidak dapat ditulis oleh PHP.');
    }
    return $directory;
}

function backup_signing_key(): string
{
    $path = backup_private_directory() . DIRECTORY_SEPARATOR . 'signing.key';
    if (!is_file($path)) {
        $key = random_bytes(32);
        $handle = @fopen($path, 'xb');
        if ($handle !== false) {
            try {
                if (fwrite($handle, $key) !== strlen($key) || !fflush($handle)) {
                    throw new RuntimeException('Kunci tanda tangan backup tidak dapat disimpan.');
                }
            } finally {
                fclose($handle);
            }
            @chmod($path, 0600);
        } elseif (!is_file($path)) {
            throw new RuntimeException('Kunci tanda tangan backup tidak dapat dibuat.');
        }
    }
    $key = file_get_contents($path);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('Kunci backup tidak valid; backup dan restore dihentikan.');
    }
    return $key;
}

function backup_mysql_binary(string $name): string
{
    $xamppBinary = dirname(__DIR__, 3)
        . DIRECTORY_SEPARATOR . 'mysql'
        . DIRECTORY_SEPARATOR . 'bin'
        . DIRECTORY_SEPARATOR . $name . (DIRECTORY_SEPARATOR === '\\' ? '.exe' : '');
    return is_file($xamppBinary) ? $xamppBinary : $name;
}

function backup_mysql_option(string $value): string
{
    if (strpbrk($value, "\r\n\0") !== false) {
        throw new RuntimeException('Konfigurasi koneksi database tidak dapat dipakai untuk backup.');
    }
    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
}

function backup_mysql_config_file(): string
{
    $path = tempnam(sys_get_temp_dir(), 'peminjaman-mysql-');
    if ($path === false) {
        throw new RuntimeException('File koneksi sementara tidak dapat dibuat.');
    }
    $contents = "[client]\n"
        . 'host=' . backup_mysql_option(DB_HOST) . "\n"
        . 'port=' . backup_mysql_option((string)DB_PORT) . "\n"
        . 'user=' . backup_mysql_option(DB_USER) . "\n"
        . 'password=' . backup_mysql_option(DB_PASS) . "\n"
        . "protocol=tcp\n";
    if (file_put_contents($path, $contents, LOCK_EX) === false) {
        @unlink($path);
        throw new RuntimeException('File koneksi sementara tidak dapat ditulis.');
    }
    @chmod($path, 0600);
    return $path;
}

function backup_run_process(array $command, ?string $inputPath, string $outputPath): void
{
    if (!function_exists('proc_open')) {
        throw new RuntimeException('Fitur backup memerlukan proc_open yang aktif pada konfigurasi PHP.');
    }
    $errorPath = tempnam(sys_get_temp_dir(), 'peminjaman-error-');
    if ($errorPath === false) {
        throw new RuntimeException('File log proses sementara tidak dapat dibuat.');
    }
    $descriptors = [
        0 => $inputPath === null ? ['pipe', 'r'] : ['file', $inputPath, 'r'],
        1 => ['file', $outputPath, 'w'],
        2 => ['file', $errorPath, 'w'],
    ];
    try {
        $process = proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Program database tidak dapat dijalankan.');
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            error_log('Database backup/restore utility exited with code ' . $exitCode . '.');
            throw new RuntimeException('Proses database gagal. Pastikan layanan MySQL aktif dan akun database memiliki hak yang diperlukan.');
        }
    } finally {
        @unlink($errorPath);
    }
}

function backup_create_archive(): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Ekstensi PHP zip harus diaktifkan untuk membuat file backup.');
    }
    $sqlPath = tempnam(sys_get_temp_dir(), 'peminjaman-dump-');
    $archivePath = tempnam(sys_get_temp_dir(), 'peminjaman-backup-');
    if ($sqlPath === false || $archivePath === false) {
        if ($sqlPath !== false) { @unlink($sqlPath); }
        if ($archivePath !== false) { @unlink($archivePath); }
        throw new RuntimeException('File backup sementara tidak dapat dibuat.');
    }
    $configPath = null;
    try {
        $configPath = backup_mysql_config_file();
        backup_run_process(
            [
                backup_mysql_binary('mysqldump'),
                '--defaults-extra-file=' . $configPath,
                '--single-transaction',
                '--routines',
                '--triggers',
                '--events',
                '--hex-blob',
                '--default-character-set=utf8mb4',
                DB_NAME,
            ],
            null,
            $sqlPath
        );
        if (filesize($sqlPath) === 0 || filesize($sqlPath) > 536870912) {
            throw new RuntimeException('Ukuran hasil backup kosong atau melebihi batas 512 MB.');
        }
        $sqlHash = hash_file('sha256', $sqlPath);
        if ($sqlHash === false) {
            throw new RuntimeException('Checksum backup tidak dapat dihitung.');
        }
        $createdAt = gmdate('Y-m-d\TH:i:s\Z');
        $signature = hash_hmac('sha256', "v1\n" . DB_NAME . "\n" . $createdAt . "\n" . $sqlHash, backup_signing_key());
        $manifest = json_encode([
            'format' => 'peminjaman-alat-backup',
            'version' => 1,
            'database' => DB_NAME,
            'created_at' => $createdAt,
            'sha256' => $sqlHash,
            'signature' => $signature,
        ], JSON_UNESCAPED_SLASHES);
        if ($manifest === false) {
            throw new RuntimeException('Metadata backup tidak dapat dibuat.');
        }
        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Arsip backup tidak dapat dibuat.');
        }
        if (!$zip->addFile($sqlPath, 'database.sql') || !$zip->addFromString('manifest.json', $manifest)) {
            $zip->close();
            throw new RuntimeException('Isi arsip backup tidak dapat ditambahkan.');
        }
        if (!$zip->close()) {
            throw new RuntimeException('Arsip backup tidak dapat diselesaikan.');
        }
        return $archivePath;
    } catch (Throwable $e) {
        @unlink($archivePath);
        throw $e;
    } finally {
        if ($configPath !== null) { @unlink($configPath); }
        @unlink($sqlPath);
    }
}

/** Hapus seluruh data aplikasi, dengan menyisakan akun admin yang sedang aktif. */
function backup_clear_application_data(int $currentAdminId): void
{
    if ($currentAdminId < 1) {
        throw new RuntimeException('Akun admin aktif tidak valid. Data tidak dihapus.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Hapus tabel anak lebih dulu agar foreign key tetap aktif.
        foreach (['pengembalian', 'pengajuan_pengembalian', 'peminjaman', 'log_aktivitas', 'alat', 'kategori'] as $table) {
            $pdo->exec('DELETE FROM `' . $table . '`');
        }
        $stmt = $pdo->prepare('DELETE FROM users WHERE id_user <> ?');
        $stmt->execute([$currentAdminId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw new RuntimeException('Data aplikasi gagal dihapus. Tidak ada perubahan yang disimpan.', 0, $e);
    }
}

function backup_restore_archive(string $archivePath): void
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Ekstensi PHP zip harus diaktifkan untuk memulihkan backup.');
    }
    $sqlPath = tempnam(sys_get_temp_dir(), 'peminjaman-restore-');
    $outputPath = tempnam(sys_get_temp_dir(), 'peminjaman-restore-output-');
    if ($sqlPath === false || $outputPath === false) {
        if ($sqlPath !== false) { @unlink($sqlPath); }
        if ($outputPath !== false) { @unlink($outputPath); }
        throw new RuntimeException('File restore sementara tidak dapat dibuat.');
    }
    $configPath = null;
    $zip = new ZipArchive();
    $zipOpened = false;
    try {
        if ($zip->open($archivePath) !== true) {
            throw new RuntimeException('File bukan arsip backup aplikasi yang valid.');
        }
        $zipOpened = true;
        if ($zip->numFiles !== 2) {
            throw new RuntimeException('File bukan arsip backup aplikasi yang valid.');
        }
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                throw new RuntimeException('Isi arsip backup tidak dapat dibaca.');
            }
            $names[] = $stat['name'];
        }
        sort($names);
        if ($names !== ['database.sql', 'manifest.json']) {
            throw new RuntimeException('Arsip harus berisi database.sql dan manifest.json saja.');
        }
        $manifestStat = $zip->statName('manifest.json');
        if ($manifestStat === false || $manifestStat['size'] > 8192) {
            throw new RuntimeException('Metadata backup tidak valid.');
        }
        $manifestText = $zip->getFromName('manifest.json');
        $manifest = is_string($manifestText) ? json_decode($manifestText, true) : null;
        if (!is_array($manifest)
            || ($manifest['format'] ?? null) !== 'peminjaman-alat-backup'
            || ($manifest['version'] ?? null) !== 1
            || ($manifest['database'] ?? null) !== DB_NAME
            || !is_string($manifest['created_at'] ?? null)
            || !preg_match('/^[a-f0-9]{64}$/', (string)($manifest['sha256'] ?? ''))
            || !preg_match('/^[a-f0-9]{64}$/', (string)($manifest['signature'] ?? ''))) {
            throw new RuntimeException('Metadata backup tidak valid atau berasal dari database lain.');
        }
        $expectedSignature = hash_hmac(
            'sha256',
            "v1\n" . DB_NAME . "\n" . $manifest['created_at'] . "\n" . $manifest['sha256'],
            backup_signing_key()
        );
        if (!hash_equals($expectedSignature, $manifest['signature'])) {
            throw new RuntimeException('Tanda tangan backup tidak valid. File mungkin rusak atau bukan dibuat oleh instalasi ini.');
        }
        $sqlStat = $zip->statName('database.sql');
        if ($sqlStat === false || $sqlStat['size'] < 1 || $sqlStat['size'] > 536870912) {
            throw new RuntimeException('Ukuran data backup kosong atau melebihi batas 512 MB.');
        }
        $input = $zip->getStream('database.sql');
        $output = fopen($sqlPath, 'wb');
        if ($input === false || $output === false) {
            if (is_resource($input)) { fclose($input); }
            if (is_resource($output)) { fclose($output); }
            throw new RuntimeException('Data SQL di dalam backup tidak dapat diekstrak.');
        }
        $hash = hash_init('sha256');
        $copied = 0;
        try {
            while (!feof($input)) {
                $chunk = fread($input, 1048576);
                if ($chunk === false) {
                    throw new RuntimeException('Data SQL di dalam backup gagal dibaca.');
                }
                if ($chunk === '') { continue; }
                $copied += strlen($chunk);
                if ($copied > 536870912 || fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException('Data SQL backup melebihi batas atau gagal disimpan.');
                }
                hash_update($hash, $chunk);
            }
        } finally {
            fclose($input);
            fclose($output);
        }
        if ($copied !== (int)$sqlStat['size'] || !hash_equals($manifest['sha256'], hash_final($hash))) {
            throw new RuntimeException('Checksum backup tidak cocok. Database tidak dipulihkan.');
        }
        $zip->close();
        $zipOpened = false;
        $configPath = backup_mysql_config_file();
        backup_run_process(
            [
                backup_mysql_binary('mysql'),
                '--defaults-extra-file=' . $configPath,
                '--default-character-set=utf8mb4',
                DB_NAME,
            ],
            $sqlPath,
            $outputPath
        );
    } finally {
        if ($zipOpened) { $zip->close(); }
        if ($configPath !== null) { @unlink($configPath); }
        @unlink($sqlPath);
        @unlink($outputPath);
    }
}
