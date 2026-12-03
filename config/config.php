<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header('X-Permitted-Cross-Domain-Policies: none');
    header("Content-Security-Policy: default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://cdn.datatables.net; font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net; script-src 'self' 'unsafe-inline' https://code.jquery.com https://cdn.jsdelivr.net https://cdn.datatables.net; connect-src 'self'");
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '1800');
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

const APP_NAME            = 'Sistem ERP Terpadu';
const APP_SUBTITLE        = 'ERP Persediaan';
const APP_VERSION         = '1.0.0';
const APP_DEBUG           = false; // set true hanya saat development
const SESSION_IDLE_TIMEOUT = 1800; // detik (30 menit)
const STOK_MINIMUM        = 10;
const LOGIN_MAX_ATTEMPTS  = 5;
const LOGIN_LOCKOUT_MINUTES = 15;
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

function password_policy_errors(string $password): array
{
    $errors = [];
    if (strlen($password) < 8) {
        $errors[] = 'Password minimal 8 karakter.';
    }
    if (strlen($password) > 72) {
        $errors[] = 'Password maksimal 72 karakter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password harus mengandung huruf kecil.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password harus mengandung huruf besar.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password harus mengandung angka.';
    }
    if (preg_match('/\s/', $password)) {
        $errors[] = 'Password tidak boleh mengandung spasi.';
    }

    return $errors;
}

function password_policy_text(): string
{
    return 'Minimal 8 karakter, mengandung huruf besar, huruf kecil, dan angka.';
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
        'Draft'              => 'secondary',
        'Partially Received' => 'warning',
        'Completed'          => 'success',
        'Delivered'          => 'success',
        'Cancelled'          => 'danger',
        'Closed'             => 'dark',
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

function payment_badge(string $status): string
{
    $color = match ($status) {
        'Lunas'      => 'success',
        'Sebagian'   => 'warning',
        default      => 'danger',
    };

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
    enforce_password_change();
}

function must_change_password(): bool
{
    return (bool) (auth_user()['must_change_password'] ?? false);
}

function enforce_password_change(): void
{
    if (!is_logged_in() || !must_change_password()) {
        return;
    }

    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($script, ['profil.php', 'logout.php', 'login.php', 'proses_login.php'], true)) {
        return;
    }

    if (($_GET['force'] ?? '') !== '1') {
        set_flash('warning', 'Demi keamanan, ganti password Anda terlebih dahulu.');
    }
    redirect('profil.php?force=1');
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
|  Permission terpusat (roles.permissions)
| -------------------------------------------------------------------- */

function role_permissions(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $user = auth_user();
    if ($user === null) {
        return $cache = [];
    }

    global $pdo;
    $stmt = $pdo->prepare('SELECT permissions FROM roles WHERE nama = ? OR kode = ? LIMIT 1');
    $stmt->execute([(string) $user['role'], (string) ($user['role'] ?? '')]);
    $raw = $stmt->fetchColumn();
    $permissions = $raw ? json_decode((string) $raw, true) : [];
    $cache = is_array($permissions) ? $permissions : [];

    return $cache;
}

function can(string $permission): bool
{
    if (!is_logged_in()) {
        return false;
    }
    if (has_role('Admin')) {
        return true;
    }
    $permissions = role_permissions();

    return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
}

function require_permission(string $permission): void
{
    require_login();
    if (!can($permission)) {
        set_flash('danger', 'Anda tidak memiliki hak akses untuk melakukan aksi tersebut.');
        redirect('index.php');
    }
}

function permission_catalog(): array
{
    return [
        'Master Data' => [
            'master.produk.manage' => 'Kelola produk & material',
            'master.mitra.manage'  => 'Kelola supplier & customer',
        ],
        'Purchasing' => [
            'purchasing.read'   => 'Lihat purchase order',
            'purchasing.create' => 'Buat / hapus purchase order',
            'purchasing.receive'=> 'Terima barang (goods receipt)',
            'purchasing.return' => 'Retur pembelian',
            'purchasing.close'  => 'Tutup / batalkan sisa PO',
        ],
        'Sales' => [
            'sales.read'    => 'Lihat sales order & invoice',
            'sales.create'  => 'Buat / hapus sales order',
            'sales.deliver' => 'Proses pengiriman & invoice',
            'sales.return'  => 'Retur penjualan',
        ],
        'Inventory' => [
            'inventory.read'    => 'Lihat kartu stok',
            'inventory.receive' => 'Akses penerimaan barang',
            'inventory.opname'  => 'Stock opname',
        ],
        'Keuangan' => [
            'finance.payment.customer' => 'Pembayaran piutang customer',
            'finance.payment.supplier' => 'Pembayaran utang supplier',
            'finance.read'             => 'Jurnal & laporan keuangan',
        ],
        'Sistem' => [
            'retur.read'   => 'Lihat semua retur',
            'reports.read' => 'Lihat laporan',
            'user.manage'  => 'Manajemen user & role',
            'audit.view'   => 'Lihat audit log',
        ],
    ];
}

function client_ip(): ?string
{
    return isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null;
}

function audit_log(
    string $aksi,
    string $modul,
    ?string $tabel = null,
    int|string|null $recordId = null,
    ?array $dataLama = null,
    ?array $dataBaru = null
): void {
    global $pdo;
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        return;
    }

    $user = auth_user();
    $json = static function (?array $data): ?string {
        if ($data === null) {
            return null;
        }
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false ? null : $encoded;
    };

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_log
                (user_id, username, aksi, modul, tabel, record_id, data_lama, data_baru, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $user['id'] ?? null,
            $user['username'] ?? null,
            substr($aksi, 0, 40),
            substr($modul, 0, 60),
            $tabel ? substr($tabel, 0, 60) : null,
            $recordId !== null ? substr((string) $recordId, 0, 60) : null,
            $json($dataLama),
            $json($dataBaru),
            client_ip(),
            isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
        ]);
    } catch (Throwable) {
        // Audit tidak boleh menggagalkan transaksi bisnis.
    }
}

/* ---------------------------------------------------------------------
|  Penomoran dokumen otomatis (PO / SO / Invoice)
| -------------------------------------------------------------------- */

function next_document_no(PDO $pdo, string $prefix, ?string $tanggal = null, int $padding = 4): string
{
    $periode = date('Ymd', strtotime($tanggal ?: 'now'));
    $stmt = $pdo->prepare(
        'INSERT INTO document_sequences (prefix, periode, last_number)
         VALUES (?, ?, LAST_INSERT_ID(1))
         ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)'
    );
    $stmt->execute([$prefix, $periode]);
    $sequence = (int) $pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();

    return $prefix . '/' . $periode . '/' . str_pad((string) $sequence, $padding, '0', STR_PAD_LEFT);
}

function generate_document_no(PDO $pdo, string $table, string $column, string $prefix): string
{
    $allowed = [
        'pembelian'         => ['no_po'],
        'penjualan'         => ['no_so', 'invoice_no'],
        'penerimaan_barang' => ['no_gr'],
        'retur_penjualan'   => ['no_retur'],
        'retur_pembelian'   => ['no_retur'],
        'stock_opname'      => ['no_opname'],
    ];

    if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) {
        throw new InvalidArgumentException('Tabel/kolom nomor dokumen tidak valid.');
    }

    $check = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$column} = ? LIMIT 1");
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $no = next_document_no($pdo, $prefix);
        $check->execute([$no]);
        if (!$check->fetchColumn()) {
            return $no;
        }
    }

    throw new RuntimeException('Gagal membuat nomor dokumen unik untuk ' . $prefix . '.');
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

/* ---------------------------------------------------------------------
|  Pengaturan aplikasi dan PPN
| -------------------------------------------------------------------- */

function pengaturan(string $nama, ?string $default = null): ?string
{
    global $pdo;

    if (!isset($GLOBALS['pengaturan_cache']) || !is_array($GLOBALS['pengaturan_cache'])) {
        $GLOBALS['pengaturan_cache'] = [];
        try {
            foreach ($pdo->query('SELECT nama, nilai FROM pengaturan') as $row) {
                $GLOBALS['pengaturan_cache'][(string) $row['nama']] = (string) $row['nilai'];
            }
        } catch (Throwable $e) {
            $GLOBALS['pengaturan_cache'] = [];
        }
    }

    return array_key_exists($nama, $GLOBALS['pengaturan_cache'])
        ? $GLOBALS['pengaturan_cache'][$nama]
        : $default;
}

function pengaturan_set(PDO $pdo, string $nama, string $nilai): void
{
    $pdo->prepare(
        'INSERT INTO pengaturan (nama, nilai) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
    )->execute([$nama, $nilai]);
    $GLOBALS['pengaturan_cache'] = null;
}

function ppn_aktif(): bool
{
    return pengaturan('ppn_aktif', '1') === '1';
}

function ppn_tarif(): float
{
    return max(0.0, (float) pengaturan('ppn_tarif', '12'));
}

function ppn_dpp_faktor(): float
{
    return max(0.0, (float) pengaturan('ppn_dpp_faktor', '1'));
}

/**
 * @return array{dpp: float, tarif: float, faktor: float, nominal: float}
 */
function hitung_ppn(float $dpp, ?float $tarif = null, ?float $faktor = null): array
{
    $tarif = $tarif ?? ppn_tarif();
    $faktor = $faktor ?? ppn_dpp_faktor();

    return [
        'dpp'     => round($dpp, 2),
        'tarif'   => $tarif,
        'faktor'  => $faktor,
        'nominal' => round($dpp * ($tarif / 100) * $faktor, 2),
    ];
}

require_once __DIR__ . '/fifo.php';
