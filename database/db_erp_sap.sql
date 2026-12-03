-- =====================================================================
--  db_erp_sap - Skema Database ERP Persediaan
--  MySQL / MariaDB  (kompatibel XAMPP & Laragon)
--  Import melalui phpMyAdmin atau:  mysql -u root -p < db_erp_sap.sql
-- =====================================================================

CREATE DATABASE IF NOT EXISTS db_erp_sap
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE db_erp_sap;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS schema_migrations;
DROP TABLE IF EXISTS pengaturan;
DROP TABLE IF EXISTS stok_layer;
DROP TABLE IF EXISTS stock_opname_detail;
DROP TABLE IF EXISTS stock_opname;
DROP TABLE IF EXISTS retur_pembelian_detail;
DROP TABLE IF EXISTS retur_pembelian;
DROP TABLE IF EXISTS retur_penjualan_detail;
DROP TABLE IF EXISTS retur_penjualan;
DROP TABLE IF EXISTS pembayaran;
DROP TABLE IF EXISTS login_history;
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS document_sequences;
DROP TABLE IF EXISTS jurnal_keuangan;
DROP TABLE IF EXISTS mutasi_stok;
DROP TABLE IF EXISTS penjualan_detail;
DROP TABLE IF EXISTS penjualan;
DROP TABLE IF EXISTS penerimaan_barang_detail;
DROP TABLE IF EXISTS penerimaan_barang;
DROP TABLE IF EXISTS pembelian_detail;
DROP TABLE IF EXISTS pembelian;
DROP TABLE IF EXISTS produk;
DROP TABLE IF EXISTS mitra;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS roles;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. Role / hak akses
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    id          TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode        VARCHAR(30)  NOT NULL,
    nama        VARCHAR(50)  NOT NULL,
    deskripsi   VARCHAR(255) NULL,
    permissions JSON NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_roles_kode (kode),
    UNIQUE KEY uq_roles_nama (nama)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 2. Pengguna
--    role_id adalah sumber data utama (FK ke roles). Kolom `role`
--    diisi otomatis oleh trigger dari role_id agar kode lama yang
--    membaca users.role tetap kompatibel tanpa duplikasi data manual.
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id       TINYINT UNSIGNED NOT NULL,
    role          VARCHAR(30) NOT NULL DEFAULT 'Unknown',
    nama          VARCHAR(100) NOT NULL,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    password_changed_at  DATETIME NULL,
    aktif         TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username),
    KEY idx_users_role (role_id),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

DROP TRIGGER IF EXISTS trg_users_role_bi;
DROP TRIGGER IF EXISTS trg_users_role_bu;

CREATE TRIGGER trg_users_role_bi BEFORE INSERT ON users
FOR EACH ROW
SET NEW.role = CASE NEW.role_id
    WHEN 1 THEN 'Admin'
    WHEN 2 THEN 'Staff Gudang'
    WHEN 3 THEN 'Staff Purchasing'
    WHEN 4 THEN 'Staff Sales'
    ELSE 'Unknown'
END;

CREATE TRIGGER trg_users_role_bu BEFORE UPDATE ON users
FOR EACH ROW
SET NEW.role = CASE NEW.role_id
    WHEN 1 THEN 'Admin'
    WHEN 2 THEN 'Staff Gudang'
    WHEN 3 THEN 'Staff Purchasing'
    WHEN 4 THEN 'Staff Sales'
    ELSE 'Unknown'
END;

-- ---------------------------------------------------------------------
-- 3. Master produk / material
-- ---------------------------------------------------------------------
CREATE TABLE produk (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode          VARCHAR(30)  NOT NULL,
    barcode       VARCHAR(50) NULL,
    nama          VARCHAR(150) NOT NULL,
    kategori      VARCHAR(60) NULL,
    satuan        ENUM('PCS', 'KG', 'BOX') NOT NULL DEFAULT 'PCS',
    harga_beli    DECIMAL(15, 2) NOT NULL DEFAULT 0,
    harga_jual    DECIMAL(15, 2) NOT NULL DEFAULT 0,
    stok          DECIMAL(15, 2) NOT NULL DEFAULT 0,
    stok_minimum  DECIMAL(15, 2) NOT NULL DEFAULT 10,
    stok_maksimum DECIMAL(15, 2) NULL,
    lokasi_rak    VARCHAR(50) NULL,
    aktif         TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at    DATETIME NULL,
    UNIQUE KEY uq_produk_kode (kode),
    KEY idx_produk_nama (nama),
    KEY idx_produk_barcode (barcode),
    KEY idx_produk_kategori (kategori)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 4. Master mitra (supplier & customer dalam satu tabel)
-- ---------------------------------------------------------------------
CREATE TABLE mitra (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipe         ENUM('supplier', 'customer') NOT NULL,
    kode         VARCHAR(30)  NOT NULL,
    nama         VARCHAR(150) NOT NULL,
    alamat       TEXT NULL,
    telepon      VARCHAR(30) NULL,
    email        VARCHAR(100) NULL,
    npwp         VARCHAR(30) NULL,
    termin_hari  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    limit_kredit DECIMAL(15, 2) NOT NULL DEFAULT 0,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at   DATETIME NULL,
    UNIQUE KEY uq_mitra_kode (kode),
    KEY idx_mitra_tipe (tipe)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 5. Transaksi pembelian (Purchase Order)
-- ---------------------------------------------------------------------
CREATE TABLE pembelian (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_po        VARCHAR(40) NOT NULL,
    tanggal      DATE NOT NULL,
    jatuh_tempo  DATE NULL,
    supplier_id  INT UNSIGNED NOT NULL,
    status       ENUM('Draft', 'Partially Received', 'Completed', 'Cancelled', 'Closed') NOT NULL DEFAULT 'Draft',
    status_bayar ENUM('Belum Bayar', 'Sebagian', 'Lunas') NOT NULL DEFAULT 'Belum Bayar',
    total        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    dpp          DECIMAL(15, 2) NOT NULL DEFAULT 0,
    ppn_tarif    DECIMAL(5, 2) NOT NULL DEFAULT 0,
    ppn_nominal  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    no_faktur_pajak VARCHAR(40) NULL,
    tanggal_faktur  DATE NULL,
    total_dibayar DECIMAL(15, 2) NOT NULL DEFAULT 0,
    catatan      TEXT NULL,
    created_by   INT UNSIGNED NULL,
    received_at  DATETIME NULL,
    closed_at    DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pembelian_no (no_po),
    KEY idx_pembelian_tanggal (tanggal),
    KEY idx_pembelian_status (status),
    KEY idx_pembelian_bayar (status_bayar),
    CONSTRAINT fk_pembelian_supplier FOREIGN KEY (supplier_id) REFERENCES mitra (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pembelian_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE pembelian_detail (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pembelian_id INT UNSIGNED NOT NULL,
    produk_id    INT UNSIGNED NOT NULL,
    qty          DECIMAL(15, 2) NOT NULL,
    qty_diterima DECIMAL(15, 2) NOT NULL DEFAULT 0,
    harga        DECIMAL(15, 2) NOT NULL,
    diskon_persen  DECIMAL(5, 2) NOT NULL DEFAULT 0,
    diskon_nominal DECIMAL(15, 2) NOT NULL DEFAULT 0,
    subtotal     DECIMAL(15, 2) NOT NULL,
    CONSTRAINT fk_pd_pembelian FOREIGN KEY (pembelian_id) REFERENCES pembelian (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_pd_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 6. Penerimaan barang / Goods Receipt
--    Satu PO dapat memiliki satu atau lebih dokumen penerimaan.
-- ---------------------------------------------------------------------
CREATE TABLE penerimaan_barang (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_gr        VARCHAR(40) NOT NULL,
    pembelian_id INT UNSIGNED NOT NULL,
    tanggal      DATE NOT NULL,
    diterima_oleh INT UNSIGNED NULL,
    total        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    catatan      TEXT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gr_no (no_gr),
    KEY idx_gr_pembelian (pembelian_id),
    KEY idx_gr_tanggal (tanggal),
    CONSTRAINT fk_gr_pembelian FOREIGN KEY (pembelian_id) REFERENCES pembelian (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_gr_user FOREIGN KEY (diterima_oleh) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE penerimaan_barang_detail (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    penerimaan_id INT UNSIGNED NOT NULL,
    produk_id     INT UNSIGNED NOT NULL,
    qty           DECIMAL(15, 2) NOT NULL,
    harga         DECIMAL(15, 2) NOT NULL,
    subtotal      DECIMAL(15, 2) NOT NULL,
    KEY idx_grd_penerimaan (penerimaan_id),
    KEY idx_grd_produk (produk_id),
    CONSTRAINT fk_grd_penerimaan FOREIGN KEY (penerimaan_id) REFERENCES penerimaan_barang (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_grd_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 7. Transaksi penjualan (Sales Order)
-- ---------------------------------------------------------------------
CREATE TABLE penjualan (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_so        VARCHAR(40) NOT NULL,
    invoice_no   VARCHAR(40) NULL,
    tanggal      DATE NOT NULL,
    jatuh_tempo  DATE NULL,
    customer_id  INT UNSIGNED NOT NULL,
    status       ENUM('Draft', 'Delivered', 'Cancelled') NOT NULL DEFAULT 'Draft',
    status_bayar ENUM('Belum Bayar', 'Sebagian', 'Lunas') NOT NULL DEFAULT 'Belum Bayar',
    total        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    dpp          DECIMAL(15, 2) NOT NULL DEFAULT 0,
    ppn_tarif    DECIMAL(5, 2) NOT NULL DEFAULT 0,
    ppn_nominal  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    no_faktur_pajak VARCHAR(40) NULL,
    tanggal_faktur  DATE NULL,
    total_dibayar DECIMAL(15, 2) NOT NULL DEFAULT 0,
    catatan      TEXT NULL,
    created_by   INT UNSIGNED NULL,
    delivered_at DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_penjualan_no (no_so),
    UNIQUE KEY uq_penjualan_invoice (invoice_no),
    KEY idx_penjualan_tanggal (tanggal),
    KEY idx_penjualan_status (status),
    KEY idx_penjualan_bayar (status_bayar),
    CONSTRAINT fk_penjualan_customer FOREIGN KEY (customer_id) REFERENCES mitra (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_penjualan_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE penjualan_detail (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    penjualan_id INT UNSIGNED NOT NULL,
    produk_id    INT UNSIGNED NOT NULL,
    qty          DECIMAL(15, 2) NOT NULL,
    harga        DECIMAL(15, 2) NOT NULL,
    diskon_persen  DECIMAL(5, 2) NOT NULL DEFAULT 0,
    diskon_nominal DECIMAL(15, 2) NOT NULL DEFAULT 0,
    hpp          DECIMAL(15, 2) NOT NULL DEFAULT 0,
    subtotal     DECIMAL(15, 2) NOT NULL,
    CONSTRAINT fk_sd_penjualan FOREIGN KEY (penjualan_id) REFERENCES penjualan (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_sd_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 8. Kartu stok / mutasi persediaan
-- ---------------------------------------------------------------------
CREATE TABLE mutasi_stok (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tanggal     DATETIME NOT NULL,
    produk_id   INT UNSIGNED NOT NULL,
    ref_type    ENUM('opening', 'pembelian', 'penjualan', 'adjustment', 'retur_pembelian', 'retur_penjualan', 'opname') NOT NULL,
    ref_id      INT UNSIGNED NULL,
    ref_no      VARCHAR(40) NULL,
    keterangan  VARCHAR(255) NULL,
    qty_masuk   DECIMAL(15, 2) NOT NULL DEFAULT 0,
    qty_keluar  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    stok_akhir  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mutasi_produk_tanggal (produk_id, tanggal),
    KEY idx_mutasi_ref (ref_type, ref_id),
    CONSTRAINT fk_mutasi_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 8b. Layer FIFO persediaan
--     Setiap barang masuk membuat satu layer. Barang keluar mengonsumsi
--     layer paling lama lebih dahulu dan menyimpan biaya di hpp detail.
-- ---------------------------------------------------------------------
CREATE TABLE stok_layer (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    produk_id    INT UNSIGNED NOT NULL,
    tanggal      DATETIME NOT NULL,
    ref_type     VARCHAR(30) NOT NULL,
    ref_id       INT UNSIGNED NULL,
    ref_no       VARCHAR(40) NULL,
    qty_masuk    DECIMAL(15, 2) NOT NULL,
    qty_sisa     DECIMAL(15, 2) NOT NULL,
    harga_satuan DECIMAL(15, 2) NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_layer_produk (produk_id, tanggal, id),
    KEY idx_layer_ref (ref_type, ref_id),
    CONSTRAINT fk_layer_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 9. Jurnal keuangan (arus kas)
-- ---------------------------------------------------------------------
CREATE TABLE jurnal_keuangan (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tanggal    DATE NOT NULL,
    ref_type   ENUM('penjualan', 'pembelian', 'manual', 'pembayaran', 'retur_pembelian', 'retur_penjualan') NOT NULL,
    ref_id     INT UNSIGNED NULL,
    ref_no     VARCHAR(40) NULL,
    keterangan VARCHAR(255) NOT NULL,
    jenis      ENUM('masuk', 'keluar') NOT NULL,
    nominal    DECIMAL(15, 2) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_jurnal_tanggal (tanggal),
    KEY idx_jurnal_jenis (jenis),
    UNIQUE KEY uq_jurnal_ref (ref_type, ref_id)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 10. Kontrol operasional: sequence, audit, login history, pembayaran
-- ---------------------------------------------------------------------
CREATE TABLE schema_migrations (
    version    VARCHAR(60) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;

CREATE TABLE pengaturan (
    nama       VARCHAR(60) NOT NULL PRIMARY KEY,
    nilai      VARCHAR(255) NOT NULL,
    keterangan VARCHAR(255) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB;

CREATE TABLE document_sequences (
    prefix      VARCHAR(10) NOT NULL,
    periode     CHAR(8) NOT NULL,
    last_number INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (prefix, periode)
) ENGINE = InnoDB;

CREATE TABLE audit_log (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NULL,
    username   VARCHAR(50) NULL,
    aksi       VARCHAR(40) NOT NULL,
    modul      VARCHAR(60) NOT NULL,
    tabel      VARCHAR(60) NULL,
    record_id  VARCHAR(60) NULL,
    data_lama  JSON NULL,
    data_baru  JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_user (user_id, created_at),
    KEY idx_audit_modul (modul, created_at),
    KEY idx_audit_tabel (tabel, record_id)
) ENGINE = InnoDB;

CREATE TABLE login_history (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NULL,
    username   VARCHAR(50) NOT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    berhasil   TINYINT(1) NOT NULL DEFAULT 0,
    alasan     VARCHAR(100) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_username (username, created_at),
    KEY idx_login_ip (ip_address, created_at),
    KEY idx_login_user (user_id, created_at)
) ENGINE = InnoDB;

CREATE TABLE pembayaran (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipe         ENUM('piutang', 'utang') NOT NULL,
    penjualan_id INT UNSIGNED NULL,
    pembelian_id INT UNSIGNED NULL,
    tanggal      DATE NOT NULL,
    nominal      DECIMAL(15, 2) NOT NULL,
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

CREATE TABLE retur_penjualan (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_retur     VARCHAR(40) NOT NULL,
    tanggal      DATE NOT NULL,
    penjualan_id INT UNSIGNED NOT NULL,
    customer_id  INT UNSIGNED NOT NULL,
    alasan       VARCHAR(255) NOT NULL,
    total        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    dpp          DECIMAL(15, 2) NOT NULL DEFAULT 0,
    ppn_tarif    DECIMAL(5, 2) NOT NULL DEFAULT 0,
    ppn_nominal  DECIMAL(15, 2) NOT NULL DEFAULT 0,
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

CREATE TABLE retur_penjualan_detail (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    retur_id  INT UNSIGNED NOT NULL,
    produk_id INT UNSIGNED NOT NULL,
    qty       DECIMAL(15, 2) NOT NULL,
    harga     DECIMAL(15, 2) NOT NULL,
    hpp       DECIMAL(15, 2) NOT NULL DEFAULT 0,
    subtotal  DECIMAL(15, 2) NOT NULL,
    KEY idx_rjd_retur (retur_id),
    CONSTRAINT fk_rjd_retur FOREIGN KEY (retur_id) REFERENCES retur_penjualan (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_rjd_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE retur_pembelian (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_retur     VARCHAR(40) NOT NULL,
    tanggal      DATE NOT NULL,
    pembelian_id INT UNSIGNED NOT NULL,
    supplier_id  INT UNSIGNED NOT NULL,
    alasan       VARCHAR(255) NOT NULL,
    total        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    dpp          DECIMAL(15, 2) NOT NULL DEFAULT 0,
    ppn_tarif    DECIMAL(5, 2) NOT NULL DEFAULT 0,
    ppn_nominal  DECIMAL(15, 2) NOT NULL DEFAULT 0,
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

CREATE TABLE retur_pembelian_detail (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    retur_id  INT UNSIGNED NOT NULL,
    produk_id INT UNSIGNED NOT NULL,
    qty       DECIMAL(15, 2) NOT NULL,
    harga     DECIMAL(15, 2) NOT NULL,
    hpp       DECIMAL(15, 2) NOT NULL DEFAULT 0,
    subtotal  DECIMAL(15, 2) NOT NULL,
    KEY idx_rbd_retur (retur_id),
    CONSTRAINT fk_rbd_retur FOREIGN KEY (retur_id) REFERENCES retur_pembelian (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_rbd_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE stock_opname (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_opname    VARCHAR(40) NOT NULL,
    tanggal      DATE NOT NULL,
    status       ENUM('Draft', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Draft',
    catatan      VARCHAR(255) NULL,
    created_by   INT UNSIGNED NULL,
    completed_at DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_opname_no (no_opname),
    KEY idx_opname_tanggal (tanggal),
    CONSTRAINT fk_opname_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE stock_opname_detail (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    opname_id   INT UNSIGNED NOT NULL,
    produk_id   INT UNSIGNED NOT NULL,
    stok_sistem DECIMAL(15, 2) NOT NULL DEFAULT 0,
    stok_fisik  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    selisih     DECIMAL(15, 2) NOT NULL DEFAULT 0,
    harga_beli  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    keterangan  VARCHAR(255) NULL,
    KEY idx_opname_detail_opname (opname_id),
    CONSTRAINT fk_opname_detail_opname FOREIGN KEY (opname_id) REFERENCES stock_opname (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_opname_detail_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

INSERT INTO schema_migrations (version) VALUES
('20261203_backfill_roles_payments'),
('20261203_operational_control'),
('20261203_payment_permission'),
('20261203_po_closed_status'),
('20261203_password_hardening'),
('20261204_fifo_ppn'),
('20261205_ppn_faktur'),
('20261206_line_discount');

INSERT INTO pengaturan (nama, nilai, keterangan) VALUES
('ppn_aktif', '1', 'Aktifkan PPN pada dokumen baru'),
('ppn_tarif', '12.00', 'Tarif PPN dalam persen'),
('ppn_dpp_faktor', '1.0000', 'Faktor DPP: 1 = harga penuh, 0.9167 = 11/12'),
('metode_hpp', 'fifo', 'Metode biaya persediaan');

-- =====================================================================
--  DATA CONTOH
-- =====================================================================

INSERT INTO roles (id, kode, nama, deskripsi, permissions) VALUES
(1, 'admin',      'Admin',            'Akses penuh ke seluruh modul, jurnal, laporan, dan manajemen user.', '["*"]'),
(2, 'gudang',     'Staff Gudang',     'Menerima barang PO, memproses pengiriman SO, dan melakukan stock opname.', '["inventory.read","inventory.receive","inventory.opname","sales.read","sales.deliver","purchasing.read","retur.read"]'),
(3, 'purchasing', 'Staff Purchasing', 'Mengelola produk, supplier, membuat PO, dan retur pembelian.', '["master.produk.manage","master.mitra.manage","purchasing.read","purchasing.create","purchasing.return","finance.payment.supplier","inventory.read","retur.read","reports.read"]'),
(4, 'sales',      'Staff Sales',      'Mengelola customer, membuat SO, mencatat pembayaran, dan retur penjualan.', '["master.mitra.manage","sales.read","sales.create","sales.deliver","sales.return","finance.payment.customer","inventory.read","retur.read","reports.read"]');

-- Password asli: admin123 / gudang123 / purchasing123 / sales123
INSERT INTO users (id, nama, username, password_hash, role_id, aktif) VALUES
(1, 'Administrator',  'admin',      '$2y$12$UUqbuP6tu747abb.GCZ1P.YTm0dHynTz.j6wVB7QZ3nqtbEtFdpL2', 1, 1),
(2, 'Budi Santoso',   'gudang',     '$2y$12$3resovgMPspibkv0ELeFyeSlF9PK6OodFDA67ZuMiurMkfeyo/dAO', 2, 1),
(3, 'Rina Wulandari', 'purchasing', '$2y$12$tLBkRPnhA6B/bvvv5/L5ceyFQ/9rwgQ4jVxLF5PEttPllJIYUuSCy', 3, 1),
(4, 'Andi Pratama',   'sales',      '$2y$12$c.rDO9azxwGKl9qgomtg4.2uD/Dh1GzNxiLZpHECWf9SVbrvoUMHC', 4, 1);

INSERT INTO produk (id, kode, nama, satuan, harga_beli, harga_jual, stok) VALUES
(1, 'SKU-001', 'Kertas A4 80 gsm',      'PCS', 45000,  55000,  120),
(2, 'SKU-002', 'Tinta Printer Hitam',   'PCS', 85000,  110000, 40),
(3, 'SKU-003', 'Gula Pasir Premium',    'KG',  14000,  17000,  250),
(4, 'SKU-004', 'Kertas Fotocopy F4',    'BOX', 210000, 245000, 30),
(5, 'SKU-005', 'Minyak Goreng Kemasan', 'BOX', 165000, 185000, 60),
(6, 'SKU-006', 'Plastik Wrapping', 'PCS', 12000, 18000, 5);

INSERT INTO mitra (id, tipe, kode, nama, alamat, telepon, email) VALUES
(1, 'supplier', 'SUP-001', 'PT Sinar Jaya Paper',    'Jl. Industri Raya No. 12, Bekasi',   '021-8899001',    'sales@sinarjaya.co.id'),
(2, 'supplier', 'SUP-002', 'CV Tinta Mandiri',       'Jl. Pahlawan No. 45, Bandung',       '022-7712345',    'order@tintamandiri.co.id'),
(3, 'supplier', 'SUP-003', 'PT Pangan Nusantara',    'Jl. Raya Cikarang Km. 8, Bekasi',    '021-5566778',    'b2b@pangan-nusantara.co.id'),
(4, 'customer', 'CUS-001', 'Toko Berkah Jaya',       'Jl. Merdeka No. 88, Jakarta Pusat',  '0812-3456-7890', 'berkahjaya@gmail.com'),
(5, 'customer', 'CUS-002', 'Kantor Konsultan Prima', 'Gedung Prima Lt. 5, Jakarta Selatan','0813-1122-3344', 'finance@konsultanprima.id'),
(6, 'customer', 'CUS-003', 'Koperasi Sejahtera',     'Jl. Pendidikan No. 21, Depok',       '0857-9988-7766', 'koperasi.sejahtera@yahoo.com');

-- ---------------------------------------------------------------------
--  Tanggal data contoh dibuat relatif terhadap tanggal import agar
--  dashboard dan laporan bulan berjalan langsung menampilkan data.
-- ---------------------------------------------------------------------
SET @today   = CURDATE();
SET @po_date = DATE_SUB(@today, INTERVAL 2 DAY);
SET @so_date = @today;
SET @po_no   = CONCAT('PO/', DATE_FORMAT(@po_date, '%Y%m%d'), '/0001');
SET @po2_no  = CONCAT('PO/', DATE_FORMAT(DATE_SUB(@today, INTERVAL 1 DAY), '%Y%m%d'), '/0001');
SET @so_no   = CONCAT('SO/', DATE_FORMAT(@so_date, '%Y%m%d'), '/0001');
SET @so2_no  = CONCAT('SO/', DATE_FORMAT(@so_date, '%Y%m%d'), '/0002');
SET @inv_no  = CONCAT('INV/', DATE_FORMAT(@so_date, '%Y%m%d'), '/0001');
SET @gr_no   = CONCAT('GR/', DATE_FORMAT(@po_date, '%Y%m%d'), '/0001');

-- Saldo awal persediaan (30 hari lalu)
INSERT INTO mutasi_stok (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir) VALUES
(DATE_SUB(NOW(), INTERVAL 30 DAY), 1, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 50,  0, 50),
(DATE_SUB(NOW(), INTERVAL 30 DAY), 2, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 40,  0, 40),
(DATE_SUB(NOW(), INTERVAL 30 DAY), 3, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 250, 0, 250),
(DATE_SUB(NOW(), INTERVAL 30 DAY), 4, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 15,  0, 15),
(DATE_SUB(NOW(), INTERVAL 30 DAY), 5, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 60,  0, 60),
(DATE_SUB(NOW(), INTERVAL 30 DAY), 6, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 5,   0, 5);

-- PO 1 : sudah diterima (Completed) -> stok bertambah
INSERT INTO pembelian (id, no_po, tanggal, jatuh_tempo, supplier_id, status, status_bayar, total, total_dibayar, catatan, created_by, received_at) VALUES
(1, @po_no, @po_date, DATE_ADD(@po_date, INTERVAL 30 DAY), 1, 'Completed', 'Lunas', 8700000, 8700000, 'Pembelian rutin kertas bulanan', 3, DATE_SUB(NOW(), INTERVAL 2 DAY));

INSERT INTO pembelian_detail (pembelian_id, produk_id, qty, qty_diterima, harga, subtotal) VALUES
(1, 1, 100, 100, 45000,  4500000),
(1, 4, 20,  20,  210000, 4200000);

-- Dokumen penerimaan barang (Goods Receipt) untuk PO 1
INSERT INTO penerimaan_barang (id, no_gr, pembelian_id, tanggal, diterima_oleh, total, catatan) VALUES
(1, @gr_no, 1, @po_date, 2, 8700000, CONCAT('Penerimaan barang PO ', @po_no));

INSERT INTO penerimaan_barang_detail (penerimaan_id, produk_id, qty, harga, subtotal) VALUES
(1, 1, 100, 45000,  4500000),
(1, 4, 20,  210000, 4200000);

INSERT INTO mutasi_stok (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir) VALUES
(DATE_SUB(NOW(), INTERVAL 2 DAY), 1, 'pembelian', 1, @po_no, CONCAT('Penerimaan barang PO ', @po_no), 100, 0, 150),
(DATE_SUB(NOW(), INTERVAL 2 DAY), 4, 'pembelian', 1, @po_no, CONCAT('Penerimaan barang PO ', @po_no), 20,  0, 35);

-- PO 2 : masih Draft
INSERT INTO pembelian (id, no_po, tanggal, supplier_id, status, total, catatan, created_by) VALUES
(2, @po2_no, DATE_SUB(@today, INTERVAL 1 DAY), 2, 'Draft', 4250000, 'Restock tinta printer', 3);

INSERT INTO pembelian_detail (pembelian_id, produk_id, qty, harga, subtotal) VALUES
(2, 2, 50, 85000, 4250000);

-- SO 1 : sudah dikirim & ditagih (Delivered) -> stok berkurang
INSERT INTO penjualan (id, no_so, invoice_no, tanggal, jatuh_tempo, customer_id, status, status_bayar, total, total_dibayar, catatan, created_by, delivered_at) VALUES
(1, @so_no, @inv_no, @so_date, DATE_ADD(@so_date, INTERVAL 14 DAY), 4, 'Delivered', 'Lunas', 2875000, 2875000, 'Pesanan rutin toko', 4, NOW());

INSERT INTO penjualan_detail (penjualan_id, produk_id, qty, harga, hpp, subtotal) VALUES
(1, 1, 30, 55000,  45000,  1650000),
(1, 4, 5,  245000, 210000, 1225000);

INSERT INTO mutasi_stok (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir) VALUES
(NOW(), 1, 'penjualan', 1, @so_no, CONCAT('Pengiriman barang SO ', @so_no), 0, 30, 120),
(NOW(), 4, 'penjualan', 1, @so_no, CONCAT('Pengiriman barang SO ', @so_no), 0, 5, 30);

-- SO 2 : masih Draft
INSERT INTO penjualan (id, no_so, tanggal, customer_id, status, total, catatan, created_by) VALUES
(2, @so2_no, @so_date, 5, 'Draft', 425000, 'Permintaan kantor', 4);

INSERT INTO penjualan_detail (penjualan_id, produk_id, qty, harga, hpp, subtotal) VALUES
(2, 3, 25, 17000, 14000, 425000);

-- Pembayaran transaksi yang sudah selesai (kas keluar/masuk)
INSERT INTO pembayaran (id, tipe, pembelian_id, tanggal, nominal, metode, no_referensi, catatan, created_by) VALUES
(1, 'utang', 1, @po_date, 8700000, 'transfer', 'TRF-PO-0001', CONCAT('Pembayaran PO ', @po_no), 3);

INSERT INTO pembayaran (id, tipe, penjualan_id, tanggal, nominal, metode, no_referensi, catatan, created_by) VALUES
(2, 'piutang', 1, @so_date, 2875000, 'transfer', 'TRF-SO-0001', CONCAT('Pembayaran invoice ', @inv_no), 4);

INSERT INTO jurnal_keuangan (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal) VALUES
(@po_date, 'pembayaran', 1, CONCAT('PAY/', DATE_FORMAT(@po_date, '%Y%m%d'), '/0001'), CONCAT('Pembayaran pembelian ', @po_no), 'keluar', 8700000),
(@so_date, 'pembayaran', 2, CONCAT('PAY/', DATE_FORMAT(@so_date, '%Y%m%d'), '/0002'), CONCAT('Penerimaan penjualan ', @so_no), 'masuk', 2875000);

-- Beban operasional contoh (entri manual, hari ini)
INSERT INTO jurnal_keuangan (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal) VALUES
(@today, 'manual', NULL, 'Beban Listrik & Internet', 'Beban operasional bulan berjalan', 'keluar', 750000);

-- Seed sequence agar dokumen baru tidak bentrok dengan data contoh
INSERT INTO document_sequences (prefix, periode, last_number) VALUES
('PO', DATE_FORMAT(@po_date, '%Y%m%d'), 1),
('PO', DATE_FORMAT(DATE_SUB(@today, INTERVAL 1 DAY), '%Y%m%d'), 1),
('SO', DATE_FORMAT(@so_date, '%Y%m%d'), 2),
('INV', DATE_FORMAT(@so_date, '%Y%m%d'), 1),
('GR', DATE_FORMAT(@po_date, '%Y%m%d'), 1),
('PAY', DATE_FORMAT(@po_date, '%Y%m%d'), 1),
('PAY', DATE_FORMAT(@so_date, '%Y%m%d'), 2)
ON DUPLICATE KEY UPDATE last_number = VALUES(last_number);

-- Layer FIFO awal mengikuti stok akhir data contoh
INSERT INTO stok_layer (produk_id, tanggal, ref_type, ref_id, ref_no, qty_masuk, qty_sisa, harga_satuan)
SELECT p.id, COALESCE(p.created_at, NOW()), 'opening', NULL, 'SALDO-AWAL', p.stok, p.stok, p.harga_beli
FROM produk p
WHERE p.stok > 0;
