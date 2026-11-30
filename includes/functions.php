<?php
declare(strict_types=1);

/* ---------- Database ---------- */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME),
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            http_response_code(500);
            exit('Koneksi database gagal. Periksa config.php dan pastikan database "' . DB_NAME . '" sudah diimpor.');
        }
    }
    return $pdo;
}

function q_all(string $sql, array $params = []): array
{
    $s = db()->prepare($sql);
    $s->execute($params);
    return $s->fetchAll();
}

function q_one(string $sql, array $params = []): ?array
{
    $s = db()->prepare($sql);
    $s->execute($params);
    $r = $s->fetch();
    return $r === false ? null : $r;
}

function q_val(string $sql, array $params = [])
{
    $s = db()->prepare($sql);
    $s->execute($params);
    $v = $s->fetchColumn();
    return $v === false ? null : $v;
}

/** Menjalankan INSERT/UPDATE/DELETE dan mengembalikan jumlah baris terdampak. */
function q_exec(string $sql, array $params = []): int
{
    $s = db()->prepare($sql);
    $s->execute($params);
    return $s->rowCount();
}

/** Menjalankan CALL prosedur dan mengembalikan baris hasil pertama (jika ada). */
function call_proc(string $sql, array $params = []): array
{
    $s = db()->prepare($sql);
    $s->execute($params);
    $row = $s->fetch();
    $s->closeCursor();
    return $row ?: [];
}

/** Pesan ramah dari kesalahan database (termasuk SIGNAL dari prosedur). */
function pdo_pesan(PDOException $e, string $default = 'Terjadi kesalahan pada database.'): string
{
    $info  = $e->errorInfo ?? [];
    $state = (string)($info[0] ?? '');
    $code  = (int)($info[1] ?? 0);
    if ($state === '45000') {
        return (string)($info[2] ?? $default);
    }
    if ($code === 1451) {
        return 'Data tidak dapat dihapus karena masih dipakai oleh data lain.';
    }
    if ($code === 1062) {
        return 'Data duplikat: kode, barcode, nama, atau username sudah digunakan.';
    }
    if ($code === 1452) {
        return 'Data rujukan (kategori, alat, atau pengguna) tidak ditemukan.';
    }
    return $default;
}

function like_escape(string $s): string
{
    return addcslashes($s, '%_\\');
}

/* ---------- Output & navigasi ---------- */

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function set_flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Kembali ke halaman sebelumnya dan muat ulang.');
    }
}

/* ---------- Autentikasi ---------- */

function is_modern_hash(string $hash): bool
{
    return (bool)preg_match('/^\$(2y|argon2id?)\$/', $hash);
}

/** Mendukung hash lama (SHA-256 dari dump) dan hash baru (bcrypt). */
function verify_password(string $plain, string $stored): bool
{
    if (is_modern_hash($stored)) {
        return password_verify($plain, $stored);
    }
    return hash_equals(strtolower($stored), hash('sha256', $plain));
}

function hash_password(string $plain): string
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    // Pastikan akun masih aktif dan peran terbaru dipakai.
    $fresh = q_one(
        "SELECT id_user, nama_lengkap, username, role FROM users WHERE id_user = ? AND status = 'aktif'",
        [$u['id_user']]
    );
    if (!$fresh) {
        unset($_SESSION['user']);
        redirect('login.php');
    }
    $_SESSION['user'] = $fresh;
    return $fresh;
}

function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        render_header('Akses ditolak');
        echo '<div class="empty"><h2>Akses ditolak</h2><p>Peran Anda tidak memiliki izin untuk membuka halaman ini.</p>'
            . '<a class="btn" href="index.php">Kembali ke dashboard</a></div>';
        render_footer();
        exit;
    }
    return $u;
}

function is_staff(array $u): bool
{
    return in_array($u['role'], ['admin', 'petugas'], true);
}

/* ---------- Format ---------- */

const BULAN_ID = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

function tgl(?string $d, bool $waktu = false): string
{
    if (!$d) {
        return '—';
    }
    $t = strtotime($d);
    if ($t === false) {
        return e($d);
    }
    $s = date('j', $t) . ' ' . BULAN_ID[(int)date('n', $t)] . ' ' . date('Y', $t);
    return $waktu ? $s . ', ' . date('H:i', $t) : $s;
}

function rupiah($n): string
{
    return 'Rp ' . number_format((float)$n, 0, ',', '.');
}

function badge(string $status): string
{
    static $map = [
        'menunggu' => 'warn', 'disetujui' => 'info', 'ditolak' => 'danger', 'dikembalikan' => 'ok',
        'baik' => 'ok', 'rusak ringan' => 'warn', 'rusak berat' => 'danger',
        'aktif' => 'ok', 'nonaktif' => 'muted',
        'admin' => 'info', 'petugas' => 'warn', 'peminjam' => 'muted',
    ];
    $cls = $map[$status] ?? 'muted';
    return '<span class="badge badge-' . $cls . '">' . e(ucfirst($status)) . '</span>';
}

/** Tanggal Y-m-d yang valid atau null. */
function parse_date(?string $s): ?string
{
    if ($s === null || $s === '') {
        return null;
    }
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}

function post_str(string $key, int $max = 255): string
{
    $v = trim((string)($_POST[$key] ?? ''));
    return mb_substr($v, 0, $max);
}
