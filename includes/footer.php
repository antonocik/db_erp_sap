        </main>

        <footer class="app-footer">
            <span>&copy; <?= date('Y') ?> <?= e(company_profile()['nama_perusahaan']) ?> &middot; <?= APP_NAME ?></span>
            <span><?= APP_SUBTITLE ?> &middot; v<?= APP_VERSION ?></span>
        </footer>
    </div>

    <nav class="mobile-dock" aria-label="Navigasi cepat">
        <a class="mobile-dock-link <?= $active === 'dashboard' ? 'active' : '' ?>"
           href="index.php" <?= $active === 'dashboard' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-grid-1x2"></i><span>Ringkasan</span>
        </a>
        <a class="mobile-dock-link <?= $active === 'produk' ? 'active' : '' ?>"
           href="produk.php" <?= $active === 'produk' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-box-seam"></i><span>Produk</span>
        </a>
        <?php if (can('purchasing.read')): ?>
            <a class="mobile-dock-link <?= $active === 'pembelian' ? 'active' : '' ?>"
               href="pembelian.php" <?= $active === 'pembelian' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-cart-plus"></i><span>Pembelian</span>
            </a>
        <?php endif; ?>
        <?php if (can('sales.read')): ?>
            <a class="mobile-dock-link <?= $active === 'penjualan' ? 'active' : '' ?>"
               href="penjualan.php" <?= $active === 'penjualan' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-receipt"></i><span>Penjualan</span>
            </a>
        <?php endif; ?>
        <button class="mobile-dock-link" data-sidebar-toggle type="button"
                aria-label="Buka semua menu" aria-controls="sidebar" aria-expanded="false">
            <i class="bi bi-three-dots"></i><span>Menu</span>
        </button>
    </nav>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<?php if (!empty($page_chart)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<?php endif; ?>
<script src="assets/js/app.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
<?php if (!empty($page_scripts)): ?>
<script>
<?= $page_scripts ?>
</script>
<?php endif; ?>
</body>
</html>
