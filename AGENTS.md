# AGENTS.md — db_erp_sap

## Project
Native PHP 8.0+ / PDO / MySQL ERP for inventory: master produk, mitra, PO, SO, kartu stok,
jurnal kas, laba rugi, user management. Bootstrap 5 + DataTables via CDN. No Composer/npm.

## Local setup
```bash
# DB (defaults root / no password, override via DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS)
mysql -u root < database/db_erp_sap.sql

# Run
php -S 0.0.0.0:8000
# open http://localhost:8000/login.php  (admin / admin123)
```

## Conventions
- Every page starts with `require_once __DIR__ . '/config/config.php'; require_login();`
  (admin-only pages also call `require_role('Admin')`).
- Layout: set `$page_title`, `$active`, then `require __DIR__ . '/includes/header.php'`;
  close with `require __DIR__ . '/includes/footer.php'`. Page JS is assigned to `$page_scripts`
  as a nowdoc before footer.
- Output escaping: `e()`. Money: `rupiah()`. Qty: `format_qty()`. Dates: `tanggal_id()`.
- Forms: include `csrf_field()`; every POST handler calls `verify_csrf()`.
- Feedback uses `set_flash()` + redirect (PRG pattern).
- Database work uses PDO prepared statements; multi-step writes use
  `beginTransaction()` / `commit()` / `rollBack()` and `SELECT ... FOR UPDATE`.

## Data model invariants
- `produk.stok` is the current balance; every change also inserts `mutasi_stok`
  with the resulting `stok_akhir`. Never update stock without a ledger row.
- PO Draft -> Completed on goods receipt: increases stock, writes ledger (`ref_type='pembelian'`),
  posts `jurnal_keuangan` (jenis `keluar`). Completed POs are immutable.
- SO Draft -> Delivered on delivery: validates stock with row locks, decreases stock, writes ledger
  (`ref_type='penjualan'`), sets `invoice_no`, posts journal (`masuk`). Insufficient stock aborts.
- `penjualan_detail.hpp` is the cost snapshot at delivery (used by laba rugi).
- Document numbers: `PO/YYYYMMDD/0001`, `SO/YYYYMMDD/0001`, `INV/YYYYMMDD/0001`
  via `generate_document_no()` (whitelisted table/column).
- `jurnal_keuangan` has UNIQUE `(ref_type, ref_id)`; manual entries use `ref_id NULL`.

## Access matrix (enforced server-side)
- Admin: everything.
- Staff Gudang: receive PO, deliver SO, read masters/ledger.
- Staff Purchasing: manage produk/mitra, create PO.
- Staff Sales: manage mitra, create SO, deliver SO.

## Gotchas
- `APP_DEBUG` in `config/config.php` controls whether DB error details are shown; default false.
- Login is split: `login.php` renders the form, `proses_login.php` verifies POST + password_verify.
  Sessions expire after `SESSION_IDLE_TIMEOUT` (30 minutes) and failed logins are throttled.
- `STOK_MINIMUM` (default 10) drives low-stock warnings on dashboard and produk.
- Do not use `mb_*` functions (mbstring may be disabled); `name_initials()` is ASCII-safe.
- `config/database.php` reads env vars for credentials; defaults match XAMPP/Laragon.
- Pages use relative links; app can live in any subdirectory.
- Print layouts: `cetak_invoice.php` is standalone; reports use `@media print` in `assets/css/style.css`.
- Test data comes from `database/db_erp_sap.sql`; re-import to reset. Seed dates are relative to
  CURDATE()/NOW(), so dashboard and current-month reports always have data after import.
