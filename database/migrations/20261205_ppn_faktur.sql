-- Tax invoice identity for input/output VAT reporting.

ALTER TABLE pembelian
    ADD COLUMN no_faktur_pajak VARCHAR(40) NULL AFTER ppn_nominal,
    ADD COLUMN tanggal_faktur DATE NULL AFTER no_faktur_pajak;

ALTER TABLE penjualan
    ADD COLUMN no_faktur_pajak VARCHAR(40) NULL AFTER ppn_nominal,
    ADD COLUMN tanggal_faktur DATE NULL AFTER no_faktur_pajak;
