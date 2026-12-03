<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_login();
require_permission('user.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        $ppnAktif = post('ppn_aktif') === '1' ? '1' : '0';
        $tarif    = (float) post('ppn_tarif', 12);
        $faktor   = (float) post('ppn_dpp_faktor', 1);

        if ($tarif < 0 || $tarif > 100) {
            throw new RuntimeException('Tarif PPN harus di antara 0 dan 100.');
        }
        if ($faktor < 0 || $faktor > 1) {
            throw new RuntimeException('Faktor DPP harus di antara 0 dan 1.');
        }

        $pdo->beginTransaction();
        try {
            pengaturan_set($pdo, 'ppn_aktif', $ppnAktif);
            pengaturan_set($pdo, 'ppn_tarif', number_format($tarif, 2, '.', ''));
            pengaturan_set($pdo, 'ppn_dpp_faktor', number_format($faktor, 4, '.', ''));

            audit_log('update', 'settings', 'pengaturan', null, null, [
                'ppn_aktif' => $ppnAktif,
                'ppn_tarif' => $tarif,
                'ppn_dpp_faktor' => $faktor,
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        set_flash('success', 'Pengaturan PPN berhasil disimpan.');
        redirect('pengaturan.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
        redirect('pengaturan.php');
    }
}

$ppnAktif = ppn_aktif();
$tarif    = ppn_tarif();
$faktor   = ppn_dpp_faktor();
$metode   = pengaturan('metode_hpp', 'fifo');

$page_title = 'Pengaturan Sistem';
$active     = 'pengaturan';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-house-door"></i> Administrasi <i class="bi bi-chevron-right"></i> Pengaturan</div>
        <h1>Pengaturan Sistem</h1>
        <p>Atur tarif PPN dan faktor DPP yang dipakai untuk dokumen baru. Dokumen lama menyimpan tarifnya sendiri.</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">
                <h6><i class="bi bi-percent me-1 text-primary"></i> PPN</h6>
                <span class="sub">Berlaku untuk PO dan SO baru</span>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="ppn_aktif" name="ppn_aktif" value="1" <?= $ppnAktif ? 'checked' : '' ?>>
                        <label class="form-check-label" for="ppn_aktif">Aktifkan PPN secara default pada dokumen baru</label>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="ppn_tarif">Tarif PPN (%)</label>
                            <input type="number" class="form-control" id="ppn_tarif" name="ppn_tarif" min="0" max="100" step="0.01" value="<?= e((string) $tarif) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="ppn_dpp_faktor">Faktor DPP</label>
                            <input type="number" class="form-control" id="ppn_dpp_faktor" name="ppn_dpp_faktor" min="0" max="1" step="0.0001" value="<?= e((string) $faktor) ?>" required>
                            <div class="form-text">1 = harga penuh. Gunakan 0,9167 untuk skema DPP 11/12.</div>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-3 mb-3" style="font-size:12.5px">
                        <i class="bi bi-calculator me-1"></i>
                        Contoh: DPP Rp 1.000.000 dengan tarif <?= e((string) $tarif) ?>% dan faktor <?= e((string) $faktor) ?>
                        menghasilkan PPN <?= rupiah(hitung_ppn(1000000, $tarif, $faktor)['nominal']) ?>.
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-1"></i> Simpan Pengaturan
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <h6><i class="bi bi-boxes me-1 text-primary"></i> Metode Persediaan</h6>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="muted">Metode HPP</span>
                    <span class="badge text-bg-primary"><?= e(strtoupper($metode)) ?></span>
                </div>
                <p class="mb-2" style="font-size:12.5px">
                    HPP penjualan dihitung dari layer barang masuk paling lama. Nilai persediaan dapat dilihat di
                    <a href="laporan_persediaan.php">laporan nilai persediaan</a>.
                </p>
                <div class="alert alert-light border mb-0" style="font-size:12.5px">
                    <i class="bi bi-info-circle me-1"></i>
                    Metode FIFO bersifat tetap. Untuk mengubahnya diperlukan migrasi data dan penyesuaian laporan.
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
