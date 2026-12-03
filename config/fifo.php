<?php

declare(strict_types=1);

/**
 * FIFO inventory helpers. Callers must already be inside a transaction so a
 * failed consumption cannot leave layers partially decremented.
 */
function fifo_add_layer(
    PDO $pdo,
    int $produkId,
    float $qty,
    float $harga,
    string $refType,
    ?int $refId = null,
    ?string $refNo = null,
    ?string $tanggal = null
): void {
    $qty = round($qty, 2);
    if ($qty <= 0) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO stok_layer
            (produk_id, tanggal, ref_type, ref_id, ref_no, qty_masuk, qty_sisa, harga_satuan)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $produkId,
        $tanggal ?? date('Y-m-d H:i:s'),
        $refType,
        $refId,
        $refNo,
        $qty,
        $qty,
        round($harga, 2),
    ]);
}

/**
 * Consume the oldest layers first. A preferred reference can be supplied so a
 * purchase return removes the layers created by its source PO before older stock.
 *
 * @return array{qty: float, total: float, unit: float}
 */
function fifo_consume(
    PDO $pdo,
    int $produkId,
    float $qty,
    ?string $preferRefType = null,
    ?int $preferRefId = null
): array {
    if (!$pdo->inTransaction()) {
        throw new RuntimeException('Konsumsi FIFO harus berjalan di dalam transaksi.');
    }

    $qty = round($qty, 2);
    if ($qty <= 0) {
        return ['qty' => 0.0, 'total' => 0.0, 'unit' => 0.0];
    }

    $sql = 'SELECT id, qty_sisa, harga_satuan FROM stok_layer
            WHERE produk_id = ? AND qty_sisa > 0';
    $params = [$produkId];

    if ($preferRefType !== null && $preferRefId !== null) {
        $sql .= ' ORDER BY CASE WHEN ref_type = ? AND ref_id = ? THEN 0 ELSE 1 END, tanggal, id';
        $params[] = $preferRefType;
        $params[] = $preferRefId;
    } else {
        $sql .= ' ORDER BY tanggal, id';
    }
    $sql .= ' FOR UPDATE';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $layers = $stmt->fetchAll();

    $remaining = $qty;
    $total = 0.0;
    $update = $pdo->prepare('UPDATE stok_layer SET qty_sisa = qty_sisa - ? WHERE id = ?');

    foreach ($layers as $layer) {
        if ($remaining <= 0.0001) {
            break;
        }

        $take = round(min($remaining, (float) $layer['qty_sisa']), 2);
        if ($take <= 0) {
            continue;
        }

        $update->execute([$take, $layer['id']]);
        $total += $take * (float) $layer['harga_satuan'];
        $remaining = round($remaining - $take, 2);
    }

    if ($remaining > 0.0001) {
        throw new RuntimeException(sprintf(
            'Layer FIFO tidak mencukupi untuk produk #%d. Kekurangan %s.',
            $produkId,
            format_qty($remaining)
        ));
    }

    $total = round($total, 2);

    return [
        'qty'   => $qty,
        'total' => $total,
        'unit'  => round($total / $qty, 2),
    ];
}

function fifo_layer_qty(PDO $pdo, int $produkId): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(qty_sisa), 0) FROM stok_layer WHERE produk_id = ?');
    $stmt->execute([$produkId]);

    return (float) $stmt->fetchColumn();
}

function fifo_stock_value(PDO $pdo, int $produkId): float
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(qty_sisa * harga_satuan), 0) FROM stok_layer WHERE produk_id = ?');
    $stmt->execute([$produkId]);

    return (float) $stmt->fetchColumn();
}
