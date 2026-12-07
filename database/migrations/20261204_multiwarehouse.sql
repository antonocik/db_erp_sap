CREATE TABLE IF NOT EXISTS gudang (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(30) NOT NULL,
    nama VARCHAR(100) NOT NULL,
    alamat VARCHAR(255) NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gudang_kode (kode)
) ENGINE = InnoDB;

INSERT INTO gudang (id, kode, nama, is_default, aktif)
VALUES (1, 'GUD-UTAMA', 'Gudang Utama', 1, 1)
ON DUPLICATE KEY UPDATE kode = VALUES(kode);

CREATE TABLE IF NOT EXISTS stok_gudang (
    gudang_id INT UNSIGNED NOT NULL,
    produk_id INT UNSIGNED NOT NULL,
    qty DECIMAL(15, 2) NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (gudang_id, produk_id),
    KEY idx_stok_gudang_produk (produk_id),
    CONSTRAINT fk_stok_gudang_gudang FOREIGN KEY (gudang_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_stok_gudang_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

INSERT IGNORE INTO stok_gudang (gudang_id, produk_id, qty)
SELECT 1, id, stok FROM produk;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pembelian' AND COLUMN_NAME = 'gudang_id') = 0,
    'ALTER TABLE pembelian ADD COLUMN gudang_id INT UNSIGNED NOT NULL DEFAULT 1',
    'DO 0'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'penjualan' AND COLUMN_NAME = 'gudang_id') = 0,
    'ALTER TABLE penjualan ADD COLUMN gudang_id INT UNSIGNED NOT NULL DEFAULT 1',
    'DO 0'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_opname' AND COLUMN_NAME = 'gudang_id') = 0,
    'ALTER TABLE stock_opname ADD COLUMN gudang_id INT UNSIGNED NOT NULL DEFAULT 1',
    'DO 0'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_stok' AND COLUMN_NAME = 'gudang_id') = 0,
    'ALTER TABLE mutasi_stok ADD COLUMN gudang_id INT UNSIGNED NOT NULL DEFAULT 1',
    'DO 0'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mutasi_stok' AND COLUMN_NAME = 'ref_type') NOT LIKE '%transfer%',
    'ALTER TABLE mutasi_stok MODIFY ref_type ENUM(''opening'', ''pembelian'', ''penjualan'', ''adjustment'', ''retur_pembelian'', ''retur_penjualan'', ''opname'', ''transfer'') NOT NULL',
    'DO 0'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

CREATE TABLE IF NOT EXISTS transfer_stok (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_transfer VARCHAR(40) NOT NULL,
    tanggal DATE NOT NULL,
    gudang_asal_id INT UNSIGNED NOT NULL,
    gudang_tujuan_id INT UNSIGNED NOT NULL,
    catatan VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_transfer_stok_no (no_transfer),
    KEY idx_transfer_tanggal (tanggal),
    CONSTRAINT fk_transfer_asal FOREIGN KEY (gudang_asal_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transfer_tujuan FOREIGN KEY (gudang_tujuan_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transfer_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS transfer_stok_detail (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transfer_id INT UNSIGNED NOT NULL,
    produk_id INT UNSIGNED NOT NULL,
    qty DECIMAL(15, 2) NOT NULL,
    KEY idx_transfer_detail_transfer (transfer_id),
    CONSTRAINT fk_transfer_detail_transfer FOREIGN KEY (transfer_id) REFERENCES transfer_stok (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_transfer_detail_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

UPDATE roles
SET permissions = JSON_ARRAY_APPEND(permissions, '$', 'inventory.transfer')
WHERE kode IN ('gudang', 'purchasing')
  AND JSON_CONTAINS(permissions, '"inventory.transfer"') = 0;

INSERT INTO schema_migrations (version)
VALUES ('20261204_multiwarehouse')
ON DUPLICATE KEY UPDATE version = version;
