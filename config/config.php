<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    session_name('DBERPSAPSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

const APP_NAME            = 'db_erp_sap';
const APP_SUBTITLE        = 'Sistem ERP Persediaan';
const APP_VERSION         = '1.0.0';
const APP_DEBUG           = false; // set true hanya saat development
const SESSION_IDLE_TIMEOUT = 1800; // detik (30 menit)
const STOK_MINIMUM        = 10;
const APP_COMPANY         = 'PT Sumber Rejeki Abadi';
const APP_COMPANY_ADDRESS = 'Jl. Raya Industri No. 88, Jakarta Timur 13910';
const APP_COMPANY_PHONE   = '(021) 555-0188';
const APP_COMPANY_EMAIL   = 'finance@sumberrejeki.co.id';

require_once __DIR__ . '/database.php';

/* ---------------------------------------------------------------------
|  Utilitas umum
| -------------------------------------------------------------------- */

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function post(string $key, mixed $default = null): mixed
{
    return $_POST[$key] ?? $default;
}

function query(string $key, mixed $default = null): mixed
{
    return $_GET[$key] ?? $default;
}

function selected(mixed $value, mixed $expected): string
{
    return (string) $value === (string) $expected ? 'selected' : '';
}

function rupiah(mixed $number, bool $withPrefix = true): string
{
    $value = (float) $number;
    $prefix = $value < 0 ? '-' : '';
    if ($withPrefix) {
        $prefix .= 'Rp ';
    }

    return $prefix . number_format(abs($value), 0, ',', '.');
}

function format_qty(mixed $qty): string
{
    $value = (float) $qty;
    if (floor($value) === $value) {
        return number_format($value, 0, ',', '.');
    }

    return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
}

function parse_number(mixed $value): float
{
    $clean = str_replace(['.', ' '], '', (string) $value);
    $clean = str_replace(',', '.', $clean);

    return is_numeric($clean) ? (float) $clean : 0.0;
}

function tanggal_id(?string $date, bool $withDay = false): string
{
    if ($date === null || $date === '' || $date === '0000-00-00') {
        return '-';
    }
    $time = strtotime($date);
    if ($time === false) {
        return '-';
    }

    $hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
        'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    $result = date('j', $time) . ' ' . $bulan[(int) date('n', $time)] . ' ' . date('Y', $time);

    return $withDay ? $hari[(int) date('w', $time)] . ', ' . $result : $result;
}

function datetime_id(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '-';
    }

    return tanggal_id(substr($datetime, 0, 10)) . ' ' . substr($datetime, 11, 5);
}

function status_badge(string $status): string
{
    $map = [
        'Draft'     => 'secondary',
        'Completed' => 'success',
        'Delivered' => 'success',
        'Cancelled' => 'danger',
    ];
    $color = $map[$status] ?? 'secondary';

    return sprintf(
        '<span class="badge rounded-pill bg-%s-subtle text-%s-emphasis border border-%s-subtle">%s</span>',
        $color,
        $color,
        $color,
        e($status)
    );
}

function role_badge(string $role): string
{
    $map = [
        'Admin'            => 'danger',
        'Staff Gudang'     => 'info',
        'Staff Purchasing' => 'warning',
        'Staff Sales'      => 'success',
    ];
    $color = $map[$role] ?? 'secondary';

    return sprintf(
        '<span class="badge rounded-pill bg-%s-subtle text-%s-emphasis border border-%s-subtle">%s</span>',
        $color,
        $color,
        $color,
        e($role)
    );
}

function name_initials(?string $name): string
{
    $initials = '';
    foreach (preg_split('/\s+/', trim((string) $name)) ?: [] as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }

    return substr($initials, 0, 2);
}

function terbilang(mixed $angka): string
{
    $angka = (int) round((float) $angka);
    if ($angka < 0) {
        return 'minus ' . terbilang(-$angka);
    }
    if ($angka === 0) {
        return 'nol rupiah';
    }

    $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh',
        'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    $kata = static function (int $n) use (&$kata, $satuan): string {
        if ($n < 12) {
            return $satuan[$n];
        }
        if ($n < 20) {
            return $kata($n - 10) . ' belas';
        }
        if ($n < 100) {
            return trim($kata(intdiv($n, 10)) . ' puluh ' . $kata($n % 10));
        }
        if ($n < 200) {
            return trim('seratus ' . $kata($n - 100));
        }
        if ($n < 1000) {
            return trim($kata(intdiv($n, 100)) . ' ratus ' . $kata($n % 100));
        }
        if ($n < 2000) {
            return trim('seribu ' . $kata($n - 1000));
        }
        if ($n < 1000000) {
            return trim($kata(intdiv($n, 1000)) . ' ribu ' . $kata($n % 1000));
        }
        if ($n < 1000000000) {
            return trim($kata(intdiv($n, 1000000)) . ' juta ' . $kata($n % 1000000));
        }
        if ($n < 1000000000000) {
            return trim($kata(intdiv($n, 1000000000)) . ' miliar ' . $kata($n % 1000000000));
        }

        return trim($kata(intdiv($n, 1000000000000)) . ' triliun ' . $kata($n % 1000000000000));
    };

    $result = preg_replace('/\s+/', ' ', trim($kata($angka))) . ' rupiah';

    return ucfirst($result);
}

/* ---------------------------------------------------------------------
|  CSRF protection
| -------------------------------------------------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        set_flash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi proses.');
        redirect($_SERVER['REQUEST_URI'] ?? 'index.php');
    }
}

/* ---------------------------------------------------------------------
|  Autentikasi & hak akses
| -------------------------------------------------------------------- */

function auth_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return auth_user() !== null;
}

function session_expired(): bool
{
    if (!is_logged_in()) {
        return false;
    }

    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);

    return $lastActivity > 0 && (time() - $lastActivity) > SESSION_IDLE_TIMEOUT;
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk membuka halaman tersebut.');
        redirect('login.php');
    }

    if (session_expired()) {
        $_SESSION = [];
        session_regenerate_id(true);
        set_flash('warning', 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan login kembali.');
        redirect('login.php');
    }

    $_SESSION['last_activity'] = time();
}

function current_role(): string
{
    return (string) (auth_user()['role'] ?? '');
}

function has_role(string ...$roles): bool
{
    return in_array(current_role(), $roles, true);
}

function require_role(string ...$roles): void
{
    require_login();
    if (!has_role(...$roles)) {
        set_flash('danger', 'Anda tidak memiliki hak akses untuk membuka halaman tersebut.');
        redirect('index.php');
    }
}

/* ---------------------------------------------------------------------
|  Penomoran dokumen otomatis (PO / SO / Invoice)
| -------------------------------------------------------------------- */

function generate_document_no(PDO $pdo, string $table, string $column, string $prefix): string
{
    $allowed = [
        'pembelian'         => ['no_po'],
        'penjualan'         => ['no_so', 'invoice_no'],
        'penerimaan_barang' => ['no_gr'],
    ];

    if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) {
        throw new InvalidArgumentException('Tabel/kolom nomor dokumen tidak valid.');
    }

    $pattern = $prefix . '/' . date('Ymd') . '/';
    $stmt = $pdo->prepare("SELECT $column FROM $table WHERE $column LIKE ? ORDER BY $column DESC LIMIT 1");
    $stmt->execute([$pattern . '%']);
    $last = $stmt->fetchColumn();
    $sequence = 1;
    if ($last && preg_match('/\/(\d+)$/', (string) $last, $matches)) {
        $sequence = (int) $matches[1] + 1;
    }

    return $pattern . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
}

function next_mitra_kode(PDO $pdo, string $tipe): string
{
    $prefix = $tipe === 'supplier' ? 'SUP' : 'CUS';
    $stmt = $pdo->prepare('SELECT kode FROM mitra WHERE kode LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '-%']);
    $last = $stmt->fetchColumn();
    $sequence = 1;
    if ($last && preg_match('/-(\d+)$/', (string) $last, $matches)) {
        $sequence = (int) $matches[1] + 1;
    }

    do {
        $kode = $prefix . '-' . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
        $check = $pdo->prepare('SELECT 1 FROM mitra WHERE kode = ?');
        $check->execute([$kode]);
        $exists = (bool) $check->fetchColumn();
        $sequence++;
    } while ($exists);

    return $kode;
}
