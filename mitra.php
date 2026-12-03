<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();

$canManage = can('master.mitra.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!$canManage) {
        set_flash('danger', 'Anda tidak berhak mengubah data mitra.');
        redirect('mitra.php');
    }

    $action = (string) post('action', '');

    try {
        if ($action === 'save') {
            $id      = (int) post('id', 0);
            $tipe    = (string) post('tipe', '');
            $kode    = strtoupper(trim((string) post('kode', '')));
            $nama    = trim((string) post('nama', ''));
            $alamat  = trim((string) post('alamat', ''));
            $telepon = trim((string) post('telepon', ''));
            $email   = trim((string) post('email', ''));
            $npwp    = trim((string) post('npwp', ''));
            $terminHari = (int) post('termin_hari', 0);
            $limitKredit = (float) post('limit_kredit', 0);

            if (!in_array($tipe, ['supplier', 'customer'], true)) {
                throw new RuntimeException('Tipe mitra tidak valid.');
            }
            if ($nama === '') {
                throw new RuntimeException('Nama mitra wajib diisi.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Format email tidak valid.');
            }
            if ($terminHari < 0 || $terminHari > 3650) {
                throw new RuntimeException('Termin pembayaran harus antara 0–3650 hari.');
            }
            if ($limitKredit < 0) {
                throw new RuntimeException('Limit kredit tidak boleh negatif.');
            }

            if ($kode === '') {
                $kode = next_mitra_kode($pdo, $tipe);
            }

            $check = $pdo->prepare('SELECT id FROM mitra WHERE kode = ? AND id <> ? LIMIT 1');
            $check->execute([$kode, $id]);
            if ($check->fetchColumn()) {
                throw new RuntimeException('Kode mitra "' . $kode . '" sudah digunakan.');
            }

            if ($id > 0) {
                $stmt = $pdo->prepare('SELECT * FROM mitra WHERE id = ? AND deleted_at IS NULL');
                $stmt->execute([$id]);
                $old = $stmt->fetch();
                if (!$old) {
                    throw new RuntimeException('Mitra tidak ditemukan.');
                }
                if ($old['tipe'] !== $tipe) {
                    throw new RuntimeException('Tipe mitra tidak dapat diubah setelah dibuat.');
                }

                $pdo->prepare(
                    'UPDATE mitra
                     SET kode = ?, nama = ?, alamat = ?, telepon = ?, email = ?, npwp = ?,
                         termin_hari = ?, limit_kredit = ?
                     WHERE id = ?'
                )->execute([$kode, $nama, $alamat, $telepon, $email, $npwp, $terminHari, $limitKredit, $id]);
                audit_log('update', 'master_mitra', 'mitra', $id, $old, [
                    'kode' => $kode, 'nama' => $nama, 'alamat' => $alamat,
                    'telepon' => $telepon, 'email' => $email, 'npwp' => $npwp,
                    'termin_hari' => $terminHari, 'limit_kredit' => $limitKredit,
                ]);

                set_flash('success', 'Data ' . $tipe . ' "' . $nama . '" berhasil diperbarui.');
            } else {
                $pdo->prepare(
                    'INSERT INTO mitra (tipe, kode, nama, alamat, telepon, email, npwp, termin_hari, limit_kredit)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$tipe, $kode, $nama, $alamat, $telepon, $email, $npwp, $terminHari, $limitKredit]);
                $newId = (int) $pdo->lastInsertId();
                audit_log('create', 'master_mitra', 'mitra', $newId, null, [
                    'tipe' => $tipe, 'kode' => $kode, 'nama' => $nama, 'alamat' => $alamat,
                    'telepon' => $telepon, 'email' => $email, 'npwp' => $npwp,
                    'termin_hari' => $terminHari, 'limit_kredit' => $limitKredit,
                ]);

                set_flash('success', ucfirst($tipe) . ' baru "' . $nama . '" berhasil ditambahkan.');
            }
        } elseif ($action === 'delete') {
            $id = (int) post('id', 0);

            $stmt = $pdo->prepare('SELECT * FROM mitra WHERE id = ? AND deleted_at IS NULL');
            $stmt->execute([$id]);
            $mitra = $stmt->fetch();
            if (!$mitra) {
                throw new RuntimeException('Mitra tidak ditemukan.');
            }

            if ($mitra['tipe'] === 'supplier') {
                $ref = $pdo->prepare('SELECT COUNT(*) FROM pembelian WHERE supplier_id = ?');
            } else {
                $ref = $pdo->prepare('SELECT COUNT(*) FROM penjualan WHERE customer_id = ?');
            }
            $ref->execute([$id]);
            if ((int) $ref->fetchColumn() > 0) {
                throw new RuntimeException('Mitra tidak dapat dihapus karena sudah dipakai pada transaksi.');
            }

            $pdo->prepare('UPDATE mitra SET deleted_at = NOW() WHERE id = ?')->execute([$id]);
            audit_log('delete', 'master_mitra', 'mitra', $id, $mitra, ['deleted_at' => date('Y-m-d H:i:s')]);
            set_flash('success', 'Mitra "' . $mitra['nama'] . '" berhasil dihapus.');
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }

    redirect('mitra.php');
}

$supplier = $pdo->query("SELECT * FROM mitra WHERE tipe = 'supplier' AND deleted_at IS NULL ORDER BY nama ASC")->fetchAll();
$customer = $pdo->query("SELECT * FROM mitra WHERE tipe = 'customer' AND deleted_at IS NULL ORDER BY nama ASC")->fetchAll();

$page_title = 'Supplier & Customer';
$active     = 'mitra';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Master Data <i class="bi bi-chevron-right"></i> Mitra</div>
        <h1>Supplier &amp; Customer</h1>
        <p>Satu tempat untuk mengelola data pemasok dan pelanggan beserta informasi kontaknya.</p>
    </div>
    <?php if ($canManage): ?>
        <div class="d-flex gap-2">
            <button class="btn btn-soft" data-bs-toggle="modal" data-bs-target="#modalMitra"
                    data-mode="add" data-tipe="supplier">
                <i class="bi bi-truck me-1"></i> Tambah Supplier
            </button>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalMitra"
                    data-mode="add" data-tipe="customer">
                <i class="bi bi-person-plus me-1"></i> Tambah Customer
            </button>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header pb-0 border-0">
        <ul class="nav nav-tabs w-100" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tabSupplier" data-bs-toggle="tab" data-bs-target="#paneSupplier"
                        type="button" role="tab">
                    <i class="bi bi-truck"></i> Supplier
                    <span class="badge rounded-pill bg-light text-dark border"><?= count($supplier) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tabCustomer" data-bs-toggle="tab" data-bs-target="#paneCustomer"
                        type="button" role="tab">
                    <i class="bi bi-person-badge"></i> Customer
                    <span class="badge rounded-pill bg-light text-dark border"><?= count($customer) ?></span>
                </button>
            </li>
        </ul>
    </div>

    <div class="card-body">
        <div class="tab-content">
            <div class="tab-pane fade show active" id="paneSupplier" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" data-datatable>
                        <thead>
                            <tr>
                                <th>Kode / Nama</th>
                                <th>Kontak</th>
                                <th>Alamat</th>
                                <th>Termin / Limit</th>
                                <th>NPWP</th>
                                <?php if ($canManage): ?><th class="text-end no-sort">Aksi</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($supplier as $m): ?>
                                <tr>
                                    <td>
                                        <div class="cell-title"><?= e($m['nama']) ?></div>
                                        <div class="cell-sub mono"><?= e($m['kode']) ?></div>
                                    </td>
                                    <td>
                                        <div><?= e($m['telepon'] ?: '-') ?></div>
                                        <div class="cell-sub"><?= e($m['email'] ?: '-') ?></div>
                                    </td>
                                    <td class="text-muted" style="font-size:12.5px;max-width:280px"><?= e($m['alamat'] ?: '-') ?></td>
                                    <td>
                                        <div><?= (int) $m['termin_hari'] ?> hari</div>
                                        <div class="cell-sub"><?= (float) $m['limit_kredit'] > 0 ? rupiah($m['limit_kredit']) : 'Tanpa limit' ?></div>
                                    </td>
                                    <td class="mono"><?= e($m['npwp'] ?: '-') ?></td>
                                    <?php if ($canManage): ?>
                                        <td>
                                            <div class="table-actions">
                                                <button type="button" class="btn btn-light border" title="Edit"
                                                        data-bs-toggle="modal" data-bs-target="#modalMitra" data-mode="edit"
                                                        data-id="<?= (int) $m['id'] ?>"
                                                        data-tipe="<?= e($m['tipe']) ?>"
                                                        data-kode="<?= e($m['kode']) ?>"
                                                        data-nama="<?= e($m['nama']) ?>"
                                                        data-alamat="<?= e($m['alamat']) ?>"
                                                        data-telepon="<?= e($m['telepon']) ?>"
                                                        data-email="<?= e($m['email']) ?>"
                                                        data-npwp="<?= e($m['npwp']) ?>"
                                                        data-termin="<?= (int) $m['termin_hari'] ?>"
                                                        data-limit="<?= (float) $m['limit_kredit'] ?>">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                                <form method="post" class="d-inline"
                                                      onsubmit="return confirm('Hapus mitra ini? Tindakan ini tidak dapat dibatalkan.');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                                    <button type="submit" class="btn btn-light border text-danger" title="Hapus">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="tab-pane fade" id="paneCustomer" role="tabpanel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle" data-datatable>
                        <thead>
                            <tr>
                                <th>Kode / Nama</th>
                                <th>Kontak</th>
                                <th>Alamat</th>
                                <th>Termin / Limit</th>
                                <th>NPWP</th>
                                <?php if ($canManage): ?><th class="text-end no-sort">Aksi</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($customer as $m): ?>
                                <tr>
                                    <td>
                                        <div class="cell-title"><?= e($m['nama']) ?></div>
                                        <div class="cell-sub mono"><?= e($m['kode']) ?></div>
                                    </td>
                                    <td>
                                        <div><?= e($m['telepon'] ?: '-') ?></div>
                                        <div class="cell-sub"><?= e($m['email'] ?: '-') ?></div>
                                    </td>
                                    <td class="text-muted" style="font-size:12.5px;max-width:280px"><?= e($m['alamat'] ?: '-') ?></td>
                                    <td>
                                        <div><?= (int) $m['termin_hari'] ?> hari</div>
                                        <div class="cell-sub"><?= (float) $m['limit_kredit'] > 0 ? rupiah($m['limit_kredit']) : 'Tanpa limit' ?></div>
                                    </td>
                                    <td class="mono"><?= e($m['npwp'] ?: '-') ?></td>
                                    <?php if ($canManage): ?>
                                        <td>
                                            <div class="table-actions">
                                                <button type="button" class="btn btn-light border" title="Edit"
                                                        data-bs-toggle="modal" data-bs-target="#modalMitra" data-mode="edit"
                                                        data-id="<?= (int) $m['id'] ?>"
                                                        data-tipe="<?= e($m['tipe']) ?>"
                                                        data-kode="<?= e($m['kode']) ?>"
                                                        data-nama="<?= e($m['nama']) ?>"
                                                        data-alamat="<?= e($m['alamat']) ?>"
                                                        data-telepon="<?= e($m['telepon']) ?>"
                                                        data-email="<?= e($m['email']) ?>"
                                                        data-npwp="<?= e($m['npwp']) ?>"
                                                        data-termin="<?= (int) $m['termin_hari'] ?>"
                                                        data-limit="<?= (float) $m['limit_kredit'] ?>">
                                                    <i class="bi bi-pencil-square"></i>
                                                </button>
                                                <form method="post" class="d-inline"
                                                      onsubmit="return confirm('Hapus mitra ini? Tindakan ini tidak dapat dibatalkan.');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                                                    <button type="submit" class="btn btn-light border text-danger" title="Hapus">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="modalMitra" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" method="post" id="formMitra">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="mitraId" value="">
            <input type="hidden" name="tipe" id="mitraTipe" value="supplier">

            <div class="modal-header">
                <h5 class="modal-title" id="modalMitraTitle">Tambah Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="mitraKode">Kode Mitra</label>
                        <input type="text" class="form-control" id="mitraKode" name="kode" maxlength="30"
                               placeholder="otomatis">
                        <div class="form-text">Kosongkan agar dibuat otomatis.</div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label required" for="mitraNama">Nama</label>
                        <input type="text" class="form-control" id="mitraNama" name="nama" maxlength="150"
                               placeholder="Nama perusahaan / perorangan" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="mitraTelepon">Telepon</label>
                        <input type="text" class="form-control" id="mitraTelepon" name="telepon" maxlength="30"
                               placeholder="021-xxxxxxx / 08xx">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="mitraEmail">Email</label>
                        <input type="email" class="form-control" id="mitraEmail" name="email" maxlength="100"
                               placeholder="nama@perusahaan.com">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label" for="mitraAlamat">Alamat</label>
                        <textarea class="form-control" id="mitraAlamat" name="alamat" rows="2"
                                  placeholder="Alamat lengkap"></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="mitraNpwp">NPWP</label>
                        <input type="text" class="form-control" id="mitraNpwp" name="npwp" maxlength="30"
                               placeholder="00.000.000.0-000.000">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="mitraTermin">Termin Pembayaran (hari)</label>
                        <input type="number" class="form-control" id="mitraTermin" name="termin_hari"
                               min="0" max="3650" step="1" value="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="mitraLimit">Limit Kredit</label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="number" class="form-control" id="mitraLimit" name="limit_kredit"
                                   min="0" step="0.01" value="0">
                        </div>
                        <div class="form-text">0 = tanpa limit.</div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary" id="btnSimpanMitra">
                    <i class="bi bi-save me-1"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
$page_scripts = <<<'JS'
(function () {
    var modal = document.getElementById('modalMitra');
    if (!modal) return;

    var form = document.getElementById('formMitra');
    var title = document.getElementById('modalMitraTitle');
    var tipeInput = document.getElementById('mitraTipe');
    var btn = document.getElementById('btnSimpanMitra');

    function setTipe(tipe) {
        tipeInput.value = tipe;
        title.textContent = (tipe === 'supplier' ? 'Supplier' : 'Customer');
    }

    modal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        var isEdit = trigger && trigger.getAttribute('data-mode') === 'edit';
        var tipe = (trigger && trigger.getAttribute('data-tipe')) || 'supplier';

        form.reset();
        document.getElementById('mitraId').value = '';
        document.getElementById('mitraTermin').value = '0';
        document.getElementById('mitraLimit').value = '0';
        setTipe(tipe);

        if (isEdit) {
            document.getElementById('mitraId').value = trigger.getAttribute('data-id');
            document.getElementById('mitraKode').value = trigger.getAttribute('data-kode');
            document.getElementById('mitraNama').value = trigger.getAttribute('data-nama');
            document.getElementById('mitraAlamat').value = trigger.getAttribute('data-alamat');
            document.getElementById('mitraTelepon').value = trigger.getAttribute('data-telepon');
            document.getElementById('mitraEmail').value = trigger.getAttribute('data-email');
            document.getElementById('mitraNpwp').value = trigger.getAttribute('data-npwp');
            document.getElementById('mitraTermin').value = trigger.getAttribute('data-termin') || '0';
            document.getElementById('mitraLimit').value = trigger.getAttribute('data-limit') || '0';
            title.textContent = 'Edit ' + (tipe === 'supplier' ? 'Supplier' : 'Customer');
            btn.innerHTML = '<i class="bi bi-save me-1"></i> Simpan Perubahan';
        } else {
            title.textContent = 'Tambah ' + (tipe === 'supplier' ? 'Supplier' : 'Customer');
            btn.innerHTML = '<i class="bi bi-save me-1"></i> Simpan';
        }
    });

    document.querySelectorAll('[data-bs-toggle="tab"]').forEach(function (tab) {
        tab.addEventListener('shown.bs.tab', function () {
            var target = document.querySelector(tab.getAttribute('data-bs-target'));
            if (!target || !window.jQuery || !jQuery.fn.DataTable) {
                return;
            }
            var table = target.querySelector('table[data-datatable]');
            if (!table) {
                return;
            }
            // Tabel di tab tersembunyi diukur saat lebar 0; paksa ulang lebarnya.
            table.style.width = '100%';
            jQuery(table).DataTable().columns.adjust();
            var wrap = target.querySelector('.table-responsive');
            if (wrap) {
                wrap.scrollLeft = 0;
            }
        });
    });
})();
JS;

require __DIR__ . '/includes/footer.php';
?>
