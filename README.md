# Sistem ERP Terpadu — Aplikasi ERP Persediaan

Aplikasi ERP sederhana berbasis **PHP Native + PDO + MySQL/MariaDB + Bootstrap 5** untuk
mengelola master produk, supplier/customer, pembelian (PO), penjualan (SO), kartu stok,
jurnal kas, dan laporan laba rugi. Seluruh perubahan stok dan kas dijalankan di dalam
**database transaction** (`beginTransaction` / `commit` / `rollBack`) agar konsisten.

> Nama aplikasi yang tampil di antarmuka adalah **Sistem ERP Terpadu**. Nama folder,
> database, dan repository tetap `db_erp_sap` agar instalasi yang sudah berjalan tidak rusak.

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-0f7a5a.svg" alt="MIT License"></a>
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
| Login & hak akses | Login terpisah (`login.php` + `proses_login.php`), `password_verify`, CSRF, throttle percobaan berbasis `login_history`, idle timeout 30 menit, tabel `roles` + permissions granular, 4 role: Admin, Staff Gudang, Staff Purchasing, Staff Sales |
| Master Produk | CRUD produk (SKU, barcode, kategori, satuan PCS/KG/BOX, harga beli, harga jual, stok, stok minimum/maksimum, rak), soft delete, tabel interaktif, penyesuaian stok otomatis masuk kartu stok |
| Supplier & Customer | CRUD mitra dalam satu halaman dengan tab, kode otomatis (SUP-xxx / CUS-xxx), NPWP, termin hari, dan limit kredit customer |
| Pembelian (PO) | Buat PO multi-item dinamis, status Draft → **Partially Received** → Completed, penerimaan bertahap dengan **Goods Receipt** (`penerimaan_barang`), tutup sisa PO, tombol **Terima Barang** + tambah stok + mutasi + jurnal kas keluar |
| Penjualan (SO) | Buat SO multi-item, validasi stok di browser **dan** server, cek limit kredit customer, tombol **Proses & Kirim** mengurangi stok + mutasi + jurnal kas masuk + invoice |
| Invoice | Halaman cetak `cetak_invoice.php` siap print / simpan PDF, termasuk status bayar, jatuh tempo, sisa tagihan, dan terbilang |
| Pembayaran | Catat pembayaran piutang customer / utang supplier secara penuh atau bertahap; status bayar dan total dibayar diperbarui otomatis + jurnal kas |
| Retur | Retur penjualan dan retur pembelian dengan sumber SO/PO, penyesuaian stok otomatis, dan jurnal kas |
| Stock Opname | Sesi hitung fisik per produk, simpan hasil, dan selesaikan untuk menyesuaikan stok + mutasi `opname` |
| Kartu Stok | Riwayat mutasi masuk/keluar dari pembelian, penjualan, retur, dan opname; filter produk + rentang tanggal + jenis mutasi, saldo berjalan |
| Jurnal Keuangan | Buku kas dari pembayaran piutang/utang, retur, dan entri manual; filter tanggal, export CSV, print PDF, sinkronisasi pembayaran |
| Laba Rugi | Omzet, HPP, laba kotor, beban operasional, laba bersih, margin, arus kas; filter tanggal, export CSV, print PDF |
| Manajemen User | CRUD user, atur role, editor hak akses granular per role, aktif/nonaktif, proteksi Admin terakhir |
| Audit Log | Rekam login, perubahan master data, transaksi, pembayaran, retur, opname, dan user; filter modul/aksi/tanggal |

---

## 2. Tampilan Aplikasi

Antarmuka memakai tema hijau operasional yang konsisten di seluruh modul, dengan tabel
interaktif, modal Bootstrap, dan layout responsif untuk desktop maupun mobile.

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
| <img src="docs/screenshots/users.png" alt="Manajemen user dengan role dan editor hak akses"> | <img src="docs/screenshots/invoice.png" alt="Contoh invoice penjualan siap cetak dengan rincian produk dan total"> |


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
`extension=pdo_mysql`, lalu restart Apache.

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
│   ├── migrations/         # migrasi tambahan (payment permission, dll.)
│   └── backups/            # tempat menyimpan dump cadangan
├── docs/
│   ├── ERD.md              # relasi tabel & catatan desain
│   └── screenshots/        # gambar dokumentasi untuk README
├── storage/
│   └── logs/               # log aplikasi (opsional)
├── assets/
│   ├── css/style.css
│   └── js/app.js
├── includes/
│   ├── header.php          # layout atas + topbar
│   ├── sidebar.php         # menu (difilter sesuai role)
│   └── footer.php          # penutup layout + library JS
├── login.php               # halaman login
├── proses_login.php        # verifikasi password + session
├── logout.php
├── index.php               # dashboard
├── produk.php
├── mitra.php
├── pembelian.php
├── penjualan.php
├── pembayaran.php          # piutang customer / utang supplier
├── retur.php               # retur penjualan & pembelian
├── stock_opname.php        # hitung fisik & penyesuaian stok
├── cetak_invoice.php
├── kartu_stok.php
├── jurnal_keuangan.php
├── laporan_labarugi.php
├── manajemen_user.php
├── audit_log.php
├── LICENSE                 # lisensi MIT
└── README.md
```

### Skema database

| Modul | Tabel |
| --- | --- |
| Master data | `roles`, `users`, `mitra` (supplier/customer), `produk` |
| Purchasing | `pembelian`, `pembelian_detail`, `penerimaan_barang`, `penerimaan_barang_detail` |
| Inventory | `mutasi_stok`, `stock_opname`, `stock_opname_detail` + kolom `produk.stok` untuk saldo terkini |
| Sales & finance | `penjualan`, `penjualan_detail`, `pembayaran`, `jurnal_keuangan` |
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
   - Ganti semua password demo melalui menu **Manajemen User**.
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

Jika database sudah pernah diimpor sebelum modul pembayaran/retur/opname ditambahkan:

```bash
cd db_erp_sap
php database/migrate.php
```

Runner akan menerapkan file di `database/migrations/` secara idempotent dan mencatat
versinya di tabel `schema_migrations`. Untuk instalasi baru, cukup impor
`database/db_erp_sap.sql`; semua migrasi sudah termasuk di dalamnya.

> Backup database sebelum migrasi: `mysqldump -u root -p db_erp_sap > backup.sql`.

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

---

## 11. Troubleshooting

| Gejala | Penyebab & solusi |
| --- | --- |
| Halaman “Koneksi database gagal” | MySQL belum berjalan, database belum diimpor, atau kredensial di `config/database.php` salah |
| `Access denied for user 'root'` | Password MySQL berbeda; sesuaikan `DB_PASS` |
| `Unknown database 'db_erp_sap'` | Impor ulang `database/db_erp_sap.sql` |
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
