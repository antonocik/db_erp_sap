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
    $required = ['users', 'roles', 'produk', 'mitra', 'pembelian', 'penjualan', 'pembayaran', 'mutasi_stok', 'stok_layer', 'pengaturan', 'jurnal_keuangan', 'login_history', 'audit_log'];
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

check('PPN columns and settings exist', function () use ($pdo): void {
    foreach (['pembelian', 'penjualan'] as $table) {
        $columns = $pdo->query("DESCRIBE {$table}")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['dpp', 'ppn_tarif', 'ppn_nominal'] as $column) {
            assert_true(in_array($column, $columns, true), "{$table}.{$column} missing");
        }
    }
    assert_same('12.00', pengaturan('ppn_tarif'), 'PPN rate setting');
    assert_same('1.0000', pengaturan('ppn_dpp_faktor'), 'DPP factor setting');
});

check('PPN calculation', function (): void {
    $full = hitung_ppn(1000000, 12, 1);
    assert_same(120000.0, $full['nominal'], '12% full DPP');

    $eleven = hitung_ppn(1000000, 12, 11 / 12);
    assert_same(110000.0, $eleven['nominal'], '12% with 11/12 DPP factor');
});

check('FIFO layer balance matches product stock', function () use ($pdo): void {
    $rows = $pdo->query(
        'SELECT p.kode, p.stok, COALESCE(SUM(l.qty_sisa), 0) AS qty_layer
         FROM produk p
         LEFT JOIN stok_layer l ON l.produk_id = p.id
         GROUP BY p.id
         HAVING ABS(p.stok - qty_layer) > 0.0001'
    )->fetchAll();
    assert_same([], $rows, 'layer balance mismatch');
});

check('FIFO consumes oldest layers first', function () use ($pdo): void {
    $pdo->beginTransaction();
    try {
        $kode = 'TST-FIFO-' . bin2hex(random_bytes(4));
        $pdo->prepare(
            "INSERT INTO produk (kode, nama, satuan, harga_beli, harga_jual, stok)
             VALUES (?, 'Test FIFO', 'PCS', 100, 150, 20)"
        )->execute([$kode]);
        $produkId = (int) $pdo->lastInsertId();

        fifo_add_layer($pdo, $produkId, 10, 100, 'test', 1, 'TEST-1', '2026-01-01 08:00:00');
        fifo_add_layer($pdo, $produkId, 10, 200, 'test', 2, 'TEST-2', '2026-01-02 08:00:00');

        $first = fifo_consume($pdo, $produkId, 15);
        assert_same(2000.0, $first['total'], 'FIFO total for 10@100 + 5@200');
        assert_same(133.33, $first['unit'], 'FIFO unit cost');

        $remaining = $pdo->prepare('SELECT qty_sisa, harga_satuan FROM stok_layer WHERE produk_id = ? ORDER BY id');
        $remaining->execute([$produkId]);
        $layers = $remaining->fetchAll();
        assert_same(0.0, (float) $layers[0]['qty_sisa'], 'oldest layer exhausted');
        assert_same(5.0, (float) $layers[1]['qty_sisa'], 'newest layer remainder');
        assert_same(1000.0, fifo_stock_value($pdo, $produkId), 'remaining inventory value');
    } finally {
        $pdo->rollBack();
    }
});

check('line discount columns exist', function () use ($pdo): void {
    foreach (['pembelian_detail', 'penjualan_detail'] as $table) {
        $columns = $pdo->query('DESCRIBE ' . $table)->fetchAll(PDO::FETCH_COLUMN);
        assert_true(in_array('diskon_persen', $columns, true), $table . '.diskon_persen missing');
        assert_true(in_array('diskon_nominal', $columns, true), $table . '.diskon_nominal missing');
    }
});

check('aging and margin report queries run', function () use ($pdo): void {
    $aging = $pdo->query(
        "SELECT p.id FROM penjualan p
         WHERE p.status = 'Delivered' AND p.total > p.total_dibayar
         ORDER BY DATEDIFF(CURDATE(), COALESCE(p.jatuh_tempo, p.tanggal)) DESC LIMIT 1"
    );
    assert_true($aging !== false, 'aging query failed');

    $margin = $pdo->query(
        "SELECT pr.id, COALESCE(SUM(d.qty), 0) AS qty, COALESCE(SUM(d.subtotal), 0) AS omzet
         FROM penjualan pn
         JOIN penjualan_detail d ON d.penjualan_id = pn.id
         JOIN produk pr ON pr.id = d.produk_id
         WHERE pn.status = 'Delivered'
         GROUP BY pr.id LIMIT 1"
    );
    assert_true($margin !== false, 'margin query failed');

    $slow = $pdo->query(
        "SELECT p.id FROM produk p
         LEFT JOIN mutasi_stok m ON m.produk_id = p.id AND m.qty_keluar > 0
         WHERE p.deleted_at IS NULL AND p.stok > 0
         GROUP BY p.id
         HAVING MAX(m.tanggal) IS NULL OR MAX(m.tanggal) < DATE_SUB(NOW(), INTERVAL 90 DAY)
         LIMIT 1"
    );
    assert_true($slow !== false, 'slow-moving query failed');
});

check('FIFO preferred reference is consumed first', function () use ($pdo): void {
    $pdo->beginTransaction();
    try {
        $kode = 'TST-FIFO-REF-' . bin2hex(random_bytes(4));
        $pdo->prepare(
            "INSERT INTO produk (kode, nama, satuan, harga_beli, harga_jual, stok)
             VALUES (?, 'Test FIFO Ref', 'PCS', 100, 150, 20)"
        )->execute([$kode]);
        $produkId = (int) $pdo->lastInsertId();

        fifo_add_layer($pdo, $produkId, 10, 100, 'pembelian', 1, 'PO-1', '2026-01-01 08:00:00');
        fifo_add_layer($pdo, $produkId, 10, 200, 'pembelian', 2, 'PO-2', '2026-01-02 08:00:00');

        $result = fifo_consume($pdo, $produkId, 5, 'pembelian', 2);
        assert_same(1000.0, $result['total'], 'preferred PO layer cost');
        assert_same(200.0, $result['unit'], 'preferred PO unit cost');
    } finally {
        $pdo->rollBack();
    }
});

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
