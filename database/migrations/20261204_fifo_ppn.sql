-- FIFO inventory layers, PPN 12% document fields, and runtime settings.

CREATE TABLE IF NOT EXISTS pengaturan (
    nama       VARCHAR(60) NOT NULL PRIMARY KEY,
    nilai      VARCHAR(255) NOT NULL,
    keterangan VARCHAR(255) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS stok_layer (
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

ALTER TABLE pembelian
    ADD COLUMN dpp DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER total,
    ADD COLUMN ppn_tarif DECIMAL(5, 2) NOT NULL DEFAULT 0 AFTER dpp,
    ADD COLUMN ppn_nominal DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER ppn_tarif;

ALTER TABLE penjualan
    ADD COLUMN dpp DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER total,
    ADD COLUMN ppn_tarif DECIMAL(5, 2) NOT NULL DEFAULT 0 AFTER dpp,
    ADD COLUMN ppn_nominal DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER ppn_tarif;

ALTER TABLE retur_penjualan
    ADD COLUMN dpp DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER total,
    ADD COLUMN ppn_tarif DECIMAL(5, 2) NOT NULL DEFAULT 0 AFTER dpp,
    ADD COLUMN ppn_nominal DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER ppn_tarif;

ALTER TABLE retur_pembelian
    ADD COLUMN dpp DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER total,
    ADD COLUMN ppn_tarif DECIMAL(5, 2) NOT NULL DEFAULT 0 AFTER dpp,
    ADD COLUMN ppn_nominal DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER ppn_tarif;

ALTER TABLE retur_pembelian_detail
    ADD COLUMN hpp DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER harga;

UPDATE pembelian SET dpp = total WHERE dpp = 0;
UPDATE penjualan SET dpp = total WHERE dpp = 0;
UPDATE retur_penjualan SET dpp = total WHERE dpp = 0;
UPDATE retur_pembelian SET dpp = total WHERE dpp = 0;

INSERT IGNORE INTO pengaturan (nama, nilai, keterangan) VALUES
('ppn_aktif', '1', 'Aktifkan PPN pada dokumen baru'),
('ppn_tarif', '12.00', 'Tarif PPN dalam persen'),
('ppn_dpp_faktor', '1.0000', 'Faktor DPP: 1 = harga penuh, 0.9167 = 11/12'),
('metode_hpp', 'fifo', 'Metode biaya persediaan');

-- Existing stock becomes the opening FIFO layer at its recorded purchase price.
INSERT INTO stok_layer (produk_id, tanggal, ref_type, ref_id, ref_no, qty_masuk, qty_sisa, harga_satuan)
SELECT p.id, COALESCE(p.created_at, NOW()), 'opening', NULL, 'SALDO-AWAL', p.stok, p.stok, p.harga_beli
FROM produk p
LEFT JOIN stok_layer l ON l.produk_id = p.id
WHERE p.stok > 0 AND l.id IS NULL;
