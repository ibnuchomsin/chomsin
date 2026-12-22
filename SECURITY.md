# Keamanan KAIZEN IT SYSTEM & HSE PORTAL

Dokumen ini mencatat pengamanan yang sudah diterapkan pada PC server (rumah/kantor)
dan hal yang masih perlu tindakan manual.

Terakhir diperbarui: 2026-12-22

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

Perbaikan yang diterapkan saat audit 2026-12-22:
1. `.htaccess` menolak semua berkas `*.md` (termasuk `SECURITY.md`) dan akses langsung `mfa.php` (library include-only).
2. `api.php`: helper `clientIp()` untuk rate limit login di balik tunnel Cloudflare.
3. Database: password user aplikasi dirotasi, kredensial plaintext di komentar `config.php` dihapus, `tools/data/kredensial_backup.txt` ikut diperbarui, dan izin `kaizen_app@localhost` + `kaizen_app@127.0.0.1` dibatasi ke DML saja. Backup otomatis diuji ulang dan berhasil.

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
| Report Material Receipt (Quality) | Filter supplier/material multi-pilih, rentang tanggal (maks. 92 hari), dan Chart Pie persentase Total Qty per supplier dihitung 100% di klien dari data QC Receiving; filter di modal pie memakai state yang sama dengan kartu laporan; tidak ada endpoint backend baru |
| Loading Order (Warehouse) | Hanya menerima foto kamera (JPEG) atau unggah PDF/JPEG; PDF dibatasi 5,5 MB di klien (di bawah batas server 6 MB); OCR berjalan **100% offline di browser** memakai aset lokal `vendor/tesseract` + `vendor/pdfjs` (tidak ada data terkirim ke pihak ketiga); lampiran asli disimpan di `uploads/` dengan nama acak dan hanya bisa dibuka lewat `file.php` bersesi; hasil OCR selalu bisa dikoreksi sebelum disimpan; preprocessing OCR di kanvas (grayscale + peregangan kontras persentil, cadangan Otsu) dengan OCR 2-pass otomatis dan pemilihan hasil terbaik; field Filling Point tidak lagi digunakan/ditampilkan di form, riwayat, maupun ekspor; field No Delivery Note ditambahkan setelah Tanggal Delivery Note dan dipisahkan dari Order Number; parser OCR berjalan di klien, toleran terhadap salah baca label (mis. `Driver`→`Orver`/`Oriver`, `Seal`→`Seat`, `Order number/date`→`Order numberidate`), menormalkan plat nomor, menolak nilai driver dari kolom lain (`Ship From`/`Sales UPJ`, `Driver number`, noise `ftom`), mengoreksi salah baca satu karakter pada nama driver umum berawalan sama (mis. `Fojar`→`Fajar`), memvalidasi silang No. Order dengan `Reference number`, mengoreksi nomor segel yang kehilangan/salah baca awalan `0`, mencocokkan Nama Curah ke Master Curah secara fuzzy, membaca format ribuan/desimal Qty, serta membuang teks stempel/lokasi dari Segel Bawah; riwayat ditampilkan per halaman (10/20/50/100 entri) dan dapat difilter per bulan/tahun atau Semua Waktu di sisi klien berdasarkan tanggal Loading Order melalui filter Periode Data maupun filter bulan/tahun di kartu Riwayat Loading Order; dropdown Export menyediakan Excel `.xlsx` (ExcelJS lokal), CSV, dan PDF (dialog cetak browser, landscape A4) yang dibuat 100% di klien dari data riwayat sesuai filter dan pencarian aktif tanpa mengirim data ke server; setelah simpan/edit, filter periode & halaman di klien diarahkan ke data yang baru disimpan agar langsung tampil |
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
| Smart App Control | **Aktif** (memblokir aplikasi tidak bertanda tangan) |

---

## 2. Yang masih perlu tindakan manual

### a. Domain `kaizensystem.my.id` masih "pending" di Cloudflare
Tunnel permanen `kaizen.kaizensystem.my.id` sudah dikonfigurasi dan berjalan,
tetapi zona Cloudflare berstatus **pending** karena nameserver di registrar
belum diganti. Selama pending, alamat permanen belum bisa dibuka publik.

Langkah:
1. Login ke registrar domain (tempat membeli `kaizensystem.my.id`).
2. Ganti nameserver menjadi:
   - `cheryl.ns.cloudflare.com`
   - `yoxall.ns.cloudflare.com`
3. Tunggu verifikasi Cloudflare (biasanya 5 menit - 24 jam).

Sementara itu akses publik memakai **quick tunnel** (alamat berubah setiap
tunnel dijalankan ulang). Alamat terbaru ada di `C:\cloudflared\alamat-portal.txt`.

### b. MariaDB 10.4.32 sudah EOL
Upgrade ke MariaDB 10.11 LTS **terhalang Smart App Control**: semua binary
MariaDB tidak bertanda tangan sehingga diblokir Windows.

Pilihan bila ingin upgrade:
- Matikan Smart App Control (Settings > Windows Security > App & browser control),
  lalu upgrade. Catatan: SAC tidak bisa diaktifkan lagi tanpa instal ulang Windows.
- Atau jadwalkan upgrade bersamaan dengan penggantian/instal ulang PC.

Risiko saat ini sudah ditekan: database hanya lokal, user aplikasi terbatas,
password kuat, backup harian, dan akses admin ditutup dari publik.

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

### d. Tunnel publik membuka seluruh Apache
Saat ini tunnel meneruskan ke `https://localhost:443`. Halaman admin sudah
diblokir, tetapi untuk keamanan maksimal gunakan **Cloudflare Access**
(login sebelum masuk) setelah domain aktif.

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
`D:\Backups\kaizen` dengan ACL terbatas (`Ibnu`, Administrators, SYSTEM) dan
service Apache/MySQL (`svc_kaizen`) tidak punya akses ke folder itu. Namun semua
salinan berada di drive `D:` PC yang sama dan tidak terenkripsi. Tindakan:
- Salin backup terbaru ke media offline / lokasi lain secara berkala dan uji restore.
- Jangan membuka lampiran/tautan mencurigakan di PC server; Dr.Web aktif dengan
  definisi terbaru, Windows Defender otomatis nonaktif karena ada Dr.Web.
- Aktifkan enkripsi disk (poin 2c) bila memungkinkan.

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
