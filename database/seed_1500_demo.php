<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Seed demo hanya dapat dijalankan dari command line.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/config/config.php';

$preflight = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM gudang WHERE is_default = 1 AND aktif = 1) AS default_warehouses,
        (SELECT COUNT(*) FROM users WHERE username IN ('admin', 'sales', 'gudang')) AS required_users"
)->fetch();

if ((int) $preflight['default_warehouses'] !== 1 || (int) $preflight['required_users'] !== 3) {
    fwrite(STDERR, "Seed dibatalkan: gudang utama atau akun demo wajib tidak tersedia.\n");
    exit(1);
}

$seedFile = __DIR__ . '/seed_1500_demo.sql';
$sql = file_get_contents($seedFile);
if ($sql === false || trim($sql) === '') {
    fwrite(STDERR, "File seed demo tidak dapat dibaca.\n");
    exit(1);
}

$sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
$statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
$commitRequested = false;

try {
    foreach ($statements as $statement) {
        $statement = trim($statement);
        if ($statement === '') {
            continue;
        }
        if (strcasecmp($statement, 'START TRANSACTION') === 0) {
            $pdo->beginTransaction();
            continue;
        }
        if (strcasecmp($statement, 'COMMIT') === 0) {
            $commitRequested = true;
            continue;
        }
        $pdo->exec($statement);
    }

    $counts = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM produk WHERE kode LIKE 'DEMO-PRD-%') AS products,
            (SELECT COUNT(*) FROM mitra WHERE kode LIKE 'DEMO-SUP-%' OR kode LIKE 'DEMO-CUS-%') AS partners,
            (SELECT COUNT(*) FROM pembelian WHERE catatan = 'DEMO DATA 1500 - PO selesai') AS purchases,
            (SELECT COUNT(*) FROM penjualan WHERE catatan = 'DEMO DATA 1500 - SO terkirim') AS sales,
            (SELECT COUNT(*) FROM pembayaran WHERE no_referensi LIKE 'DEMO-PAY-UTANG-%' OR no_referensi LIKE 'DEMO-PAY-PIUTANG-%') AS payments"
    )->fetch();
    $expected = ['products' => 1500, 'partners' => 1500, 'purchases' => 500, 'sales' => 500, 'payments' => 500];
    foreach ($expected as $key => $value) {
        if ((int) $counts[$key] !== $value) {
            throw new RuntimeException("Jumlah {$key} tidak sesuai: diharapkan {$value}, ditemukan {$counts[$key]}.");
        }
    }

    if ($pdo->inTransaction()) {
        $pdo->commit();
    } elseif (!$commitRequested) {
        throw new RuntimeException('Seed selesai tanpa transaksi database yang dapat dikomit.');
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Seed demo gagal: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo "Seed berhasil: 1.500 produk, 1.500 mitra, 1.500 transaksi (500 PO, 500 SO, 500 pembayaran).\n";
