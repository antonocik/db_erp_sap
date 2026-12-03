        </main>

        <footer class="app-footer">
            <span>&copy; <?= date('Y') ?> <?= APP_NAME ?> &middot; <?= APP_SUBTITLE ?> v<?= APP_VERSION ?></span>
            <span>Dibangun dengan PHP Native, PDO &amp; Bootstrap 5</span>
        </footer>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="assets/js/app.js"></script>
<?php if (!empty($page_scripts)): ?>
<script>
<?= $page_scripts ?>
</script>
<?php endif; ?>
</body>
</html>
