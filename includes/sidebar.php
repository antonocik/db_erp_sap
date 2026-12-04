<?php

declare(strict_types=1);

$active = $active ?? '';
$user   = $user ?? auth_user();
$role   = (string) ($user['role'] ?? '');

$menu = [
    'Utama' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-grid-1x2', 'href' => 'index.php'],
    ],
    'Master Data' => [
        ['key' => 'produk', 'label' => 'Master Produk', 'icon' => 'bi-box-seam', 'href' => 'produk.php'],
        ['key' => 'mitra', 'label' => 'Supplier & Customer', 'icon' => 'bi-people', 'href' => 'mitra.php'],
    ],
    'Purchasing' => [
        ['key' => 'pembelian', 'label' => 'Purchase Order (PO)', 'icon' => 'bi-cart-plus', 'href' => 'pembelian.php', 'perm' => 'purchasing.read'],
        ['key' => 'retur_pembelian', 'label' => 'Retur Pembelian', 'icon' => 'bi-arrow-return-left', 'href' => 'retur.php?tipe=pembelian', 'perm' => 'purchasing.return'],
    ],
    'Inventory' => [
        ['key' => 'kartu_stok', 'label' => 'Kartu Stok', 'icon' => 'bi-journal-text', 'href' => 'kartu_stok.php', 'perm' => 'inventory.read'],
        ['key' => 'stock_opname', 'label' => 'Stock Opname', 'icon' => 'bi-clipboard-check', 'href' => 'stock_opname.php', 'perm' => 'inventory.opname'],
        ['key' => 'saran_pengadaan', 'label' => 'Saran Pengadaan', 'icon' => 'bi-graph-up-arrow', 'href' => 'saran_pengadaan.php', 'perm' => 'purchasing.read'],
        ['key' => 'batch', 'label' => 'Batch & Kedaluwarsa', 'icon' => 'bi-upc-scan', 'href' => 'batch.php', 'perm' => 'inventory.lot.manage'],
        ['key' => 'barcode', 'label' => 'Pencarian Barcode', 'icon' => 'bi-upc-scan', 'href' => 'barcode.php', 'perm' => 'inventory.read'],
        ['key' => 'transfer_stok', 'label' => 'Transfer Antar Gudang', 'icon' => 'bi-arrow-left-right', 'href' => 'transfer_stok.php', 'perm' => 'inventory.transfer'],
        ['key' => 'gudang', 'label' => 'Kelola Gudang', 'icon' => 'bi-building', 'href' => 'gudang.php', 'perm' => 'inventory.warehouse.manage'],
    ],
    'Sales' => [
        ['key' => 'penjualan', 'label' => 'Sales Order (SO)', 'icon' => 'bi-receipt', 'href' => 'penjualan.php', 'perm' => 'sales.read'],
        ['key' => 'retur_penjualan', 'label' => 'Retur Penjualan', 'icon' => 'bi-arrow-return-left', 'href' => 'retur.php?tipe=penjualan', 'perm' => 'sales.return'],
    ],
    'Keuangan' => [
        ['key' => 'pembayaran_piutang', 'label' => 'Pembayaran Piutang', 'icon' => 'bi-cash-coin', 'href' => 'pembayaran.php?tipe=piutang', 'perm' => 'finance.payment.customer'],
        ['key' => 'pembayaran_utang', 'label' => 'Pembayaran Utang', 'icon' => 'bi-wallet2', 'href' => 'pembayaran.php?tipe=utang', 'perm' => 'finance.payment.supplier'],
        ['key' => 'aging', 'label' => 'Aging Piutang & Utang', 'icon' => 'bi-alarm', 'href' => 'aging.php', 'perm' => 'finance.aging.read'],
        ['key' => 'jurnal', 'label' => 'Jurnal Keuangan', 'icon' => 'bi-cash-stack', 'href' => 'jurnal_keuangan.php', 'roles' => ['Admin']],
        ['key' => 'laba_rugi', 'label' => 'Laporan Laba Rugi', 'icon' => 'bi-graph-up-arrow', 'href' => 'laporan_labarugi.php', 'roles' => ['Admin']],
        ['key' => 'buku_besar', 'label' => 'Buku Besar', 'icon' => 'bi-journal-bookmark', 'href' => 'buku_besar.php', 'perm' => 'finance.accounting.manage'],
    ],
    'Administrasi' => [
        ['key' => 'users', 'label' => 'Manajemen User', 'icon' => 'bi-person-gear', 'href' => 'manajemen_user.php', 'roles' => ['Admin']],
        ['key' => 'company_settings', 'label' => 'Profil Perusahaan', 'icon' => 'bi-building-gear', 'href' => 'pengaturan_perusahaan.php', 'roles' => ['Admin']],
        ['key' => 'audit_log', 'label' => 'Audit Log', 'icon' => 'bi-shield-check', 'href' => 'audit_log.php', 'roles' => ['Admin']],
        ['key' => 'persetujuan', 'label' => 'Persetujuan Dokumen', 'icon' => 'bi-check2-square', 'href' => 'persetujuan.php', 'roles' => ['Admin']],
        ['key' => 'lampiran', 'label' => 'Lampiran Transaksi', 'icon' => 'bi-paperclip', 'href' => 'lampiran.php', 'perm' => 'transaction.attachments'],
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
                if (isset($item['roles']) && !in_array($role, $item['roles'], true)) {
                    return false;
                }
                if (isset($item['perm']) && !can($item['perm'])) {
                    return false;
                }
                return true;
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
        <?= user_avatar_markup($user) ?>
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
