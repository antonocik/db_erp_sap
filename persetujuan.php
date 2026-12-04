<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_role('Admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $id = (int) post('id', 0);
        $decision = (string) post('decision', '');
        $note = trim((string) post('catatan', ''));
        if (!in_array($decision, ['Approved', 'Rejected'], true)) {
            throw new RuntimeException('Keputusan persetujuan tidak valid.');
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM approval_requests WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $request = $stmt->fetch();
            if (!$request || $request['status'] !== 'Pending') {
                throw new RuntimeException('Permintaan persetujuan tidak ditemukan atau sudah diproses.');
            }
            if ((int) $request['requested_by'] === (int) auth_user()['id']) {
                throw new RuntimeException('Pengaju tidak dapat menyetujui transaksinya sendiri.');
            }

            $table = $request['entity_type'] === 'pembelian' ? 'pembelian' : 'penjualan';
            $key = $request['entity_type'] === 'pembelian' ? 'id' : 'id';
            $doc = $pdo->prepare("SELECT id, status FROM {$table} WHERE {$key} = ? FOR UPDATE");
            $doc->execute([(int) $request['entity_id']]);
            $document = $doc->fetch();
            $eligibleStatuses = $request['entity_type'] === 'pembelian'
                ? ['Draft', 'Partially Received']
                : ['Draft'];
            if (!$document || !in_array($document['status'], $eligibleStatuses, true)) {
                throw new RuntimeException('Dokumen sudah tidak berada pada status yang dapat disetujui.');
            }

            $pdo->prepare('UPDATE approval_requests SET status = ?, decision_by = ?, catatan = ?, decided_at = NOW() WHERE id = ?')
                ->execute([$decision, (int) auth_user()['id'], $note !== '' ? $note : null, $id]);
            $pdo->prepare("UPDATE {$table} SET approval_status = ? WHERE id = ?")
                ->execute([$decision, (int) $request['entity_id']]);
            audit_log('decision', 'approval', 'approval_requests', $id, ['status' => 'Pending'], [
                'status' => $decision, 'entity_type' => $request['entity_type'], 'entity_id' => $request['entity_id'],
            ]);
            $pdo->commit();
            set_flash('success', $decision === 'Approved' ? 'Dokumen disetujui.' : 'Dokumen ditolak.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('persetujuan.php');
}

$requests = $pdo->query(
    'SELECT r.*, u.nama AS requester,
            CASE WHEN r.entity_type = \'pembelian\' THEN po.no_po ELSE so.no_so END AS no_dokumen,
            CASE WHEN r.entity_type = \'pembelian\' THEN po.total ELSE so.total END AS total,
            CASE WHEN r.entity_type = \'pembelian\' THEN m1.nama ELSE m2.nama END AS mitra
     FROM approval_requests r
     LEFT JOIN users u ON u.id = r.requested_by
     LEFT JOIN pembelian po ON r.entity_type = \'pembelian\' AND po.id = r.entity_id
     LEFT JOIN penjualan so ON r.entity_type = \'penjualan\' AND so.id = r.entity_id
     LEFT JOIN mitra m1 ON m1.id = po.supplier_id
     LEFT JOIN mitra m2 ON m2.id = so.customer_id
     ORDER BY (r.status = \'Pending\') DESC, r.requested_at DESC'
)->fetchAll();

$page_title = 'Persetujuan Dokumen';
$active = 'persetujuan';
require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div><div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Administrasi <i class="bi bi-chevron-right"></i> Persetujuan</div><h1>Persetujuan Dokumen</h1><p>PO dan SO dengan nilai <?= rupiah(APPROVAL_THRESHOLD) ?> atau lebih memerlukan persetujuan sebelum diproses.</p></div>
</div>
<div class="alert alert-info"><i class="bi bi-info-circle me-1"></i> Pemisahan tugas diterapkan: Admin yang mengajukan dokumen tidak dapat menyetujui permintaannya sendiri.</div>
<div class="card">
    <div class="card-header"><h6><i class="bi bi-check2-square me-1 text-primary"></i> Antrian Persetujuan</h6><span class="sub"><?= count(array_filter($requests, static fn(array $r): bool => $r['status'] === 'Pending')) ?> menunggu</span></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead><tr><th>Dokumen</th><th>Mitra</th><th>Nilai</th><th>Pengaju</th><th>Diajukan</th><th>Status</th><th class="no-sort">Keputusan</th></tr></thead>
                <tbody>
                    <?php foreach ($requests as $request): ?>
                        <tr>
                            <td><div class="cell-title"><?= $request['entity_type'] === 'pembelian' ? 'PO' : 'SO' ?></div><div class="cell-sub mono"><?= e($request['no_dokumen'] ?? '-') ?></div></td>
                            <td><?= e($request['mitra'] ?? '-') ?></td>
                            <td class="money"><?= rupiah($request['total'] ?? 0) ?></td>
                            <td><?= e($request['requester'] ?? '-') ?></td>
                            <td><?= e(datetime_id($request['requested_at'])) ?></td>
                            <td><?= status_badge($request['status']) ?><?= $request['catatan'] ? '<div class="cell-sub">' . e($request['catatan']) . '</div>' : '' ?></td>
                            <td>
                                <?php if ($request['status'] === 'Pending' && (int) $request['requested_by'] !== (int) auth_user()['id']): ?>
                                    <form method="post" class="d-flex gap-1">
                                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $request['id'] ?>">
                                        <input type="text" class="form-control form-control-sm" name="catatan" maxlength="255" placeholder="Catatan (opsional)">
                                        <button class="btn btn-sm btn-success" name="decision" value="Approved" type="submit" title="Setujui"><i class="bi bi-check-lg"></i></button>
                                        <button class="btn btn-sm btn-outline-danger" name="decision" value="Rejected" type="submit" title="Tolak"><i class="bi bi-x-lg"></i></button>
                                    </form>
                                <?php elseif ($request['status'] === 'Pending'): ?>
                                    <span class="text-muted small">Tidak dapat menyetujui sendiri</span>
                                <?php else: ?>
                                    <span class="text-muted small"><?= e($request['decision_by'] ? 'Diputuskan ' . tanggal_id($request['decided_at']) : '-') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$requests): ?><tr><td colspan="7" class="text-center text-muted py-4">Belum ada permintaan persetujuan.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
