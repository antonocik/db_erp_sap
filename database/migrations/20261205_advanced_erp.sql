SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pembelian' AND COLUMN_NAME = 'approval_status') = 0,
    'ALTER TABLE pembelian ADD COLUMN approval_status VARCHAR(20) NOT NULL DEFAULT ''Not Required''',
    'DO 0'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'penjualan' AND COLUMN_NAME = 'approval_status') = 0,
    'ALTER TABLE penjualan ADD COLUMN approval_status VARCHAR(20) NOT NULL DEFAULT ''Not Required''',
    'DO 0'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

CREATE TABLE IF NOT EXISTS approval_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_type ENUM('pembelian', 'penjualan') NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    requested_by INT UNSIGNED NULL,
    decision_by INT UNSIGNED NULL,
    status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
    catatan VARCHAR(255) NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at DATETIME NULL,
    KEY idx_approval_status (status, requested_at),
    KEY idx_approval_entity (entity_type, entity_id),
    CONSTRAINT fk_approval_requested_by FOREIGN KEY (requested_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_approval_decision_by FOREIGN KEY (decision_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

UPDATE pembelian SET approval_status = 'Pending'
WHERE total >= 10000000 AND status IN ('Draft', 'Partially Received')
  AND approval_status = 'Not Required';
UPDATE penjualan SET approval_status = 'Pending'
WHERE total >= 10000000 AND status = 'Draft'
  AND approval_status = 'Not Required';

INSERT INTO approval_requests (entity_type, entity_id, requested_by, status, catatan)
SELECT 'pembelian', p.id, p.created_by, 'Pending', 'Persetujuan otomatis: nilai PO mencapai batas'
FROM pembelian p
LEFT JOIN approval_requests r ON r.entity_type = 'pembelian' AND r.entity_id = p.id AND r.status = 'Pending'
WHERE p.approval_status = 'Pending' AND r.id IS NULL;

INSERT INTO approval_requests (entity_type, entity_id, requested_by, status, catatan)
SELECT 'penjualan', p.id, p.created_by, 'Pending', 'Persetujuan otomatis: nilai SO mencapai batas'
FROM penjualan p
LEFT JOIN approval_requests r ON r.entity_type = 'penjualan' AND r.entity_id = p.id AND r.status = 'Pending'
WHERE p.approval_status = 'Pending' AND r.id IS NULL;

CREATE TABLE IF NOT EXISTS transaction_attachments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_type ENUM('pembelian', 'penjualan', 'pembayaran', 'retur_pembelian', 'retur_penjualan', 'stock_opname') NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name CHAR(64) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    uploaded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_attachment_entity (entity_type, entity_id),
    CONSTRAINT fk_attachment_user FOREIGN KEY (uploaded_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(20) NOT NULL,
    nama VARCHAR(100) NOT NULL,
    tipe ENUM('asset', 'liability', 'equity', 'revenue', 'expense') NOT NULL,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_account_code (kode)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS journal_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entry_no VARCHAR(40) NOT NULL,
    tanggal DATE NOT NULL,
    keterangan VARCHAR(255) NOT NULL,
    source_type VARCHAR(30) NOT NULL DEFAULT 'manual',
    source_id BIGINT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_journal_entry_no (entry_no),
    UNIQUE KEY uq_journal_entry_source (source_type, source_id),
    KEY idx_journal_entry_date (tanggal),
    CONSTRAINT fk_journal_entry_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS journal_entry_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    journal_entry_id BIGINT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    debit DECIMAL(15, 2) NOT NULL DEFAULT 0,
    credit DECIMAL(15, 2) NOT NULL DEFAULT 0,
    memo VARCHAR(255) NULL,
    KEY idx_journal_line_entry (journal_entry_id),
    KEY idx_journal_line_account (account_id),
    CONSTRAINT fk_journal_line_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_journal_line_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

INSERT INTO accounts (kode, nama, tipe) VALUES
    ('1000', 'Kas dan Bank', 'asset'),
    ('1100', 'Piutang Usaha', 'asset'),
    ('1200', 'Persediaan', 'asset'),
    ('2000', 'Utang Usaha', 'liability'),
    ('3000', 'Modal', 'equity'),
    ('4000', 'Pendapatan Penjualan', 'revenue'),
    ('4100', 'Retur Penjualan', 'revenue'),
    ('5000', 'Harga Pokok Penjualan', 'expense'),
    ('5100', 'Beban Operasional', 'expense')
ON DUPLICATE KEY UPDATE nama = VALUES(nama);

INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id)
SELECT CONCAT('LEG-', j.id), j.tanggal, j.keterangan, 'cash_journal', j.id
FROM jurnal_keuangan j
LEFT JOIN journal_entries e ON e.source_type = 'cash_journal' AND e.source_id = j.id
WHERE e.id IS NULL;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id,
       a.id,
       CASE
           WHEN j.ref_type = 'pembayaran' AND b.tipe = 'utang' THEN j.nominal
           WHEN j.ref_type = 'pembayaran' AND b.tipe = 'piutang' THEN j.nominal
           WHEN j.jenis = 'masuk' THEN j.nominal
           ELSE j.nominal
       END,
       0,
       j.keterangan
FROM jurnal_keuangan j
JOIN journal_entries e ON e.source_type = 'cash_journal' AND e.source_id = j.id
LEFT JOIN pembayaran b ON j.ref_type = 'pembayaran' AND b.id = j.ref_id
JOIN accounts a ON a.kode = CASE
    WHEN j.ref_type = 'pembayaran' AND b.tipe = 'utang' THEN '2000'
    WHEN j.ref_type = 'pembayaran' AND b.tipe = 'piutang' THEN '1000'
    WHEN j.jenis = 'masuk' THEN '1000'
    ELSE '5100'
END
LEFT JOIN journal_entry_lines existing ON existing.journal_entry_id = e.id AND existing.account_id = a.id
WHERE existing.id IS NULL;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id,
       a.id,
       0,
       j.nominal,
       j.keterangan
FROM jurnal_keuangan j
JOIN journal_entries e ON e.source_type = 'cash_journal' AND e.source_id = j.id
LEFT JOIN pembayaran b ON j.ref_type = 'pembayaran' AND b.id = j.ref_id
JOIN accounts a ON a.kode = CASE
    WHEN j.ref_type = 'pembayaran' AND b.tipe = 'piutang' THEN '1100'
    WHEN j.jenis = 'masuk' THEN '4000'
    ELSE '1000'
END
LEFT JOIN journal_entry_lines existing ON existing.journal_entry_id = e.id AND existing.account_id = a.id
WHERE existing.id IS NULL;

INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id)
SELECT CONCAT('HIST-GR-', g.id), g.tanggal, CONCAT('Penerimaan persediaan ', g.no_gr), 'goods_receipt', g.id
FROM penerimaan_barang g
LEFT JOIN journal_entries e ON e.source_type = 'goods_receipt' AND e.source_id = g.id
WHERE e.id IS NULL AND g.total > 0;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id,
       IF(a.kode = '1200', g.total, 0),
       IF(a.kode = '2000', g.total, 0),
       CONCAT('Penerimaan ', g.no_gr)
FROM penerimaan_barang g
JOIN journal_entries e ON e.source_type = 'goods_receipt' AND e.source_id = g.id
JOIN accounts a ON a.kode IN ('1200', '2000')
LEFT JOIN journal_entry_lines existing ON existing.journal_entry_id = e.id AND existing.account_id = a.id
WHERE existing.id IS NULL AND g.total > 0;

INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id)
SELECT CONCAT('HIST-SO-', p.id), COALESCE(p.delivered_at, CONCAT(p.tanggal, ' 00:00:00')),
       CONCAT('Penjualan ', COALESCE(p.invoice_no, p.no_so)), 'penjualan', p.id
FROM penjualan p
LEFT JOIN journal_entries e ON e.source_type = 'penjualan' AND e.source_id = p.id
WHERE p.status = 'Delivered' AND p.total > 0 AND e.id IS NULL;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id,
       IF(a.kode = '1100', p.total, 0),
       IF(a.kode = '4000', p.total, 0),
       CONCAT('Penjualan ', COALESCE(p.invoice_no, p.no_so))
FROM penjualan p
JOIN journal_entries e ON e.source_type = 'penjualan' AND e.source_id = p.id
JOIN accounts a ON a.kode IN ('1100', '4000')
LEFT JOIN journal_entry_lines existing ON existing.journal_entry_id = e.id AND existing.account_id = a.id
WHERE p.status = 'Delivered' AND p.total > 0 AND existing.id IS NULL;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id,
       IF(a.kode = '5000', costs.total_cost, 0),
       IF(a.kode = '1200', costs.total_cost, 0),
       CONCAT('HPP ', COALESCE(p.invoice_no, p.no_so))
FROM penjualan p
JOIN journal_entries e ON e.source_type = 'penjualan' AND e.source_id = p.id
JOIN (
    SELECT penjualan_id, SUM(qty * hpp) AS total_cost
    FROM penjualan_detail GROUP BY penjualan_id
) costs ON costs.penjualan_id = p.id
JOIN accounts a ON a.kode IN ('5000', '1200')
LEFT JOIN journal_entry_lines existing ON existing.journal_entry_id = e.id AND existing.account_id = a.id
WHERE p.status = 'Delivered' AND costs.total_cost > 0 AND existing.id IS NULL;

CREATE TABLE IF NOT EXISTS inventory_lots (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    produk_id INT UNSIGNED NOT NULL,
    gudang_id INT UNSIGNED NOT NULL,
    lot_code VARCHAR(80) NOT NULL,
    expiry_date DATE NULL,
    qty DECIMAL(15, 2) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inventory_lot (produk_id, gudang_id, lot_code),
    KEY idx_lot_expiry (expiry_date),
    CONSTRAINT fk_lot_product FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_lot_warehouse FOREIGN KEY (gudang_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS lot_movements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lot_id BIGINT UNSIGNED NOT NULL,
    ref_type VARCHAR(30) NOT NULL,
    ref_id INT UNSIGNED NULL,
    qty_in DECIMAL(15, 2) NOT NULL DEFAULT 0,
    qty_out DECIMAL(15, 2) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lot_movement_ref (ref_type, ref_id),
    CONSTRAINT fk_lot_movement_lot FOREIGN KEY (lot_id) REFERENCES inventory_lots (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_lot_movement_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

UPDATE roles
SET permissions = JSON_ARRAY_APPEND(COALESCE(permissions, JSON_ARRAY()), '$', 'finance.aging.read')
WHERE kode IN ('purchasing', 'sales')
  AND JSON_CONTAINS(COALESCE(permissions, JSON_ARRAY()), '"finance.aging.read"') = 0;

UPDATE roles
SET permissions = JSON_ARRAY_APPEND(COALESCE(permissions, JSON_ARRAY()), '$', 'transaction.attachments')
WHERE kode IN ('gudang', 'purchasing', 'sales')
  AND JSON_CONTAINS(COALESCE(permissions, JSON_ARRAY()), '"transaction.attachments"') = 0;

UPDATE roles
SET permissions = JSON_ARRAY_APPEND(COALESCE(permissions, JSON_ARRAY()), '$', 'inventory.lot.manage')
WHERE kode IN ('gudang', 'purchasing', 'sales')
  AND JSON_CONTAINS(COALESCE(permissions, JSON_ARRAY()), '"inventory.lot.manage"') = 0;

INSERT INTO schema_migrations (version)
VALUES ('20261205_advanced_erp')
ON DUPLICATE KEY UPDATE version = version;
