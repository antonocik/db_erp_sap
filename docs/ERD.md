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

    pembelian ||--o{ pembayaran : "pembelian_id"
    penjualan ||--o{ pembayaran : "penjualan_id"

    penjualan ||--o{ retur_penjualan : "penjualan_id"
    retur_penjualan ||--|{ retur_penjualan_detail : "retur_id"
    pembelian ||--o{ retur_pembelian : "pembelian_id"
    retur_pembelian ||--|{ retur_pembelian_detail : "retur_id"

    stock_opname ||--|{ stock_opname_detail : "opname_id"

    gudang ||--o{ stok_gudang : "gudang_id"
    produk ||--o{ stok_gudang : "produk_id"
    gudang ||--o{ transfer_stok : "asal / tujuan"
    transfer_stok ||--|{ transfer_stok_detail : "transfer_id"
    produk ||--o{ transfer_stok_detail : "produk_id"
    gudang ||--o{ inventory_lots : "gudang_id"
    produk ||--o{ inventory_lots : "produk_id"
    inventory_lots ||--o{ lot_movements : "lot_id"

    users ||--o{ approval_requests : "requested_by / decision_by"
    users ||--o{ transaction_attachments : "uploaded_by"
    accounts ||--o{ journal_entry_lines : "account_id"
    journal_entries ||--|{ journal_entry_lines : "journal_entry_id"

    produk ||--o{ pembelian_detail : "produk_id"
    produk ||--o{ penerimaan_barang_detail : "produk_id"
    produk ||--o{ penjualan_detail : "produk_id"
    produk ||--o{ mutasi_stok : "produk_id"
    produk ||--o{ retur_penjualan_detail : "produk_id"
    produk ||--o{ retur_pembelian_detail : "produk_id"
    produk ||--o{ stock_opname_detail : "produk_id"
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
- **pembayaran**: menyimpan pembayaran piutang (`penjualan_id`) atau utang
  (`pembelian_id`); `tipe` menentukan sisi jurnal kas. Nominal boleh sebagian.
- **retur_penjualan / retur_pembelian**: dokumen retur berstatus Draft/Completed.
  Saat selesai, stok dan jurnal kas disesuaikan dalam satu transaksi.
- **stock_opname**: header sesi hitung fisik + detail `stok_sistem`, `stok_fisik`,
  dan `selisih`. Penyelesaian opname menulis mutasi `opname`.
- **mutasi_stok**: buku besar persediaan. `ref_type` + `ref_id` bersifat polimorfik
  (opening, pembelian, penjualan, retur_pembelian, retur_penjualan, opname, adjustment,
  transfer) dan `gudang_id` menyatakan lokasi mutasi. `produk.stok` adalah saldo agregat;
  jumlah `stok_gudang.qty` harus sama dengan saldo tersebut. Relasi referensi mutasi
  bersifat polimorfik sehingga tidak memakai FK langsung.
- **gudang / stok_gudang**: master lokasi aktif/default dan saldo setiap produk per gudang.
  PO, SO, opname, dan mutasi menyimpan lokasi terkait. `transfer_stok` dan detailnya
  menyimpan pemindahan antar lokasi; perpindahan membuat mutasi keluar dan masuk.
- **inventory_lots / lot_movements**: saldo batch per produk dan gudang, dengan kode,
  tanggal kedaluwarsa opsional, serta riwayat kuantitas masuk/keluar. Pengeluaran batch
  menggunakan FEFO dan mengecualikan batch kedaluwarsa pada transaksi normal.
- **approval_requests**: permintaan satu tingkat untuk PO/SO bernilai minimal
  `APPROVAL_THRESHOLD`; status ringkas juga disimpan pada dokumen. Relasi dokumen bersifat
  polimorfik sehingga tidak ada FK ke tabel PO/SO.
- **transaction_attachments**: metadata berkas transaksi dengan relasi dokumen polimorfik.
  Isi berkas disimpan di direktori privat di luar document root; endpoint aplikasi
  memeriksa autentikasi dan izin ketika berkas diunduh.
- **accounts / journal_entries / journal_entry_lines**: bagan akun dan jurnal akrual
  double-entry. Setiap jurnal memiliki baris debit/kredit yang harus seimbang; hubungan
  sumber ke transaksi bersifat polimorfik. Ini berbeda dari `jurnal_keuangan`, yang tetap
  menjadi jurnal kas.
- **jurnal_keuangan**: jurnal kas (cash basis), bukan jurnal akuntansi double-entry.
  Hanya mencatat pembayaran, retur, dan entri manual. Penjualan/pembelian tidak diposting
  lagi ke kas agar tidak double-count; keduanya dibaca langsung oleh laporan laba rugi.
  `ref_type` + `ref_id` polimorfik; entri manual memakai `ref_id = NULL`.
- **document_sequences**: penomoran dokumen per prefix + periode (YYYYMMDD), dilengkapi
  pengecekan unik terhadap tabel tujuan agar impor data lama tidak menabrak nomor.
- **audit_log / login_history**: jejak audit perubahan data dan seluruh percobaan login.
  `audit_log` menyimpan data lama/baru dalam JSON, tanpa password hash.
- **schema_migrations**: mencatat migrasi yang sudah dijalankan `database/migrate.php`.

## Modul lanjutan

- **Aging** dihitung dari dokumen PO/SO yang masih memiliki saldo dan tanggal jatuh tempo,
  bukan disimpan sebagai tabel terpisah.
- **Saran pengadaan** menghitung rekomendasi dari stok, batas minimum/maksimum, serta PO
  terbuka; hasilnya adalah PO Draft yang dapat ditinjau sebelum dikirim.
- **Barcode** menggunakan kolom barcode pada master `produk`; scanner bertindak sebagai
  input keyboard dan tidak menambah tabel khusus.
- Backup dan restore tetap mengikuti prosedur `database/backup.php` dan
  `database/restore.php`. Jalankan migrasi instalasi lama dengan
  `php database/migrate.php`; jangan impor ulang SQL dasar pada database produksi.
