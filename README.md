# Sistem ERP Terpadu — Aplikasi ERP Persediaan

Aplikasi ERP berbasis **PHP Native + PDO + MySQL/MariaDB + Bootstrap 5** untuk
mengelola produk, supplier/customer, PO, SO, stok, pembayaran, dan laporan keuangan.
Dashboard merangkum aktivitas operasional dengan tampilan responsif dan animasi yang
memperhatikan pengaturan reduced motion. Perubahan stok dan kas dijalankan dalam
**database transaction** (`beginTransaction` / `commit` / `rollBack`) agar konsisten.

> Nama aplikasi yang tampil di antarmuka adalah **Sistem ERP Terpadu**. Nama folder,
> database, dan repository tetap `db_erp_sap` agar instalasi yang sudah berjalan tidak rusak.

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-0f7a5a.svg" alt="MIT License"></a>
  <a href="https://github.com/antonocik/db_erp_sap/actions/workflows/ci.yml"><img src="https://github.com/antonocik/db_erp_sap/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <img src="https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.0+">
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?logo=mysql&logoColor=white" alt="MySQL / MariaDB">
  <img src="https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white" alt="Bootstrap 5">
</p>

<p align="center">
  <img src="docs/screenshots/dashboard.png" alt="Dashboard Sistem ERP Terpadu dengan ringkasan penjualan, pembelian, produk, dan peringatan stok" width="100%">
</p>

<p align="center"><em>Dashboard operasional: ringkasan penjualan, pembelian, nilai persediaan, dan peringatan stok.</em></p>

---

## 1. Fitur

| Modul | Fitur |
| --- | --- |
| Login & hak akses | Login terpisah (`login.php` + `proses_login.php`), `password_verify`, CSRF, throttle percobaan berbasis `login_history`, idle timeout 30 menit, security headers/CSP, password policy 8+ karakter, foto profil di **Profil & Keamanan**, serta opsi **wajib ganti password** saat login berikutnya; tabel `roles` + permissions granular, 4 role: Admin, Staff Gudang, Staff Purchasing, Staff Sales |
| Master Produk | CRUD produk (SKU, barcode, kategori, satuan PCS/KG/BOX, harga beli, harga jual, stok, stok minimum/maksimum, rak), soft delete, tabel interaktif, penyesuaian stok otomatis masuk kartu stok |
| Supplier & Customer | CRUD mitra dalam satu halaman dengan tab, kode otomatis (SUP-xxx / CUS-xxx), NPWP, termin hari, dan limit kredit customer |
| Pembelian (PO) | Buat PO multi-item dinamis, status Draft → **Partially Received** → Completed, penerimaan bertahap dengan **Goods Receipt** (`penerimaan_barang`), input batch/expiry, tutup sisa PO; saat penerimaan, stok dan jurnal double-entry diperbarui |
| Penjualan (SO) | Buat SO multi-item, validasi stok di browser **dan** server, pemindaian barcode, cek limit kredit customer, tombol **Proses & Kirim** mengurangi stok dengan FEFO, membuat mutasi + jurnal double-entry + invoice |
| Invoice | Halaman cetak `cetak_invoice.php` siap print / simpan PDF, termasuk status bayar, jatuh tempo, sisa tagihan, dan terbilang |
| Pembayaran | Catat pembayaran piutang customer / utang supplier secara penuh atau bertahap; status bayar dan total dibayar diperbarui otomatis + jurnal kas |
| Retur | Retur penjualan dan retur pembelian dengan sumber SO/PO, penyesuaian stok otomatis, jurnal kas, dan jurnal double-entry |
| Multi-Gudang | Saldo per gudang, pilihan lokasi PO/SO/opname, transfer antar gudang dengan mutasi dua arah, saldo agregat tetap direkonsiliasi |
| Batch & barcode | Input scanner barcode pada PO/SO, lookup barcode, peta batch/expiry, pelacakan mutasi batch, FEFO saat pengeluaran dan blokir batch kedaluwarsa |
| Stock Opname | Sesi hitung fisik per gudang, simpan hasil, dan sesuaikan saldo fisik terkini + mutasi `opname` |
| Saran Pengadaan | Hitung kebutuhan restock dari stok minimum/maksimum dan PO terbuka, lalu buat PO Draft untuk ditinjau |
| Aging Piutang & Utang | Kelompokkan saldo terbuka berdasarkan jatuh tempo dan ekspor laporan CSV; Sales melihat piutang dan Purchasing melihat utang sesuai hak akses |
| Persetujuan | PO/SO bernilai minimal Rp 10.000.000 menunggu persetujuan Admin terpisah sebelum penerimaan/pengiriman |
| Lampiran Transaksi | Dokumen pendukung PDF/JPG/PNG maksimal 8 MB disimpan di luar web root dan disajikan setelah pemeriksaan hak akses |
| Jurnal Keuangan | Buku kas dari pembayaran piutang/utang, retur, dan entri manual; filter tanggal, export CSV, print PDF, sinkronisasi pembayaran |
| Buku Besar | Chart of accounts, jurnal debit/kredit seimbang, laporan saldo akun; posting akrual otomatis saat penerimaan PO, pengiriman SO, pembayaran, dan retur |
| Laba Rugi | Omzet, HPP, laba kotor, beban operasional, laba bersih, margin, arus kas; filter tanggal, export CSV, print PDF |
| Manajemen User | CRUD user, unggah foto profil JPG/PNG/WebP (maks. 2 MB), atur role, editor hak akses granular per role, aktif/nonaktif, proteksi Admin terakhir |
| Profil Perusahaan | Admin dapat mengubah nama, alamat, telepon, email, NPWP, serta informasi rekening yang dicetak pada invoice dan laporan |
| Audit Log | Rekam login, perubahan master data, transaksi, pembayaran, retur, opname, dan user; filter modul/aksi/tanggal |

Panduan langkah demi langkah untuk Gudang, Purchasing, Sales, Keuangan, dan Admin tersedia
dalam [format Markdown](docs/panduan-penggunaan-departemen.md) dan
[PDF](docs/panduan-penggunaan-departemen.pdf). Panduan tersebut mengikuti izin role
bawaan dan menjelaskan batas modul yang belum tersedia.

---

## 2. Tampilan Aplikasi

Antarmuka memakai tema sage yang terang, panel transparan dengan efek blur, cahaya latar
ambient yang bergerak perlahan, serta sorotan lembut pada kartu interaktif. Di layar kecil,
dashboard menggunakan dock navigasi bawah dan kartu ringkasan yang lebih lapang. Animasi
masuk, hover, dan navigasi menghormati preferensi `prefers-reduced-motion`. Tabel interaktif,
modal Bootstrap, dan menu sesuai hak akses tetap digunakan.

| Login | Dashboard |
| --- | --- |
| <img src="docs/screenshots/login.png" alt="Halaman login dengan panel visual dan formulir kredensial"> | <img src="docs/screenshots/dashboard.png" alt="Dashboard ringkasan operasional, piutang, utang, dan peringatan stok"> |
| **Master Produk** | **Supplier & Customer** |
| <img src="docs/screenshots/produk.png" alt="Halaman Master Produk dengan tabel interaktif dan modal tambah produk"> | <img src="docs/screenshots/mitra.png" alt="Halaman Supplier dan Customer dengan tab dan tabel CRUD"> |
| **Purchase Order** | **Sales Order** |
| <img src="docs/screenshots/pembelian.png" alt="Daftar Purchase Order dengan status penerimaan dan pembayaran"> | <img src="docs/screenshots/penjualan.png" alt="Daftar Sales Order dengan status pengiriman dan invoice"> |
| **Pembayaran** | **Kartu Stok** |
| <img src="docs/screenshots/pembayaran.png" alt="Halaman pembayaran piutang dengan sisa tagihan dan riwayat pembayaran"> | <img src="docs/screenshots/kartu-stok.png" alt="Laporan Kartu Stok dengan filter dan saldo berjalan"> |
| **Stock Opname** | **Retur Penjualan** |
| <img src="docs/screenshots/stock-opname.png" alt="Riwayat stock opname dengan nilai selisih dan status"> | <img src="docs/screenshots/retur.png" alt="Halaman retur penjualan dengan sumber Sales Order"> |
| **Jurnal Keuangan** | **Audit Log** |
| <img src="docs/screenshots/jurnal.png" alt="Buku jurnal kas masuk dan keluar dengan filter tanggal"> | <img src="docs/screenshots/audit-log.png" alt="Audit log aktivitas pengguna dan perubahan data"> |
| **Manajemen User** | **Invoice siap cetak** |
| <img src="docs/screenshots/users.png" alt="Manajemen user dengan role, status keamanan, dan editor hak akses"> | <img src="docs/screenshots/invoice.png" alt="Contoh invoice penjualan siap cetak dengan rincian produk dan total"> |

<p align="center">
  <img src="docs/screenshots/profil.png" alt="Halaman Profil dan Keamanan untuk mengganti password secara mandiri" width="100%">
</p>
<p align="center"><em>Profil &amp; Keamanan: ganti password mandiri dengan kebijakan password yang kuat.</em></p>

Foto profil dapat diunggah atau diganti dari **Profil & Keamanan**. Admin juga dapat
menambahkan foto saat membuat atau mengedit akun di **Manajemen User**. Foto berformat
JPG, PNG, atau WebP, maksimal 2 MB; jika belum ada foto, aplikasi menampilkan inisial nama.


## 3. Kebutuhan Sistem

- PHP **8.0+** (diuji pada PHP 8.4) dengan ekstensi `pdo_mysql` (aktif default di XAMPP/Laragon)
- MySQL 5.7+ / MariaDB 10.3+
- Browser modern
- Koneksi internet untuk CDN Bootstrap, Bootstrap Icons, DataTables, jQuery, serta font
  Plus Jakarta Sans & IBM Plex Mono (opsional: unduh aset tersebut ke `assets/` bila ingin
  sepenuhnya offline)

Tidak memerlukan Composer maupun Node.js.

Cek prasyarat dari terminal:

```bash
php -v
php -m | grep pdo_mysql     # Linux/macOS
php -m | findstr pdo_mysql  # Windows CMD
```

Jika `pdo_mysql` belum muncul di XAMPP, buka `php.ini`, hapus tanda `;` pada
`extension=pdo_mysql`, lalu restart Apache. Ekstensi `fileinfo` juga diperlukan untuk
memvalidasi tipe konten lampiran.

---

## 4. Struktur Folder

```
db_erp_sap/
├── config/
│   ├── config.php          # konstanta aplikasi, session, helper, auth, CSRF
│   └── database.php        # koneksi PDO (ubah kredensial di sini)
├── database/
│   ├── db_erp_sap.sql      # skema + data contoh
│   ├── migrate.php         # runner migrasi idempotent
│   ├── seed_1500_demo.sql  # seed data demo tambahan
│   ├── seed_1500_demo.php  # runner seed data demo transaksional
│   ├── migrations/         # migrasi kontrol operasional, multi-gudang, batch, dan akuntansi
│   ├── backup.php          # backup mysqldump + checksum + retensi
│   └── restore.php         # restore dengan konfirmasi --yes
├── docs/
│   ├── ERD.md              # relasi tabel & catatan desain
│   ├── panduan-penggunaan-departemen.md # prosedur kerja per fungsi
│   ├── panduan-penggunaan-departemen.pdf # versi PDF siap dibagikan
│   └── screenshots/        # gambar dokumentasi untuk README
├── storage/
│   ├── logs/               # log aplikasi (opsional)
│   ├── uploads/avatars/    # foto profil (diabaikan Git; tidak boleh publik)
│   └── backups/            # dump cadangan (diabaikan git)
├── assets/
│   ├── css/style.css
│   └── js/app.js
├── includes/
│   ├── header.php          # layout atas + topbar
│   ├── sidebar.php         # menu (difilter sesuai role)
│   ├── user_avatar.php     # validasi, penyimpanan, dan render foto profil
│   └── footer.php          # penutup layout + library JS
├── avatar.php              # sajikan foto profil untuk pengguna berwenang
├── login.php               # halaman login
├── proses_login.php        # verifikasi password + session
├── profil.php              # profil & ganti password mandiri
├── logout.php
├── index.php               # dashboard
├── produk.php
├── mitra.php
├── pembelian.php
├── penjualan.php
├── gudang.php              # master lokasi gudang
├── transfer_stok.php       # transfer stok antar gudang
├── pembayaran.php          # piutang customer / utang supplier
├── aging.php               # laporan umur piutang & utang
├── saran_pengadaan.php     # rekomendasi restock dan pembuatan PO draft
├── persetujuan.php         # antrian persetujuan Admin
├── lampiran.php            # unggah privat dan unduh dokumen transaksi
├── batch.php               # batch/expiry, rekonsiliasi, dan FEFO
├── barcode.php             # pencarian barcode untuk scanner
├── retur.php               # retur penjualan & pembelian
├── stock_opname.php        # hitung fisik & penyesuaian stok
├── cetak_invoice.php
├── kartu_stok.php
├── jurnal_keuangan.php
├── buku_besar.php          # chart of accounts dan jurnal double-entry
├── laporan_labarugi.php
├── manajemen_user.php
├── audit_log.php
├── tests/                  # integration + HTTP smoke tests
├── .github/workflows/      # CI (lint, MySQL, tests, backup smoke)
├── LICENSE                 # lisensi MIT
└── README.md
```

### Skema database

| Modul | Tabel |
| --- | --- |
| Master data | `roles`, `users`, `mitra` (supplier/customer), `produk` |
| Purchasing | `pembelian`, `pembelian_detail`, `penerimaan_barang`, `penerimaan_barang_detail`, `approval_requests` |
| Inventory | `gudang`, `stok_gudang`, `transfer_stok`, `transfer_stok_detail`, `inventory_lots`, `lot_movements`, `mutasi_stok`, `stock_opname`, `stock_opname_detail`; `produk.stok` remains the aggregate balance |
| Sales & finance | `penjualan`, `penjualan_detail`, `pembayaran`, `jurnal_keuangan`, `accounts`, `journal_entries`, `journal_entry_lines` |
| Dokumen | `transaction_attachments` (metadata; files are stored outside the web root) |
| Retur | `retur_penjualan`, `retur_penjualan_detail`, `retur_pembelian`, `retur_pembelian_detail` |
| Kontrol & audit | `document_sequences`, `schema_migrations`, `audit_log`, `login_history` |

Relasi utama dan catatan desain tersedia di [`docs/ERD.md`](docs/ERD.md).

---

## 5. Instalasi di XAMPP (Windows)

1. **Unduh & pasang XAMPP** dari <https://www.apachefriends.org>, lalu buka **XAMPP Control Panel**
   dan klik **Start** pada **Apache** dan **MySQL**.
2. **Salin folder aplikasi** ke `C:\xampp\htdocs\db_erp_sap`
   (pastikan file `index.php` berada langsung di dalam folder tersebut).
3. **Impor database**:
   - Buka <http://localhost/phpmyadmin>
   - Klik tab **Import** → **Choose File** → pilih `database/db_erp_sap.sql`
   - Klik **Go**. File SQL sudah membuat database `db_erp_sap` beserta tabel dan data contoh.
   - Untuk menambahkan dataset demo besar, jalankan `php database/seed_1500_demo.php` dari folder aplikasi.
4. **Periksa koneksi** di `config/database.php`:
   ```php
   define('DB_HOST', '127.0.0.1');
   define('DB_PORT', '3306');
   define('DB_NAME', 'db_erp_sap');
   define('DB_USER', 'root');
   define('DB_PASS', '');   // XAMPP default: kosong
   ```
5. **Buka aplikasi**: <http://localhost/db_erp_sap/login.php>
6. **Masuk dengan akun demo**:

   | Username | Password | Role |
   | --- | --- | --- |
   | `admin` | `admin123` | Admin |
   | `gudang` | `gudang123` | Staff Gudang |
   | `purchasing` | `purchasing123` | Staff Purchasing |
   | `sales` | `sales123` | Staff Sales |

7. **Setelah berhasil masuk**, segera:
   - Ganti password akun Anda melalui menu **Profil & Keamanan**.
   - Atur foto profil dari halaman **Profil & Keamanan**; Admin dapat mengatur foto pengguna
     lain melalui **Manajemen User**.
   - Ganti password akun demo lain melalui **Manajemen User**; aktifkan opsi
     **Wajib ganti password saat login berikutnya** untuk akun yang dibagikan.
   - Sesuaikan identitas perusahaan pada `config/config.php`
     (`APP_COMPANY`, `APP_COMPANY_ADDRESS`, `APP_COMPANY_PHONE`, `APP_COMPANY_EMAIL`).

> Jika MySQL XAMPP memakai port lain (mis. 3307), ubah `DB_PORT` sesuai konfigurasi.
>
> **Tanggal data demo** dibuat relatif terhadap tanggal import (hari ini, kemarin, 2 hari lalu,
> dan 30 hari lalu), sehingga dashboard serta laporan bulan berjalan langsung berisi data.

---

## 6. Instalasi di Laragon (Windows)

1. **Pasang Laragon** dari <https://laragon.org>, buka aplikasi, klik **Start All**
   (Apache/Nginx dan MySQL akan berjalan).
2. **Salin folder aplikasi** ke `C:\laragon\www\db_erp_sap`.
3. **Impor database**, pilih salah satu cara:
   - **HeidiSQL**: klik kanan tray Laragon → **Database** → jalankan HeidiSQL →
     **File → Run SQL file** → pilih `database/db_erp_sap.sql` → **Run**.
   - **Terminal Laragon**: jalankan
     ```bash
     mysql -u root < C:\laragon\www\db_erp_sap\database\db_erp_sap.sql
     ```
4. **Periksa** `config/database.php` (default Laragon: user `root`, password kosong).
5. **Buka** <http://db_erp_sap.test> (Laragon auto-virtualhost) atau
   <http://localhost/db_erp_sap/login.php>.
6. Login memakai akun demo pada tabel di atas, lalu ganti password.

### Alternatif tanpa Apache (PHP built-in server)

Dari folder aplikasi:

```bash
php -S localhost:8000
```

Buka <http://localhost:8000/login.php>. (Pastikan database sudah diimpor.)

### Verifikasi setelah instalasi

1. Pastikan **Apache** dan **MySQL** berstatus running.
2. Buka `http://localhost/db_erp_sap/login.php` (XAMPP) atau `http://db_erp_sap.test`
   (Laragon). Halaman login harus tampil dengan gaya Bootstrap.
3. Login sebagai `admin / admin123`. Dashboard harus menampilkan total penjualan,
   total pembelian, jumlah produk, dan peringatan stok menipis.
4. Buka **Master Produk** dan pastikan 6 produk contoh tampil. Buka **Supplier & Customer**
   dan cek tab Supplier/Customer.
5. Uji alur pembelian: **Purchase Order → Buat PO → Terima Barang**. Coba terima sebagian,
   pastikan status menjadi **Partially Received**, lalu terima sisanya. Stok produk harus
   bertambah dan muncul di **Kartu Stok**.
6. Uji alur penjualan: **Sales Order → Buat SO → Proses & Kirim**. Stok harus berkurang,
   invoice terbuka, dan SO muncul sebagai **piutang** di halaman **Pembayaran**.
7. Catat pembayaran sebagian di **Pembayaran → Piutang**, lalu lunasi. Status bayar SO harus
   berubah menjadi **Sebagian** lalu **Lunas**.
8. Buka **Laporan Laba Rugi**, terapkan filter tanggal, lalu coba **Export CSV** dan
   **Print / PDF**.
9. Buka **Manajemen User** sebagai Admin. Tambahkan satu pengguna percobaan, atur role, dan
   coba editor **Hak Akses Role**. Pastikan akun non-Admin tidak bisa membuka menu tersebut.
10. Buka **Audit Log** dan pastikan aktivitas login serta perubahan data tercatat.
11. Setelah semua berjalan, ganti password demo dan sesuaikan identitas perusahaan di
    `config/config.php`.

Jika folder `storage/logs` belum ada, buat folder tersebut dan pastikan dapat ditulis
oleh proses PHP/Apache. Detail error database akan dicatat di
`storage/logs/database.log` ketika `APP_DEBUG` bernilai `false`.

---

## 7. Migrasi Database untuk Instalasi Lama

Setelah memperbarui aplikasi yang sudah terpasang, jalankan migrasi untuk menyesuaikan skema
database, termasuk multi-gudang, batch, lampiran, persetujuan, dan buku besar. Migrasi bersifat
aditif dan tidak mengimpor ulang atau menghapus data:

```bash
cd db_erp_sap
php database/migrate.php
```

Runner menerapkan file di `database/migrations/` secara idempotent dan mencatat versinya
di tabel `schema_migrations`. Untuk instalasi baru, cukup impor `database/db_erp_sap.sql`;
file tersebut sudah memuat skema dan data awal terbaru. Dataset demo tambahan dapat dijalankan
setelah migrasi dengan `php database/seed_1500_demo.php`.

> Backup database sebelum migrasi: `mysqldump -u root -p db_erp_sap > backup.sql`.

Seed demo menambahkan 1.500 produk, 1.500 mitra (750 supplier dan 750 customer), serta 1.500
transaksi (500 PO selesai, 500 SO terkirim, dan 500 pembayaran). Transaksi demo memengaruhi stok,
piutang/utang, dan jurnal; gunakan hanya pada database demo/pengujian. Data dapat dilihat dan
diimpor ulang dari `database/seed_1500_demo.sql`.

Lampiran disimpan di direktori temporary PHP yang berada di luar document root. Untuk
penyimpanan permanen, atur `ERP_PRIVATE_UPLOAD_DIR` ke direktori persisten yang dapat ditulis
oleh proses PHP dan tidak dapat diakses langsung melalui web server.

---

## 8. Alur Penggunaan

### a. Menyiapkan master data
1. **Master Produk** → *Tambah Produk* → isi kode/SKU, nama, satuan, harga beli, harga jual, stok awal.
   Stok awal otomatis tercatat sebagai mutasi **Saldo Awal**.
2. **Supplier & Customer** → tambah supplier (tab Supplier) dan customer (tab Customer).
   Kode dibuat otomatis bila dikosongkan.

### b. Pembelian (Purchasing)
1. **Pembelian (PO)** → *Buat PO* → pilih supplier, tanggal, lalu *Tambah Item* (bisa banyak baris).
   Harga beli terisi otomatis dari master produk.
2. Simpan → PO berstatus **Draft** (stok belum berubah).
3. Pada daftar PO, klik **Terima Barang**. Isi qty yang benar-benar datang; qty boleh sebagian.
   Setiap penerimaan membuat dokumen **Goods Receipt**, menambah stok, mencatat mutasi
   `pembelian`, dan membuat jurnal **kas keluar**.
4. Bila baru sebagian diterima, status menjadi **Partially Received** dan sisa PO tetap terbuka.
   Gunakan tombol **kunci** untuk menutup PO bila sisa barang tidak akan diterima.
5. PO yang sudah Completed/Closed tidak dapat dihapus/diterima ulang (menjaga konsistensi ledger).

### c. Penjualan (Sales)
1. **Penjualan (SO)** → *Buat SO* → pilih customer dan item.
   Qty melebihi stok langsung ditandai merah dan tombol simpan dinonaktifkan;
   server juga memvalidasi ulang saat penyimpanan dan pengiriman.
2. Simpan → SO berstatus **Draft**.
3. Klik **Proses & Kirim** → stok berkurang, mutasi `penjualan` tercatat, status **Delivered**,
   nomor invoice dibuat, jurnal **kas masuk** tercatat, lalu diarahkan ke halaman invoice.
4. Invoice dapat dibuka ulang dari ikon printer pada daftar SO.

### d. Pembayaran, retur, dan stock opname
- **Pembayaran → Piutang**: pilih invoice/SO berstatus Delivered, isi nominal (boleh sebagian).
  Status bayar otomatis menjadi **Sebagian** atau **Lunas**, dan jurnal kas masuk dibuat.
- **Pembayaran → Utang**: cara yang sama untuk PO yang sudah Completed.
- **Retur Penjualan**: pilih SO sumber, isi qty yang dikembalikan, lalu selesaikan.
  Stok bertambah, mutasi `retur_penjualan` dan jurnal kas keluar tercatat.
- **Retur Pembelian**: pilih PO sumber, isi qty yang dikembalikan, lalu selesaikan.
  Stok berkurang, mutasi `retur_pembelian` dan jurnal kas masuk tercatat.
- **Stock Opname**: buat sesi, isi stok fisik, simpan, lalu selesaikan. Selisih otomatis
  menyesuaikan `produk.stok` dan tercatat sebagai mutasi `opname`.

### e. Laporan
- **Kartu Stok**: filter per produk/tanggal/jenis, lihat saldo berjalan dan ringkasan nilai persediaan.
- **Jurnal Keuangan**: buku kas dari pembayaran piutang/utang, retur, dan entri manual; filter tanggal, export CSV, print.
  Nilai penjualan/pembelian tetap dihitung di laporan laba rugi dan ringkasan piutang/utang, bukan diduplikasi ke kas.
- **Laporan Laba Rugi**: omzet − HPP = laba kotor; laba kotor + pendapatan lain − beban = laba bersih.
- **Audit Log**: telusuri login dan perubahan data berdasarkan modul, aksi, dan tanggal.

---

## 9. Matriks Hak Akses

| Kemampuan | Admin | Staff Gudang | Staff Purchasing | Staff Sales |
| --- | :-: | :-: | :-: | :-: |
| Dashboard, Kartu Stok, lihat master | ✔ | ✔ | ✔ | ✔ |
| Kelola produk | ✔ | – | ✔ | – |
| Kelola supplier & customer | ✔ | – | ✔ | ✔ |
| Buat Purchase Order | ✔ | – | ✔ | – |
| Terima barang (PO) | ✔ | ✔ | – | – |
| Buat Sales Order | ✔ | – | – | ✔ |
| Proses & kirim (SO) | ✔ | ✔ | – | ✔ |
| Pembayaran piutang | ✔ | – | – | ✔ |
| Pembayaran utang | ✔ | – | ✔ | – |
| Retur penjualan | ✔ | – | – | ✔ |
| Retur pembelian | ✔ | – | ✔ | – |
| Stock opname | ✔ | ✔ | – | – |
| Jurnal, Laba Rugi, Manajemen User, Audit Log | ✔ | – | – | – |

Menu dan tombol otomatis disembunyikan sesuai role; server tetap memeriksa hak akses pada
setiap aksi POST. Admin dapat mengubah daftar izin role lain melalui
**Manajemen User → Hak Akses Role**.

---

## 10. Catatan Teknis & Keamanan

- **Konsistensi stok**: `produk.stok` adalah saldo terkini; setiap perubahan (PO, SO, edit stok)
  juga menulis baris `mutasi_stok` dengan `stok_akhir`. Semua langkah berada dalam satu transaksi
  dan memakai `SELECT ... FOR UPDATE` untuk mencegah race condition.
- **Edit stok manual** di Master Produk otomatis dicatat sebagai mutasi `adjustment`,
  sehingga kartu stok tidak pernah selisih.
- **HPP** disimpan sebagai snapshot harga beli pada `penjualan_detail.hpp` saat pengiriman,
  sehingga laporan laba rugi tetap akurat meski harga produk berubah.
- **CSRF token** wajib pada semua form POST; password disimpan dengan `password_hash()` (bcrypt).
- **Cookie session** memakai `HttpOnly` + `SameSite=Lax` dan otomatis `Secure` bila diakses via HTTPS.
- **Security headers** (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`, CSP, dan HSTS saat HTTPS) dikirim dari `config/config.php`.
- **Foto profil** dibatasi ke berkas gambar JPG/PNG/WebP tervalidasi (maks. 2 MB,
  4.000 × 4.000 piksel, dan 16 megapiksel). Foto disimpan di `storage/uploads/avatars/`
  dengan nama acak dan disajikan melalui endpoint terautentikasi `avatar.php`, bukan sebagai
  berkas publik langsung. Folder penyimpanan dibuat otomatis saat foto pertama kali diunggah;
  proses PHP memerlukan izin tulis ke `storage/`.
- **Password policy** minimal 8 karakter, harus mengandung huruf besar, huruf kecil, dan angka.
  Password baru tidak boleh sama dengan password lama. Akun baru dan reset password oleh Admin
  dapat ditandai wajib ganti saat login berikutnya.
- **Jangan** memakai kredensial demo di server produksi. Untuk produksi, set kredensial lewat
  environment variable `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, matikan
  `display_errors`, dan ubah `APP_DEBUG` menjadi `false` di `config/config.php` agar detail
  error database tidak ditampilkan ke pengguna.
- **Nomor dokumen** dibuat otomatis dan unik: `PO/YYYYMMDD/0001`, `SO/YYYYMMDD/0001`,
  `INV/YYYYMMDD/0001`, `GR/YYYYMMDD/0001`, `PAY/YYYYMMDD/0001`, `RJ/YYYYMMDD/0001`,
  `RB/YYYYMMDD/0001`, dan `OPN/YYYYMMDD/0001`.
- **Login lockout** dihitung dari tabel `login_history` (5 kegagalan per username + IP dalam
  15 menit). Semua percobaan login dicatat, termasuk alasan gagal.
- **Audit trail** mencatat user, aksi, modul, tabel, data lama/baru, IP, dan user agent.
  Password/hash tidak pernah dimasukkan ke data audit.

### Backup & restore

Backup menggunakan `mysqldump` dan menyimpan checksum SHA-256. File disimpan di
`storage/backups/` dan tidak masuk version control.

```bash
# Backup manual (retensi default 14 file)
php database/backup.php

# Simpan 30 backup terakhir
php database/backup.php --keep=30

# Restore setelah backup diverifikasi
php database/restore.php --file=storage/backups/db_erp_sap_YYYYmmdd_HHMMSS.sql --yes
```

Contoh cron harian pukul 02.00:

```cron
0 2 * * * cd /path/to/db_erp_sap && DB_USER=erp DB_PASS=secret /usr/bin/php database/backup.php --keep=30 >> storage/logs/backup.log 2>&1
```

Selalu uji restore di database terpisah sebelum mengandalkan backup produksi. Restore
menimpa database yang sedang aktif dan meminta flag `--yes`.

### CI

Workflow `.github/workflows/ci.yml` menjalankan:

- `php -l` untuk seluruh file PHP
- import schema MySQL 8
- migrasi idempoten
- integration test `tests/run.php`
- backup smoke test
- HTTP smoke test seluruh halaman utama melalui `tests/http_smoke.sh`

Jalankan test lokal dengan database aktif:

```bash
DB_USER=root DB_PASS= php tests/run.php
php -S 127.0.0.1:8080 &
BASE_URL=http://127.0.0.1:8080 bash tests/http_smoke.sh
```

---

## 11. Troubleshooting

| Gejala | Penyebab & solusi |
| --- | --- |
| Halaman “Koneksi database gagal” | MySQL belum berjalan, database belum diimpor, atau kredensial di `config/database.php` salah |
| `Access denied for user 'root'` | Password MySQL berbeda; sesuaikan `DB_PASS` |
| `Unknown database 'db_erp_sap'` | Impor ulang `database/db_erp_sap.sql` |
| Foto profil gagal diunggah | Gunakan JPG/PNG/WebP, pastikan ukuran maksimal 2 MB dan proses PHP dapat menulis ke `storage/`; periksa juga `upload_max_filesize` dan `post_max_size` pada `php.ini` |
| Tabel tanpa gaya / pencarian tidak jalan | CDN diblokir; pastikan ada internet atau unduh library ke `assets/` |
| Halaman blank | Aktifkan `display_errors=On` di `php.ini`, cek versi PHP ≥ 8.0 |
| Port 3306 dipakai aplikasi lain | Ubah `DB_PORT` dan port MySQL di XAMPP/Laragon |
| Tanggal bergeser | Zona waktu diset `Asia/Jakarta` di `config/config.php`; ubah bila perlu |

---

## 12. Reset Data Demo

Untuk kembali ke kondisi awal (data contoh):

```bash
mysql -u root -p < database/db_erp_sap.sql
```

atau impor ulang file SQL melalui phpMyAdmin. **Perintah ini menghapus seluruh data yang ada.**

---

## 13. Lisensi

Proyek ini dilisensikan di bawah **MIT License**. Teks lengkap tersedia di
[`LICENSE`](LICENSE).

Copyright (c) 2026 antonocik

Anda bebas menggunakan, menyalin, memodifikasi, menggabungkan, menerbitkan,
mendistribusikan, mensublisensikan, dan/atau menjual salinan perangkat lunak ini,
dengan tetap menyertakan pemberitahuan hak cipta dan izin MIT pada semua salinan
atau bagian substansial dari perangkat lunak.
