-- =====================================================================
--  Sistem ERP Terpadu - Migration: operational control & finance basics
--  Jalankan sekali pada database yang sudah ada.
--  Untuk instalasi baru, gunakan database/db_erp_sap.sql.
-- =====================================================================

CREATE TABLE IF NOT EXISTS schema_migrations (
    version     VARCHAR(60) NOT NULL PRIMARY KEY,
    applied_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;

ALTER TABLE produk
    ADD COLUMN kategori VARCHAR(60) NULL AFTER nama,
    ADD COLUMN barcode VARCHAR(50) NULL AFTER kode,
    ADD COLUMN stok_minimum DECIMAL(15,2) NOT NULL DEFAULT 10 AFTER stok,
    ADD COLUMN stok_maksimum DECIMAL(15,2) NULL AFTER stok_minimum,
    ADD COLUMN lokasi_rak VARCHAR(50) NULL AFTER stok_maksimum,
    ADD COLUMN aktif TINYINT(1) NOT NULL DEFAULT 1 AFTER lokasi_rak,
    ADD COLUMN deleted_at DATETIME NULL AFTER updated_at;

ALTER TABLE mitra
    ADD COLUMN termin_hari SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER npwp,
    ADD COLUMN limit_kredit DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER termin_hari,
    ADD COLUMN deleted_at DATETIME NULL AFTER updated_at;

ALTER TABLE pembelian
    MODIFY status ENUM('Draft', 'Partially Received', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Draft',
    ADD COLUMN jatuh_tempo DATE NULL AFTER tanggal,
    ADD COLUMN status_bayar ENUM('Belum Bayar', 'Sebagian', 'Lunas') NOT NULL DEFAULT 'Belum Bayar' AFTER status,
    ADD COLUMN total_dibayar DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER total,
    ADD COLUMN closed_at DATETIME NULL AFTER received_at;

ALTER TABLE pembelian_detail
    ADD COLUMN qty_diterima DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER qty;

ALTER TABLE penjualan
    ADD COLUMN jatuh_tempo DATE NULL AFTER tanggal,
    ADD COLUMN status_bayar ENUM('Belum Bayar', 'Sebagian', 'Lunas') NOT NULL DEFAULT 'Belum Bayar' AFTER status,
    ADD COLUMN total_dibayar DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER total;

ALTER TABLE mutasi_stok
    MODIFY ref_type ENUM('opening', 'pembelian', 'penjualan', 'adjustment', 'retur_pembelian', 'retur_penjualan', 'opname') NOT NULL;

ALTER TABLE jurnal_keuangan
    MODIFY ref_type ENUM('penjualan', 'pembelian', 'manual', 'pembayaran', 'retur_pembelian', 'retur_penjualan') NOT NULL;

CREATE TABLE IF NOT EXISTS document_sequences (
    prefix       VARCHAR(10) NOT NULL,
    periode      CHAR(8) NOT NULL,
    last_number  INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (prefix, periode)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS audit_log (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    username    VARCHAR(50) NULL,
    aksi        VARCHAR(40) NOT NULL,
    modul       VARCHAR(60) NOT NULL,
    tabel       VARCHAR(60) NULL,
    record_id   VARCHAR(60) NULL,
    data_lama   JSON NULL,
    data_baru   JSON NULL,
    ip_address  VARCHAR(45) NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_user (user_id, created_at),
    KEY idx_audit_modul (modul, created_at),
    KEY idx_audit_tabel (tabel, record_id)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS login_history (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    username    VARCHAR(50) NOT NULL,
    ip_address  VARCHAR(45) NULL,
    user_agent  VARCHAR(255) NULL,
    berhasil    TINYINT(1) NOT NULL DEFAULT 0,
    alasan      VARCHAR(100) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_username (username, created_at),
    KEY idx_login_ip (ip_address, created_at),
    KEY idx_login_user (user_id, created_at)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS pembayaran (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipe         ENUM('piutang', 'utang') NOT NULL,
    penjualan_id INT UNSIGNED NULL,
    pembelian_id INT UNSIGNED NULL,
    tanggal      DATE NOT NULL,
    nominal      DECIMAL(15,2) NOT NULL,
    metode       ENUM('cash', 'transfer', 'giro', 'lainnya') NOT NULL DEFAULT 'transfer',
    no_referensi VARCHAR(80) NULL,
    catatan      VARCHAR(255) NULL,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pembayaran_tanggal (tanggal),
    KEY idx_pembayaran_penjualan (penjualan_id),
    KEY idx_pembayaran_pembelian (pembelian_id),
    CONSTRAINT fk_pembayaran_penjualan FOREIGN KEY (penjualan_id) REFERENCES penjualan (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pembayaran_pembelian FOREIGN KEY (pembelian_id) REFERENCES pembelian (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pembayaran_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS retur_penjualan (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_retur     VARCHAR(40) NOT NULL,
    tanggal      DATE NOT NULL,
    penjualan_id INT UNSIGNED NOT NULL,
    customer_id  INT UNSIGNED NOT NULL,
    alasan       VARCHAR(255) NOT NULL,
    total        DECIMAL(15,2) NOT NULL DEFAULT 0,
    status       ENUM('Draft', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Draft',
    created_by   INT UNSIGNED NULL,
    completed_at DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_retur_penjualan_no (no_retur),
    KEY idx_retur_penjualan_tanggal (tanggal),
    CONSTRAINT fk_rj_penjualan FOREIGN KEY (penjualan_id) REFERENCES penjualan (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rj_customer FOREIGN KEY (customer_id) REFERENCES mitra (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rj_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS retur_penjualan_detail (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    retur_id    INT UNSIGNED NOT NULL,
    produk_id   INT UNSIGNED NOT NULL,
    qty         DECIMAL(15,2) NOT NULL,
    harga       DECIMAL(15,2) NOT NULL,
    hpp         DECIMAL(15,2) NOT NULL DEFAULT 0,
    subtotal    DECIMAL(15,2) NOT NULL,
    KEY idx_rjd_retur (retur_id),
    CONSTRAINT fk_rjd_retur FOREIGN KEY (retur_id) REFERENCES retur_penjualan (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_rjd_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS retur_pembelian (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_retur     VARCHAR(40) NOT NULL,
    tanggal      DATE NOT NULL,
    pembelian_id INT UNSIGNED NOT NULL,
    supplier_id  INT UNSIGNED NOT NULL,
    alasan       VARCHAR(255) NOT NULL,
    total        DECIMAL(15,2) NOT NULL DEFAULT 0,
    status       ENUM('Draft', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Draft',
    created_by   INT UNSIGNED NULL,
    completed_at DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_retur_pembelian_no (no_retur),
    KEY idx_retur_pembelian_tanggal (tanggal),
    CONSTRAINT fk_rb_pembelian FOREIGN KEY (pembelian_id) REFERENCES pembelian (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rb_supplier FOREIGN KEY (supplier_id) REFERENCES mitra (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rb_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS retur_pembelian_detail (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    retur_id    INT UNSIGNED NOT NULL,
    produk_id   INT UNSIGNED NOT NULL,
    qty         DECIMAL(15,2) NOT NULL,
    harga       DECIMAL(15,2) NOT NULL,
    subtotal    DECIMAL(15,2) NOT NULL,
    KEY idx_rbd_retur (retur_id),
    CONSTRAINT fk_rbd_retur FOREIGN KEY (retur_id) REFERENCES retur_pembelian (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_rbd_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS stock_opname (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_opname   VARCHAR(40) NOT NULL,
    tanggal     DATE NOT NULL,
    status      ENUM('Draft', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Draft',
    catatan     VARCHAR(255) NULL,
    created_by  INT UNSIGNED NULL,
    completed_at DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_opname_no (no_opname),
    KEY idx_opname_tanggal (tanggal),
    CONSTRAINT fk_opname_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS stock_opname_detail (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    opname_id   INT UNSIGNED NOT NULL,
    produk_id   INT UNSIGNED NOT NULL,
    stok_sistem DECIMAL(15,2) NOT NULL DEFAULT 0,
    stok_fisik  DECIMAL(15,2) NOT NULL DEFAULT 0,
    selisih     DECIMAL(15,2) NOT NULL DEFAULT 0,
    harga_beli  DECIMAL(15,2) NOT NULL DEFAULT 0,
    keterangan  VARCHAR(255) NULL,
    KEY idx_opname_detail_opname (opname_id),
    CONSTRAINT fk_opname_detail_opname FOREIGN KEY (opname_id) REFERENCES stock_opname (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_opname_detail_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

INSERT INTO schema_migrations (version)
VALUES ('20261203_operational_control')
ON DUPLICATE KEY UPDATE version = version;
