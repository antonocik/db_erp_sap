<?php

declare(strict_types=1);

$active = $active ?? '';
$user   = $user ?? auth_user();
$role   = (string) ($user['role'] ?? '');

$initials = name_initials($user['nama'] ?? '');

$menu = [
    'Utama' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-grid-1x2', 'href' => 'index.php'],
    ],
    'Master Data' => [
        ['key' => 'produk', 'label' => 'Master Produk', 'icon' => 'bi-box-seam', 'href' => 'produk.php'],
        ['key' => 'mitra', 'label' => 'Supplier & Customer', 'icon' => 'bi-people', 'href' => 'mitra.php'],
    ],
    'Purchasing' => [
        ['key' => 'pembelian', 'label' => 'Purchase Order (PO)', 'icon' => 'bi-cart-plus', 'href' => 'pembelian.php'],
    ],
    'Inventory' => [
        ['key' => 'kartu_stok', 'label' => 'Kartu Stok', 'icon' => 'bi-journal-text', 'href' => 'kartu_stok.php'],
    ],
    'Sales' => [
        ['key' => 'penjualan', 'label' => 'Sales Order (SO)', 'icon' => 'bi-receipt', 'href' => 'penjualan.php'],
    ],
    'Laporan' => [
        ['key' => 'jurnal', 'label' => 'Jurnal Keuangan', 'icon' => 'bi-cash-stack', 'href' => 'jurnal_keuangan.php', 'roles' => ['Admin']],
        ['key' => 'laba_rugi', 'label' => 'Laporan Laba Rugi', 'icon' => 'bi-graph-up-arrow', 'href' => 'laporan_labarugi.php', 'roles' => ['Admin']],
    ],
    'Administrasi' => [
        ['key' => 'users', 'label' => 'Manajemen User', 'icon' => 'bi-person-gear', 'href' => 'manajemen_user.php', 'roles' => ['Admin']],
    ],
];
?>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <div class="brand-mark"><i class="bi bi-boxes"></i></div>
        <div class="brand-text">
            <strong><?= APP_NAME ?></strong>
            <small>ERP Persediaan</small>
        </div>
        <span class="brand-version">v<?= e(APP_VERSION) ?></span>
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($menu as $group => $items): ?>
            <?php
            $visible = array_values(array_filter($items, static function (array $item) use ($role): bool {
                return !isset($item['roles']) || in_array($role, $item['roles'], true);
            }));
            ?>
            <?php if ($visible): ?>
                <div class="sidebar-group"><?= e($group) ?></div>
                <?php foreach ($visible as $item): ?>
                    <a class="sidebar-link <?= $active === $item['key'] ? 'active' : '' ?>"
                       href="<?= e($item['href']) ?>"
                       title="<?= e($item['label']) ?>"
                       <?= $active === $item['key'] ? 'aria-current="page"' : '' ?>>
                        <i class="bi <?= e($item['icon']) ?>"></i>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-user">
        <span class="avatar"><?= e($initials ?: 'U') ?></span>
        <div class="meta">
            <strong><?= e($user['nama'] ?? 'Pengguna') ?></strong>
            <span><?= e($role) ?></span>
        </div>
        <a href="logout.php" class="logout" title="Keluar" aria-label="Keluar">
            <i class="bi bi-box-arrow-right"></i>
        </a>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
