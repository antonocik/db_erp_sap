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
DROP TABLE IF EXISTS jurnal_keuangan;
DROP TABLE IF EXISTS mutasi_stok;
DROP TABLE IF EXISTS penjualan_detail;
DROP TABLE IF EXISTS penjualan;
DROP TABLE IF EXISTS pembelian_detail;
DROP TABLE IF EXISTS pembelian;
DROP TABLE IF EXISTS produk;
DROP TABLE IF EXISTS mitra;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. Pengguna & hak akses
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama          VARCHAR(100) NOT NULL,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('Admin', 'Staff Gudang', 'Staff Purchasing', 'Staff Sales') NOT NULL DEFAULT 'Staff Gudang',
    aktif         TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 2. Master produk / material
-- ---------------------------------------------------------------------
CREATE TABLE produk (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kode        VARCHAR(30)  NOT NULL,
    nama        VARCHAR(150) NOT NULL,
    satuan      ENUM('PCS', 'KG', 'BOX') NOT NULL DEFAULT 'PCS',
    harga_beli  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    harga_jual  DECIMAL(15, 2) NOT NULL DEFAULT 0,
    stok        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_produk_kode (kode),
    KEY idx_produk_nama (nama)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 3. Master mitra (supplier & customer dalam satu tabel)
-- ---------------------------------------------------------------------
CREATE TABLE mitra (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipe       ENUM('supplier', 'customer') NOT NULL,
    kode       VARCHAR(30)  NOT NULL,
    nama       VARCHAR(150) NOT NULL,
    alamat     TEXT NULL,
    telepon    VARCHAR(30) NULL,
    email      VARCHAR(100) NULL,
    npwp       VARCHAR(30) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mitra_kode (kode),
    KEY idx_mitra_tipe (tipe)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 4. Transaksi pembelian (Purchase Order)
-- ---------------------------------------------------------------------
CREATE TABLE pembelian (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_po       VARCHAR(40) NOT NULL,
    tanggal     DATE NOT NULL,
    supplier_id INT UNSIGNED NOT NULL,
    status      ENUM('Draft', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Draft',
    total       DECIMAL(15, 2) NOT NULL DEFAULT 0,
    catatan     TEXT NULL,
    created_by  INT UNSIGNED NULL,
    received_at DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pembelian_no (no_po),
    KEY idx_pembelian_tanggal (tanggal),
    KEY idx_pembelian_status (status),
    CONSTRAINT fk_pembelian_supplier FOREIGN KEY (supplier_id) REFERENCES mitra (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pembelian_user FOREIGN KEY (created_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE pembelian_detail (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pembelian_id INT UNSIGNED NOT NULL,
    produk_id    INT UNSIGNED NOT NULL,
    qty          DECIMAL(15, 2) NOT NULL,
    harga        DECIMAL(15, 2) NOT NULL,
    subtotal     DECIMAL(15, 2) NOT NULL,
    CONSTRAINT fk_pd_pembelian FOREIGN KEY (pembelian_id) REFERENCES pembelian (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_pd_produk FOREIGN KEY (produk_id) REFERENCES produk (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------
-- 5. Transaksi penjualan (Sales Order)
-- ---------------------------------------------------------------------
CREATE TABLE penjualan (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    no_so        VARCHAR(40) NOT NULL,
    invoice_no   VARCHAR(40) NULL,
    tanggal      DATE NOT NULL,
    customer_id  INT UNSIGNED NOT NULL,
    status       ENUM('Draft', 'Delivered', 'Cancelled') NOT NULL DEFAULT 'Draft',
    total        DECIMAL(15, 2) NOT NULL DEFAULT 0,
    catatan      TEXT NULL,
    created_by   INT UNSIGNED NULL,
    delivered_at DATETIME NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_penjualan_no (no_so),
    UNIQUE KEY uq_penjualan_invoice (invoice_no),
    KEY idx_penjualan_tanggal (tanggal),
    KEY idx_penjualan_status (status),
    CONSTRAINT fk_penjualan_customer FOREIGN KEY (customer_id) REFERENCES mitra (id) ON UPDATE CASCADE ON DELETE RESTRICT,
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
-- 6. Kartu stok / mutasi persediaan
-- ---------------------------------------------------------------------
CREATE TABLE mutasi_stok (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tanggal     DATETIME NOT NULL,
    produk_id   INT UNSIGNED NOT NULL,
    ref_type    ENUM('opening', 'pembelian', 'penjualan', 'adjustment') NOT NULL,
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
-- 7. Jurnal keuangan (arus kas)
-- ---------------------------------------------------------------------
CREATE TABLE jurnal_keuangan (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tanggal    DATE NOT NULL,
    ref_type   ENUM('penjualan', 'pembelian', 'manual') NOT NULL,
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

-- =====================================================================
--  DATA CONTOH
-- =====================================================================

-- Password asli: admin123 / gudang123 / purchasing123 / sales123
INSERT INTO users (id, nama, username, password_hash, role, aktif) VALUES
(1, 'Administrator',  'admin',      '$2y$12$UUqbuP6tu747abb.GCZ1P.YTm0dHynTz.j6wVB7QZ3nqtbEtFdpL2', 'Admin', 1),
(2, 'Budi Santoso',   'gudang',     '$2y$12$3resovgMPspibkv0ELeFyeSlF9PK6OodFDA67ZuMiurMkfeyo/dAO', 'Staff Gudang', 1),
(3, 'Rina Wulandari', 'purchasing', '$2y$12$tLBkRPnhA6B/bvvv5/L5ceyFQ/9rwgQ4jVxLF5PEttPllJIYUuSCy', 'Staff Purchasing', 1),
(4, 'Andi Pratama',   'sales',      '$2y$12$c.rDO9azxwGKl9qgomtg4.2uD/Dh1GzNxiLZpHECWf9SVbrvoUMHC', 'Staff Sales', 1);

INSERT INTO produk (id, kode, nama, satuan, harga_beli, harga_jual, stok) VALUES
(1, 'SKU-001', 'Kertas A4 80 gsm',      'PCS', 45000,  55000,  120),
(2, 'SKU-002', 'Tinta Printer Hitam',   'PCS', 85000,  110000, 40),
(3, 'SKU-003', 'Gula Pasir Premium',    'KG',  14000,  17000,  250),
(4, 'SKU-004', 'Kertas Fotocopy F4',    'BOX', 210000, 245000, 30),
(5, 'SKU-005', 'Minyak Goreng Kemasan', 'BOX', 165000, 185000, 60);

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

-- Saldo awal persediaan (30 hari lalu)
INSERT INTO mutasi_stok (tanggal, produk_id, ref_type, ref_id, ref_no, keterangan, qty_masuk, qty_keluar, stok_akhir) VALUES
(DATE_SUB(NOW(), INTERVAL 30 DAY), 1, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 50,  0, 50),
(DATE_SUB(NOW(), INTERVAL 30 DAY), 2, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 40,  0, 40),
(DATE_SUB(NOW(), INTERVAL 30 DAY), 3, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 250, 0, 250),
(DATE_SUB(NOW(), INTERVAL 30 DAY), 4, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 15,  0, 15),
(DATE_SUB(NOW(), INTERVAL 30 DAY), 5, 'opening', NULL, 'SALDO-AWAL', 'Saldo awal persediaan', 60,  0, 60);

-- PO 1 : sudah diterima (Completed) -> stok bertambah
INSERT INTO pembelian (id, no_po, tanggal, supplier_id, status, total, catatan, created_by, received_at) VALUES
(1, @po_no, @po_date, 1, 'Completed', 8700000, 'Pembelian rutin kertas bulanan', 3, DATE_SUB(NOW(), INTERVAL 2 DAY));

INSERT INTO pembelian_detail (pembelian_id, produk_id, qty, harga, subtotal) VALUES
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
INSERT INTO penjualan (id, no_so, invoice_no, tanggal, customer_id, status, total, catatan, created_by, delivered_at) VALUES
(1, @so_no, @inv_no, @so_date, 4, 'Delivered', 2875000, 'Pesanan rutin toko', 4, NOW());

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

-- Jurnal otomatis dari transaksi yang selesai
INSERT INTO jurnal_keuangan (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal) VALUES
(@po_date, 'pembelian', 1, @po_no, CONCAT('Pembayaran pembelian ', @po_no), 'keluar', 8700000),
(@so_date, 'penjualan', 1, @so_no, CONCAT('Penerimaan penjualan ', @so_no), 'masuk', 2875000);

-- Beban operasional contoh (entri manual, hari ini)
INSERT INTO jurnal_keuangan (tanggal, ref_type, ref_id, ref_no, keterangan, jenis, nominal) VALUES
(@today, 'manual', NULL, 'Beban Listrik & Internet', 'Beban operasional bulan berjalan', 'keluar', 750000);
