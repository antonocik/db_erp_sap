<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_role('Admin');

$profile = company_profile();
$errors = [];

$fields = [
    'nama_perusahaan' => ['label' => 'Nama perusahaan', 'max' => 150, 'required' => true],
    'alamat' => ['label' => 'Alamat', 'max' => 255],
    'telepon' => ['label' => 'Nomor telepon', 'max' => 50],
    'email' => ['label' => 'Email perusahaan', 'max' => 120],
    'npwp' => ['label' => 'NPWP', 'max' => 40],
    'nama_bank' => ['label' => 'Nama bank', 'max' => 100],
    'nomor_rekening' => ['label' => 'Nomor rekening', 'max' => 50],
    'nama_pemilik_rekening' => ['label' => 'Nama pemilik rekening', 'max' => 150],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $values = [];

    foreach ($fields as $key => $field) {
        $submitted = post($key, '');
        if (!is_string($submitted)) {
            $values[$key] = '';
            $errors[] = $field['label'] . ' memiliki format yang tidak valid.';
            continue;
        }

        $value = trim($submitted);
        $values[$key] = $value;
        $length = preg_match_all('/./us', $value);

        if ($length === false) {
            $errors[] = $field['label'] . ' memiliki format teks yang tidak valid.';
            continue;
        }
        if (!empty($field['required']) && $value === '') {
            $errors[] = $field['label'] . ' wajib diisi.';
        } elseif ($length > $field['max']) {
            $errors[] = $field['label'] . ' maksimal ' . $field['max'] . ' karakter.';
        }

    }

    if ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email perusahaan tidak valid.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'UPDATE company_settings
             SET nama_perusahaan = :nama_perusahaan,
                 alamat = :alamat,
                 telepon = :telepon,
                 email = :email,
                 npwp = :npwp,
                 nama_bank = :nama_bank,
                 nomor_rekening = :nomor_rekening,
                 nama_pemilik_rekening = :nama_pemilik_rekening
             WHERE id = 1'
        );
        $stmt->execute($values);
        audit_log('update', 'profil_perusahaan', 'company_settings', '1', $profile, $values);
        set_flash('success', 'Profil perusahaan berhasil diperbarui.');
        redirect('pengaturan_perusahaan.php');
    }

    $profile = array_merge($profile, $values);
}

$page_title = 'Profil Perusahaan';
$page_subtitle = 'Informasi perusahaan untuk invoice dan laporan';
$active = 'company_settings';

require __DIR__ . '/includes/header.php';
?>

<div class="page-heading">
    <div>
        <div class="breadcrumb-mini"><i class="bi bi-building"></i> Administrasi <span class="crumb-sep">/</span> Profil Perusahaan</div>
        <h1>Profil perusahaan</h1>
        <p>Perbarui identitas dan informasi pembayaran yang ditampilkan pada invoice serta laporan.</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <section class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <?php if ($errors): ?>
                    <div class="alert alert-danger" role="alert">
                        <strong>Periksa kembali data berikut:</strong>
                        <ul class="mb-0 mt-2">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" action="pengaturan_perusahaan.php" novalidate>
                    <?= csrf_field() ?>
                    <h2 class="h6 mb-3">Identitas perusahaan</h2>
                    <div class="mb-3">
                        <label class="form-label" for="nama_perusahaan">Nama perusahaan <span class="text-danger">*</span></label>
                        <input class="form-control" id="nama_perusahaan" name="nama_perusahaan" maxlength="150"
                               value="<?= e($profile['nama_perusahaan']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="alamat">Alamat</label>
                        <textarea class="form-control" id="alamat" name="alamat" rows="2" maxlength="255"><?= e($profile['alamat']) ?></textarea>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="telepon">Nomor telepon</label>
                            <input class="form-control" id="telepon" name="telepon" maxlength="50"
                                   value="<?= e($profile['telepon']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="email">Email perusahaan</label>
                            <input class="form-control" type="email" id="email" name="email" maxlength="120"
                                   value="<?= e($profile['email']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="npwp">NPWP</label>
                            <input class="form-control" id="npwp" name="npwp" maxlength="40"
                                   value="<?= e($profile['npwp']) ?>">
                        </div>
                    </div>

                    <hr class="my-4">
                    <h2 class="h6 mb-3">Informasi rekening untuk invoice</h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="nama_bank">Nama bank</label>
                            <input class="form-control" id="nama_bank" name="nama_bank" maxlength="100"
                                   value="<?= e($profile['nama_bank']) ?>" placeholder="Contoh: Bank Mandiri">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="nomor_rekening">Nomor rekening</label>
                            <input class="form-control" id="nomor_rekening" name="nomor_rekening" maxlength="50"
                                   value="<?= e($profile['nomor_rekening']) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="nama_pemilik_rekening">Nama pemilik rekening</label>
                            <input class="form-control" id="nama_pemilik_rekening" name="nama_pemilik_rekening" maxlength="150"
                                   value="<?= e($profile['nama_pemilik_rekening']) ?>">
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-4">
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-check2 me-1"></i> Simpan profil perusahaan
                        </button>
                    </div>
                </form>
            </div>
        </section>
    </div>
    <div class="col-xl-4">
        <div class="alert alert-info border-0">
            <i class="bi bi-info-circle me-1"></i>
            Nama, alamat, telepon, email, dan NPWP akan mengikuti profil ini pada invoice atau laporan terkait.
            Informasi rekening hanya dicetak pada invoice jika diisi.
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
