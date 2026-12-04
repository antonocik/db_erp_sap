<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/accounting.php';
require_once dirname(__DIR__) . '/includes/inventory.php';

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
    $required = [
        'users', 'roles', 'produk', 'mitra', 'pembelian', 'penjualan', 'pembayaran',
        'mutasi_stok', 'jurnal_keuangan', 'login_history', 'audit_log', 'gudang',
        'stok_gudang', 'transfer_stok', 'transfer_stok_detail', 'approval_requests',
        'transaction_attachments', 'accounts', 'journal_entries', 'journal_entry_lines',
        'inventory_lots', 'lot_movements', 'company_settings',
    ];
    $stmt = $pdo->query('SHOW TABLES');
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_values(array_diff($required, $tables));
    assert_same([], $missing, 'missing tables');
});

check('user security and avatar columns', function () use ($pdo): void {
    $columns = $pdo->query('DESCRIBE users')->fetchAll(PDO::FETCH_COLUMN);
    assert_true(in_array('must_change_password', $columns, true), 'must_change_password missing');
    assert_true(in_array('password_changed_at', $columns, true), 'password_changed_at missing');
    assert_true(in_array('avatar_path', $columns, true), 'avatar_path missing');
});

check('department role permissions', function () use ($pdo): void {
    $rows = $pdo->query("SELECT kode, permissions FROM roles WHERE kode IN ('gudang', 'purchasing')")
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $warehouse = json_decode((string) ($rows['gudang'] ?? ''), true);
    $purchasing = json_decode((string) ($rows['purchasing'] ?? ''), true);

    assert_true(is_array($warehouse) && in_array('inventory.receive', $warehouse, true), 'warehouse receiving permission missing');
    assert_true(is_array($purchasing) && in_array('purchasing.receive', $purchasing, true), 'purchasing receiving permission missing');
    assert_true(is_array($purchasing) && in_array('purchasing.close', $purchasing, true), 'purchasing close permission missing');
    assert_true(is_array($warehouse) && in_array('inventory.lot.manage', $warehouse, true), 'lot management permission missing');
    assert_true(is_array($purchasing) && in_array('finance.aging.read', $purchasing, true), 'aging permission missing');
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
    assert_true($count >= 10, 'expected all feature migrations to be recorded');
    $companyProfileMigration = $pdo->query(
        "SELECT COUNT(*) FROM schema_migrations WHERE version = '20261204_company_profile'"
    )->fetchColumn();
    assert_same(1, (int) $companyProfileMigration, 'company profile migration missing');
});

check('company profile settings are seeded', function () use ($pdo): void {
    $profile = company_profile();
    assert_true($profile['nama_perusahaan'] !== '', 'company name is empty');
    assert_true(array_key_exists('nama_bank', $profile), 'bank details missing from company profile');
});

check('warehouse balances reconcile to product stock', function () use ($pdo): void {
    $rows = $pdo->query(
        'SELECT p.kode, p.stok, COALESCE(SUM(s.qty), 0) AS warehouse_total
         FROM produk p LEFT JOIN stok_gudang s ON s.produk_id = p.id
         GROUP BY p.id, p.kode, p.stok'
    )->fetchAll();
    assert_true(count($rows) > 0, 'no products found');
    foreach ($rows as $row) {
        assert_true(
            abs((float) $row['stok'] - (float) $row['warehouse_total']) < 0.0001,
            'warehouse aggregate mismatch for ' . $row['kode']
        );
    }
});

check('latest stock movement matches its warehouse balance', function () use ($pdo): void {
    $rows = $pdo->query(
        'SELECT p.kode, m.stok_akhir, s.qty
         FROM mutasi_stok m
         JOIN (
             SELECT produk_id, gudang_id, MAX(id) AS latest_id
             FROM mutasi_stok GROUP BY produk_id, gudang_id
         ) latest ON latest.latest_id = m.id
         JOIN produk p ON p.id = m.produk_id
         JOIN stok_gudang s ON s.produk_id = m.produk_id AND s.gudang_id = m.gudang_id'
    )->fetchAll();
    foreach ($rows as $row) {
        assert_true(
            abs((float) $row['stok_akhir'] - (float) $row['qty']) < 0.0001,
            'warehouse ledger mismatch for ' . $row['kode']
        );
    }
});

check('double-entry journals are balanced', function () use ($pdo): void {
    $rows = $pdo->query(
        'SELECT e.entry_no, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
         FROM journal_entries e JOIN journal_entry_lines l ON l.journal_entry_id = e.id
         GROUP BY e.id'
    )->fetchAll();
    assert_true(count($rows) > 0, 'no double-entry journals found');
    foreach ($rows as $row) {
        assert_true(
            abs((float) $row['debit'] - (float) $row['credit']) < 0.01,
            'unbalanced journal ' . $row['entry_no']
        );
    }
});

check('tracked lot balances reconcile to warehouse stock', function () use ($pdo): void {
    $rows = $pdo->query(
        'SELECT p.kode, s.qty AS warehouse_qty, SUM(l.qty) AS lot_qty
         FROM inventory_lots l
         JOIN stok_gudang s ON s.produk_id = l.produk_id AND s.gudang_id = l.gudang_id
         JOIN produk p ON p.id = l.produk_id
         GROUP BY l.produk_id, l.gudang_id, p.kode, s.qty'
    )->fetchAll();
    foreach ($rows as $row) {
        assert_true(
            abs((float) $row['warehouse_qty'] - (float) $row['lot_qty']) < 0.0001,
            'lot balance mismatch for ' . $row['kode']
        );
    }
});

check('tracked stock issues the earliest unexpired lot first', function () use ($pdo): void {
    $productId = (int) $pdo->query('SELECT id FROM produk WHERE deleted_at IS NULL ORDER BY id LIMIT 1')->fetchColumn();
    assert_true($productId > 0, 'no product available for lot test');

    $pdo->beginTransaction();
    try {
        $warehouseCode = 'TST-' . strtoupper(bin2hex(random_bytes(5)));
        $pdo->prepare('INSERT INTO gudang (kode, nama, is_default, aktif) VALUES (?, ?, 0, 1)')
            ->execute([$warehouseCode, 'Temporary lot test']);
        $warehouseId = (int) $pdo->lastInsertId();

        change_warehouse_stock($pdo, $productId, $warehouseId, 3, 'LOT-LATER', '2099-12-31', 'test', 1);
        change_warehouse_stock($pdo, $productId, $warehouseId, 4, 'LOT-EARLIER', '2098-12-31', 'test', 2);
        $result = change_warehouse_stock($pdo, $productId, $warehouseId, -2, null, null, 'test', 3);

        assert_same('LOT-EARLIER', $result['lots_issued'][0]['lot_code'], 'FEFO allocation order');
        assert_same(2.0, $result['lots_issued'][0]['qty'], 'issued quantity');
    } finally {
        $pdo->rollBack();
    }
});

check('double-entry posting balances and rejects unbalanced lines', function () use ($pdo): void {
    $pdo->beginTransaction();
    try {
        $entryId = post_double_entry($pdo, date('Y-m-d'), 'Temporary journal test', 'test_entry', random_int(1, PHP_INT_MAX), [
            ['account_code' => '1200', 'debit' => 125, 'credit' => 0],
            ['account_code' => '2000', 'debit' => 0, 'credit' => 125],
        ]);
        $stmt = $pdo->prepare(
            'SELECT SUM(debit) AS debit, SUM(credit) AS credit
             FROM journal_entry_lines WHERE journal_entry_id = ?'
        );
        $stmt->execute([$entryId]);
        $totals = $stmt->fetch();
        assert_same(125.0, (float) $totals['debit'], 'journal debit total');
        assert_same(125.0, (float) $totals['credit'], 'journal credit total');

        $rejected = false;
        try {
            post_double_entry($pdo, date('Y-m-d'), 'Unbalanced journal test', 'test_entry', random_int(1, PHP_INT_MAX), [
                ['account_code' => '1200', 'debit' => 125, 'credit' => 0],
                ['account_code' => '2000', 'debit' => 0, 'credit' => 100],
            ]);
        } catch (InvalidArgumentException) {
            $rejected = true;
        }
        assert_true($rejected, 'unbalanced journal was accepted');
    } finally {
        $pdo->rollBack();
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

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
