<?php

declare(strict_types=1);

function post_double_entry(PDO $pdo, string $date, string $description, string $sourceType, int $sourceId, array $lines): int
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('Jurnal double-entry harus diposting di dalam transaksi database.');
    }
    if (count($lines) < 2) {
        throw new InvalidArgumentException('Jurnal double-entry memerlukan minimal dua baris.');
    }

    $accountLookup = $pdo->prepare('SELECT id FROM accounts WHERE kode = ? AND aktif = 1');
    $resolved = [];
    $debitTotal = 0.0;
    $creditTotal = 0.0;
    foreach ($lines as $line) {
        $debit = round((float) ($line['debit'] ?? 0), 2);
        $credit = round((float) ($line['credit'] ?? 0), 2);
        if (!is_finite($debit) || !is_finite($credit)) {
            throw new InvalidArgumentException('Nilai debit dan kredit harus berupa angka terbatas.');
        }
        if ($debit === 0.0 && $credit === 0.0) {
            continue;
        }
        if (($debit > 0 && $credit > 0) || ($debit <= 0 && $credit <= 0)) {
            throw new InvalidArgumentException('Baris jurnal harus memiliki debit atau kredit positif, bukan keduanya.');
        }
        $accountLookup->execute([(string) ($line['account_code'] ?? '')]);
        $accountId = $accountLookup->fetchColumn();
        if (!$accountId) {
            throw new RuntimeException('Akun buku besar ' . (string) ($line['account_code'] ?? '') . ' belum dikonfigurasi.');
        }
        $resolved[] = [
            'account_id' => (int) $accountId,
            'debit' => $debit,
            'credit' => $credit,
            'memo' => $line['memo'] ?? null,
        ];
        $debitTotal += $debit;
        $creditTotal += $credit;
    }
    if (abs($debitTotal - $creditTotal) > 0.009) {
        throw new InvalidArgumentException('Total debit dan kredit jurnal tidak seimbang.');
    }

    $entryNo = next_document_no($pdo, 'GL', $date);
    $user = auth_user();
    $pdo->prepare(
        'INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id, created_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([
        $entryNo, $date, $description, substr($sourceType, 0, 30), $sourceId,
        $user ? (int) $user['id'] : null,
    ]);
    $entryId = (int) $pdo->lastInsertId();
    $insertLine = $pdo->prepare(
        'INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($resolved as $line) {
        $insertLine->execute([$entryId, $line['account_id'], $line['debit'], $line['credit'], $line['memo']]);
    }

    return $entryId;
}
