<?php

declare(strict_types=1);

function active_warehouses(PDO $pdo): array
{
    return $pdo->query('SELECT id, kode, nama, is_default FROM gudang WHERE aktif = 1 ORDER BY is_default DESC, nama')
        ->fetchAll();
}

function default_warehouse_id(PDO $pdo): int
{
    $id = $pdo->query('SELECT id FROM gudang WHERE is_default = 1 AND aktif = 1 ORDER BY id LIMIT 1')
        ->fetchColumn();
    if (!$id) {
        throw new RuntimeException('Gudang utama aktif belum dikonfigurasi.');
    }

    return (int) $id;
}

function warehouse_stock(PDO $pdo, int $productId, int $warehouseId, bool $lock = false): float
{
    $sql = 'SELECT qty FROM stok_gudang WHERE produk_id = ? AND gudang_id = ?';
    if ($lock) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$productId, $warehouseId]);
    $qty = $stmt->fetchColumn();

    return $qty === false ? 0.0 : (float) $qty;
}

function change_warehouse_stock(
    PDO $pdo,
    int $productId,
    int $warehouseId,
    float $delta,
    ?string $lotCode = null,
    ?string $expiryDate = null,
    string $refType = 'adjustment',
    ?int $refId = null
): array
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Perubahan stok gudang harus berada di dalam transaksi database.');
    }
    if (!is_finite($delta)) {
        throw new InvalidArgumentException('Perubahan stok harus berupa angka terbatas.');
    }
    $delta = round($delta, 2);

    $product = $pdo->prepare('SELECT stok FROM produk WHERE id = ? FOR UPDATE');
    $product->execute([$productId]);
    $aggregateBefore = $product->fetchColumn();
    if ($aggregateBefore === false) {
        throw new RuntimeException('Produk tidak ditemukan.');
    }

    $pdo->prepare('INSERT IGNORE INTO stok_gudang (gudang_id, produk_id, qty) VALUES (?, ?, 0)')
        ->execute([$warehouseId, $productId]);
    $warehouseBefore = warehouse_stock($pdo, $productId, $warehouseId, true);
    $warehouseAfter = round($warehouseBefore + $delta, 2);
    $aggregateAfter = round((float) $aggregateBefore + $delta, 2);

    if ($warehouseAfter < -0.0001 || $aggregateAfter < -0.0001) {
        throw new RuntimeException('Stok gudang tidak mencukupi untuk transaksi ini.');
    }

    $trackedLots = $pdo->prepare(
        'SELECT id, lot_code, expiry_date, qty
         FROM inventory_lots
         WHERE produk_id = ? AND gudang_id = ?
         ORDER BY expiry_date IS NULL, expiry_date, id
         FOR UPDATE'
    );
    $trackedLots->execute([$productId, $warehouseId]);
    $lots = $trackedLots->fetchAll();
    $lotTotal = array_sum(array_map(static fn(array $lot): float => (float) $lot['qty'], $lots));
    $user = auth_user();
    $insertLotMovement = $pdo->prepare(
        'INSERT INTO lot_movements (lot_id, ref_type, ref_id, qty_in, qty_out, created_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $lotsIssued = [];

    if ($delta < -0.0001 && $lots) {
        if (abs($lotTotal - $warehouseBefore) > 0.0001) {
            throw new RuntimeException('Saldo batch belum cocok dengan stok gudang. Rekonsiliasi batch sebelum stok keluar.');
        }
        $toIssue = abs($delta);
        foreach ($lots as $lot) {
            if ($toIssue <= 0.0001) {
                break;
            }
            if (
                $lot['expiry_date'] !== null
                && $lot['expiry_date'] < date('Y-m-d')
                && !in_array($refType, ['opname', 'adjustment', 'retur_pembelian'], true)
            ) {
                continue;
            }
            $issued = min($toIssue, (float) $lot['qty']);
            if ($issued <= 0) {
                continue;
            }
            $pdo->prepare('UPDATE inventory_lots SET qty = qty - ? WHERE id = ?')
                ->execute([$issued, $lot['id']]);
            $insertLotMovement->execute([
                $lot['id'], $refType, $refId, 0, $issued, $user ? (int) $user['id'] : null,
            ]);
            $lotsIssued[] = [
                'lot_code' => $lot['lot_code'],
                'expiry_date' => $lot['expiry_date'],
                'qty' => $issued,
            ];
            $toIssue -= $issued;
        }
        if ($toIssue > 0.0001) {
            throw new RuntimeException('Batch yang belum kedaluwarsa tidak mencukupi untuk transaksi ini.');
        }
    } elseif ($delta > 0.0001 && ($lots || $lotCode !== null)) {
        $effectiveLotCode = $lotCode ?? ('AUTO-' . date('Ymd') . '-' . bin2hex(random_bytes(4)));
        $existingLot = $pdo->prepare(
            'SELECT id, expiry_date FROM inventory_lots
             WHERE produk_id = ? AND gudang_id = ? AND lot_code = ? FOR UPDATE'
        );
        $existingLot->execute([$productId, $warehouseId, $effectiveLotCode]);
        $lot = $existingLot->fetch();
        if ($lot && $lot['expiry_date'] !== $expiryDate) {
            throw new RuntimeException('Tanggal kedaluwarsa lot tidak boleh diubah setelah batch dibuat.');
        }
        if ($lot) {
            $lotId = (int) $lot['id'];
            $pdo->prepare('UPDATE inventory_lots SET qty = qty + ? WHERE id = ?')->execute([$delta, $lotId]);
        } else {
            $pdo->prepare(
                'INSERT INTO inventory_lots (produk_id, gudang_id, lot_code, expiry_date, qty) VALUES (?, ?, ?, ?, ?)'
            )->execute([$productId, $warehouseId, $effectiveLotCode, $expiryDate, $delta]);
            $lotId = (int) $pdo->lastInsertId();
        }
        $insertLotMovement->execute([
            $lotId, $refType, $refId, $delta, 0, $user ? (int) $user['id'] : null,
        ]);
    }

    $pdo->prepare('UPDATE stok_gudang SET qty = ? WHERE gudang_id = ? AND produk_id = ?')
        ->execute([max(0, $warehouseAfter), $warehouseId, $productId]);
    $pdo->prepare('UPDATE produk SET stok = ? WHERE id = ?')
        ->execute([max(0, $aggregateAfter), $productId]);

    return [
        'warehouse_before' => $warehouseBefore,
        'warehouse_after' => max(0, $warehouseAfter),
        'aggregate_after' => max(0, $aggregateAfter),
        'lots_issued' => $lotsIssued,
    ];
}
