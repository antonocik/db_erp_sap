START TRANSACTION;
SET collation_connection = 'utf8mb4_unicode_ci';

CREATE TEMPORARY TABLE tmp_demo_digit (
    digit TINYINT UNSIGNED NOT NULL PRIMARY KEY
) ENGINE = MEMORY;
INSERT INTO tmp_demo_digit (digit) VALUES
(0), (1), (2), (3), (4), (5), (6), (7), (8), (9);

CREATE TEMPORARY TABLE tmp_demo_seq (
    n SMALLINT UNSIGNED NOT NULL PRIMARY KEY
) ENGINE = MEMORY;
INSERT INTO tmp_demo_seq (n)
SELECT a.digit * 1000 + b.digit * 100 + c.digit * 10 + d.digit + 1
FROM tmp_demo_digit a
CROSS JOIN tmp_demo_digit b
CROSS JOIN tmp_demo_digit c
CROSS JOIN tmp_demo_digit d
WHERE a.digit * 1000 + b.digit * 100 + c.digit * 10 + d.digit < 1500;

SET @demo_warehouse_id = (
    SELECT id FROM gudang WHERE is_default = 1 AND aktif = 1 ORDER BY id LIMIT 1
);
SET @demo_admin_id = (SELECT id FROM users WHERE username = 'admin' LIMIT 1);
SET @demo_sales_id = (SELECT id FROM users WHERE username = 'sales' LIMIT 1);
SET @demo_receiving_user_id = (SELECT id FROM users WHERE username = 'gudang' LIMIT 1);

INSERT INTO produk
    (kode, barcode, nama, kategori, satuan, harga_beli, harga_jual, stok,
     stok_minimum, stok_maksimum, lokasi_rak, aktif)
SELECT CONCAT('DEMO-PRD-', LPAD(s.n, 4, '0')),
       CONCAT('DEMO-BAR-', LPAD(s.n, 8, '0')),
       CONCAT('Produk Demo ', LPAD(s.n, 4, '0')),
       'Data Demo',
       'PCS',
       20000 + MOD(s.n, 20) * 500,
       (20000 + MOD(s.n, 20) * 500) * 1.25,
       100,
       10,
       200,
       CONCAT('D-', LPAD(s.n, 4, '0')),
       1
FROM tmp_demo_seq s
LEFT JOIN produk existing ON existing.kode = CONCAT('DEMO-PRD-', LPAD(s.n, 4, '0'))
WHERE existing.id IS NULL;

INSERT INTO mitra
    (tipe, kode, nama, alamat, telepon, email, termin_hari, limit_kredit)
SELECT IF(s.n <= 750, 'supplier', 'customer'),
       IF(s.n <= 750,
          CONCAT('DEMO-SUP-', LPAD(s.n, 4, '0')),
          CONCAT('DEMO-CUS-', LPAD(s.n - 750, 4, '0'))),
       IF(s.n <= 750,
          CONCAT('Supplier Demo ', LPAD(s.n, 4, '0')),
          CONCAT('Customer Demo ', LPAD(s.n - 750, 4, '0'))),
       CONCAT('Alamat Demo ', LPAD(s.n, 4, '0')),
       CONCAT('+62-800-', LPAD(s.n, 7, '0')),
       IF(s.n <= 750,
          CONCAT('supplier', LPAD(s.n, 4, '0'), '@demo.invalid'),
          CONCAT('customer', LPAD(s.n - 750, 4, '0'), '@demo.invalid')),
       IF(s.n <= 750, 30, 14),
       IF(s.n <= 750, 0, 100000000)
FROM tmp_demo_seq s
LEFT JOIN mitra existing
    ON existing.kode = IF(s.n <= 750,
                          CONCAT('DEMO-SUP-', LPAD(s.n, 4, '0')),
                          CONCAT('DEMO-CUS-', LPAD(s.n - 750, 4, '0')))
WHERE existing.id IS NULL;

INSERT IGNORE INTO stok_gudang (gudang_id, produk_id, qty)
SELECT @demo_warehouse_id, p.id, p.stok
FROM produk p
WHERE p.kode LIKE 'DEMO-PRD-%';

INSERT INTO mutasi_stok
    (tanggal, produk_id, gudang_id, ref_type, ref_id, ref_no, keterangan,
     qty_masuk, qty_keluar, stok_akhir)
SELECT NOW(), p.id, @demo_warehouse_id, 'opening', NULL,
       CONCAT('OPEN-', p.kode), 'Saldo awal produk demo',
       p.stok, 0, p.stok
FROM produk p
WHERE p.kode LIKE 'DEMO-PRD-%'
  AND NOT EXISTS (
      SELECT 1 FROM mutasi_stok m WHERE m.ref_no = CONCAT('OPEN-', p.kode)
  );

CREATE TEMPORARY TABLE tmp_demo_po AS
SELECT s.n,
       CONCAT('PO/', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL MOD(s.n - 1, 180) DAY), '%Y%m%d'),
              '/', LPAD(1000 + s.n, 4, '0')) AS no_po,
       DATE_SUB(CURDATE(), INTERVAL MOD(s.n - 1, 180) DAY) AS tanggal,
       supplier.id AS supplier_id,
       product.id AS produk_id,
       10 AS qty,
       product.harga_beli AS harga,
       product.harga_beli * 10 AS total
FROM tmp_demo_seq s
JOIN mitra supplier ON supplier.kode = CONCAT('DEMO-SUP-', LPAD(s.n, 4, '0'))
JOIN produk product ON product.kode = CONCAT('DEMO-PRD-', LPAD(s.n, 4, '0'))
WHERE s.n <= 500;

CREATE TEMPORARY TABLE tmp_demo_po_new AS
SELECT t.*
FROM tmp_demo_po t
LEFT JOIN pembelian p ON p.no_po = t.no_po
WHERE p.id IS NULL;

INSERT INTO pembelian
    (no_po, tanggal, jatuh_tempo, supplier_id, gudang_id, status, status_bayar,
     total, total_dibayar, catatan, created_by, received_at)
SELECT t.no_po, t.tanggal, DATE_ADD(t.tanggal, INTERVAL 30 DAY),
       t.supplier_id, @demo_warehouse_id, 'Completed', 'Belum Bayar',
       t.total, 0, 'DEMO DATA 1500 - PO selesai', @demo_admin_id, t.tanggal
FROM tmp_demo_po_new t;

INSERT INTO pembelian_detail (pembelian_id, produk_id, qty, qty_diterima, harga, subtotal)
SELECT p.id, t.produk_id, t.qty, t.qty, t.harga, t.total
FROM tmp_demo_po_new t
JOIN pembelian p ON p.no_po = t.no_po;

CREATE TEMPORARY TABLE tmp_demo_gr AS
SELECT t.*, p.id AS pembelian_id,
       CONCAT('GR/', DATE_FORMAT(t.tanggal, '%Y%m%d'), '/', LPAD(1000 + t.n, 4, '0')) AS no_gr
FROM tmp_demo_po_new t
JOIN pembelian p ON p.no_po = t.no_po;

INSERT INTO penerimaan_barang (no_gr, pembelian_id, tanggal, diterima_oleh, total, catatan)
SELECT t.no_gr, t.pembelian_id, t.tanggal, @demo_receiving_user_id,
       t.total, CONCAT('Penerimaan demo ', t.no_po)
FROM tmp_demo_gr t;

INSERT INTO penerimaan_barang_detail (penerimaan_id, produk_id, qty, harga, subtotal)
SELECT gr.id, t.produk_id, t.qty, t.harga, t.total
FROM tmp_demo_gr t
JOIN penerimaan_barang gr ON gr.no_gr = t.no_gr;

UPDATE produk p
JOIN tmp_demo_po_new t ON t.produk_id = p.id
SET p.stok = p.stok + t.qty;

UPDATE stok_gudang s
JOIN tmp_demo_po_new t ON t.produk_id = s.produk_id AND s.gudang_id = @demo_warehouse_id
SET s.qty = s.qty + t.qty;

INSERT INTO mutasi_stok
    (tanggal, produk_id, gudang_id, ref_type, ref_id, ref_no, keterangan,
     qty_masuk, qty_keluar, stok_akhir)
SELECT CONCAT(t.tanggal, ' 12:00:00'), t.produk_id, @demo_warehouse_id,
       'pembelian', p.id, p.no_po, CONCAT('Penerimaan demo PO ', p.no_po),
       t.qty, 0, product.stok
FROM tmp_demo_po_new t
JOIN pembelian p ON p.no_po = t.no_po
JOIN produk product ON product.id = t.produk_id;

INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id, created_by)
SELECT CONCAT('GL/', DATE_FORMAT(t.tanggal, '%Y%m%d'), '/', LPAD(1000 + t.n, 4, '0')),
       t.tanggal, CONCAT('Penerimaan demo ', p.no_po), 'goods_receipt', gr.id, @demo_admin_id
FROM tmp_demo_gr t
JOIN pembelian p ON p.id = t.pembelian_id
JOIN penerimaan_barang gr ON gr.no_gr = t.no_gr
LEFT JOIN journal_entries existing
    ON existing.source_type = 'goods_receipt' AND existing.source_id = gr.id
WHERE existing.id IS NULL;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id,
       IF(a.kode = '1200', t.total, 0),
       IF(a.kode = '2000', t.total, 0),
       CONCAT('Penerimaan demo ', p.no_po)
FROM tmp_demo_gr t
JOIN pembelian p ON p.id = t.pembelian_id
JOIN penerimaan_barang gr ON gr.no_gr = t.no_gr
JOIN journal_entries e ON e.source_type = 'goods_receipt' AND e.source_id = gr.id
JOIN accounts a ON a.kode IN ('1200', '2000')
LEFT JOIN journal_entry_lines existing
    ON existing.journal_entry_id = e.id AND existing.account_id = a.id
WHERE existing.id IS NULL;

CREATE TEMPORARY TABLE tmp_demo_so AS
SELECT s.n,
       CONCAT('SO/', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL MOD(s.n - 1, 180) DAY), '%Y%m%d'),
              '/', LPAD(2000 + s.n, 4, '0')) AS no_so,
       CONCAT('INV/', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL MOD(s.n - 1, 180) DAY), '%Y%m%d'),
              '/', LPAD(2000 + s.n, 4, '0')) AS invoice_no,
       DATE_SUB(CURDATE(), INTERVAL MOD(s.n - 1, 180) DAY) AS tanggal,
       customer.id AS customer_id,
       product.id AS produk_id,
       5 AS qty,
       product.harga_jual AS harga,
       product.harga_beli AS hpp,
       product.harga_jual * 5 AS total
FROM tmp_demo_seq s
JOIN mitra customer ON customer.kode = CONCAT('DEMO-CUS-', LPAD(s.n, 4, '0'))
JOIN produk product ON product.kode = CONCAT('DEMO-PRD-', LPAD(s.n + 500, 4, '0'))
WHERE s.n <= 500;

CREATE TEMPORARY TABLE tmp_demo_so_new AS
SELECT t.*
FROM tmp_demo_so t
LEFT JOIN penjualan p ON p.no_so = t.no_so
WHERE p.id IS NULL;

INSERT INTO penjualan
    (no_so, invoice_no, tanggal, jatuh_tempo, customer_id, gudang_id, status,
     status_bayar, total, total_dibayar, catatan, created_by, delivered_at)
SELECT t.no_so, t.invoice_no, t.tanggal, DATE_ADD(t.tanggal, INTERVAL 14 DAY),
       t.customer_id, @demo_warehouse_id, 'Delivered', 'Belum Bayar',
       t.total, 0, 'DEMO DATA 1500 - SO terkirim', @demo_sales_id, t.tanggal
FROM tmp_demo_so_new t;

INSERT INTO penjualan_detail (penjualan_id, produk_id, qty, harga, hpp, subtotal)
SELECT p.id, t.produk_id, t.qty, t.harga, t.hpp, t.total
FROM tmp_demo_so_new t
JOIN penjualan p ON p.no_so = t.no_so;

UPDATE produk p
JOIN tmp_demo_so_new t ON t.produk_id = p.id
SET p.stok = p.stok - t.qty;

UPDATE stok_gudang s
JOIN tmp_demo_so_new t ON t.produk_id = s.produk_id AND s.gudang_id = @demo_warehouse_id
SET s.qty = s.qty - t.qty;

INSERT INTO mutasi_stok
    (tanggal, produk_id, gudang_id, ref_type, ref_id, ref_no, keterangan,
     qty_masuk, qty_keluar, stok_akhir)
SELECT CONCAT(t.tanggal, ' 12:00:00'), t.produk_id, @demo_warehouse_id,
       'penjualan', p.id, p.no_so, CONCAT('Pengiriman demo SO ', p.no_so),
       0, t.qty, product.stok
FROM tmp_demo_so_new t
JOIN penjualan p ON p.no_so = t.no_so
JOIN produk product ON product.id = t.produk_id;

INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id, created_by)
SELECT CONCAT('GL/', DATE_FORMAT(t.tanggal, '%Y%m%d'), '/', LPAD(2000 + t.n, 4, '0')),
       t.tanggal, CONCAT('Penjualan demo ', p.invoice_no), 'penjualan', p.id, @demo_sales_id
FROM tmp_demo_so_new t
JOIN penjualan p ON p.no_so = t.no_so
LEFT JOIN journal_entries existing
    ON existing.source_type = 'penjualan' AND existing.source_id = p.id
WHERE existing.id IS NULL;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id,
       CASE a.kode
           WHEN '1100' THEN t.total
           WHEN '5000' THEN t.hpp * t.qty
           ELSE 0
       END,
       CASE a.kode
           WHEN '4000' THEN t.total
           WHEN '1200' THEN t.hpp * t.qty
           ELSE 0
       END,
       CONCAT('Transaksi demo ', p.invoice_no)
FROM tmp_demo_so_new t
JOIN penjualan p ON p.no_so = t.no_so
JOIN journal_entries e ON e.source_type = 'penjualan' AND e.source_id = p.id
JOIN accounts a ON a.kode IN ('1100', '4000', '5000', '1200')
LEFT JOIN journal_entry_lines existing
    ON existing.journal_entry_id = e.id AND existing.account_id = a.id
WHERE existing.id IS NULL;

CREATE TEMPORARY TABLE tmp_demo_pay AS
SELECT 'utang' AS tipe, t.n AS seq, p.id AS document_id, p.id AS pembelian_id,
       NULL AS penjualan_id, p.total AS nominal, t.tanggal,
       CONCAT('DEMO-PAY-UTANG-', LPAD(t.n, 4, '0')) AS no_referensi,
       CONCAT('PAY/', DATE_FORMAT(t.tanggal, '%Y%m%d'), '/', LPAD(3000 + t.n, 4, '0')) AS no_pay
FROM tmp_demo_po t
JOIN pembelian p ON p.no_po = t.no_po
WHERE t.n <= 250
UNION ALL
SELECT 'piutang', t.n, p.id, NULL, p.id, p.total, t.tanggal,
       CONCAT('DEMO-PAY-PIUTANG-', LPAD(t.n, 4, '0')),
       CONCAT('PAY/', DATE_FORMAT(t.tanggal, '%Y%m%d'), '/', LPAD(3500 + t.n, 4, '0'))
FROM tmp_demo_so t
JOIN penjualan p ON p.no_so = t.no_so
WHERE t.n <= 250;

CREATE TEMPORARY TABLE tmp_demo_pay_new AS
SELECT t.*
FROM tmp_demo_pay t
LEFT JOIN pembayaran existing ON existing.no_referensi = t.no_referensi
WHERE existing.id IS NULL;

INSERT INTO pembayaran
    (tipe, penjualan_id, pembelian_id, tanggal, nominal, metode, no_referensi, catatan, created_by)
SELECT t.tipe, t.penjualan_id, t.pembelian_id, t.tanggal, t.nominal,
       'transfer', t.no_referensi, 'Pembayaran data demo 1500', @demo_admin_id
FROM tmp_demo_pay_new t;

UPDATE pembelian p
JOIN (
    SELECT pembelian_id, SUM(nominal) AS dibayar
    FROM pembayaran
    WHERE no_referensi LIKE 'DEMO-PAY-UTANG-%'
    GROUP BY pembelian_id
) paid ON paid.pembelian_id = p.id
SET p.total_dibayar = paid.dibayar,
    p.status_bayar = IF(paid.dibayar >= p.total, 'Lunas', 'Sebagian');

UPDATE penjualan p
JOIN (
    SELECT penjualan_id, SUM(nominal) AS dibayar
    FROM pembayaran
    WHERE no_referensi LIKE 'DEMO-PAY-PIUTANG-%'
    GROUP BY penjualan_id
) paid ON paid.penjualan_id = p.id
SET p.total_dibayar = paid.dibayar,
    p.status_bayar = IF(paid.dibayar >= p.total, 'Lunas', 'Sebagian');

INSERT INTO jurnal_keuangan
    (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal)
SELECT t.tanggal, 'pembayaran', payment.id, t.no_pay,
       IF(t.tipe = 'utang', CONCAT('Pembayaran demo PO ', p.no_po), CONCAT('Penerimaan demo invoice ', s.invoice_no)),
       IF(t.tipe = 'utang', 'keluar', 'masuk'), t.nominal
FROM tmp_demo_pay t
JOIN pembayaran payment ON payment.no_referensi = t.no_referensi
LEFT JOIN pembelian p ON p.id = t.pembelian_id
LEFT JOIN penjualan s ON s.id = t.penjualan_id
LEFT JOIN jurnal_keuangan existing
    ON existing.ref_type = 'pembayaran' AND existing.ref_id = payment.id
WHERE existing.id IS NULL;

INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id, created_by)
SELECT CONCAT(
           'GL/', DATE_FORMAT(t.tanggal, '%Y%m%d'), '/',
           LPAD(IF(t.tipe = 'utang', 3000 + t.seq, 3500 + t.seq), 4, '0')
       ),
       t.tanggal, CONCAT('Pembayaran demo ', t.no_referensi), 'payment', payment.id, @demo_admin_id
FROM tmp_demo_pay t
JOIN pembayaran payment ON payment.no_referensi = t.no_referensi
LEFT JOIN journal_entries existing
    ON existing.source_type = 'payment' AND existing.source_id = payment.id
WHERE existing.id IS NULL;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id,
       CASE
           WHEN t.tipe = 'piutang' AND a.kode = '1000' THEN t.nominal
           WHEN t.tipe = 'utang' AND a.kode = '2000' THEN t.nominal
           ELSE 0
       END,
       CASE
           WHEN t.tipe = 'utang' AND a.kode = '1000' THEN t.nominal
           WHEN t.tipe = 'piutang' AND a.kode = '1100' THEN t.nominal
           ELSE 0
       END,
       CONCAT('Pembayaran demo ', t.no_referensi)
FROM tmp_demo_pay t
JOIN pembayaran payment ON payment.no_referensi = t.no_referensi
JOIN journal_entries e ON e.source_type = 'payment' AND e.source_id = payment.id
JOIN accounts a ON a.kode IN ('1000', '1100', '2000')
LEFT JOIN journal_entry_lines existing
    ON existing.journal_entry_id = e.id AND existing.account_id = a.id
WHERE existing.id IS NULL
  AND ((t.tipe = 'utang' AND a.kode IN ('2000', '1000'))
       OR (t.tipe = 'piutang' AND a.kode IN ('1000', '1100')));

COMMIT;
