# ERD & Relasi Database `db_erp_sap`

Dokumen ini merangkum relasi utama pada `database/db_erp_sap.sql`.

```mermaid
erDiagram
    roles ||--o{ users : "role_id"
    users ||--o{ pembelian : "created_by"
    users ||--o{ penjualan : "created_by"
    users ||--o{ penerimaan_barang : "diterima_oleh"

    mitra ||--o{ pembelian : "supplier_id"
    mitra ||--o{ penjualan : "customer_id"

    pembelian ||--|{ pembelian_detail : "pembelian_id"
    pembelian ||--o{ penerimaan_barang : "pembelian_id"
    penerimaan_barang ||--|{ penerimaan_barang_detail : "penerimaan_id"

    penjualan ||--|{ penjualan_detail : "penjualan_id"

    produk ||--o{ pembelian_detail : "produk_id"
    produk ||--o{ penerimaan_barang_detail : "produk_id"
    produk ||--o{ penjualan_detail : "produk_id"
    produk ||--o{ mutasi_stok : "produk_id"
```

## Catatan desain

- **roles → users**: `users.role_id` adalah FK ke `roles`. Kolom `users.role`
  diisi otomatis oleh trigger dari `role_id` agar pembacaan role tetap sederhana.
- **mitra**: satu tabel untuk supplier dan customer, dibedakan oleh `tipe`.
  Supplier dipakai `pembelian.supplier_id`, customer dipakai `penjualan.customer_id`.
- **pembelian → penerimaan_barang**: satu PO dapat memiliki lebih dari satu dokumen
  penerimaan. Penerimaan menambah `produk.stok` dan menulis `mutasi_stok`.
- **penjualan → invoice**: nomor invoice disimpan di `penjualan.invoice_no` dan
  dicetak melalui `cetak_invoice.php`; tidak ada tabel invoice terpisah agar alur
  sederhana tetap satu dokumen penjualan.
- **mutasi_stok**: buku besar persediaan. `ref_type` + `ref_id` bersifat polimorfik
  (opening, pembelian, penjualan, adjustment) sehingga tidak memakai FK langsung.
- **jurnal_keuangan**: jurnal kas (cash basis), bukan jurnal akuntansi double-entry.
  `ref_type` + `ref_id` juga polimorfik; entri manual memakai `ref_id = NULL`.
