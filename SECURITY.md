# Keamanan KAIZEN IT SYSTEM & HSE PORTAL

Dokumen ini mencatat pengamanan yang sudah diterapkan pada PC server (rumah/kantor)
dan hal yang masih perlu tindakan manual.

Terakhir diperbarui: 2026-12-30

---

## 0. Hasil audit keamanan ulang 2026-12-22

| Pemeriksaan | Hasil |
|---|---|
| Scan Dr.Web folder aplikasi + `C:\cloudflared` + root `.htaccess` | 879 berkas, **0 terinfeksi** (definisi 2026-12-22 08:55) |
| Scan Dr.Web seluruh `C:\xampp\htdocs` + paket migrasi ZIP | 1.239 berkas, **0 terinfeksi** |
| Scan Windows Defender khusus `C:\xampp\htdocs\kaizen` | **0 ancaman** |
| Proteksi real-time | Dr.Web Anti-virus aktif (5 service berjalan); Windows Defender nonaktif otomatis karena ada AV pihak ketiga |
| Akses web lokal & via tunnel publik: `.git`, `config.php`, `auth.php`, `mfa.php`, `README.md`, `SECURITY.md`, `tools/`, `lib/`, `uploads/` | Semua **403** (sebelum audit `SECURITY.md` dan `mfa.php` masih 200 dari internet → sudah ditutup) |
| `api.php` tanpa sesi (`getInitialData`) | **401** |
| `file.php` / `uploads/<foto>` tanpa sesi | **401** |
| `/phpmyadmin/` dari tunnel publik | **401** (wajib Basic Auth) + login database |
| `/`, `/dashboard/`, `/server-status` dari tunnel publik | **403** |
| HTTPS | Redirect 301 dari HTTP, HSTS aktif |
| Header keamanan | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, CSP Report-Only aktif; `Server` tanpa versi |
| Berkas aneh di `uploads/` | Hanya 42 foto `.jpg` + `.htaccess`; tidak ada PHP/script asing |
| Webshell / `eval` / `shell_exec` / kode obfuscated di kode aplikasi | Tidak ditemukan |
| Query SQL | Semua input memakai prepared statement; nama tabel dari whitelist; `getInitialData` membatasi `id` record |
| `kaizen_app` (DB) | Password dirotasi ke 36 karakter acak; kedua host (`localhost`, `127.0.0.1`) hanya **SELECT/INSERT/UPDATE/DELETE** pada `kaizen_hse_portal` (sebelumnya masih ALL PRIVILEGES); password lama sudah ditolak |
| Rate limit login lewat tunnel | IP asli diambil dari `CF-Connecting-IP` hanya bila request datang dari loopback cloudflared (tidak bisa dipalsukan dari LAN); sudah diuji |
| Password 5 akun lama | **MASIH LEMAH** (lihat poin 2e — daftar akun tidak ditulis di repo publik) |
| Repo GitHub `ibnuchomsin/chomsin` | **Masih publik** (wajib diubah manual ke Private) |
| Metode HTTP `TRACE` | Masih dijawab `200` di Apache (perlu `TraceEnable Off` di `httpd.conf`, butuh hak admin) |
| Enkripsi disk (BitLocker/Device Encryption) | Belum aktif (cek butuh hak admin; lihat poin 2c) |
| Smart App Control | **Nonaktif** (`VerifiedAndReputablePolicyState=0`) - binary MariaDB 10.11 terbukti bisa dijalankan |
| Domain `kaizensystem.my.id` | **Aktif di Cloudflare** (nameserver `cheryl`/`yoxall`); named tunnel `kaizen-portal` berjalan (4 koneksi edge) |
| DNS `kaizen.kaizensystem.my.id` | CNAME ke tunnel tetapi **DNS-only** (hanya menjawab IPv6 privat `fd10:aec2:5dae::`) → wajib diubah ke **Proxied** (poin 2a) |
| Cloudflare Access | Belum aktif; skrip `tools/cloudflare_setup.ps1` siap, butuh API token (poin 2d) |
| Backup offline terenkripsi | `D:\Backups\kaizen-offline\kaizen-backup-20261222_1910.7z` (13,4 MB, AES-256, header terenkripsi) lolos uji restore; salinan ke USB belum (tidak ada media terpasang) |
| Upgrade MariaDB 10.11.20 | Rehearsal penuh pada salinan data produksi **LULUS**; skrip `tools/upgrade_mariadb_10_11.ps1` siap, butuh Administrator (poin 2b) |

Perbaikan yang diterapkan saat audit 2026-12-22:
1. `.htaccess` menolak semua berkas `*.md` (termasuk `SECURITY.md`) dan akses langsung `mfa.php` (library include-only).
2. `api.php`: helper `clientIp()` untuk rate limit login di balik tunnel Cloudflare.
3. Database: password user aplikasi dirotasi, kredensial plaintext di komentar `config.php` dihapus, `tools/data/kredensial_backup.txt` ikut diperbarui, dan izin `kaizen_app@localhost` + `kaizen_app@127.0.0.1` dibatasi ke DML saja. Backup otomatis diuji ulang dan berhasil.
4. Backup offline: `tools/salin_backup_offline.ps1` (arsip `.7z` AES-256 + header terenkripsi, verifikasi SHA-256, mode `-RestoreTest`, deteksi USB otomatis) + task harian `KAIZEN Backup Offline` 16:00. Kunci di `D:\Backups\kaizen\kunci_arsip_offline.txt` (di luar webroot).
5. Domain & tunnel: named tunnel `kaizen-portal` dijalankan; `C:\cloudflared\start-otomatis.ps1` memakai hostname permanen dan otomatis mematikan quick tunnel begitu hostname permanen bisa diakses.
6. `tools/upgrade_mariadb_10_11.ps1` (upgrade + verifikasi + rollback otomatis) dan `tools/cloudflare_setup.ps1` (DNS Proxied + Access via API token) disiapkan; rehearsal MariaDB 10.11 lulus pada salinan data produksi.

---

## 1. Yang sudah diamankan

### Aplikasi web (repo ini)

| Item | Kondisi |
|---|---|
| Folder `.git` | Tidak bisa diakses dari web/tunnel (`403`) |
| `config.php`, `auth.php`, `mfa.php`, `tools/`, `uploads/`, `lib/` | Tidak bisa diakses langsung (`403`); `mfa.php` hanya di-include server-side |
| Dokumen internal (`*.md`, termasuk `SECURITY.md` & `README.md`) | Tidak bisa diakses dari web/tunnel (`403`) |
| `phpinfo.php` (termasuk `/dashboard/phpinfo.php`) | Ditolak (`403`) |
| Skrip demo CGI XAMPP | Dinonaktifkan (dipindah ke `D:\Backups\kaizen\cgi-bin-demo-2026-12-03`) |
| Eksekusi CGI/SSI di folder aplikasi | Dimatikan (`Options -ExecCGI -Includes`) |
| File/folder tersembunyi (`.env`, `.htaccess`, dll.) | Diblokir di root `htdocs` dan `kaizen` |
| Halaman admin XAMPP (`/dashboard`, `/xampp`, `/server-status`, `/server-info`, `/licenses`, `/webalizer`) | Hanya bisa dari `localhost`, dari internet/LAN `403` |
| Halaman sambutan XAMPP di root | Dari internet hanya `/kaizen/` yang boleh |
| phpMyAdmin | Wajib login Basic Auth (401 tanpa kredensial) + login database |
| HTTPS | Dipaksa (redirect 301), HSTS aktif |
| Login aplikasi | bcrypt, rate limit (IP asli Cloudflare saat lewat tunnel), CSRF (Content-Type JSON + cek Origin + SameSite Lax), MFA/OTP, session `httponly` + `secure` |
| User database aplikasi | `kaizen_app@localhost` dan `kaizen_app@127.0.0.1` hanya SELECT/INSERT/UPDATE/DELETE di database `kaizen_hse_portal`; password 36 karakter acak (tidak ditulis di komentar `config.php`) |
| Kebijakan password | Minimal 8 karakter, wajib huruf + angka, bukan password umum, tidak mengandung username; validasi klien (profil, reset admin, form user) sudah disamakan 8 karakter |
| Hapus data QC | Kedatangan Material Receipt tetap boleh semua peran (permintaan pemilik); khusus **Report Supplier** (`category=report_supplier`) hanya Superadmin/Admin/Manager/Supervisor/Officer, ditegakkan di server |
| Master Data (Produk, Curah, Material) | Kolom **Harga (Rp)** opsional: `price` `DECIMAL(15,2) NULL` di `master_products`/`master_curahs` (migrasi `tools/migrasi/2026-12-24-master-harga.sql`) dan field string `price` di JSON material; server menormalisasi angka >= 0 maks. 2 desimal (menerima format Indonesia `Rp 12.500,50`), menolak nilai tidak valid dengan HTTP 400, dan impor material tidak mengosongkan harga lama bila kolom harga kosong; pencarian serta impor CSV/XLSX dihitung di klien |
| Status Master Data (Produk, Customer, Supplier, Curah, Material) | Nilai hanya `Aktif` / `Tidak Aktif` (default `Aktif` untuk data lama/baru); kolom `status` `VARCHAR(16) NOT NULL DEFAULT 'Aktif'` di `master_products`/`master_customers`/`master_suppliers`/`master_curahs` (migrasi `tools/migrasi/2026-12-28-master-status.sql` dan `tools/migrasi/2026-12-28-master-customer-status.sql`) serta field `status` di JSON material; server menormalisasi nilai dan menolak nilai di luar daftar dengan HTTP 400 saat simpan (`saveRecord`/`saveMaterial`), serta mempertahankan status lama saat impor Material tanpa kolom/nilai Status; hanya Admin/Superadmin yang dapat mengubah; tampilan baris/kolom merah untuk status Tidak Aktif dihitung di klien |
| No SJ Masuk (Material Receipt) | Kolom **No SJ Masuk** tampil tepat di sebelah kanan kolom **Supplier** pada papan Material Receipt (dapat disembunyikan lewat menu kolom) dan dapat diisi pada baris kedatangan baru; nilai disanitasi dan di-upper-case di klien lalu disimpan sebagai `meta.sj` di dalam JSON kolom `note` `qc_records` (kolom whitelist yang sudah ada, tanpa kolom/tabel/endpoint baru), ikut tersimpan saat Clock In, tampil di papan Material Receipt dan tabel QC Receiving, serta diekspor ke XLSX/CSV; semua nilai di-escape (`escapeHTML`) sebelum dirender dan data lama bergabung `Supplier / No. SJ` tetap terpecah otomatis saat ditampilkan |
| Riwayat Perubahan Harga (Produk, Material, Curah) | Tabel `master_price_history` (migrasi `tools/migrasi/2026-12-29-master-price-history.sql`): `master_type` + `record_id`, kode/nama salinan, `old_price`/`new_price` `DECIMAL(15,2) NULL`, `change_source` (`edit`/`import`), pengubah, dan `changed_at` (NOW() MySQL). Entri hanya ditulis server saat harga benar-benar berubah (dibandingkan dalam satuan sen; `12500` = `12500,00`; kosong = NULL), termasuk transaksi yang sama dengan upsert Produk/Curah atau penulisan JSON Material (rollback bila gagal); tambah baru dan edit non-harga tidak mencatat riwayat. Endpoint baca (`getInitialData`) memakai sesi login (modal riwayat di klien dibatasi Admin/Superadmin), simpan/hapus memakai hak Admin/Superadmin, nilai harga divalidasi ulang di server, riwayat dihapus bersama record master (API maupun hapus massal), dan tampilan tanggal/bulan/tahun serta modal dihitung di klien |
| Foto profil user | Kolom `photo` `VARCHAR(255) NULL` di tabel `users` (migrasi `tools/migrasi/2026-12-24-user-profile-photo.sql`); semua user dapat mengganti/menghapus foto sendiri lewat endpoint `updateProfilePhoto` yang hanya menerima sesi login, hanya mengubah baris miliknya sendiri (parameter user lain diabaikan), hanya menerima data-URL gambar JPG/PNG/WebP (maks. 8 MB sebelum decode, 6 MB setelah decode, 4096×4096 px / 16 MP), memverifikasi tipe nyata via `getimagesizefromstring` + `finfo`, lalu **membongkar-pasang struktur berkas** (JPEG: segmen APPn/COM dan byte setelah EOI dibuang; PNG: hanya chunk critical + tRNS dengan CRC valid, chunk teks/EXIF/trailing dibuang; WebP: hanya VP8/VP8L/ALPH/VP8X statis, EXIF/XMP/ICCP/animasi ditolak/dibuang) sehingga metadata, polyglot, dan payload tersembunyi tidak tersimpan; berkas ditulis dengan `fopen(..., 'xb')` + nama acak `users-photo-<16 hex>-<time>.<ext>` sehingga tidak pernah menimpa berkas user lain, dan `uploads/.htaccess` menonaktifkan eksekusi PHP/script; Admin/Superadmin dapat mengatur foto user lewat Manajemen User dengan validasi yang sama. Tampilan avatar memvalidasi path `/kaizen/uploads/...`, meng-escape nilainya, dan memakai bingkai bulat dengan `object-fit: cover; object-position: top` agar foto profil tampil sesuai gambarnya tanpa distorsi dan wajah tetap terlihat; berkas asli tidak diubah |
| Report Material Receipt (Quality) | Filter supplier/material multi-pilih, rentang tanggal (maks. 92 hari), dan Chart Pie persentase Total Qty per supplier (termasuk baris Total Qty, 100%, total kedatangan di bawah tabel legenda) dihitung 100% di klien dari data QC Receiving; filter di modal pie memakai state yang sama dengan kartu laporan; tidak ada endpoint backend baru |
| Paging daftar Gemba QC | Kontrol **Show 10/20/50 entries**, ringkasan **Menampilkan X–Y dari N temuan**, tombol **Previous/Next**, dan nomor halaman dihitung 100% di browser dari data yang sudah difilter (tanpa endpoint/tabel baru); perubahan filter tanggal, area, pencarian, jumlah per halaman, tab Aktif/Riwayat, dan simpan temuan mereset ke halaman 1 |
| Dropdown Divisi PIC Gemba HSE, Gemba QC & Helpdesk/Tiket IT | Field Divisi PIC pada form Gemba HSE, Audit Gemba QC, dan Helpdesk/Tiket IT berupa dropdown 9 pilihan (Produksi, Quality, Warehouse, Delivery, Procurement, System, HR LGA, Maintenance, Marketing); untuk Tiket IT nilai "Warehmouse" dinormalisasi ke "Warehouse"; validasi simpan di klien (Gemba HSE, Gemba QC, dan Tiket IT) serta validasi server khusus Tiket IT menolak nilai di luar daftar untuk data baru, sedangkan data lama di luar daftar ditampilkan sebagai opsi sementara `(data lama)` dan boleh dipertahankan tanpa diubah; nilai tidak valid tidak dikirim ke server |
| Kamera foto Before/After Gemba HSE, Gemba QC, Helpdesk/Tiket IT & Foto Aset IT | Tombol **Kamera** hanya memicu input file native `<input type="file" accept="image/*" capture="environment">` (tidak memakai API kamera langsung/getUserMedia dan tidak meminta izin kamera browser); hasil jepretan diproses di klien dengan kompresi yang sama seperti unggah biasa lalu dikirim lewat endpoint `saveRecord` yang sudah ada, tetap tunduk pada validasi sesi, izin modul, tipe gambar, dan batas ukuran server; input kamera dikosongkan setelah dipakai (`this.value=''`). Tata letak form Gemba HSE & Audit Gemba QC menempatkan input **Upload Foto Before** / **Upload Foto Bukti Defect** (foto temuan) di bagian paling atas form, tepat di bawah judul modal; ID field, validasi, dan alur simpan tidak berubah |
| Loading Order (Warehouse) | Form input (Ambil / Unggah Loading Order + Data Loading Order) dibuka lewat tombol **+ Loading Order** di kiri kolom pencarian Riwayat Loading Order dalam modal (tutup via tombol X/Tutup, klik latar, atau Esc); hanya menerima foto kamera (JPEG) atau unggah PDF/JPEG; PDF dibatasi 5,5 MB di klien (di bawah batas server 6 MB); OCR berjalan **100% offline di browser** memakai aset lokal `vendor/tesseract` + `vendor/pdfjs` (tidak ada data terkirim ke pihak ketiga); lampiran asli disimpan di `uploads/` dengan nama acak dan hanya bisa dibuka lewat `file.php` bersesi; hasil OCR selalu bisa dikoreksi sebelum disimpan; fokus baca diprioritaskan pada Plan Gi Date, Delivery note number/date, Order number/date, Vehicle - Driver, Vehicle number, Segel Atas/Bawah, No. Batch, Nama Curah/Material, Reference number, dan Qty, dengan pencarian nilai terdekat bila OCR memisahkan label dan nilai ke baris/kolom berbeda; preprocessing OCR di kanvas multi-lapis (halaman penuh mode normal + kontras, blok kanan normal + kontras, blok bawah mode normal dengan cadangan kontras/Otsu, foto kecil <800 px dibaca ulang pada skala 2200 px, OCR baris khusus rentang segel `s/d`) dengan OCR 2-pass otomatis dan pemilihan hasil terbaik; field Filling Point tidak lagi digunakan/ditampilkan di form, riwayat, maupun ekspor; field No Delivery Note ditambahkan setelah Tanggal Delivery Note dan dipisahkan dari Order Number; parser OCR berjalan di klien, toleran terhadap salah baca label (mis. `Driver`→`Orver`/`Oriver`, `Seal`→`Seat`, `Order number/date`→`Order numberidate`), menormalkan plat nomor, menolak nilai driver dari kolom lain (`Ship From`/`Sales UPJ`, `Driver number`, noise `ftom`), mengoreksi salah baca satu karakter pada nama driver umum berawalan sama (mis. `Fojar`→`Fajar`), memvalidasi silang No. Order dengan `Reference number`, mengoreksi nomor segel yang kehilangan/salah baca awalan `0`, mencocokkan Nama Curah ke Master Curah secara fuzzy, membaca format ribuan/desimal Qty, serta membuang teks stempel/lokasi dari Segel Bawah; riwayat ditampilkan per halaman (10/20/50/100 entri) dan dapat difilter per bulan/tahun atau Semua Waktu di sisi klien berdasarkan tanggal Loading Order melalui filter Periode Data maupun filter bulan/tahun di kartu Riwayat Loading Order; dropdown Export menyediakan Excel `.xlsx` (ExcelJS lokal), CSV, dan PDF (dialog cetak browser, landscape A4) yang dibuat 100% di klien dari data riwayat sesuai filter dan pencarian aktif tanpa mengirim data ke server; setelah simpan/edit, filter periode & halaman di klien diarahkan ke data yang baru disimpan agar langsung tampil; Nama Driver pada form Loading Order memakai dropdown 7 pilihan baku (Fajar, Ahmad Tazali, Budiono, Djumedi, Joko Slamet, Rahim, Carma), hasil OCR dipetakan otomatis ke pilihan terdekat, simpan data baru dibatasi pada daftar tersebut, dan data historis dengan nama driver di luar daftar dipertahankan sebagai opsi sementara saat edit |
| Planning Material (Warehouse) | Sub-menu Warehouse tersendiri `wh-material-plan` (di atas Planning Curah) dengan sub-izin `wh-material-plan` yang dapat diatur per user; akses menu dicek di klien memakai `whChildAllowed` seperti sub-menu Warehouse lain. Papan inline ala Material Receipt memakai input per baris (nilai di-escape `escapeHTML` saat dirender ulang/diedit); draf baris kosong hanya disimpan di memori browser (tidak dikirim ke server sampai tombol Simpan). Kolom **Nama Material** mendukung beberapa material per baris planning (maks. 10 di klien; tombol daftar membuka modal pilih material dari Master Material, tombol + menambah baris material + qty, tombol x menghapus). Tabel `wh_material_plans` (migrasi `tools/migrasi/2027-01-02-wh-material-plan.sql` + `tools/migrasi/2027-01-02-wh-material-plan-supplier-items.sql`) berisi `supplier_name`, `material_name`/`material_id` (material pertama, dicocokkan ke Master Material di klien), `items` (JSON daftar material `{materialId, materialName, qty, qtyUnit}`), `vehicle_number`, `driver_name`, `pickup_date`, `qty`, `qty_unit`, `pic`, `created_at`; simpan/hapus memakai endpoint `saveRecord`/`deleteRecord` yang sudah ada dengan whitelist kolom `WhMaterialPlan` (id dibatasi regex karakter aman; `items` di-encode JSON oleh server dari array), validasi tanggal `pickup_date` di server, nilai qty numerik, dan hapus hanya untuk peran Superadmin/Admin/Manager/Supervisor/Officer; seluruh nilai di-escape (`escapeHTML`) sebelum dirender, akses baca mengikuti sesi login dan data awal `getInitialData` |
| Planning Curah (Warehouse) | Sub-menu Warehouse tersendiri `wh-curah-plan` (di atas Loading Order) dengan sub-izin `wh-curah-plan` yang dapat diatur per user; akses menu dicek di klien memakai `whChildAllowed` seperti sub-menu Warehouse lain. Papan inline ala Material Receipt memakai input per baris (nilai di-escape `escapeHTML` saat dirender ulang/diedit); draf baris kosong hanya disimpan di memori browser (tidak dikirim ke server sampai tombol Simpan). Tabel `wh_curah_plans` (migrasi `tools/migrasi/2027-01-01-wh-curah-plan.sql`) berisi `curah_name` (dicocokkan ke Master Curah di klien), `vehicle_number`, `driver_name`, `pickup_date`, `qty`, `qty_unit`, `pic`, `created_at`; simpan/hapus memakai endpoint `saveRecord`/`deleteRecord` yang sudah ada dengan whitelist kolom `WhCurahPlan` (id dibatasi regex karakter aman), validasi tanggal `pickup_date` di server, nilai qty numerik, dan hapus hanya untuk peran Superadmin/Admin/Manager/Supervisor/Officer; seluruh nilai di-escape (`escapeHTML`) sebelum dirender, akses baca mengikuti sesi login dan data awal `getInitialData` |
| Report Loading Order (Warehouse) | Rekap dihitung 100% di browser dari data Loading Order (tanpa endpoint/tabel baru); akses menu dibatasi sub-izin `wh-loading-report` (mengikuti aturan sub-izin modul Warehouse); filter Curah & Customer multi-pilih (TOYOTA, DAIHATSU, SOKONINDO) serta rentang tanggal (maks. 92 hari) dan filter di modal pie memakai state yang sama dengan kartu laporan; tampilan tabel, legenda/pie, filter, dan ekspor hanya menampilkan nama curah/material (kode curah tetap kunci internal); angka Qty ditampilkan tanpa huruf satuan `L`; ekspor XLSX/CSV dibuat di sisi klien memakai pustaka lokal `vendor/`; tabel Riwayat Loading Order tidak menampilkan badge ID/Kode Curah |
| QC Lab (Quality) | Tanda tangan master tetap untuk PIC **Jajang Nardo**, **Eko Prasetyo**, **Deden Maqsudi**, **Arif Firmansyah**, dan **Andi Fadilah** disimpan sebagai aset statis di `assets/ttd/` dan otomatis dipakai di form serta cetak sesuai nama PIC; server hanya menerima path `/kaizen/assets/ttd/[A-Za-z0-9._-]+` untuk kolom tanda tangan setelah memastikan berkas ada, PIC lain tetap memakai unggah manual; nilai Reproducibility Result tetap `0.6` dan `0.0012`; kolom SADIKUN Hasil Analisa dihitung otomatis di browser dari rata-rata Viscosity 1/2/3 yang terisi (cukup 1–2 nilai tetap dihitung, 2 desimal) dan dipakai konsisten pada form, simpan, serta cetak; tidak ada endpoint baru |
| CSP (Report-Only) | `script-src` ditambah `'wasm-unsafe-eval'` dan `worker-src 'self'` agar Web Worker + WebAssembly OCR Loading Order sesuai kebijakan (header masih Report-Only, belum memblokir) |
| User database aplikasi | `kaizen_app` hanya SELECT/INSERT/UPDATE/DELETE di 1 database (diverifikasi ulang 2026-12-22) |

### Database MySQL/MariaDB

| Item | Kondisi |
|---|---|
| Listen address | Hanya `127.0.0.1` (tidak terbuka ke LAN) |
| `local_infile` | `OFF` (tidak bisa baca file lokal lewat SQL) |
| `secure_file_priv` | `C:\xampp\mysql-files` (LOAD_FILE / OUTFILE dibatasi) |
| Akun anonim (`''@...`) | Dihapus |
| `root` | Hanya `localhost`, `127.0.0.1`, `::1`; password kuat |
| `pma` (phpMyAdmin) | Diberi password kuat |
| Password root & pma | Disimpan di `D:\Backups\kaizen\kredensial_root_mysql.txt` (folder terkunci) |
| Password user aplikasi | 36 karakter acak untuk `kaizen_app@localhost` dan `kaizen_app@127.0.0.1` (di `config.php`, jangan diunggah; versi lama sudah tidak berlaku) |

### Windows / server

| Item | Kondisi |
|---|---|
| Service Apache & MySQL | Berjalan sebagai `.\svc_kaizen` (user biasa, bukan LocalSystem) |
| Hak `svc_kaizen` | Hanya "Log on as a service" + "Create global objects"; login interaktif & RDP ditolak |
| Password `svc_kaizen` | Di `D:\Backups\kaizen\kredensial_service_account.txt` |
| Folder `D:\Backups` | Hanya `Ibnu`, Administrators, SYSTEM (bukan semua user) |
| `C:\xampp\mysql-files` | Hanya `Ibnu`, Administrators, SYSTEM, `svc_kaizen` |
| Smart App Control | **Nonaktif** (terverifikasi 22-12-2026; binary MariaDB 10.11 bisa berjalan) |

---

## 2. Yang masih perlu tindakan manual

### a. Domain `kaizensystem.my.id` sudah AKTIF - record DNS perlu di-Proxied
Nameserver domain sudah pindah ke Cloudflare (`cheryl.ns.cloudflare.com`,
`yoxall.ns.cloudflare.com`) sehingga zona **aktif**. Named tunnel
`kaizen-portal` (ID `b5cb643e-c5f7-4ed3-a07f-2eb2572fe9bc`) sudah dijalankan di
PC server dan terdaftar di 4 edge Cloudflare.

Yang tersisa (1 langkah di Cloudflare Dashboard):
1. Buka https://dash.cloudflare.com > zona `kaizensystem.my.id` > **DNS > Records**.
2. Edit record `kaizen` (CNAME ke `b5cb643e-c5f7-4ed3-a07f-2eb2572fe9bc.cfargotunnel.com`):
   ubah **Proxy status menjadi Proxied (awan oranye)**, TTL Auto, **Save**.
3. Tunggu 1-5 menit lalu cek:
   `curl.exe -s -o NUL -w "%{http_code}" https://kaizen.kaizensystem.my.id/kaizen/`
   (200, atau 302 ke `*.cloudflareaccess.com` bila Access aktif).
Alternatif berbantuan skrip (butuh API token): `tools\cloudflare_setup.ps1`, lihat poin 2d.

Saat ini record masih **DNS-only** sehingga hanya menjawab IPv6 privat
`fd10:aec2:5dae::` dan tidak bisa dibuka dari internet. Selama itu akses publik
memakai quick tunnel cadangan (alamat berubah, ada di
`C:\cloudflared\alamat-portal.txt`). `C:\cloudflared\start-otomatis.ps1`
otomatis mematikan quick tunnel begitu hostname permanen bisa diakses.

### b. MariaDB 10.4.32 sudah EOL - upgrade 10.11.20 siap dijalankan (butuh admin)
Smart App Control sekarang **nonaktif** (`VerifiedAndReputablePolicyState=0`),
sehingga binary MariaDB 10.11.20 dapat dijalankan. Paket installer sudah ada di
`D:\Backups\installers\mariadb-10.11.20-winx64.zip` (+ `.msi`).

Rehearsal 22-12-2026 pada salinan fisik data produksi (port 3307, produksi tidak
tersentuh):
- 10.11.20 start normal; dump 10.4 terimpor identik (19 tabel, 16 user, 566 qc_records).
- `mariadb-upgrade` sukses; `SHOW GRANTS` `kaizen_app` tetap DML-only di kedua host;
  login aplikasi memakai password di `config.php` berhasil.

Langkah upgrade (butuh **Administrator**; service mysql berhenti ~1-2 menit):
1. Klik kanan PowerShell > **Run as administrator**.
2. Opsional cek kesiapan (tanpa mengubah apa pun):
   `powershell -NoProfile -ExecutionPolicy Bypass -File C:\xampp\htdocs\kaizen\tools\upgrade_mariadb_10_11.ps1 -Check`
3. Jalankan upgrade:
   `powershell -NoProfile -ExecutionPolicy Bypass -File C:\xampp\htdocs\kaizen\tools\upgrade_mariadb_10_11.ps1`
   Skrip otomatis: backup logis (`backup_otomatis.ps1`), salin data fisik ke
   `D:\Backups\kaizen\dbdata-pre-upgrade-10.11_<waktu>`, tukar folder (10.4 lama
   dipindah ke `C:\xampp\mysql_10.4.32_lama`), start service, jalankan
   `mariadb-upgrade`, verifikasi versi/jumlah data/grant/login aplikasi/HTTP,
   dan **rollback otomatis** bila ada langkah gagal. Log:
   `D:\Backups\kaizen\upgrade_mariadb_10_11.log`.
4. Bila perlu kembali ke 10.4: jalankan skrip yang sama dengan `-Rollback`.
5. Setelah 3-7 hari normal, folder `C:\xampp\mysql_10.4.32_lama` boleh dihapus.

Risiko saat ini sudah ditekan: database hanya lokal, user aplikasi terbatas,
password kuat, backup harian + arsip offline terenkripsi, dan akses admin
ditutup dari publik.

### c. Enkripsi disk (BitLocker)
Windows 11 **Home Single Language** tidak mendukung BitLocker manual
(`manage-bde -on` ditolak "Access is denied"). Yang tersedia hanya
**Device Encryption** (Settings > Privacy & security > Device encryption),
dan itu ikut mengenkripsi drive sistem (C:).

Rekomendasi:
- Aktifkan Device Encryption bila setuju C: ikut terenkripsi, **atau**
- Gunakan VeraCrypt untuk drive D: (enkripsi volume non-sistem), **atau**
- Simpan backup terenkripsi (arsip AES) di lokasi terpisah.

Recovery key (bila nanti enkripsi diaktifkan) **wajib** dicetak/disimpan
di luar PC. Tanpa recovery key, data tidak bisa dibuka bila TPM/BIOS bermasalah.

### d. Cloudflare Access belum aktif (skrip siap, butuh API token)
Tunnel meneruskan ke `https://localhost:443`; halaman admin sudah diblokir
`.htaccess`, tetapi untuk keamanan maksimal pasang **Cloudflare Access**
(verifikasi email/OTP sebelum sampai ke login KAIZEN) pada hostname
`kaizen.kaizensystem.my.id` setelah record DNS di-Proxied (poin 2a).

Opsi A - berbantuan skrip (butuh API token):
1. Buat API token di https://dash.cloudflare.com/profile/api-tokens dengan izin:
   Zone > DNS > Edit; Account > Access: Apps and Policies > Edit;
   Zone > Zone > Read; Account > Account Settings > Read.
2. Simpan ke `D:\Backups\kaizen\cloudflare_api_token.txt` (baris `token=...`).
3. Isi email yang diizinkan di `D:\Backups\kaizen\cloudflare_access_emails.txt`
   (satu email per baris).
4. Jalankan:
   `powershell -NoProfile -ExecutionPolicy Bypass -File C:\xampp\htdocs\kaizen\tools\cloudflare_setup.ps1`
   Skrip mengubah record DNS `kaizen` menjadi CNAME ke tunnel + Proxied, lalu
   membuat aplikasi Access Self-hosted + policy Allow berbasis email.

Opsi B - manual di dashboard:
1. Zero Trust > Access > Applications > **Add an application > Self-hosted**.
2. Application domain: `kaizen.kaizensystem.my.id`, session duration 24 jam.
3. Policy **Allow**: include **Emails** milik pengguna KAIZEN.
4. Login method **One-time PIN** (default aktif). Simpan.
5. Pastikan quick tunnel sudah mati (cek `C:\cloudflared\alamat-portal.txt`).

Catatan: Access hanya melindungi hostname permanen; alamat cadangan
`*.trycloudflare.com` tidak melewati Access. Karena itu `start-otomatis.ps1`
mematikan quick tunnel otomatis begitu hostname permanen bisa diakses.

### e. Password lemah pada akun lama (PENTING)
Audit ulang **22 Desember 2026** (16 akun) menunjukkan **5 akun** masih memakai
password lemah yang mudah ditebak. Akun `berri` dan akun lain yang diperiksa
sudah memakai password kuat. Dari 5 akun tersebut, **2 akun belum mengaktifkan
MFA** dan **3 akun sudah MFA**. Total saat ini 11 dari 16 akun MFA aktif;
5 akun nonaktif MFA.

Nama akun sengaja **tidak dicantumkan di dokumen ini** karena repo GitHub masih
publik. Daftar lengkap tersimpan di
`D:\Backups\kaizen\catatan_keamanan_lokal_2026-12-22.txt` (folder terbatas,
tidak di-commit).

Tindakan segera:
1. Reset password kelima akun itu ke password acak kuat (min. 12 karakter,
   huruf + angka + simbol) lewat **Manajemen User** atau minta pemilik akun
   mengganti lewat menu profil.
2. Aktifkan MFA untuk 5 akun yang belum (butuh email/WhatsApp terdaftar).
3. Semua pemilik akun lama sebaiknya mengganti password berkala.

### f. Repo GitHub masih publik
`https://github.com/ibnuchomsin/chomsin` dapat dibaca siapa saja. Tidak ada
kredensial di dalamnya (config.php & data di-ignore; riwayat tidak memuat
password database aplikasi), tetapi source code, detail endpoint, dan riwayat
`SECURITY.md` lama ikut terbuka. Disarankan mengganti visibilitas repo menjadi
**Private** (Settings > General > Danger Zone > Change visibility). Repo
`ibnuchomsin/ibnu` sudah tidak dapat diakses publik (404).

### g. Apache `TRACE` masih aktif (risiko rendah)
`TraceEnable` default Apache masih menjawab `TRACE` dengan `200`. Mematikannya
butuh `TraceEnable Off` di `C:\xampp\apache\conf\httpd.conf` + restart Apache
(hak admin). Cookie sesi sudah `HttpOnly` + `Secure` + `SameSite=Lax` dan browser
modern memblokir TRACE dari XHR, sehingga risikonya rendah.

### h. Backup & ransomware
Backup harian berjalan (SQL + uploads + kode, retensi 30 hari) di
`D:\Backups\kaizen` dengan ACL terbatas (`Ibnu`, Administrators, SYSTEM).
Semua salinan harian masih di drive `D:` PC yang sama dan belum terenkripsi disk.

Sudah disiapkan (22-12-2026):
- `tools\salin_backup_offline.ps1`: membungkus backup terbaru (DB + uploads +
  kode + `INFO.txt` berisi versi aplikasi & SHA-256) menjadi arsip
  **AES-256 dengan header terenkripsi** `kaizen-backup-YYYYMMDD_HHMM.7z`,
  menguji integritas 7-Zip, menulis `.sha256`, menyalin ke media USB/offline
  dengan verifikasi SHA-256, retensi 8 arsip, dan mode `-RestoreTest`
  (ekstrak + validasi SQL `CREATE TABLE` + isi ZIP uploads/kode).
- Task harian `KAIZEN Backup Offline` pukul **16:00** (`-Auto`): membuat arsip
  dan menyalin ke `<drive USB>:\KAIZEN-BACKUP` bila flashdisk/HDD eksternal
  terpasang; bila tidak ada media, penyalinan ditunda dan tercatat di log.
- Kunci enkripsi: `D:\Backups\kaizen\kunci_arsip_offline.txt` (di luar webroot).
  **WAJIB cetak/simpan salinan kunci di luar PC** - tanpa kunci arsip tidak bisa dibuka.
- Hasil uji 22-12-2026: arsip `D:\Backups\kaizen-offline\kaizen-backup-20261222_1910.7z`
  (13,4 MB) lolos `-RestoreTest` (SQL 363 KB, 43 uploads, 84 berkas kode);
  tanpa kunci / kunci salah ditolak; salinan ke folder uji cocok SHA-256;
  deteksi USB otomatis berjalan (tidak ada USB terpasang -> ditunda).
  **Salinan ke flashdisk belum ada** sampai media USB dicolokkan.

Rutin yang perlu dilakukan manusia:
1. Colok flashdisk/HDD eksternal secara berkala (minimal mingguan, sebaiknya
   tiap hari kerja) - task 16:00 berjalan otomatis, atau jalankan
   `powershell -NoProfile -ExecutionPolicy Bypass -File C:\xampp\htdocs\kaizen\tools\salin_backup_offline.ps1 -Auto`,
   lalu lepas flashdisk setelah selesai.
2. Simpan flashdisk di lokasi lain, jangan menempel terus di PC server.
3. Tiap bulan jalankan `salin_backup_offline.ps1 -RestoreTest`; sesekali uji
   restore penuh di PC lain memakai paket migrasi/arsip.
4. Jangan membuka lampiran/tautan mencurigakan di PC server; Dr.Web aktif dengan
   definisi terbaru, Windows Defender otomatis nonaktif karena ada Dr.Web.
5. Aktifkan enkripsi disk (poin 2c) bila memungkinkan.

---

## 3. Verifikasi cepat

```powershell
# Dari PC sendiri
curl.exe -k -s -o NUL -w "%{http_code}`n" https://localhost/kaizen/            # 200
curl.exe -k -s -o NUL -w "%{http_code}`n" https://localhost/kaizen/.git/config  # 403
curl.exe -k -s -o NUL -w "%{http_code}`n" https://localhost/kaizen/SECURITY.md  # 403
curl.exe -k -s -o NUL -w "%{http_code}`n" https://localhost/kaizen/mfa.php      # 403
curl.exe -k -s -o NUL -w "%{http_code}`n" https://localhost/phpmyadmin/         # 401

# Service account
Get-CimInstance Win32_Service -Filter "Name='Apache2.4' OR Name='mysql'" |
  Select-Object Name, StartName, State

# Database (root) — pastikan kaizen_app hanya DML di 1 database
C:\xampp\mysql\bin\mysql.exe -u root -p -e "SHOW GRANTS FOR 'kaizen_app'@'localhost'; SHOW GRANTS FOR 'kaizen_app'@'127.0.0.1';"

# Backup offline terenkripsi (uji restore arsip terbaru) & cek kesiapan MariaDB
powershell -NoProfile -ExecutionPolicy Bypass -File C:\xampp\htdocs\kaizen\tools\salin_backup_offline.ps1 -RestoreTest
powershell -NoProfile -ExecutionPolicy Bypass -File C:\xampp\htdocs\kaizen\tools\upgrade_mariadb_10_11.ps1 -Check
Get-ScheduledTask -TaskName 'KAIZEN Backup Offline' | Select-Object TaskName,State

# Domain permanen (200 = siap; 302 ke *.cloudflareaccess.com = Access aktif)
curl.exe -s -m 20 -o NUL -w "%{http_code} %{redirect_url}`n" https://kaizen.kaizensystem.my.id/kaizen/
```

---

## 4. Kredensial (JANGAN di-commit)

| Kredensial | Lokasi |
|---|---|
| Root MySQL | `D:\Backups\kaizen\kredensial_root_mysql.txt` |
| User `pma` phpMyAdmin | `C:\xampp\phpMyAdmin\config.inc.php` (controlpass) |
| Basic Auth phpMyAdmin | `C:\xampp\phpMyAdmin\.htpasswd` |
| Service account `svc_kaizen` | `D:\Backups\kaizen\kredensial_service_account.txt` |
| Database aplikasi | `config.php` (tidak di-commit) |
| Token WhatsApp / SMTP | `tools\data\mfa_config.php` (tidak di-commit) |
