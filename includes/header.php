<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_login();

$page_title    = $page_title ?? 'Dashboard';
$page_subtitle = $page_subtitle ?? '';
$active        = $active ?? '';
$flash         = get_flash();
$user          = auth_user();
$initials      = name_initials($user['nama'] ?? '');
$flashIcon     = [
    'success' => 'bi-check-circle-fill',
    'danger'  => 'bi-exclamation-octagon-fill',
    'warning' => 'bi-exclamation-triangle-fill',
][$flash['type'] ?? ''] ?? 'bi-info-circle-fill';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0a1c17">
    <title><?= e($page_title) ?> &middot; <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">
</head>
<body>
<div class="app-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>

    <div class="app-main">
        <header class="topbar">
            <button class="btn btn-light btn-sm d-lg-none" id="sidebarToggle" type="button" aria-label="Buka menu">
                <i class="bi bi-list fs-5"></i>
            </button>

            <div class="topbar-title">
                <h6><?= e($page_title) ?></h6>
                <small><?= e($page_subtitle !== '' ? $page_subtitle : tanggal_id(date('Y-m-d'), true)) ?></small>
            </div>

            <div class="topbar-actions">
                <?php if (can('inventory.read')): ?>
                    <a href="kartu_stok.php" class="btn btn-light btn-sm d-none d-md-inline-flex align-items-center gap-2">
                        <i class="bi bi-box-seam"></i> Kartu Stok
                    </a>
                <?php endif; ?>

                <?php if ($user): ?>
                    <div class="dropdown">
                        <button class="topbar-user" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <div class="text-end d-none d-sm-block">
                                <strong><?= e($user['nama']) ?></strong>
                                <small><?= e($user['role']) ?></small>
                            </div>
                            <span class="avatar"><?= e($initials ?: 'U') ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li class="px-3 py-2">
                                <div class="fw-semibold"><?= e($user['nama']) ?></div>
                                <div class="small text-muted">@<?= e($user['username']) ?></div>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item" href="profil.php">
                                    <i class="bi bi-person-gear me-2"></i>Profil &amp; Keamanan
                                </a>
                            </li>
                            <?php if (can('user.manage')): ?>
                                <li>
                                    <a class="dropdown-item" href="manajemen_user.php">
                                        <i class="bi bi-people me-2"></i>Manajemen User
                                    </a>
                                </li>
                            <?php endif; ?>
                            <li>
                                <a class="dropdown-item text-danger" href="logout.php">
                                    <i class="bi bi-box-arrow-right me-2"></i>Keluar
                                </a>
                            </li>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <main class="app-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm" role="alert" data-auto-dismiss="1">
                    <i class="bi <?= e($flashIcon) ?> me-1"></i><?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            <?php endif; ?>
