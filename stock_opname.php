<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/inventory.php';
require_login();

$canManage = can('inventory.opname') || has_role('Admin');
if (!$canManage) {
    set_flash('danger', 'Anda tidak memiliki hak akses ke stock opname.');
    redirect('index.php');
}

if (query('ajax') === 'detail') {
    header('Content-Type: application/json; charset=utf-8');
    $id = (int) query('id', 0);
    $stmt = $pdo->prepare(
        'SELECT o.*, u.nama AS user_nama
         FROM stock_opname o
         LEFT JOIN users u ON u.id = o.created_by
         WHERE o.id = ?'
    );
    $stmt->execute([$id]);
    $opname = $stmt->fetch();
    if (!$opname) {
        http_response_code(404);
        echo json_encode(['error' => 'Stock opname tidak ditemukan.']);
        exit;
    }
    $stmt = $pdo->prepare(
        'SELECT d.*, p.kode, p.nama, p.satuan
         FROM stock_opname_detail d
         JOIN produk p ON p.id = d.produk_id
         WHERE d.opname_id = ?
         ORDER BY p.nama'
    );
    $stmt->execute([$id]);
    echo json_encode(['header' => $opname, 'details' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) post('action', '');

    try {
        if ($action === 'create') {
            $tanggal = (string) post('tanggal', date('Y-m-d'));
            $gudangId = (int) post('gudang_id', 0);
            $catatan = trim((string) post('catatan', ''));
            $parsed = DateTime::createFromFormat('Y-m-d', $tanggal);
            if (!$parsed || $parsed->format('Y-m-d') !== $tanggal) {
                throw new RuntimeException('Tanggal stock opname tidak valid.');
            }

            $warehouseStmt = $pdo->prepare('SELECT id FROM gudang WHERE id = ? AND aktif = 1');
            $warehouseStmt->execute([$gudangId]);
            if (!$warehouseStmt->fetchColumn()) {
                throw new RuntimeException('Gudang opname tidak valid atau tidak aktif.');
            }
            $productStmt = $pdo->prepare(
                'SELECT p.id, COALESCE(s.qty, 0) AS stok_gudang, p.harga_beli
                 FROM produk p LEFT JOIN stok_gudang s ON s.produk_id = p.id AND s.gudang_id = ?
                 WHERE p.deleted_at IS NULL AND p.aktif = 1 ORDER BY p.nama'
            );
            $productStmt->execute([$gudangId]);
            $products = $productStmt->fetchAll();
            if (!$products) {
                throw new RuntimeException('Belum ada produk aktif untuk diopname.');
            }

            $pdo->beginTransaction();
            try {
                $noOpname = generate_document_no($pdo, 'stock_opname', 'no_opname', 'OPN');
                $pdo->prepare(
                    'INSERT INTO stock_opname (no_opname, tanggal, gudang_id, status, catatan, created_by)
                     VALUES (?, ?, ?, \'Draft\', ?, ?)'
                )->execute([$noOpname, $tanggal, $gudangId, $catatan !== '' ? $catatan : null, (int) auth_user()['id']]);
                $opnameId = (int) $pdo->lastInsertId();

                $insert = $pdo->prepare(
                    'INSERT INTO stock_opname_detail
                        (opname_id, produk_id, stok_sistem, stok_fisik, selisih, harga_beli)
                     VALUES (?, ?, ?, ?, 0, ?)'
                );
                foreach ($products as $product) {
                    $stok = (float) $product['stok_gudang'];
                    $insert->execute([$opnameId, $product['id'], $stok, $stok, $product['harga_beli']]);
                }

                audit_log('create', 'inventory_opname', 'stock_opname', $opnameId, null, [
                    'no_opname' => $noOpname, 'tanggal' => $tanggal, 'items' => count($products),
                ]);
                $pdo->commit();
                set_flash('success', 'Stock opname ' . $noOpname . ' dibuat. Silakan isi hasil hitung fisik.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'save' || $action === 'complete') {
            $id = (int) post('id', 0);
            $fisikInput = post('fisik', []);
            if (!is_array($fisikInput)) {
                $fisikInput = [];
            }

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('SELECT * FROM stock_opname WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $opname = $stmt->fetch();
                if (!$opname) {
                    throw new RuntimeException('Stock opname tidak ditemukan.');
                }
                if ($opname['status'] !== 'Draft') {
                    throw new RuntimeException('Stock opname sudah selesai atau dibatalkan.');
                }

                $stmt = $pdo->prepare(
                    'SELECT d.*, p.nama
                     FROM stock_opname_detail d
                     JOIN produk p ON p.id = d.produk_id
                     WHERE d.opname_id = ?
                     ORDER BY d.id'
                );
                $stmt->execute([$id]);
                $details = $stmt->fetchAll();

                $updateDetail = $pdo->prepare(
                    'UPDATE stock_opname_detail SET stok_fisik = ?, selisih = ? WHERE id = ?'
                );
                foreach ($details as $detail) {
                    if (!array_key_exists((int) $detail['produk_id'], $fisikInput)) {
                        continue;
                    }
                    $fisik = (float) $fisikInput[(int) $detail['produk_id']];
                    if ($fisik < 0) {
                        throw new RuntimeException('Stok fisik tidak boleh negatif.');
                    }
                    $updateDetail->execute([$fisik, $fisik - (float) $detail['stok_sistem'], $detail['id']]);
                }

                if ($action === 'save') {
                    audit_log('update', 'inventory_opname', 'stock_opname', $id, null, ['action' => 'save_count']);
                    $pdo->commit();
                    set_flash('success', 'Hasil hitung fisik berhasil disimpan.');
                    redirect('stock_opname.php');
                }

                $stmt = $pdo->prepare('SELECT * FROM stock_opname_detail WHERE opname_id = ? ORDER BY produk_id');
                $stmt->execute([$id]);
                $details = $stmt->fetchAll();

                $insertMutasi = $pdo->prepare(
                    "INSERT INTO mutasi_stok
                        (tanggal, produk_id, gudang_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir)
                     VALUES (NOW(), ?, ?, 'opname', ?, ?, ?, ?, ?, ?)"
                );
                $updateCount = $pdo->prepare('UPDATE stock_opname_detail SET selisih = ? WHERE id = ?');
                $lockProduct = $pdo->prepare('SELECT id FROM produk WHERE id = ? FOR UPDATE');

                foreach ($details as $detail) {
                    $lockProduct->execute([(int) $detail['produk_id']]);
                    if (!$lockProduct->fetchColumn()) {
                        throw new RuntimeException('Salah satu produk opname tidak lagi tersedia.');
                    }
                    $currentStock = warehouse_stock(
                        $pdo,
                        (int) $detail['produk_id'],
                        (int) $opname['gudang_id'],
                        true
                    );
                    $selisih = round((float) $detail['stok_fisik'] - $currentStock, 2);
                    $updateCount->execute([$selisih, $detail['id']]);
                    if (abs($selisih) < 0.0001) {
                        continue;
                    }
                    $stock = change_warehouse_stock(
                        $pdo,
                        (int) $detail['produk_id'],
                        (int) $opname['gudang_id'],
                        $selisih,
                        null,
                        null,
                        'opname',
                        $id
                    );
                    $insertMutasi->execute([
                        $detail['produk_id'],
                        (int) $opname['gudang_id'],
                        $id,
                        $opname['no_opname'],
                        'Stock opname ' . $opname['no_opname'],
                        $selisih > 0 ? $selisih : 0,
                        $selisih < 0 ? abs($selisih) : 0,
                        $stock['warehouse_after'],
                    ]);
                }

                $pdo->prepare("UPDATE stock_opname SET status = 'Completed', completed_at = NOW() WHERE id = ?")
                    ->execute([$id]);
                audit_log('complete', 'inventory_opname', 'stock_opname', $id, ['status' => 'Draft'], [
                    'status' => 'Completed', 'items' => count($details),
                ]);
                $pdo->commit();
                set_flash('success', 'Stock opname ' . $opname['no_opname'] . ' selesai dan stok telah disesuaikan.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } elseif ($action === 'cancel') {
            $id = (int) post('id', 0);
            $stmt = $pdo->prepare('SELECT * FROM stock_opname WHERE id = ? AND status = \'Draft\'');
            $stmt->execute([$id]);
            $opname = $stmt->fetch();
            if (!$opname) {
                throw new RuntimeException('Hanya opname Draft yang dapat dibatalkan.');
            }
            $pdo->prepare("UPDATE stock_opname SET status = 'Cancelled' WHERE id = ?")->execute([$id]);
            audit_log('cancel', 'inventory_opname', 'stock_opname', $id, $opname, ['status' => 'Cancelled']);
            set_flash('success', 'Stock opname ' . $opname['no_opname'] . ' dibatalkan.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }

    redirect('stock_opname.php');
}

$warehouses = active_warehouses($pdo);
$defaultWarehouseId = default_warehouse_id($pdo);
$daftar = $pdo->query(
    "SELECT o.*, u.nama AS user_nama,
            g.nama AS gudang_nama,
            COUNT(d.id) AS item_count,
            COALESCE(SUM(ABS(d.selisih)), 0) AS total_selisih,
            COALESCE(SUM(ABS(d.selisih * d.harga_beli)), 0) AS nilai_selisih
     FROM stock_opname o
     JOIN gudang g ON g.id = o.gudang_id
     LEFT JOIN stock_opname_detail d ON d.opname_id = o.id
     LEFT JOIN users u ON u.id = o.created_by
     GROUP BY o.id
     ORDER BY o.tanggal DESC, o.id DESC"
)->fetchAll();

$selesai = 0;
$draft = 0;
foreach ($daftar as $row) {
    if ($row['status'] === 'Completed') {
        $selesai++;
    } elseif ($row['status'] === 'Draft') {
        $draft++;
    }
}

$page_title = 'Stock Opname';
$active     = 'stock_opname';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Inventori <i class="bi bi-chevron-right"></i> Stock Opname</div>
        <h1>Stock Opname</h1>
        <p>Hitung fisik, bandingkan dengan stok sistem, lalu posting selisih sebagai penyesuaian.</p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalBuatOpname">
        <i class="bi bi-plus-lg me-1"></i> Buat Opname
    </button>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-clipboard-check"></i></div>
            <div>
                <div class="stat-label">Total Sesi</div>
                <div class="stat-value"><?= number_format(count($daftar), 0, ',', '.') ?></div>
                <div class="stat-hint">Semua opname</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon amber"><i class="bi bi-pencil-square"></i></div>
            <div>
                <div class="stat-label">Draft</div>
                <div class="stat-value"><?= number_format($draft, 0, ',', '.') ?></div>
                <div class="stat-hint">Menunggu hitung fisik</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-check2-circle"></i></div>
            <div>
                <div class="stat-label">Selesai</div>
                <div class="stat-value"><?= number_format($selesai, 0, ',', '.') ?></div>
                <div class="stat-hint">Sudah diposting</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h6><i class="bi bi-table me-1 text-primary"></i> Riwayat Stock Opname</h6>
        <span class="sub"><?= number_format(count($daftar), 0, ',', '.') ?> sesi</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle" data-datatable>
                <thead>
                    <tr>
                        <th>No. Opname / Tanggal</th>
                        <th>Item</th>
                        <th class="text-end">Qty Selisih</th>
                        <th class="text-end">Nilai Selisih</th>
                        <th>Status</th>
                        <th>Petugas</th>
                        <th class="text-end no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar as $row): ?>
                        <tr>
                            <td>
                                <div class="cell-title mono"><?= e($row['no_opname']) ?></div>
                                <div class="cell-sub"><?= e(tanggal_id($row['tanggal'])) ?></div>
                                <div class="cell-sub">Gudang: <?= e($row['gudang_nama']) ?></div>
                            </td>
                            <td><?= (int) $row['item_count'] ?> produk</td>
                            <td class="text-end"><?= format_qty($row['total_selisih']) ?></td>
                            <td class="text-end money"><?= rupiah($row['nilai_selisih']) ?></td>
                            <td><?= status_badge($row['status']) ?></td>
                            <td><?= e($row['user_nama'] ?? '-') ?></td>
                            <td>
                                <div class="table-actions">
                                    <button type="button" class="btn btn-light border" title="Detail / Hitung"
                                            data-bs-toggle="modal" data-bs-target="#modalDetailOpname"
                                            data-id="<?= (int) $row['id'] ?>">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <?php if ($row['status'] === 'Draft'): ?>
                                        <form method="post" class="d-inline"
                                              onsubmit="return confirm('Batalkan sesi opname ini?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <button type="submit" class="btn btn-light border text-danger" title="Batalkan">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalBuatOpname" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Buat Stock Opname</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2 px-3" style="font-size:12.5px">
                    Semua produk aktif akan dimasukkan ke sesi ini dengan stok sistem saat ini.
                </div>
                <div class="mb-3">
                    <label class="form-label required" for="opnameGudang">Gudang</label>
                    <select class="form-select" id="opnameGudang" name="gudang_id" required>
                        <?php foreach ($warehouses as $warehouse): ?>
                            <option value="<?= (int) $warehouse['id'] ?>" <?= selected($warehouse['id'], $defaultWarehouseId) ?>>
                                <?= e($warehouse['kode']) ?> — <?= e($warehouse['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label required" for="opnameTanggal">Tanggal</label>
                    <input type="date" class="form-control" id="opnameTanggal" name="tanggal"
                           value="<?= date('Y-m-d') ?>" required>
                </div>
                <div>
                    <label class="form-label" for="opnameCatatan">Catatan</label>
                    <input type="text" class="form-control" id="opnameCatatan" name="catatan"
                           maxlength="255" placeholder="contoh: Opname akhir bulan">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i> Buat Sesi
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalDetailOpname" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <form class="modal-content" method="post" id="formOpnameDetail">
            <?= csrf_field() ?>
            <input type="hidden" name="id" id="opnameId" value="">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="opnameTitle">Detail Stock Opname</h5>
                    <small class="text-muted" id="opnameSubtitle">&nbsp;</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="opnameBody">
                <div class="text-center text-muted py-4">Memuat data…</div>
            </div>
            <div class="modal-footer" id="opnameFooter"></div>
        </form>
    </div>
</div>

<?php
$page_scripts = <<<'JS'
(function () {
    var modal = document.getElementById('modalDetailOpname');
    if (!modal) return;

    var body = document.getElementById('opnameBody');
    var footer = document.getElementById('opnameFooter');
    var title = document.getElementById('opnameTitle');
    var subtitle = document.getElementById('opnameSubtitle');
    var idInput = document.getElementById('opnameId');

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        var id = trigger ? trigger.getAttribute('data-id') : null;
        if (!id) return;
        idInput.value = id;
        body.innerHTML = '<div class="text-center text-muted py-4">Memuat data…</div>';
        footer.innerHTML = '';

        fetch('stock_opname.php?ajax=detail&id=' + encodeURIComponent(id))
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.error) {
                    body.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(data.error) + '</div>';
                    return;
                }
                var o = data.header;
                var editable = o.status === 'Draft';
                title.textContent = o.no_opname;
                subtitle.textContent = 'Tanggal: ' + o.tanggal + ' · Petugas: ' + (o.user_nama || '-');

                var rows = '';
                data.details.forEach(function (d) {
                    var selisih = Number(d.selisih || 0);
                    rows += '<tr>' +
                        '<td><div class="fw-semibold">' + escapeHtml(d.nama) + '</div><div class="cell-sub mono">' + escapeHtml(d.kode) + '</div></td>' +
                        '<td class="text-end">' + window.formatQty(d.stok_sistem) + ' ' + escapeHtml(d.satuan) + '</td>' +
                        '<td class="text-end">' + (editable
                            ? '<input type="number" class="form-control form-control-sm text-end opname-fisik" name="fisik[' + d.produk_id + ']" min="0" step="0.01" value="' + d.stok_fisik + '" data-sistem="' + d.stok_sistem + '">'
                            : window.formatQty(d.stok_fisik)) + '</td>' +
                        '<td class="text-end fw-semibold opname-selisih ' + (selisih < 0 ? 'text-danger' : (selisih > 0 ? 'text-success' : '')) + '">' + window.formatQty(selisih) + '</td>' +
                        '<td class="text-end money">' + window.formatRupiah(Math.abs(selisih * Number(d.harga_beli || 0))) + '</td>' +
                        '</tr>';
                });

                body.innerHTML =
                    '<div class="table-responsive"><table class="table align-middle">' +
                        '<thead><tr><th>Produk</th><th class="text-end">Stok Sistem</th><th class="text-end">Stok Fisik</th><th class="text-end">Selisih</th><th class="text-end">Nilai Selisih</th></tr></thead>' +
                        '<tbody>' + rows + '</tbody>' +
                    '</table></div>' +
                    (o.catatan ? '<div class="alert alert-light border py-2 mt-2" style="font-size:12.5px"><strong>Catatan:</strong> ' + escapeHtml(o.catatan) + '</div>' : '');

                if (editable) {
                    footer.innerHTML =
                        '<button type="button" class="btn btn-light border" data-bs-dismiss="modal">Tutup</button>' +
                        '<button type="submit" name="action" value="save" class="btn btn-primary"><i class="bi bi-save me-1"></i> Simpan Hitungan</button>' +
                        '<button type="submit" name="action" value="complete" class="btn btn-success" onclick="return confirm(\'Selesaikan opname dan posting penyesuaian stok?\');"><i class="bi bi-check2-circle me-1"></i> Selesaikan</button>';
                } else {
                    footer.innerHTML = '<button type="button" class="btn btn-light border" data-bs-dismiss="modal">Tutup</button>';
                }

                body.querySelectorAll('.opname-fisik').forEach(function (input) {
                    input.addEventListener('input', function () {
                        var sistem = parseFloat(input.getAttribute('data-sistem')) || 0;
                        var fisik = parseFloat(input.value) || 0;
                        var cell = input.closest('tr').querySelector('.opname-selisih');
                        var diff = fisik - sistem;
                        cell.textContent = window.formatQty(diff);
                        cell.className = 'text-end fw-semibold opname-selisih ' + (diff < 0 ? 'text-danger' : (diff > 0 ? 'text-success' : ''));
                    });
                });
            })
            .catch(function () {
                body.innerHTML = '<div class="alert alert-danger mb-0">Gagal memuat stock opname.</div>';
            });
    });
})();
JS;

require __DIR__ . '/includes/footer.php';
?>
