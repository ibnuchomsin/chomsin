# KAIZEN SYSTEM — Enterprise V1.0

Portal operasional internal (Helpdesk IT, Aset IT, Gemba HSE 5R, Gemba QC, Arsip Dokumen, Laporan) berbasis **HTML + PHP + MySQL**, berjalan penuh di jaringan lokal (XAMPP) tanpa ketergantungan internet.

---

## 1. Akses

| Jenis | URL |
|---|---|
| **HTTPS (utama, direkomendasi)** | `https://192.168.1.42/kaizen/` |
### Install PWA di HP
1. Buka salah satu URL **HTTPS** di Chrome HP.
2. Login dulu → menu Chrome ⋮ → *Add to Home Screen*.
3. Ikon portal muncul di Home Screen, berjalan seperti aplikasi.
4. Header di HP Android responsif: judul panjang otomatis maksimal 2 baris, tombol menu akun berukuran 44×44 px dengan jarak aman dari tepi layar (aman untuk layar 320–412 px).

> ⚠️ Setelah revisi besar, bila tampilan terasa lama: `Ctrl+F5` di PC; di HP tutup tab & buka ulang (header `no-store` sudah aktif sejak 22 Okt, kejadian ini semestinya tidak terulang).

---

## 2. Akun Login

- Akun dikelola dari menu **Manajemen User** (khusus superadmin/admin) dengan **hak akses per modul**: Helpdesk, Aset IT, Gemba HSE, Quality (sub-menu: Audit Gemba QC, QC Lab, QC Patrol, QC Outgoing, QC Receiving, Material Receipt, Report Material Receipt, Scan Barcode & QR, Report Supplier, Employee Profile), Warehouse (sub-menu: Transaksi, Report Detail, Print DN, Stock Report, Planning Material, Planning Curah, Loading Order, Report Loading Order), Arsip.
- Password akun disimpan sebagai hash bcrypt; tidak pernah dikirim balik ke aplikasi.
- Tiap user dapat mengganti sandinya sendiri: klik **chip nama (pojok kanan-atas) → Ganti Password**, atau panah bawah di kartu user sidebar → **Ganti Password**.
- Tiap user dapat mengganti foto profilnya sendiri: menu akun → **Ganti Foto Profil** (atau admin mengatur melalui **Manajemen User**). Foto profil tampil dalam bingkai bulat (avatar lingkaran) di kartu pengguna, sidebar, header, dan pratinjau modal; foto dipotong proporsional (`object-fit: cover; object-position: top`) sehingga tetap sesuai gambar aslinya tanpa distorsi dan wajah tetap terlihat. Server memvalidasi isi gambar (JPG/PNG/WebP saja, maks. 6 MB & 4096×4096 px), membuang metadata/komentar/byte tambahan di luar gambar, lalu menyimpan berkas dengan nama acak tanpa pernah menimpa berkas user lain; perubahan hanya berlaku untuk baris user yang bersangkutan.
- Password superadmin direset ke sandi kuat pada **24 Okt 2026** — ganti berkala.

---

## 3. Fitur Utama

### Modul
- **Dashboard Analytics** — statistik shelter per periode (filter bulan/tahun/tombol "Semua Waktu"), 4 grafik + grafik aktivitas login (klik batang → detail user & jumlah login), kotak "Top 5 Pemakai Login", tombol **Export** riwayat login (Excel 2 sheet: Riwayat + Rekap).
- **Helpdesk & Tiket IT** - tiket keluhan + foto before/after, status alur (Open → Proses → Selesai → Closed), penugasan teknisi; form **Buat Tiket / Edit Tiket** memiliki kolom **Divisi PIC** berupa dropdown 9 pilihan (Produksi, Quality, Warehouse, Delivery, Procurement, System, HR LGA, Maintenance, Marketing) tepat di bawah **Nama Pelapor**, ditampilkan di kartu tiket, Berita Acara cetak, laporan, serta ekspor Excel/CSV; **Foto Kendala** berada di bagian paling atas form tepat di bawah judul modal **Buat Tiket Helpdesk Baru / Edit Tiket**; pada form yang sama, foto **Kendala** dan **Hasil Perbaikan** masing-masing punya tombol **Kamera** untuk mengambil foto langsung dari kamera perangkat (`capture="environment"`) selain unggah berkas biasa.
- **Pendataan Aset IT** - aset + S/N, tanggal beli, biaya servis, foto; pada form **Tambah/Edit Aset**, di sebelah kanan input **Upload Foto Perangkat** terdapat tombol **Kamera** untuk mengambil foto perangkat langsung dari kamera (`capture="environment"`) selain unggah berkas biasa.
- **Gemba HSE (5R)** - temuan dengan **Kategori** wajib, PIC, divisi, due date, foto before/after; tiap foto Before/After punya tombol **Kamera** untuk mengambil foto langsung dari kamera perangkat (`capture="environment"`) selain unggah berkas biasa; pada kartu temuan, foto Before/After tampil selebar kolom mengikuti rasio asli foto tanpa ruang kosong kiri/kanan, tidak dipotong, dan tetap dapat diklik untuk zoom; **Upload Foto Before** (foto temuan) berada di bagian paling atas form tepat di bawah judul modal **Buat Temuan / Edit Temuan**; **Divisi PIC** berupa dropdown 9 pilihan (Produksi, Quality, Warehouse, Delivery, Procurement, System, HR LGA, Maintenance, Marketing) dan data lama di luar daftar tetap dipertahankan saat diedit.
- **Quality** - Audit Gemba QC (temuan deviasi produksi; foto Before/After dapat diunggah dari berkas atau diambil langsung lewat tombol **Kamera**; pada kartu temuan, foto Before/After tampil selebar kolom mengikuti rasio asli foto tanpa ruang kosong kiri/kanan, tidak dipotong, dan tetap dapat diklik untuk zoom; **Upload Foto Bukti Defect** (foto temuan) berada di bagian paling atas form tepat di bawah judul modal **Buat Temuan / Edit Temuan**; daftar memakai kontrol **Show 10/20/50 entries**, ringkasan **Menampilkan X-Y dari N temuan**, tombol **Previous/Next**, dan nomor halaman; **Divisi PIC** berupa dropdown 9 pilihan yang sama dengan Gemba HSE: Produksi, Quality, Warehouse, Delivery, Procurement, System, HR LGA, Maintenance, Marketing, dan data lama di luar daftar tetap dipertahankan saat diedit) + sub-menu QC: **QC Lab** (Release Note & Hasil Analisa; tanda tangan master otomatis mengikuti PIC: Jajang Nardo, Eko Prasetyo, Deden Maqsudi, Arif Firmansyah, Andi Fadilah; nilai Reproducibility Result tetap 0.6 / 0.0012; kolom SADIKUN Hasil Analisa terisi otomatis dari rata-rata Viscosity 1, 2, 3 yang terisi — bila hanya 1 atau 2 nilai yang diperiksa tetap langsung dihitung rata-ratanya), QC Patrol, QC Outgoing, QC Receiving, Material Receipt (papan **Material Receipt** menampilkan kolom **No SJ Masuk** tepat di sebelah kanan kolom **Supplier**; nomor dapat diisi pada baris kedatangan baru, ikut tersimpan saat Clock In ke metadata QC Receiving, tampil di papan, tabel QC Receiving, dan ekspor XLSX/CSV, serta dapat disembunyikan lewat menu kolom), **Report Material Receipt** (matriks qty material per supplier & tanggal dengan filter supplier/material multi-pilih dan rentang tanggal maks. 92 hari; **Chart Pie Persentase Total Qty Material per Supplier** memiliki filter **Semua Supplier**, **Semua Material**, dan periode tanggal `dd-mm-yyyy s.d. dd-mm-yyyy` di sisi kanan judul yang tersinkron dengan filter kartu, serta baris **Total** di bawah tabel legenda yang menampilkan Total Qty, total persentase (100%), dan total kedatangan/kali; seluruh perhitungan berjalan 100% di klien), Scan Barcode & QR, Report Supplier, Employee Profile.
- **Warehouse** - Transaksi, Report Detail, Print DN, Stock Report, **Loading Order**: tombol **+ Loading Order** di kiri kolom pencarian Riwayat Loading Order membuka form modal berisi **Ambil / Unggah Loading Order** dan **Data Loading Order** (tutup via tombol X/Tutup, klik latar, atau Esc; tombol + selalu untuk entri baru), ambil foto kamera (JPEG) atau unggah PDF/JPEG (maks 5,5 MB), OCR 100% offline di browser (Tesseract.js + PDF.js lokal) otomatis mengisi Tanggal Delivery Note, No Delivery Note, Order Number, Nama Driver, Nomor Mobil, No. Segel Atas, No. Segel Bawah (hanya nomor segel, teks stempel/lokasi seperti `& AG JAKARTA` dibuang), No. Batch, Nama Curah (dicocokkan ke Master Curah), Qty + satuan; fokus baca OCR diprioritaskan pada titik penting dokumen (Plan Gi Date, Delivery note number/date, Order number/date, Vehicle - Driver, Vehicle number, Segel Atas/Bawah, No. Batch, Nama Curah/Material, Reference number, Qty) dan tetap menemukan nilai walau OCR memisahkan label dan nilai ke baris/kolom berbeda; preprocessing gambar OCR di kanvas dengan beberapa lapisan: halaman penuh dibaca mode normal + kontras (untuk teks tipis/pudar), blok kanan (driver/plat/segel atas) mode normal + kontras, blok bawah (batch/segel bawah) mode normal (cadangan kontras/Otsu), foto kecil (<800 px) dibaca ulang pada skala 2200 px, ditambah OCR baris khusus untuk rentang segel `s/d`; OCR 2-pass otomatis bila field belum lengkap/keyakinan rendah dan pemilihan hasil berdasarkan cakupan field terbanyak, termasuk penggabungan angka yang terpisah spasi oleh OCR (mis. `0141 297`→`0141297`, `1 0293261`→`10293261`), sehingga akurasi pembacaan ditingkatkan ke 99–100%; Filling Point tidak lagi digunakan/ditampilkan di form, tabel riwayat, maupun ekspor; parser tahan terhadap salah baca label OCR (mis. `Driver`→`Orver`/`Oriver`, `Seal`→`Seat`, `Vehicle`→`Vehiclo`, `Order number/date`→`Order numberidate`), menormalkan plat nomor (mis. `6 9059 BEL`→`B 9059 BEL`), menolak nilai driver dari kolom lain (`Ship From`/`Sales UPJ`, `Driver number`, atau noise `ftom`), mengoreksi salah baca satu karakter pada nama driver umum berawalan sama (mis. `Fojar`→`Fajar`), memvalidasi silang No. Order dengan `Reference number` agar salah baca digit tidak tersimpan, mengoreksi nomor segel yang kehilangan/salah baca awalan `0` (mis. `9141924`→`0141924`), mencocokkan Nama Curah ke Master Curah secara fuzzy (toleran salah baca OCR), membaca format angka ribuan `20.000.000 L` / `20.000,000 L` / `24 000,000 L`, membaca urutan field Tanggal Delivery Note → No Delivery Note → Order Number → Nama Driver → Nomor Mobil → No. Segel Atas → No. Segel Bawah → No. Batch → Nama Curah, memisahkan No Delivery Note dari Order Number, serta memisahkan nilai gabungan plat nomor + nama driver; hasil dapat diedit sebelum disimpan, berkas asli tersimpan sebagai lampiran, riwayat bisa dicari/edit/hapus dan ditampilkan per halaman (Show 10/20/50/100 entri, ringkasan rentang data, navigasi Previous/Next + nomor halaman), plus filter **Periode Data** (bulan/tahun atau Semua Waktu) yang menyaring data Loading Order & riwayat; di kartu **Riwayat Loading Order** tersedia filter bulan/tahun + tombol Semua yang tersinkron dengan filter periode, serta dropdown **Export** (Excel `.xlsx`, CSV `.csv`, PDF `.pdf` via dialog cetak/simpan sebagai PDF) berisi seluruh data riwayat sesuai filter bulan/tahun dan pencarian aktif (100% di klien), dan badge ID/Kode Curah tidak ditampilkan di tabel riwayat; setelah simpan/edit, periode data otomatis menyesuaikan tanggal Loading Order agar data yang tersimpan langsung terlihat. **Nama Driver** pada form Loading Order berupa dropdown dengan 7 pilihan: **Fajar, Ahmad Tazali, Budiono, Djumedi, Joko Slamet, Rahim, Carma**; hasil OCR dipetakan otomatis ke pilihan terdekat (termasuk salah baca ringan seperti `Fojar`→Fajar, `Jumedi`→Djumedi, `Karma`→Carma) dan data lama dengan nama driver di luar daftar tetap dipertahankan sebagai opsi sementara saat diedit. Sub-izin `wh-loading-order` diatur per user. **Planning Material**: sub-menu Warehouse tersendiri (terletak di atas sub-menu **Planning Curah**, izin sub-menu `wh-material-plan`) berupa papan inline ala **Material Receipt** berjudul **Papan Informasi Planning Kedatangan Material** (`#loMatPlanTable`): baris data urut dari tanggal pengambilan terdekat (penanda Hari ini/Lewat) dengan tombol **edit** (pensil; baris berubah menjadi input inline + simpan/batal) dan **hapus** (tempat sampah, mengikuti peran penghapus data operasional); di bawahnya selalu ada baris kosong (default 5, tombol **+ Tambah Baris**) berisi kolom **Nama Supplier** (saran dari Master Supplier), **Nama Material**, **Nomor Mobil**, **Nama Driver** (saran dari daftar driver & riwayat, digabung tanpa duplikat yang hanya beda huruf besar/kecil/spasi; ejaan disamakan ke pilihan baku seperti `Fajar`), **Tanggal** (tampil seragam `dd/mm/yyyy` dengan tombol kalender), **Qty + satuan**, dan tombol **+ Simpan** per baris (Enter juga menyimpan); kolom **Nama Material** dapat berisi **beberapa material dalam satu baris planning** seperti di Material Receipt: tombol daftar membuka modal pilih material dari Master Material, tombol **+** menambah baris material lain (maks. 10 jenis; baris tambahan punya tombol **x** untuk menghapus), dan kolom **Qty** menampilkan baris qty + satuan yang sejajar dengan tiap material; memilih material otomatis mengisi satuan dari Master Material (kode material dicocokkan otomatis); isian baris kosong yang belum disimpan (termasuk daftar material ganda) dipertahankan saat papan digambar ulang; disimpan ke tabel `wh_material_plans` (kolom `supplier_name` dan `items` JSON; migrasi `tools/migrasi/2027-01-02-wh-material-plan.sql` + `tools/migrasi/2027-01-02-wh-material-plan-supplier-items.sql`) melalui `saveRecord`/`deleteRecord` yang sudah ada. **Planning Curah**: sub-menu Warehouse tersendiri (terletak di atas sub-menu **Loading Order**, izin sub-menu `wh-curah-plan`) berupa papan inline ala **Material Receipt** (`#loPlanTable`): baris data urut dari tanggal pengambilan terdekat (penanda Hari ini/Lewat) dengan tombol **edit** (pensil; baris berubah menjadi input inline + simpan/batal) dan **hapus** (tempat sampah, mengikuti peran penghapus data operasional); di bawahnya selalu ada baris kosong (default 5, tombol **+ Tambah Baris**) berisi kolom **Nama Curah** (datalist Master Curah), **Nomor Mobil**, **Nama Driver** (saran dari daftar driver & riwayat, digabung tanpa duplikat yang hanya beda huruf besar/kecil/spasi; ejaan disamakan ke pilihan baku seperti `Fajar`), **Tanggal** (tampil seragam `dd/mm/yyyy` dengan tombol kalender), **Qty + satuan**, dan tombol **+ Simpan** per baris (Enter juga menyimpan); isian baris kosong yang belum disimpan dipertahankan saat papan digambar ulang; disimpan ke tabel `wh_curah_plans` (migrasi `tools/migrasi/2027-01-01-wh-curah-plan.sql`) melalui `saveRecord`/`deleteRecord` yang sudah ada. **Report Loading Order**: matriks Qty Loading Order per tanggal & Curah (tabel, legenda/pie, filter, dan ekspor hanya menampilkan nama curah/material tanpa kode/ID curah; kode tetap menjadi kunci internal; angka Qty ditampilkan tanpa huruf satuan `L`) dengan filter rentang tanggal (maks. 92 hari) + Curah multi-pilih + Customer multi-pilih (**TOYOTA**, **DAIHATSU**, **SOKONINDO**; ditentukan dari kode/nama Master Curah: `CRH`/`TMO` → TOYOTA, `DAI`/`DAIHATSU` → DAIHATSU, `SOKON`/`FASTRON`/`MEDITRAN`/`RORED` → SOKONINDO), kartu ringkasan (total order, total qty, jumlah curah, jumlah batch), Chart Pie persentase Total Qty per curah dengan filter **Semua Curah**, **Semua Customer**, dan periode tanggal `dd-mm-yyyy s.d. dd-mm-yyyy` di sisi kanan judul yang tersinkron dengan filter kartu (klik irisan/legenda untuk detail), baris **Total** di bawah tabel legenda yang menampilkan Total Qty, total persentase (100%), dan total order, serta ekspor XLSX/CSV; dihitung 100% di browser dari data Loading Order. Sub-izin `wh-loading-report` diatur per user.
- **Arsip Dokumen** - folder berwarna + unggah berkas (pdf/office/gambar, maks 6MB/berkas), fisik tersimpan di `uploads/`.
- **Laporan** — Excel/CSV/PDF-cetak per periode; foto disisipkan OTOMATIS ke dalam file .xlsx.
- **Manajemen User** — buat/edit user, atur foto profil, role (superadmin/admin/user), status Aktif/Non-aktif, hak akses per modul; user juga dapat mengganti foto profilnya sendiri.
- **Master Data** — Master Produk, Master Customer, Master Supplier, Master Curah, dan Master Material; **Master Produk**, **Master Curah**, dan **Master Material** memiliki kolom **Harga (Rp)** (opsional, format ribuan Indonesia; Material mendukung impor CSV/XLSX dengan kolom Harga). Setiap data **Produk, Customer, Supplier, Curah, dan Material** memiliki **Status** (`Aktif` / `Tidak Aktif`, default `Aktif`) yang dapat dipilih di form Tambah/Edit; data berstatus **Tidak Aktif** otomatis ditandai merah pada baris dan kolom Status di tabel. Impor CSV/XLSX Material mendukung kolom **Status** opsional (kosong atau tanpa kolom Status mempertahankan status lama saat update; nilai tidak dikenal dinormalisasi ke `Aktif`). **Riwayat Perubahan Harga** tercatat otomatis di server (tabel `master_price_history`, migrasi `tools/migrasi/2026-12-29-master-price-history.sql`) hanya saat harga benar-benar berubah melalui Edit atau Impor Material (bukan saat tambah baru/edit non-harga); tombol jam di kolom Aksi Produk/Curah/Material (dengan badge jumlah perubahan) membuka modal **Riwayat Perubahan Harga** berisi tanggal, bulan, tahun, jam, harga lama → baru, pengubah, dan sumber (Edit/Impor). Riwayat ikut terhapus saat record master dihapus. Pengelolaan hanya untuk Admin & Superadmin.

### Kepatuhan & Otomatis
- **Banner reminder WhatsApp** otomatis (temuan mendekati/lewat jatuh tempo) + tombol kirim WA ke admin.
- **Task Scheduler Windows**: tugas `Kaizen WA Reminder HSE` berjalan 07:00 tiap hari → `tools/whatsapp_reminder.php` (Fonnte).
- Semua menu dapat dibuka di **tab baru** (`?tab=...`) dengan cek izin otomatis — perlu login ulang di tab tsb (by design, aman).

---
### 100% Tanpa Internet (vendor lokal, sejak 24 Okt 2026)
Semua pustaka tersimpan di `vendor/` (tidak ada lagi pemanggilan CDN):
```
vendor/tailwind.js            (Tailwind Play)
vendor/chart.umd.js           (Chart.js 4)
vendor/exceljs.min.js         (ExcelJS 4.3)
vendor/filesaver.min.js       (FileSaver)
vendor/fontawesome/           (FontAwesome 6.4 + webfonts)
vendor/fonts/inter.css        (Google Fonts Inter, 6 weight, lokal)
vendor/tesseract/             (Tesseract.js 5.1 + core WASM + model eng/ind, OCR Loading Order)
vendor/pdfjs/                 (PDF.js 3.11 legacy build, baca/tampilkan PDF Loading Order)
```

### .htaccess
- Header `Cache-Control: no-store` — HTML selalu termuat versi terbaru.
- Batas PHP: upload 16M / post 64M.
- Folder `uploads/`: **dilarang** menjalankan PHP/EXE apa pun (`Require all denied`), tanpa directory index.

### Keamanan API (kunci)
- Semua operasi data wajib sesi (401 `SESSION_EXPIRED`).
- Login: password_verify bcrypt + upgrade otomatis dari plaintext lama; `session_regenerate_id` anti-fixation; login berhasil dicatat ke `login_log`.
- Cookie sesi: `HttpOnly` + `SameSite=Lax`.
- Anti CSRF: POST wajib `Content-Type: application/json` (415 jika bukan) + header `Origin` dinonaktifkan bila bukan host server ini sendiri (403 `ORIGIN_FORBIDDEN`).
- Guard role: **hapus data & manajemen Users hanya untuk admin/superadmin** (403).
- Whistlist kolom per tabel; query parameter prepared-statement; nama tabel dinamis dari whitelist internal saja.
- Upload: whitelist MIME/ekstensi (jpg png webp gif pdf doc docx xls xlsx csv txt), maks 6 MB, nama file acak.
- XSS: semua nilai user di-escape (`escapeHTML`) sebelum dirender.
- Password pengguna TIDAK pernah dikirim balik (placeholder `__HASHED__`); kolom kosong = sandi tidak diubah.
- Header: `X-Frame-Options: SAMEORIGIN`, `nosniff`, `Referrer-Policy: same-origin`; versi PHP disembunyikan.

---

### Regenerate sertifikat HTTPS (kalau perlu)
```bash
C:\xampp\apache\bin\openssl.exe req -x509 -newkey rsa:2048 -nodes -sha256 -days 3650 ^
  -config C:\xampp\apache\conf\openssl.cnf ^
  -keyout C:\xampp\apache\conf\ssl.key\server.key ^
  -out    C:\xampp\apache\conf\ssl.crt\server.crt ^
  -subj "/C=ID/O=Kaizen Portal/CN=kaizen-portal" ^
  -addext "subjectAltName=DNS:kaizen-portal,DNS:localhost,DNS:SERSAN-IBNU,IP:10.10.0.236,IP:192.168.1.42,IP:127.0.0.1"
# lalu Restart Apache (admin) dan import ulang:
# certutil -addstore -f Root C:\xampp\apache\conf\ssl.crt\server.crt
```

---

## 7. CatatanDasar Migrasi Online (VPS) — nanti
1. Semua bagian template tidak berubah (HTTP → HTTPS resmi, domain).
2. `config.php` — isi kredensial DB VPS.
3. Ganti semua password akun lewat menu Change Password.
4. file `uploads/` ikonik di-upload via SFTP.
5. Tools reminder WA: path CLI php sesuai distro.

---
*Lisensi internal perusahaan. Dokumentasi diperbarui 24 Okt 2026 — sepadan dengan audit keamanan & for LAN hardening.*
