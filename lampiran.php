<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('transaction.attachments');

function attachment_table(string $type): string
{
    $tables = [
        'pembelian' => 'pembelian',
        'penjualan' => 'penjualan',
        'pembayaran' => 'pembayaran',
        'retur_pembelian' => 'retur_pembelian',
        'retur_penjualan' => 'retur_penjualan',
        'stock_opname' => 'stock_opname',
    ];
    if (!isset($tables[$type])) {
        throw new RuntimeException('Jenis dokumen tidak valid.');
    }
    return $tables[$type];
}

function can_read_attachment_type(string $type, ?int $entityId = null): bool
{
    if ($type === 'pembayaran' && $entityId !== null) {
        global $pdo;
        $stmt = $pdo->prepare('SELECT tipe FROM pembayaran WHERE id = ?');
        $stmt->execute([$entityId]);
        $paymentType = $stmt->fetchColumn();
        return $paymentType === 'piutang'
            ? can('finance.payment.customer')
            : ($paymentType === 'utang' && can('finance.payment.supplier'));
    }

    return match ($type) {
        'pembelian' => can('purchasing.read'),
        'retur_pembelian' => can('purchasing.return'),
        'penjualan' => can('sales.read'),
        'retur_penjualan' => can('sales.return'),
        'pembayaran' => can('finance.payment.customer') || can('finance.payment.supplier'),
        'stock_opname' => can('inventory.opname') || can('inventory.read'),
        default => false,
    };
}

function attachment_storage_dir(): string
{
    $configured = getenv('ERP_PRIVATE_UPLOAD_DIR');
    return $configured !== false && $configured !== ''
        ? rtrim($configured, DIRECTORY_SEPARATOR)
        : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'db_erp_sap_private_uploads-' . substr(hash('sha256', __DIR__), 0, 16);
}

if (isset($_GET['download'])) {
    $id = (int) query('download', 0);
    $stmt = $pdo->prepare('SELECT * FROM transaction_attachments WHERE id = ?');
    $stmt->execute([$id]);
    $attachment = $stmt->fetch();
    if (!$attachment || !can_read_attachment_type($attachment['entity_type'], (int) $attachment['entity_id'])) {
        http_response_code(404);
        exit('Lampiran tidak ditemukan.');
    }
    $filePath = attachment_storage_dir() . DIRECTORY_SEPARATOR . $attachment['stored_name'];
    if (!is_file($filePath)) {
        http_response_code(404);
        exit('Berkas lampiran tidak tersedia.');
    }
    header('Content-Type: ' . $attachment['mime_type']);
    header('Content-Length: ' . (int) $attachment['file_size']);
    header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $attachment['original_name']) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($filePath);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $temporaryPath = null;
    try {
        $type = (string) post('entity_type', '');
        $table = attachment_table($type);
        $entityId = (int) post('entity_id', 0);
        if (!can_read_attachment_type($type, $entityId)) {
            throw new RuntimeException('Anda tidak berhak mengakses jenis dokumen ini.');
        }
        $document = $pdo->prepare("SELECT id FROM {$table} WHERE id = ? LIMIT 1");
        $document->execute([$entityId]);
        if (!$document->fetchColumn()) {
            throw new RuntimeException('Dokumen transaksi tidak ditemukan.');
        }
        $file = $_FILES['attachment'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new RuntimeException('Pilih berkas yang valid untuk diunggah.');
        }
        $size = (int) $file['size'];
        if ($size <= 0 || $size > 8 * 1024 * 1024) {
            throw new RuntimeException('Ukuran berkas harus antara 1 byte dan 8 MB.');
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file((string) $file['tmp_name']);
        $allowed = ['application/pdf', 'image/jpeg', 'image/png'];
        if (!in_array($mime, $allowed, true)) {
            throw new RuntimeException('Format berkas hanya PDF, JPG, atau PNG.');
        }
        $directory = attachment_storage_dir();
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Folder penyimpanan lampiran tidak dapat dibuat.');
        }
        $storedName = bin2hex(random_bytes(32));
        $temporaryPath = $directory . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file((string) $file['tmp_name'], $temporaryPath)) {
            throw new RuntimeException('Berkas gagal dipindahkan ke penyimpanan privat.');
        }

        $pdo->prepare(
            'INSERT INTO transaction_attachments
                (entity_type, entity_id, original_name, stored_name, mime_type, file_size, uploaded_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $type, $entityId, substr(basename((string) $file['name']), 0, 255), $storedName, $mime, $size, (int) auth_user()['id'],
        ]);
        audit_log('upload', 'transaction_attachments', 'transaction_attachments', (int) $pdo->lastInsertId(), null, [
            'entity_type' => $type, 'entity_id' => $entityId, 'mime_type' => $mime, 'file_size' => $size,
        ]);
        set_flash('success', 'Lampiran berhasil ditambahkan ke dokumen.');
    } catch (Throwable $e) {
        if ($temporaryPath !== null && is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
        set_flash('danger', $e->getMessage());
    }
    redirect('lampiran.php');
}

$types = [];
foreach ([
    'pembelian' => ['perm' => ['purchasing.read'], 'table' => 'pembelian', 'number' => 'no_po'],
    'penjualan' => ['perm' => ['sales.read'], 'table' => 'penjualan', 'number' => 'no_so'],
    'pembayaran' => ['perm' => ['finance.payment.customer', 'finance.payment.supplier'], 'table' => 'pembayaran', 'number' => 'id'],
    'retur_pembelian' => ['perm' => ['purchasing.return'], 'table' => 'retur_pembelian', 'number' => 'no_retur'],
    'retur_penjualan' => ['perm' => ['sales.return'], 'table' => 'retur_penjualan', 'number' => 'no_retur'],
    'stock_opname' => ['perm' => ['inventory.opname'], 'table' => 'stock_opname', 'number' => 'no_opname'],
] as $type => $meta) {
    foreach ($meta['perm'] as $permission) {
        if (can($permission)) {
            $types[$type] = $meta;
            break;
        }
    }
}

$selectedType = (string) query('tipe', array_key_first($types) ?? '');
if (!$types) {
    set_flash('warning', 'Role Anda tidak memiliki akses ke dokumen yang dapat dilampiri.');
    redirect('index.php');
}
$selectedId = (int) query('dokumen_id', 0);
$documents = [];
if (isset($types[$selectedType])) {
    $meta = $types[$selectedType];
    $paymentFilter = '';
    if ($selectedType === 'pembayaran') {
        $customer = can('finance.payment.customer');
        $supplier = can('finance.payment.supplier');
        if ($customer xor $supplier) {
            $paymentFilter = " WHERE tipe = '" . ($customer ? 'piutang' : 'utang') . "'";
        }
    }
    $documents = $pdo->query("SELECT id, {$meta['number']} AS no_dokumen FROM {$meta['table']}{$paymentFilter} ORDER BY id DESC LIMIT 300")->fetchAll();
}
$attachments = $pdo->query(
    'SELECT a.*, u.nama AS uploader
     FROM transaction_attachments a
     LEFT JOIN users u ON u.id = a.uploaded_by
     ORDER BY a.created_at DESC LIMIT 500'
)->fetchAll();
$attachments = array_values(array_filter($attachments, static fn(array $a): bool => can_read_attachment_type($a['entity_type'], (int) $a['entity_id'])));
$page_title = 'Lampiran Transaksi';
$active = 'lampiran';
require __DIR__ . '/includes/header.php';
?>

<div class="page-heading"><div><div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Administrasi <i class="bi bi-chevron-right"></i> Lampiran</div><h1>Lampiran Transaksi</h1><p>Simpan dokumen pendukung secara privat dan tautkan ke dokumen ERP.</p></div></div>
<div class="row g-3">
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header"><h6><i class="bi bi-paperclip me-1 text-primary"></i> Unggah Lampiran</h6></div>
            <div class="card-body">
                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="mb-3"><label class="form-label required" for="attachmentType">Jenis dokumen</label><select class="form-select" id="attachmentType" name="entity_type" required><?php foreach ($types as $type => $meta): ?><option value="<?= e($type) ?>" <?= selected($selectedType, $type) ?>><?= e(str_replace('_', ' ', ucfirst($type))) ?></option><?php endforeach; ?></select></div>
                    <div class="mb-3"><label class="form-label required" for="attachmentEntity">Nomor dokumen</label><select class="form-select" id="attachmentEntity" name="entity_id" required><option value="">Pilih dokumen</option><?php foreach ($documents as $document): ?><option value="<?= (int) $document['id'] ?>" <?= selected($selectedId, $document['id']) ?>><?= e($document['no_dokumen'] ?: '#' . $document['id']) ?></option><?php endforeach; ?></select></div>
                    <div class="mb-3"><label class="form-label required" for="attachmentFile">Berkas</label><input class="form-control" type="file" id="attachmentFile" name="attachment" accept=".pdf,.jpg,.jpeg,.png" required><div class="form-text">PDF/JPG/PNG · maksimal 8 MB</div></div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-cloud-arrow-up me-1"></i> Unggah</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header"><h6><i class="bi bi-files me-1 text-primary"></i> Lampiran Terbaru</h6><span class="sub"><?= count($attachments) ?> berkas</span></div>
            <div class="card-body">
                <div class="table-responsive"><table class="table table-hover align-middle" data-datatable>
                    <thead><tr><th>Berkas</th><th>Jenis</th><th>Dokumen</th><th>Ukuran</th><th>Pengunggah</th><th>Tanggal</th><th></th></tr></thead>
                    <tbody><?php foreach ($attachments as $attachment): ?><tr>
                        <td><?= e($attachment['original_name']) ?></td><td><?= e(str_replace('_', ' ', $attachment['entity_type'])) ?></td><td>#<?= (int) $attachment['entity_id'] ?></td>
                        <td><?= number_format((int) $attachment['file_size'] / 1024, 1, ',', '.') ?> KB</td><td><?= e($attachment['uploader'] ?? '-') ?></td><td><?= e(datetime_id($attachment['created_at'])) ?></td>
                        <td><a class="btn btn-sm btn-light border" href="lampiran.php?download=<?= (int) $attachment['id'] ?>"><i class="bi bi-download"></i></a></td>
                    </tr><?php endforeach; ?><?php if (!$attachments): ?><tr><td colspan="7" class="text-center text-muted py-4">Belum ada lampiran.</td></tr><?php endif; ?></tbody>
                </table></div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
