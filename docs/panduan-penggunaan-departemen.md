# Panduan Penggunaan per Departemen

Panduan ini menjelaskan alur kerja yang tersedia di **Sistem ERP Terpadu** menurut
role bawaan aplikasi. Menu yang terlihat dan tindakan yang dapat dilakukan mengikuti
hak akses akun. Nama menu bisa berbeda jika Admin mengubah izin role.

## Daftar isi

- [Mulai menggunakan aplikasi](#mulai-menggunakan-aplikasi)
- [Peta departemen dan role](#peta-departemen-dan-role)
- [Gudang dan Inventory](#gudang-dan-inventory)
- [Multi-gudang, batch, dan barcode](#multi-gudang-batch-dan-barcode)
- [Purchasing dan Pengadaan](#purchasing-dan-pengadaan)
- [Sales dan Piutang](#sales-dan-piutang)
- [Keuangan dan Akuntansi](#keuangan-dan-akuntansi)
- [Lampiran dan Persetujuan](#lampiran-dan-persetujuan)
- [Manajemen dan Administrator](#manajemen-dan-administrator)
- [Alur lintas departemen](#alur-lintas-departemen)
- [Kontrol operasional dan pemecahan masalah](#kontrol-operasional-dan-pemecahan-masalah)
- [Batas cakupan sistem](#batas-cakupan-sistem)

## Mulai menggunakan aplikasi

1. Masuk dengan username dan password yang diberikan Admin. Jangan berbagi akun.
2. Pada penggunaan pertama, ganti password dari **Profil & Keamanan** jika diminta.
3. Jika akun memiliki foto, foto tampil pada header, sidebar, dan profil. Ubah foto dari
   **Profil & Keamanan**; Admin dapat membantu dari **Manajemen User**.
4. Gunakan menu **Dashboard** untuk melihat ringkasan. Kartu piutang, utang, PO, dan SO
   dapat dibuka untuk menuju daftar terkait.
5. Klik **Keluar** setelah menyelesaikan pekerjaan, khususnya pada komputer bersama.

Data yang sudah disimpan akan memengaruhi stok, saldo pembayaran, invoice, dan laporan.
Periksa nomor dokumen, mitra, produk, jumlah, dan tanggal sebelum menyimpan atau
menyelesaikan transaksi.

## Peta departemen dan role

| Departemen/fungsi | Role bawaan | Pekerjaan utama | Batas izin bawaan |
| --- | --- | --- | --- |
| Manajemen sistem | Admin | Mengatur pengguna dan role; akses seluruh modul, jurnal, laporan, dan audit | Hak akses penuh; gunakan hanya untuk personel yang memang berwenang |
| Gudang / Inventory | Staff Gudang | Membaca stok dan PO, menerima barang, memproses pengiriman SO, opname, transfer, dan batch sesuai izin | Tidak mengelola master produk, membuat PO/SO, atau mencatat pembayaran |
| Purchasing / Pengadaan | Staff Purchasing | Mengelola produk dan mitra, membuat serta mengelola PO, saran pengadaan, penerimaan, retur pembelian, transfer, dan pembayaran utang sesuai izin | Tidak mengelola SO atau pembayaran piutang |
| Sales / Customer Service | Staff Sales | Mengelola mitra/customer, membuat dan mengirim SO, retur penjualan, pembayaran piutang | Tidak mengelola PO atau pembayaran utang |
| Keuangan / Akuntansi | Admin untuk jurnal/laba-rugi; Purchasing untuk utang; Sales untuk piutang | Memeriksa kewajiban masing-masing, mencatat pembayaran, melihat laporan keuangan | Tidak ada role Keuangan terpisah pada instalasi bawaan. Akses jurnal dan laba-rugi hanya tersedia bagi Admin |

Admin dapat menyusun izin khusus melalui **Manajemen User → Hak Akses Role**. Berikan
izin minimum sesuai tanggung jawab; akses ke laporan atau data audit dapat membuka
informasi seluruh perusahaan, bukan hanya departemen tertentu.

### Hak akses role bawaan

| Role | Modul utama yang dapat dibuka |
| --- | --- |
| Admin | Semua modul, seluruh transaksi, jurnal, laba-rugi, manajemen pengguna, dan audit |
| Staff Gudang | PO (lihat dan terima), kartu stok, opname, SO (lihat dan proses kirim), transfer, dashboard |
| Staff Purchasing | Produk, supplier/customer, PO (lihat/buat/terima/tutup sisa/retur), saran pengadaan, kartu stok, transfer, pembayaran utang |
| Staff Sales | Supplier/customer, SO (lihat/buat/kirim/retur), kartu stok, pembayaran piutang |

## Gudang dan Inventory

### Menerima barang dari PO

1. Buka **Purchase Order (PO)** dan cari PO yang sudah disiapkan Purchasing. Pastikan
   supplier, nomor PO, produk, dan jumlah pesanan sesuai dokumen penerimaan.
2. Pilih tindakan **Terima Barang** pada PO.
3. Isi jumlah yang benar-benar diterima untuk setiap baris. Jika jumlah datang kurang,
   catat jumlah aktual saja; jangan masukkan jumlah PO penuh sebagai perkiraan.
4. Simpan penerimaan. Sistem membuat dokumen penerimaan, menambah stok sesuai jumlah
   yang diterima, menulis mutasi stok, dan memperbarui status PO.
5. Jika masih ada sisa kiriman, PO akan menjadi **Partially Received**. Purchasing
   memutuskan apakah menunggu sisanya atau menutup sisa PO.
6. Periksa perubahan di **Kartu Stok**. Laporkan barang rusak, selisih, atau salah produk
   kepada Purchasing sebelum penerimaan diselesaikan.

Setiap penerimaan parsial merupakan catatan tersendiri. PO berstatus Completed/Closed
tidak boleh diproses ulang.

### Memproses pengiriman Sales Order

1. Buka **Sales Order (SO)** dan pastikan SO berstatus Draft.
2. Cocokkan produk dan kuantitas pada pesanan dengan barang yang akan dikeluarkan.
3. Pilih **Proses & Kirim** setelah barang siap dikirim.
4. Jika stok kurang, hentikan proses dan hubungi Purchasing/penanggung jawab stok.
   Jangan mengakali validasi dengan opname atau perubahan master data yang tidak sah.
5. Setelah sukses, stok berkurang, mutasi tercatat, status menjadi Delivered, dan nomor
   invoice dibuat. Kirimkan/serahkan invoice sesuai prosedur Sales.

### Melakukan Stock Opname

1. Jadwalkan hitung fisik dengan Admin/Purchasing dan hentikan sementara pergerakan
   produk yang sedang dihitung.
2. Buka **Stock Opname**, buat sesi, lalu catat jumlah fisik setiap produk dengan satuan
   yang benar.
3. Tinjau perbandingan stok sistem, stok fisik, dan selisih sebelum menyelesaikan sesi.
4. Minta pemeriksaan atasan untuk selisih material atau berulang.
5. Pilih **Selesaikan** hanya setelah hasil disetujui. Sistem menyesuaikan saldo dan
   menulis mutasi opname.

Sesi yang diselesaikan memengaruhi saldo stok. Jangan memakai opname untuk mencatat
penerimaan PO atau pengiriman SO.

### Membaca Kartu Stok

Di **Kartu Stok**, pilih produk dan rentang tanggal untuk melihat transaksi masuk/keluar,
referensi dokumen, serta saldo berjalan. Gunakan nomor referensi untuk menelusuri sumber
perubahan: PO, SO, retur, opname, transfer, atau penyesuaian. Filter gudang membatasi
tampilan saldo dan mutasi pada lokasi yang dipilih; `produk.stok` tetap merupakan total
saldo seluruh gudang.

## Multi-gudang, batch, dan barcode

### Menyiapkan lokasi dan transfer

1. Admin membuka **Gudang** dan menambahkan lokasi dengan kode unik, nama, serta alamat.
   Pertahankan satu gudang utama aktif sebagai lokasi default.
2. Pada penerimaan PO, pilih gudang tujuan; pada SO dan stock opname, pilih gudang yang
   stoknya benar-benar bergerak atau dihitung.
3. Untuk memindahkan persediaan, buka **Transfer Antar Gudang**, tentukan gudang asal,
   tujuan, tanggal, produk, dan jumlah.
4. Periksa stok asal dan rincian sebelum menyimpan. Transfer memotong saldo gudang asal,
   menambah saldo tujuan, dan membuat mutasi untuk kedua sisi dalam satu transaksi.
5. Cocokkan saldo per gudang di **Kartu Stok**. Jangan gunakan transfer untuk penerimaan
   supplier, pengiriman customer, atau koreksi selisih fisik.

Hak pengelolaan gudang dan transfer diberikan terpisah melalui **Manajemen User → Hak
Akses Role** (`inventory.warehouse.manage`, `inventory.transfer`).

### Mencatat dan mengeluarkan batch

1. Saat menerima PO, masukkan kode batch dan tanggal kedaluwarsa yang tertera pada barang
   bila informasi tersebut tersedia.
2. Gunakan **Batch & Kedaluwarsa** untuk memeriksa stok per batch, lokasi, dan tanggal.
   Produk lama yang belum memiliki batch dapat direkonsiliasi di halaman tersebut sebelum
   transaksi keluar yang menggunakan pelacakan batch.
3. Saat stok keluar, sistem mengalokasikan batch dengan tanggal kedaluwarsa paling awal
   terlebih dahulu (FEFO) dan melewati batch yang sudah kedaluwarsa. Jika saldo batch
   tidak cocok dengan saldo gudang atau kuantitas layak pakai kurang, transaksi ditolak.
4. Tinjau laporan batch dan mutasinya secara berkala. Jangan mengubah kode batch atau
   tanggal kedaluwarsa untuk menyamarkan barang rusak/kedaluwarsa.

Produk yang tidak mempunyai batch tetap dapat bergerak sebagai stok gudang biasa sampai
pelacakan batch digunakan; setelah mulai dilacak, rekonsiliasi saldo batch sebelum
pengeluaran stok.

### Menggunakan barcode

Gunakan scanner yang bertindak sebagai keyboard pada kolom barcode di formulir PO/SO,
atau masukkan kode secara manual. Pastikan produk yang terpilih benar sebelum menambahkan
baris. **Pencarian Barcode** menampilkan produk dan saldo per gudang; scanner hanya
mempercepat pencarian, bukan mengesahkan barang atau kuantitas.

## Purchasing dan Pengadaan

### Memelihara data barang dan mitra

- Pada **Master Produk**, buat SKU unik, nama, satuan (PCS/KG/BOX), harga beli/jual, stok
  minimum, dan lokasi rak. Periksa SKU sebelum membuat produk baru untuk menghindari duplikat.
- Pada **Supplier & Customer**, pilih tab Supplier untuk data pemasok. Lengkapi kode,
  nama, kontak, termin pembayaran, dan data pajak yang diperlukan.
- Stok awal atau perubahan stok manual harus memiliki dasar yang sah. Penyesuaian master
  dicatat sebagai mutasi, bukan menggantikan dokumen penerimaan.

### Membuat Purchase Order

1. Buka **Purchase Order (PO) → Buat PO**.
2. Pilih supplier, tanggal, jatuh tempo bila berlaku, dan catatan pengadaan.
3. Tambahkan satu atau beberapa produk. Pastikan qty, satuan, harga, dan total.
4. Simpan PO. Status Draft belum menambah stok dan belum menjadi penerimaan.
5. Kirim/konfirmasi PO kepada supplier di luar aplikasi sesuai proses perusahaan.
6. Pantau status dan koordinasikan jadwal barang datang dengan Gudang.

Gunakan **Saran Pengadaan** untuk melihat rekomendasi berdasarkan stok minimum/maksimum
dan jumlah yang masih terbuka di PO. Sistem dapat membuat PO Draft untuk ditinjau; periksa
kembali supplier, jumlah, harga, dan urgensi sebelum mengirimkannya.

### Mengelola penerimaan dan sisa pesanan

Purchasing dapat mencatat penerimaan berdasarkan dokumen aktual ketika mempunyai izin
`purchasing.receive`; Gudang juga dapat menerima menggunakan izin `inventory.receive`.
Jika menerima barang, ikuti prosedur [Gudang dan Inventory](#gudang-dan-inventory).

Untuk PO yang diterima sebagian, cocokkan kuantitas diterima dan sisa. Jika supplier
tidak akan mengirim sisanya, gunakan **Tutup Sisa PO** setelah persetujuan internal.
Jangan tutup jika kiriman masih ditunggu. PO Completed/Closed bersifat tidak dapat diubah.
PO dengan nilai minimal Rp10.000.000 harus mendapat persetujuan Admin sebelum penerimaan.

### Retur pembelian

1. Buka **Retur Pembelian** dan pilih PO sumber yang sudah Completed.
2. Cocokkan barang yang dikembalikan, alasan, dan jumlah dengan bukti retur.
3. Simpan draft untuk ditinjau; selesaikan retur setelah disetujui.
4. Periksa bahwa stok berkurang dan catatan retur/jurnal tercatat.

### Membayar utang supplier

1. Buka **Pembayaran Utang** dan cari PO yang sudah selesai diterima.
2. Verifikasi supplier, sisa tagihan, tanggal, nominal, dan metode pembayaran.
3. Catat pembayaran penuh atau sebagian sesuai bukti transfer/kas yang disetujui.
4. Pastikan status pembayaran dan sisa utang berubah sesuai nominal.

Pembayaran utang dibuat dari menu pembayaran, bukan dengan mengedit saldo PO.

## Sales dan Piutang

### Mengelola customer

Di **Supplier & Customer → Customer**, verifikasi nama, kontak, termin pembayaran,
dan limit kredit sebelum membuat SO. Perubahan data customer berdampak pada transaksi
berikutnya.

### Membuat dan mengirim Sales Order

1. Buka **Sales Order (SO) → Buat SO**, pilih customer, tanggal, jatuh tempo, serta item.
2. Periksa ketersediaan stok, qty, harga, diskon jika tersedia, dan total sebelum menyimpan.
3. Simpan SO sebagai Draft sambil menunggu persetujuan internal/customer.
4. Setelah order disetujui dan barang siap, Gudang atau Sales dengan izin pengiriman
   memeriksa barang lalu memilih **Proses & Kirim**.
5. Sistem memvalidasi stok kembali. Setelah sukses, SO menjadi Delivered, stok berkurang,
   mutasi tercatat, dan invoice dibuat.
6. Buka/print invoice dari daftar SO dan serahkan kepada customer.

Draft belum mengurangi stok. Jangan menyelesaikan pengiriman sebelum barang benar-benar
keluar. SO bernilai minimal Rp10.000.000 harus disetujui Admin sebelum dikirim.

### Mencatat pembayaran piutang

1. Buka **Pembayaran Piutang** dan pilih invoice/penjualan yang sudah Delivered.
2. Cocokkan customer, nominal tagihan, sisa piutang, tanggal, metode, dan bukti terima uang.
3. Catat nominal yang benar-benar diterima; pembayaran boleh dilakukan bertahap.
4. Periksa status **Sebagian** atau **Lunas** dan saldo sisa setelah disimpan.

### Retur penjualan

1. Buka **Retur Penjualan** dan pilih SO Delivered sebagai dokumen sumber.
2. Catat produk, jumlah, dan alasan berdasarkan barang yang benar-benar kembali.
3. Selesaikan retur setelah persetujuan. Sistem menambah kembali stok serta mencatat mutasi
   dan jurnal kas keluar.
4. Koordinasikan pengembalian dana/kredit customer dengan pihak Keuangan.

## Keuangan dan Akuntansi

Tidak ada role Keuangan terpisah di konfigurasi bawaan. Pembagian pencatatan harian:

- **Utang supplier (AP):** Purchasing mencatat pembayaran supplier dari **Pembayaran Utang**.
- **Piutang customer (AR):** Sales mencatat penerimaan customer dari **Pembayaran Piutang**.
- **Jurnal dan laporan:** Admin meninjau **Jurnal Keuangan**, **Laporan Laba Rugi**, dan
  aktivitas **Audit Log**.

Admin dapat membuat role Keuangan khusus dan memberi izin `finance.read` serta izin
pembayaran yang diperlukan melalui editor role. Uji akun role tersebut sebelum dipakai;
jangan memberikan `user.manage`, `audit.view`, atau akses penuh jika tidak diperlukan.

### Rekonsiliasi rutin

1. Cocokkan pembayaran di sistem dengan bukti bank/kas dan dokumen sumber.
2. Tinjau piutang/utang tertunggak dan tanggal jatuh tempo dari dashboard serta halaman
   pembayaran.
3. Tinjau **Aging Piutang & Utang** untuk mengelompokkan saldo terbuka menurut umur
   terhadap tanggal jatuh tempo. Akses piutang/utang mengikuti izin pembayaran masing-masing;
   gunakan **Unduh CSV** untuk menyiapkan daftar tindak lanjut.
4. **Jurnal Keuangan** mencatat arus kas; **Buku Besar** mencatat jurnal debit/kredit.
   Tinjau nomor jurnal, tanggal, akun, dan keseimbangan debit-kredit di Buku Besar.
5. Tinjau **Laporan Laba Rugi** dengan rentang tanggal yang sama dan gunakan Export CSV
   atau Print/PDF bila diperlukan.
6. Entri jurnal manual hanya dibuat Admin berdasarkan bukti dan otorisasi yang berlaku.

Pembuatan PO/SO tidak otomatis berarti kas sudah keluar/masuk. Jangan mencatat nilai
penjualan/pembelian sebagai pembayaran sebelum uang benar-benar dibayar/diterima.

### Lampiran transaksi

Pengguna dengan izin `transaction.attachments` dapat menambahkan PDF, JPG, atau PNG
(maksimal 8 MB) ke transaksi yang didukung. Unggah bukti yang terkait saja, lalu pastikan
berkas dapat dibuka dari halaman transaksi. Unduhan dilayani oleh aplikasi setelah pemeriksaan
login, izin, dan akses ke dokumen; jangan membagikan tautan berkas atau menyimpan salinan di
folder publik.

## Lampiran dan Persetujuan

### Memeriksa dan memutuskan persetujuan

Admin membuka **Persetujuan** untuk meninjau PO/SO minimal Rp10.000.000. Periksa pengaju,
mitra, nilai, rincian item, dan lampiran pendukung. Pilih setujui atau tolak dengan alasan
yang jelas. Pengaju tidak dapat menyetujui dokumennya sendiri. Dokumen menunggu keputusan
tidak dapat diterima/dikirim; penolakan harus ditindaklanjuti oleh pengelola transaksi,
bukan diakali melalui perubahan stok atau jurnal.

Batas ini satu tingkat persetujuan tetap, bukan alur bertingkat yang dapat dikonfigurasi.

## Manajemen dan Administrator

### Menyiapkan akun pengguna

1. Buka **Manajemen User → Tambah Pengguna**.
2. Isi nama, username unik, role, dan password awal sesuai kebijakan password.
3. Biarkan **Wajib ganti password saat login berikutnya** aktif untuk pengguna baru.
4. Unggah foto opsional (JPG/PNG/WebP, maksimal 2 MB); tanpa foto, avatar menampilkan inisial.
5. Simpan, lalu sampaikan kredensial awal melalui saluran yang aman. Jangan mencatat
   password ke Audit Log atau dokumen bersama.

Saat mengedit, kosongkan kolom password jika password tidak ingin diubah. Untuk mengganti
foto, pilih foto baru; jika dibiarkan kosong, foto lama tetap digunakan.

### Mengatur role dan akses

1. Buka bagian **Hak Akses Role** di halaman Manajemen User.
2. Pilih izin sesuai pekerjaan, lalu simpan.
3. Uji akses menggunakan akun role tersebut. Hak akses berlaku pada pemeriksaan server
   juga, bukan hanya visibilitas menu.
4. Periksa kembali role saat karyawan pindah departemen atau tidak lagi membutuhkan modul.

Role Admin selalu memiliki akses penuh dan haknya tidak dapat dipersempit melalui editor.
Pertahankan minimal satu Admin aktif; hindari penggunaan akun Admin untuk pekerjaan harian.

### Kontrol dan keamanan

- Gunakan **Audit Log** untuk meninjau perubahan data dan aktivitas autentikasi.
- Periksa dashboard untuk PO terbuka, draft SO, stok minimum, utang/piutang, dan jatuh tempo.
- Lakukan backup sebelum migrasi skema, reset data, atau operasi pemulihan.
- Foto profil disajikan setelah autentikasi; file unggahan disimpan di `storage/uploads/avatars/`
  dan tidak boleh dipublikasikan langsung.
- Lampiran transaksi menggunakan `ERP_PRIVATE_UPLOAD_DIR` bila dikonfigurasi. Tetapkan ke
  direktori persisten yang dapat ditulis PHP dan di luar document root; lokasi default
  temporary PHP bisa dibersihkan oleh sistem.

## Alur lintas departemen

### Pembelian hingga pembayaran supplier

1. Purchasing menyiapkan produk/supplier dan membuat PO Draft.
2. Gudang/Purchasing memverifikasi barang datang dan merekam penerimaan aktual.
3. Sistem menambah stok dan menulis mutasi. Purchasing menutup sisa PO bila memang tidak
   akan dikirim.
4. Untuk nilai PO minimal Rp10.000.000, Admin memutuskan persetujuan sebelum barang diterima.
5. Purchasing mencatat pembayaran setelah ada bukti transaksi.
6. Admin memeriksa utang di Aging, arus kas di Jurnal Keuangan, dan saldo akun di Buku Besar.

### Pesanan customer hingga pelunasan

1. Sales memastikan customer dan ketersediaan produk lalu membuat SO Draft.
2. Admin menyetujui SO bernilai minimal Rp10.000.000.
3. Sales/Gudang menyiapkan, memeriksa, lalu memproses pengiriman aktual.
4. Sistem mengurangi stok dengan alokasi FEFO bila batch dilacak, menulis mutasi, dan
   membuat nomor invoice.
5. Sales mencatat pembayaran ketika uang diterima; pembayaran bertahap memperbarui sisa
   piutang.
6. Admin memeriksa aging piutang, jurnal kas, buku besar, laporan, dan audit sesuai jadwal.

### Selisih stok atau retur

Gudang mendokumentasikan selisih atau barang yang kembali; Purchasing/Sales membuat retur
dari PO/SO yang tepat. Gunakan opname hanya untuk menghitung saldo fisik, bukan menggantikan
proses retur atau dokumen transaksi.

## Kontrol operasional dan pemecahan masalah

| Kondisi | Tindakan |
| --- | --- |
| Menu atau tombol tidak muncul | Pastikan role dan izin dari Admin. Jangan memakai akun orang lain atau mencoba melewati pembatasan |
| PO tidak dapat diterima | Pastikan PO masih terbuka dan akun memiliki `purchasing.receive` atau `inventory.receive`; Admin dapat memeriksa pengaturan role |
| SO gagal dikirim karena stok | Hentikan proses; Gudang verifikasi saldo fisik dan riwayat Kartu Stok, lalu koordinasikan dengan Purchasing |
| Transfer gagal | Pastikan gudang asal/tujuan berbeda, aktif, dan stok asal mencukupi |
| Pengeluaran batch gagal | Cocokkan total batch dengan stok gudang; periksa expiry dan lakukan rekonsiliasi berizin |
| PO/SO belum bisa diproses | Periksa status persetujuan; Admin meninjau keputusan di menu Persetujuan |
| Lampiran gagal diunggah/diunduh | Periksa izin, ukuran/format, ekstensi `fileinfo`, kapasitas storage, dan nilai `ERP_PRIVATE_UPLOAD_DIR` |
| Pembayaran tidak mengubah status | Periksa nominal, dokumen sumber, dan riwayat pembayaran; hindari pencatatan ganda |
| Retur tidak dapat dibuat | Pastikan SO sudah Delivered atau PO sudah Completed dan qty belum melampaui jumlah yang dapat diretur |
| Foto profil gagal disimpan | Periksa format/ukuran file, `upload_max_filesize`, `post_max_size`, dan izin tulis proses PHP pada `storage/` |
| Data tidak sesuai dokumen | Jangan membuat transaksi koreksi tanpa otorisasi; laporkan nomor dokumen dan bukti kepada Admin/atasan |

## Batas cakupan sistem

Role membatasi **modul dan tindakan**, bukan memisahkan data per kantor, cabang, atau divisi.
Instalasi mendukung beberapa gudang dalam satu kumpulan data perusahaan, tetapi gudang
bukan batas keamanan: pengguna dengan izin dapat melihat data lintas lokasi. Aplikasi belum
memiliki isolasi tenant/cabang, HR/payroll, produksi, persetujuan bertingkat, atau budget.
Jangan memperlakukan filter tampilan sebagai isolasi data antarunit.
