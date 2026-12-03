-- Per-line discounts. harga/subtotal remain net values so downstream
-- FIFO, returns, and invoice calculations need no special casing.

ALTER TABLE pembelian_detail
    ADD COLUMN diskon_persen DECIMAL(5, 2) NOT NULL DEFAULT 0 AFTER harga,
    ADD COLUMN diskon_nominal DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER diskon_persen;

ALTER TABLE penjualan_detail
    ADD COLUMN diskon_persen DECIMAL(5, 2) NOT NULL DEFAULT 0 AFTER harga,
    ADD COLUMN diskon_nominal DECIMAL(15, 2) NOT NULL DEFAULT 0 AFTER diskon_persen;
