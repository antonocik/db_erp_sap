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
DROP TABLE IF EXISTS lot_movements;
DROP TABLE IF EXISTS inventory_lots;
DROP TABLE IF EXISTS company_settings;
DROP TABLE IF EXISTS journal_entry_lines;
DROP TABLE IF EXISTS journal_entries;
DROP TABLE IF EXISTS accounts;
DROP TABLE IF EXISTS transaction_attachments;
DROP TABLE IF EXISTS approval_requests;
DROP TABLE IF EXISTS schema_migrations;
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
DROP TABLE IF EXISTS transfer_stok_detail;
DROP TABLE IF EXISTS transfer_stok;
DROP TABLE IF EXISTS mutasi_stok;
DROP TABLE IF EXISTS stok_gudang;
DROP TABLE IF EXISTS gudang;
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
    avatar_path   VARCHAR(64) NULL,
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

CREATE TABLE gudang (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode       VARCHAR(30) NOT NULL,
    nama       VARCHAR(100) NOT NULL,
    alamat     VARCHAR(255) NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    aktif      TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_gudang_kode (kode)
) ENGINE = InnoDB;

INSERT INTO gudang (id, kode, nama, is_default, aktif)
VALUES (1, 'GUD-UTAMA', 'Gudang Utama', 1, 1);

CREATE TABLE stok_gudang (
    gudang_id  INT UNSIGNED NOT NULL,
    produk_id  INT UNSIGNED NOT NULL,
    qty        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (gudang_id, produk_id),
    KEY idx_stok_gudang_produk (produk_id),
    CONSTRAINT fk_stok_gudang_gudang FOREIGN KEY (gudang_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_stok_gudang_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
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
    gudang_id    INT UNSIGNED NOT NULL DEFAULT 1,
    status       ENUM('Draft', 'Partially Received', 'Completed', 'Cancelled', 'Closed') NOT NULL DEFAULT 'Draft',
    approval_status VARCHAR(20) NOT NULL DEFAULT 'Not Required',
    status_bayar ENUM('Belum Bayar', 'Sebagian', 'Lunas') NOT NULL DEFAULT 'Belum Bayar',
    total        DECIMAL(15, 2) NOT NULL DEFAULT 0,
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
    CONSTRAINT fk_pembelian_gudang FOREIGN KEY (gudang_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pembelian_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE pembelian_detail (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pembelian_id INT UNSIGNED NOT NULL,
    produk_id    INT UNSIGNED NOT NULL,
    qty          DECIMAL(15, 2) NOT NULL,
    qty_diterima DECIMAL(15, 2) NOT NULL DEFAULT 0,
    harga        DECIMAL(15, 2) NOT NULL,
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
    gudang_id    INT UNSIGNED NOT NULL DEFAULT 1,
    status       ENUM('Draft', 'Delivered', 'Cancelled') NOT NULL DEFAULT 'Draft',
    approval_status VARCHAR(20) NOT NULL DEFAULT 'Not Required',
    status_bayar ENUM('Belum Bayar', 'Sebagian', 'Lunas') NOT NULL DEFAULT 'Belum Bayar',
    total        DECIMAL(15, 2) NOT NULL DEFAULT 0,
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
    CONSTRAINT fk_penjualan_gudang FOREIGN KEY (gudang_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_penjualan_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE penjualan_detail (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    penjualan_id INT UNSIGNED NOT NULL,
    produk_id    INT UNSIGNED NOT NULL,
    qty          DECIMAL(15, 2) NOT NULL,
    harga        DECIMAL(15, 2) NOT NULL,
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
    gudang_id   INT UNSIGNED NOT NULL DEFAULT 1,
    ref_type    ENUM('opening', 'pembelian', 'penjualan', 'adjustment', 'retur_pembelian', 'retur_penjualan', 'opname', 'transfer') NOT NULL,
    ref_id      INT UNSIGNED NULL,
    ref_no      VARCHAR(40) NULL,
    keterangan  VARCHAR(255) NULL,
    qty_masuk   DECIMAL(15, 2) NOT NULL DEFAULT 0,
    qty_keluar  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    stok_akhir  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mutasi_produk_tanggal (produk_id, tanggal),
    KEY idx_mutasi_ref (ref_type, ref_id),
    KEY idx_mutasi_gudang (gudang_id, tanggal),
    CONSTRAINT fk_mutasi_gudang FOREIGN KEY (gudang_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_mutasi_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE = InnoDB;

CREATE TABLE transfer_stok (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_transfer      VARCHAR(40) NOT NULL,
    tanggal          DATE NOT NULL,
    gudang_asal_id   INT UNSIGNED NOT NULL,
    gudang_tujuan_id INT UNSIGNED NOT NULL,
    catatan          VARCHAR(255) NULL,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_transfer_stok_no (no_transfer),
    KEY idx_transfer_tanggal (tanggal),
    CONSTRAINT fk_transfer_asal FOREIGN KEY (gudang_asal_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transfer_tujuan FOREIGN KEY (gudang_tujuan_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_transfer_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE transfer_stok_detail (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transfer_id INT UNSIGNED NOT NULL,
    produk_id   INT UNSIGNED NOT NULL,
    qty         DECIMAL(15, 2) NOT NULL,
    KEY idx_transfer_detail_transfer (transfer_id),
    CONSTRAINT fk_transfer_detail_transfer FOREIGN KEY (transfer_id) REFERENCES transfer_stok (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_transfer_detail_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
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

CREATE TABLE company_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    nama_perusahaan VARCHAR(150) NOT NULL,
    alamat VARCHAR(255) NOT NULL DEFAULT '',
    telepon VARCHAR(50) NOT NULL DEFAULT '',
    email VARCHAR(120) NOT NULL DEFAULT '',
    npwp VARCHAR(40) NOT NULL DEFAULT '',
    nama_bank VARCHAR(100) NOT NULL DEFAULT '',
    nomor_rekening VARCHAR(50) NOT NULL DEFAULT '',
    nama_pemilik_rekening VARCHAR(150) NOT NULL DEFAULT '',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB;

INSERT INTO company_settings
    (id, nama_perusahaan, alamat, telepon, email, npwp)
VALUES
    (1, 'PT Sumber Rejeki Abadi', 'Jl. Raya Industri No. 88, Jakarta Timur 13910',
     '(021) 555-0188', 'finance@sumberrejeki.co.id', '');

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
    subtotal  DECIMAL(15, 2) NOT NULL,
    KEY idx_rbd_retur (retur_id),
    CONSTRAINT fk_rbd_retur FOREIGN KEY (retur_id) REFERENCES retur_pembelian (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_rbd_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE stock_opname (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_opname    VARCHAR(40) NOT NULL,
    tanggal      DATE NOT NULL,
    gudang_id   INT UNSIGNED NOT NULL DEFAULT 1,
    status       ENUM('Draft', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Draft',
    catatan      VARCHAR(255) NULL,
    created_by   INT UNSIGNED NULL,
    completed_at DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_opname_no (no_opname),
    KEY idx_opname_tanggal (tanggal),
    CONSTRAINT fk_opname_gudang FOREIGN KEY (gudang_id) REFERENCES gudang (id) ON UPDATE CASCADE ON DELETE RESTRICT,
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

CREATE TABLE approval_requests (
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

CREATE TABLE transaction_attachments (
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

CREATE TABLE accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode VARCHAR(20) NOT NULL,
    nama VARCHAR(100) NOT NULL,
    tipe ENUM('asset', 'liability', 'equity', 'revenue', 'expense') NOT NULL,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_account_code (kode)
) ENGINE = InnoDB;

CREATE TABLE journal_entries (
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

CREATE TABLE journal_entry_lines (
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

CREATE TABLE inventory_lots (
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

CREATE TABLE lot_movements (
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

INSERT INTO accounts (kode, nama, tipe) VALUES
('1000', 'Kas dan Bank', 'asset'),
('1100', 'Piutang Usaha', 'asset'),
('1200', 'Persediaan', 'asset'),
('2000', 'Utang Usaha', 'liability'),
('3000', 'Modal', 'equity'),
('4000', 'Pendapatan Penjualan', 'revenue'),
('4100', 'Retur Penjualan', 'revenue'),
('5000', 'Harga Pokok Penjualan', 'expense'),
('5100', 'Beban Operasional', 'expense');

INSERT INTO schema_migrations (version) VALUES
('20261203_backfill_roles_payments'),
('20261203_operational_control'),
('20261203_payment_permission'),
('20261203_po_closed_status'),
('20261204_multiwarehouse'),
('20261204_company_profile'),
('20261204_department_workflows'),
('20261204_user_avatar'),
('20261205_advanced_erp'),
('20261203_password_hardening');

-- =====================================================================
--  DATA CONTOH
-- =====================================================================

INSERT INTO roles (id, kode, nama, deskripsi, permissions) VALUES
(1, 'admin',      'Admin',            'Akses penuh ke seluruh modul, jurnal, laporan, dan manajemen user.', '["*"]'),
(2, 'gudang',     'Staff Gudang',     'Menerima barang PO, memproses pengiriman SO, dan melakukan stock opname.', '["inventory.read","inventory.receive","inventory.opname","inventory.transfer","inventory.lot.manage","transaction.attachments","sales.read","sales.deliver","purchasing.read","retur.read"]'),
(3, 'purchasing', 'Staff Purchasing', 'Mengelola produk, supplier, PO, penerimaan barang, dan retur pembelian.', '["master.produk.manage","master.mitra.manage","purchasing.read","purchasing.create","purchasing.receive","purchasing.close","purchasing.return","finance.payment.supplier","finance.aging.read","transaction.attachments","inventory.read","inventory.transfer","inventory.lot.manage","retur.read","reports.read"]'),
(4, 'sales',      'Staff Sales',      'Mengelola customer, membuat SO, mencatat pembayaran, dan retur penjualan.', '["master.mitra.manage","sales.read","sales.create","sales.deliver","sales.return","finance.payment.customer","finance.aging.read","transaction.attachments","inventory.read","inventory.lot.manage","retur.read","reports.read"]');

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

INSERT INTO stok_gudang (gudang_id, produk_id, qty)
SELECT 1, id, stok FROM produk;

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

INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id)
SELECT CONCAT('LEG-', j.id), j.tanggal, j.keterangan, 'cash_journal', j.id
FROM jurnal_keuangan j;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id, j.nominal, 0, j.keterangan
FROM jurnal_keuangan j
JOIN journal_entries e ON e.source_type = 'cash_journal' AND e.source_id = j.id
LEFT JOIN pembayaran b ON j.ref_type = 'pembayaran' AND b.id = j.ref_id
JOIN accounts a ON a.kode = CASE
    WHEN j.ref_type = 'pembayaran' AND b.tipe = 'utang' THEN '2000'
    WHEN j.jenis = 'masuk' THEN '1000'
    WHEN j.ref_type = 'pembayaran' AND b.tipe = 'piutang' THEN '1000'
    ELSE '5100'
END;

INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id, 0, j.nominal, j.keterangan
FROM jurnal_keuangan j
JOIN journal_entries e ON e.source_type = 'cash_journal' AND e.source_id = j.id
LEFT JOIN pembayaran b ON j.ref_type = 'pembayaran' AND b.id = j.ref_id
JOIN accounts a ON a.kode = CASE
    WHEN j.ref_type = 'pembayaran' AND b.tipe = 'piutang' THEN '1100'
    WHEN j.jenis = 'masuk' THEN '4000'
    ELSE '1000'
END;

INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id)
SELECT CONCAT('LEG-GR-', g.id), g.tanggal, CONCAT('Penerimaan persediaan ', g.no_gr), 'goods_receipt', g.id
FROM penerimaan_barang g;
INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id, IF(a.kode = '1200', g.total, 0), IF(a.kode = '2000', g.total, 0), g.no_gr
FROM penerimaan_barang g
JOIN journal_entries e ON e.source_type = 'goods_receipt' AND e.source_id = g.id
JOIN accounts a ON a.kode IN ('1200', '2000');

INSERT INTO journal_entries (entry_no, tanggal, keterangan, source_type, source_id)
SELECT CONCAT('LEG-SO-', p.id), COALESCE(p.delivered_at, CONCAT(p.tanggal, ' 00:00:00')),
       CONCAT('Penjualan ', COALESCE(p.invoice_no, p.no_so)), 'penjualan', p.id
FROM penjualan p WHERE p.status = 'Delivered';
INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id, IF(a.kode = '1100', p.total, 0), IF(a.kode = '4000', p.total, 0), p.no_so
FROM penjualan p
JOIN journal_entries e ON e.source_type = 'penjualan' AND e.source_id = p.id
JOIN accounts a ON a.kode IN ('1100', '4000')
WHERE p.status = 'Delivered';
INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
SELECT e.id, a.id, IF(a.kode = '5000', costs.total_cost, 0), IF(a.kode = '1200', costs.total_cost, 0), p.no_so
FROM penjualan p
JOIN journal_entries e ON e.source_type = 'penjualan' AND e.source_id = p.id
JOIN (SELECT penjualan_id, SUM(qty * hpp) AS total_cost FROM penjualan_detail GROUP BY penjualan_id) costs
    ON costs.penjualan_id = p.id
JOIN accounts a ON a.kode IN ('5000', '1200')
WHERE p.status = 'Delivered' AND costs.total_cost > 0;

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
