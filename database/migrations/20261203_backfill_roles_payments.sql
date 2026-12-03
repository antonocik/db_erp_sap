-- =====================================================================
--  Backfill data lama setelah migrasi kontrol operasional.
-- =====================================================================

UPDATE roles
SET permissions = '["*"]'
WHERE kode = 'admin';

UPDATE roles
SET permissions = '["inventory.read","inventory.receive","inventory.opname","sales.read","sales.deliver","purchasing.read","retur.read"]'
WHERE kode = 'gudang';

UPDATE roles
SET permissions = '["master.produk.manage","master.mitra.manage","purchasing.read","purchasing.create","purchasing.return","finance.payment.supplier","inventory.read","retur.read","reports.read"]'
WHERE kode = 'purchasing';

UPDATE roles
SET permissions = '["master.mitra.manage","sales.read","sales.create","sales.deliver","sales.return","finance.payment.customer","inventory.read","retur.read","reports.read"]'
WHERE kode = 'sales';

UPDATE pembelian_detail d
JOIN pembelian p ON p.id = d.pembelian_id
SET d.qty_diterima = d.qty
WHERE p.status = 'Completed'
  AND d.qty_diterima = 0;

UPDATE pembelian p
SET p.status_bayar = 'Lunas',
    p.total_dibayar = p.total
WHERE p.status = 'Completed'
  AND p.total_dibayar = 0
  AND EXISTS (
      SELECT 1 FROM jurnal_keuangan j
      WHERE j.ref_type = 'pembelian' AND j.ref_id = p.id
  );

UPDATE penjualan p
SET p.status_bayar = 'Lunas',
    p.total_dibayar = p.total
WHERE p.status = 'Delivered'
  AND p.total_dibayar = 0
  AND EXISTS (
      SELECT 1 FROM jurnal_keuangan j
      WHERE j.ref_type = 'penjualan' AND j.ref_id = p.id
  );

INSERT INTO pembayaran
    (tipe, pembelian_id, tanggal, nominal, metode, catatan, created_by, created_at)
SELECT 'utang', p.id, p.received_at, p.total, 'transfer',
       'Backfill pembayaran dari jurnal kas lama', p.created_by, COALESCE(p.received_at, NOW())
FROM pembelian p
WHERE p.status = 'Completed'
  AND p.total_dibayar = p.total
  AND NOT EXISTS (
      SELECT 1 FROM pembayaran b WHERE b.pembelian_id = p.id
  );

INSERT INTO pembayaran
    (tipe, penjualan_id, tanggal, nominal, metode, catatan, created_by, created_at)
SELECT 'piutang', p.id, p.delivered_at, p.total, 'transfer',
       'Backfill pembayaran dari jurnal kas lama', p.created_by, COALESCE(p.delivered_at, NOW())
FROM penjualan p
WHERE p.status = 'Delivered'
  AND p.total_dibayar = p.total
  AND NOT EXISTS (
      SELECT 1 FROM pembayaran b WHERE b.penjualan_id = p.id
  );

INSERT INTO schema_migrations (version)
VALUES ('20261203_backfill_roles_payments')
ON DUPLICATE KEY UPDATE version = version;
