<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';

$passed = 0;
$failed = 0;

function check(string $name, callable $test): void
{
    global $passed, $failed;

    try {
        $result = $test();
        if ($result === false) {
            throw new RuntimeException('assertion returned false');
        }
        $passed++;
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL {$name}: " . $e->getMessage() . "\n";
    }
}

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            ($message !== '' ? $message . ': ' : '')
            . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

check('database connection', function () use ($pdo): void {
    assert_same(1, (int) $pdo->query('SELECT 1')->fetchColumn());
});

check('core tables exist', function () use ($pdo): void {
    $required = ['users', 'roles', 'produk', 'mitra', 'pembelian', 'penjualan', 'pembayaran', 'mutasi_stok', 'jurnal_keuangan', 'login_history', 'audit_log'];
    $stmt = $pdo->query('SHOW TABLES');
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_values(array_diff($required, $tables));
    assert_same([], $missing, 'missing tables');
});

check('users password hardening columns', function () use ($pdo): void {
    $columns = $pdo->query('DESCRIBE users')->fetchAll(PDO::FETCH_COLUMN);
    assert_true(in_array('must_change_password', $columns, true), 'must_change_password missing');
    assert_true(in_array('password_changed_at', $columns, true), 'password_changed_at missing');
});

check('seed users and admin password', function () use ($pdo): void {
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    assert_true($count >= 4, 'expected at least 4 users');
    $hash = $pdo->query("SELECT password_hash FROM users WHERE username = 'admin'")->fetchColumn();
    assert_true(is_string($hash) && password_verify('admin123', $hash), 'admin demo password mismatch');
});

check('seed products', function () use ($pdo): void {
    $count = (int) $pdo->query('SELECT COUNT(*) FROM produk WHERE deleted_at IS NULL')->fetchColumn();
    assert_true($count >= 6, 'expected at least 6 products');
});

check('migration records', function () use ($pdo): void {
    $count = (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn();
    assert_true($count >= 5, 'expected at least 5 migrations');
});

check('latest stock mutation matches product balance', function () use ($pdo): void {
    $rows = $pdo->query(
        "SELECT p.kode, p.stok, m.stok_akhir
         FROM produk p
         JOIN mutasi_stok m ON m.id = (
             SELECT m2.id FROM mutasi_stok m2
             WHERE m2.produk_id = p.id
             ORDER BY m2.id DESC LIMIT 1
         )"
    )->fetchAll();
    assert_true(count($rows) > 0, 'no stock mutations found');
    foreach ($rows as $row) {
        assert_true(
            abs((float) $row['stok'] - (float) $row['stok_akhir']) < 0.0001,
            'stock mismatch for ' . $row['kode']
        );
    }
});

check('document sequence is transactional', function () use ($pdo): void {
    $pdo->beginTransaction();
    try {
        $number = next_document_no($pdo, 'TST');
        assert_true((bool) preg_match('/^TST\/\d{8}\/\d{4}$/', $number), 'unexpected sequence format: ' . $number);
    } finally {
        $pdo->rollBack();
    }
});

check('currency and date formatting', function (): void {
    assert_same('Rp 27.535.000', rupiah(27535000));
    assert_same('3 Desember 2026', tanggal_id('2026-12-03'));
});

check('password policy', function (): void {
    assert_same([], password_policy_errors('StrongPass1'));
    assert_true(count(password_policy_errors('weak')) > 0, 'weak password accepted');
    assert_true(count(password_policy_errors('NoNumber')) > 0, 'password without number accepted');
});

check('sidebar permissions exist in catalog', function (): void {
    $catalog = [];
    foreach (permission_catalog() as $items) {
        $catalog += array_fill_keys(array_keys($items), true);
    }

    $sidebar = file_get_contents(dirname(__DIR__) . '/includes/sidebar.php');
    assert_true(is_string($sidebar), 'sidebar file could not be read');
    preg_match_all("/'perm'\\s*=>\\s*'([^']+)'/", $sidebar, $matches);
    assert_true(count($matches[1]) > 0, 'sidebar has no permission entries');
    assert_same([], array_values(array_diff($matches[1], array_keys($catalog))), 'sidebar permissions missing from catalog');
});

check('printable document query returns seed data', function () use ($pdo): void {
    $po = $pdo->query('SELECT id FROM pembelian ORDER BY id LIMIT 1')->fetchColumn();
    $so = $pdo->query('SELECT id FROM penjualan ORDER BY id LIMIT 1')->fetchColumn();
    assert_true($po !== false, 'no purchase order to print');
    assert_true($so !== false, 'no sales order to print');
});

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
