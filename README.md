# db_erp_sap — Aplikasi ERP Persediaan

Aplikasi ERP sederhana berbasis **PHP Native + PDO + MySQL/MariaDB + Bootstrap 5** untuk
mengelola master produk, supplier/customer, pembelian (PO), penjualan (SO), kartu stok,
jurnal kas, dan laporan laba rugi. Seluruh perubahan stok dan kas dijalankan di dalam
**database transaction** (`beginTransaction` / `commit` / `rollBack`) agar konsisten.

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-0f7a5a.svg" alt="MIT License"></a>
  <img src="https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.0+">
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?logo=mysql&logoColor=white" alt="MySQL / MariaDB">
  <img src="https://img.shields.io/badge/Bootstrap-5.3-7952B3?logo=bootstrap&logoColor=white" alt="Bootstrap 5">
</p>

<p align="center">
  <img src="docs/screenshots/dashboard.png" alt="Dashboard ERP db_erp_sap dengan ringkasan penjualan, pembelian, produk, dan peringatan stok" width="100%">
</p>

<p align="center"><em>Dashboard operasional: ringkasan penjualan, pembelian, nilai persediaan, dan peringatan stok.</em></p>

---

## 1. Fitur

| Modul | Fitur |
| --- | --- |
| Login & hak akses | Login terpisah (`login.php` + `proses_login.php`), `password_verify`, CSRF, throttle percobaan, idle timeout 30 menit, tabel `roles` + permissions, 4 role: Admin, Staff Gudang, Staff Purchasing, Staff Sales |
| Master Produk | CRUD produk (SKU, nama, satuan PCS/KG/BOX, harga beli, harga jual, stok), tabel interaktif, penyesuaian stok otomatis masuk kartu stok |
| Supplier & Customer | CRUD mitra dalam satu halaman dengan tab, kode otomatis (SUP-xxx / CUS-xxx) |
| Pembelian (PO) | Buat PO multi-item dinamis, status Draft → Completed, tombol **Terima Barang** membuat dokumen **Goods Receipt** (`penerimaan_barang`) + menambah stok + mutasi + jurnal kas keluar |
| Penjualan (SO) | Buat SO multi-item, validasi stok di browser **dan** server, tombol **Proses & Kirim** mengurangi stok + mutasi + jurnal kas masuk + invoice |
| Invoice | Halaman cetak `cetak_invoice.php` siap print / simpan PDF, termasuk terbilang |
| Kartu Stok | Riwayat mutasi masuk/keluar, filter produk + rentang tanggal + jenis mutasi, saldo berjalan |
| Jurnal Keuangan | Otomatis dari PO/SO selesai, entri manual, filter tanggal, export CSV, print PDF, sinkronisasi ulang |
| Laba Rugi | Omzet, HPP, laba kotor, beban operasional, laba bersih, margin, arus kas; filter tanggal, export CSV, print PDF |
| Manajemen User | CRUD user, atur role, aktif/nonaktif, proteksi Admin terakhir |

---

## 2. Tampilan Aplikasi

Antarmuka memakai tema hijau operasional yang konsisten di seluruh modul, dengan tabel
interaktif, modal Bootstrap, dan layout responsif untuk desktop maupun mobile.

| Login | Master Produk |
| --- | --- |
| <img src="docs/screenshots/login.png" alt="Halaman login dengan panel visual dan formulir kredensial"> | <img src="docs/screenshots/produk.png" alt="Halaman Master Produk dengan tabel interaktif dan modal tambah produk"> |
| **Supplier & Customer** | **Kartu Stok** |
| <img src="docs/screenshots/mitra.png" alt="Halaman Supplier dan Customer dengan tab dan tabel CRUD"> | <img src="docs/screenshots/kartu-stok.png" alt="Laporan Kartu Stok dengan filter dan saldo berjalan"> |

### Invoice siap cetak

<img src="docs/screenshots/invoice.png" alt="Contoh invoice penjualan siap cetak dengan rincian produk dan total" width="100%">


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
├── cetak_invoice.php
├── kartu_stok.php
├── jurnal_keuangan.php
├── laporan_labarugi.php
├── manajemen_user.php
├── LICENSE                 # lisensi MIT
└── README.md
```

### Skema database

| Modul | Tabel |
| --- | --- |
| Master data | `roles`, `users`, `mitra` (supplier/customer), `produk` |
| Purchasing | `pembelian`, `pembelian_detail`, `penerimaan_barang`, `penerimaan_barang_detail` |
| Inventory | `mutasi_stok` + kolom `produk.stok` untuk saldo terkini |
| Sales & finance | `penjualan`, `penjualan_detail`, `jurnal_keuangan` |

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
5. Uji alur pembelian: **Purchase Order → Buat PO → Terima Barang**. Stok produk harus
   bertambah dan muncul di **Kartu Stok**.
6. Uji alur penjualan: **Sales Order → Buat SO → Proses & Kirim**. Stok harus berkurang,
   invoice terbuka, dan transaksi muncul di **Jurnal Keuangan**.
7. Buka **Laporan Laba Rugi**, terapkan filter tanggal, lalu coba **Export CSV** dan
   **Print / PDF**.
8. Buka **Manajemen User** sebagai Admin, tambahkan satu pengguna percobaan, atur role,
   lalu hapus kembali. Pastikan akun non-Admin tidak bisa membuka menu tersebut.
9. Setelah semua berjalan, ganti password demo dan sesuaikan identitas perusahaan di
   `config/config.php`.

Jika folder `storage/logs` belum ada, buat folder tersebut dan pastikan dapat ditulis
oleh proses PHP/Apache. Detail error database akan dicatat di
`storage/logs/database.log` ketika `APP_DEBUG` bernilai `false`.

---

## 7. Alur Penggunaan

### a. Menyiapkan master data
1. **Master Produk** → *Tambah Produk* → isi kode/SKU, nama, satuan, harga beli, harga jual, stok awal.
   Stok awal otomatis tercatat sebagai mutasi **Saldo Awal**.
2. **Supplier & Customer** → tambah supplier (tab Supplier) dan customer (tab Customer).
   Kode dibuat otomatis bila dikosongkan.

### b. Pembelian (Purchasing)
1. **Pembelian (PO)** → *Buat PO* → pilih supplier, tanggal, lalu *Tambah Item* (bisa banyak baris).
   Harga beli terisi otomatis dari master produk.
2. Simpan → PO berstatus **Draft** (stok belum berubah).
3. Pada daftar PO, klik **Terima Barang** → dalam satu transaksi:
   stok bertambah, mutasi `pembelian` tercatat, status menjadi **Completed**,
   dan jurnal **kas keluar** dibuat.
4. PO yang sudah Completed tidak dapat dihapus/diterima ulang (menjaga konsistensi ledger).

### c. Penjualan (Sales)
1. **Penjualan (SO)** → *Buat SO* → pilih customer dan item.
   Qty melebihi stok langsung ditandai merah dan tombol simpan dinonaktifkan;
   server juga memvalidasi ulang saat penyimpanan dan pengiriman.
2. Simpan → SO berstatus **Draft**.
3. Klik **Proses & Kirim** → stok berkurang, mutasi `penjualan` tercatat, status **Delivered**,
   nomor invoice dibuat, jurnal **kas masuk** tercatat, lalu diarahkan ke halaman invoice.
4. Invoice dapat dibuka ulang dari ikon printer pada daftar SO.

### d. Laporan
- **Kartu Stok**: filter per produk/tanggal/jenis, lihat saldo berjalan dan ringkasan nilai persediaan.
- **Jurnal Keuangan**: kas masuk/keluar otomatis + entri manual; filter tanggal, export CSV, print.
- **Laporan Laba Rugi**: omzet − HPP = laba kotor; laba kotor + pendapatan lain − beban = laba bersih.

---

## 8. Matriks Hak Akses

| Kemampuan | Admin | Staff Gudang | Staff Purchasing | Staff Sales |
| --- | :-: | :-: | :-: | :-: |
| Dashboard, Kartu Stok, lihat master | ✔ | ✔ | ✔ | ✔ |
| Kelola produk | ✔ | – | ✔ | – |
| Kelola supplier & customer | ✔ | – | ✔ | ✔ |
| Buat Purchase Order | ✔ | – | ✔ | – |
| Terima barang (PO) | ✔ | ✔ | – | – |
| Buat Sales Order | ✔ | – | – | ✔ |
| Proses & kirim (SO) | ✔ | ✔ | – | ✔ |
| Jurnal, Laba Rugi, Manajemen User | ✔ | – | – | – |

Menu dan tombol otomatis disembunyikan sesuai role; server tetap memeriksa hak akses pada
setiap aksi POST.

---

## 9. Catatan Teknis & Keamanan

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
- Nomor dokumen dibuat otomatis: `PO/YYYYMMDD/0001`, `SO/YYYYMMDD/0001`, `INV/YYYYMMDD/0001`.

---

## 10. Troubleshooting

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

## 11. Reset Data Demo

Untuk kembali ke kondisi awal (data contoh):

```bash
mysql -u root -p < database/db_erp_sap.sql
```

atau impor ulang file SQL melalui phpMyAdmin. **Perintah ini menghapus seluruh data yang ada.**

---

## 12. Lisensi

Proyek ini dilisensikan di bawah **MIT License**. Teks lengkap tersedia di
[`LICENSE`](LICENSE).

Copyright (c) 2026 antonocik

Anda bebas menggunakan, menyalin, memodifikasi, menggabungkan, menerbitkan,
mendistribusikan, mensublisensikan, dan/atau menjual salinan perangkat lunak ini,
dengan tetap menyertakan pemberitahuan hak cipta dan izin MIT pada semua salinan
atau bagian substansial dari perangkat lunak.
