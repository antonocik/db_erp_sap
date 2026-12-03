# AGENTS.md — db_erp_sap

## Project
Display name: **Sistem ERP Terpadu**. Folder, database, and repository names remain `db_erp_sap`.

Native PHP 8.0+ / PDO / MySQL ERP for inventory: master produk, mitra, PO (partial receipt),
SO, pembayaran, retur, stock opname, kartu stok, jurnal kas, laba rugi, audit log, user/role
management. Bootstrap 5 + DataTables via CDN. No Composer/npm.

## Local setup
```bash
# DB (defaults root / no password, override via DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS)
mysql -u root < database/db_erp_sap.sql

# Run
php -S 0.0.0.0:8000
# open http://localhost:8000/login.php  (admin / admin123)

# Docker (app + MySQL, schema auto-imported)
docker compose up --build   # http://localhost:8080

# Tests
DB_USER=erp DB_PASS=erp123 php tests/run.php
BASE_URL=http://127.0.0.1:12000 bash tests/http_smoke.sh
```

## Conventions
- Every page starts with `require_once __DIR__ . '/config/config.php'; require_login();`
  then `require_permission('<perm>')` where relevant. Admin bypasses all permission checks.
- Permission catalog lives in `permission_catalog()`; role permissions are JSON in `roles.permissions`.
- Layout: set `$page_title`, `$active`, then `require __DIR__ . '/includes/header.php'`;
  close with `require __DIR__ . '/includes/footer.php'`. Page JS is assigned to `$page_scripts`
  as a nowdoc before footer.
- Output escaping: `e()`. Money: `rupiah()`. Qty: `format_qty()`. Dates: `tanggal_id()`.
- Forms: include `csrf_field()`; every POST handler calls `verify_csrf()`.
- Feedback uses `set_flash()` + redirect (PRG pattern).
- Database work uses PDO prepared statements; multi-step writes use
  `beginTransaction()` / `commit()` / `rollBack()` and `SELECT ... FOR UPDATE`.
- Password changes and policy checks use `password_policy_errors()`; profile self-service is
  `profil.php`. `require_login()` redirects users with `users.must_change_password = 1` to
  `profil.php?force=1` except for profil/logout/login.
- Security headers/CSP are emitted by `config/config.php`; keep new external asset origins in
  the CSP allowlist.

## Data model invariants
- `produk.stok` is the current balance; every change also inserts `mutasi_stok`
  with the resulting `stok_akhir`. Never update stock without a ledger row.
- PO Draft -> Partially Received -> Completed on goods receipt: each receipt increases stock,
  writes ledger (`ref_type='pembelian'`), posts journal (`keluar`). Completed/Closed POs are immutable.
- `pembayaran` recalculates `total_dibayar` + `status_bayar` and posts journal for each payment.
- SO Draft -> Delivered on delivery: validates stock with row locks, decreases stock, writes ledger
  (`ref_type='penjualan'`), sets `invoice_no`, posts journal (`masuk`). Insufficient stock aborts.
- `penjualan_detail.hpp` is the cost snapshot at delivery (used by laba rugi).
- FIFO costing lives in `config/fifo.php`: every stock-in adds a `stok_layer` row; every stock-out
  calls `fifo_consume()` inside the same transaction and writes the resulting unit cost to `hpp`.
  `SUM(stok_layer.qty_sisa)` must equal `produk.stok`; use `laporan_persediaan.php` to audit it.
- PPN settings live in `pengaturan` (`ppn_aktif`, `ppn_tarif`, `ppn_dpp_faktor`). Documents store
  `dpp`, `ppn_tarif`, `ppn_nominal`; `total` is gross. Retur PPN is prorated from the source document.
- Line discounts live in `pembelian_detail` / `penjualan_detail` (`diskon_persen`,
  `diskon_nominal`). `harga` and `subtotal` are stored net after discount so FIFO, returns,
  invoices, and margin reports use the same value without special cases.
- Reports: `laporan_persediaan.php` (FIFO valuation, turnover, slow moving),
  `laporan_penjualan.php` (margin per product/customer), `laporan_aging.php` (AR/AP buckets),
  `laporan_ppn.php` (VAT recap), `laporan_labarugi.php` (gross/net P&L). All support CSV export.
- Retur and opname adjust stock + ledger + journal + FIFO layers in one transaction.
- Document numbers: `PO/`, `SO/`, `INV/`, `GR/`, `PAY/`, `RJ/`, `RB/`, `OPN/` + `YYYYMMDD/0001`
  via `generate_document_no()`; it retries until unique against the destination table.
- `audit_log` records auth + data changes; never put password hashes in audit payloads.
- `jurnal_keuangan` has UNIQUE `(ref_type, ref_id)`; manual entries use `ref_id NULL`.

## Access matrix (enforced server-side)
- Admin: everything (including finance/user/audit).
- Staff Gudang: inventory read/receive/opname, sales read/deliver, purchasing read.
- Staff Purchasing: manage produk/mitra, PO create/receive/return, supplier payment, inventory read.
- Staff Sales: manage mitra, SO create/deliver/return, customer payment, inventory read.
- Override role permissions via Manajemen User -> Hak Akses Role (Admin).

## Gotchas
- `APP_DEBUG` in `config/config.php` controls whether DB error details are shown; default false.
- Login is split: `login.php` renders the form, `proses_login.php` verifies POST + password_verify.
  Sessions expire after `SESSION_IDLE_TIMEOUT` (30 minutes) and failed logins are throttled.
- Low-stock warnings use each product's `stok_minimum` (fallback `STOK_MINIMUM`).
- Do not use `mb_*` functions (mbstring may be disabled); `name_initials()` is ASCII-safe.
- `config/database.php` reads env vars for credentials; defaults match XAMPP/Laragon.
- Pages use relative links; app can live in any subdirectory.
- Print layouts: `cetak_invoice.php` and `cetak_dokumen.php` (PO/SO) share
  `assets/css/print-document.css`; reports use `@media print` in `assets/css/style.css`.
- FIFO/PPN screens: `laporan_persediaan.php` (layer audit + valuation), `laporan_ppn.php`
  (input/output VAT recap), and `pengaturan.php` (admin-only PPN rate and DPP factor).
- Test data comes from `database/db_erp_sap.sql`; re-import to reset. Seed dates are relative to
  CURDATE()/NOW(), so dashboard and current-month reports always have data after import.
- Existing installs run `php database/migrate.php`; new installs just import the SQL file.
  The runner strips `--`/`/* */` comments before splitting statements.
- Local DB in this environment: `DB_USER=erp DB_PASS=erp123` for CLI commands.
- Tests: `DB_USER=erp DB_PASS=erp123 php tests/run.php`; HTTP smoke:
  `BASE_URL=http://127.0.0.1:12000 bash tests/http_smoke.sh`.
- Backup: `DB_USER=erp DB_PASS=erp123 php database/backup.php` (defaults to `storage/backups`,
  14-file retention); restore with `php database/restore.php --file=... --yes` after verification.
- CI: `.github/workflows/ci.yml` runs lint, schema import, integration tests, backup smoke,
  and HTTP smoke tests on PHP 8.4 + MySQL 8.
