# Keamanan KAIZEN IT SYSTEM & HSE PORTAL

Dokumen ini mencatat pengamanan yang sudah diterapkan pada PC server (rumah/kantor)
dan hal yang masih perlu tindakan manual.

Terakhir diperbarui: 2026-12-21

---

## 0. Hasil audit keamanan 2026-12-03

| Pemeriksaan | Hasil |
|---|---|
| Scan Dr.Web seluruh folder aplikasi | 612 berkas, **0 terinfeksi** |
| Scan Windows Defender `C:\xampp\htdocs` | **0 ancaman** |
| Webshell / kode obfuscated / eval | Tidak ditemukan |
| Berkas PHP sementara (shot/hdr test) | Sudah tidak ada |
| Akses `.git`, `config.php`, `tools/`, `uploads/`, `lib/` | `403` |
| `/dashboard/phpinfo.php` | `403` (ditutup dari semua host) |
| Skrip demo CGI (`printenv.pl`, `perltest.cgi`) | Dipindahkan ke backup, tidak dieksekusi lagi |
| Direktori `uploads/` | Hanya gambar/dokumen, tanpa eksekusi PHP |
| Password user | Beberapa akun masih memakai password lemah (**perlu diganti**) |
| Repo GitHub | **Publik** (source code dapat dibaca siapa saja) |

Catatan: `TRACE` masih aktif di Apache. Mematikannya butuh `TraceEnable Off`
di `httpd.conf` + restart Apache (belum dilakukan karena butuh hak admin).
Risiko rendah: cookie `HttpOnly` dan browser modern memblokir TRACE dari XHR.

---

## 1. Yang sudah diamankan

### Aplikasi web (repo ini)

| Item | Kondisi |
|---|---|
| Folder `.git` | Tidak bisa diakses dari web/tunnel (`403`) |
| `config.php`, `tools/`, `uploads/`, `lib/` | Tidak bisa diakses langsung (`403`) |
| `phpinfo.php` (termasuk `/dashboard/phpinfo.php`) | Ditolak (`403`) |
| Skrip demo CGI XAMPP | Dinonaktifkan (dipindah ke `D:\Backups\kaizen\cgi-bin-demo-2026-12-03`) |
| Eksekusi CGI/SSI di folder aplikasi | Dimatikan (`Options -ExecCGI -Includes`) |
| File/folder tersembunyi (`.env`, `.htaccess`, dll.) | Diblokir di root `htdocs` dan `kaizen` |
| Halaman admin XAMPP (`/dashboard`, `/xampp`, `/server-status`, `/server-info`, `/licenses`, `/webalizer`) | Hanya bisa dari `localhost`, dari internet/LAN `403` |
| Halaman sambutan XAMPP di root | Dari internet hanya `/kaizen/` yang boleh |
| phpMyAdmin | Wajib login Basic Auth (401 tanpa kredensial) + login database |
| HTTPS | Dipaksa (redirect 301), HSTS aktif |
| Login aplikasi | bcrypt, rate limit, CSRF, MFA/OTP, session `httponly` + `secure` |
| Kebijakan password | Minimal 8 karakter, wajib huruf + angka, bukan password umum, tidak mengandung username; validasi klien (profil, reset admin, form user) sudah disamakan 8 karakter |
| Hapus data QC | Kedatangan Material Receipt tetap boleh semua peran (permintaan pemilik); khusus **Report Supplier** (`category=report_supplier`) hanya Superadmin/Admin/Manager/Supervisor/Officer, ditegakkan di server |
| Report Material Receipt (Quality) | Filter supplier/material multi-pilih, rentang tanggal (maks. 92 hari), dan Chart Pie persentase Total Qty per supplier dihitung 100% di klien dari data QC Receiving; filter di modal pie memakai state yang sama dengan kartu laporan; tidak ada endpoint backend baru |
| Loading Order (Warehouse) | Hanya menerima foto kamera (JPEG) atau unggah PDF/JPEG; PDF dibatasi 5,5 MB di klien (di bawah batas server 6 MB); OCR berjalan **100% offline di browser** memakai aset lokal `vendor/tesseract` + `vendor/pdfjs` (tidak ada data terkirim ke pihak ketiga); lampiran asli disimpan di `uploads/` dengan nama acak dan hanya bisa dibuka lewat `file.php` bersesi; hasil OCR selalu bisa dikoreksi sebelum disimpan; preprocessing OCR di kanvas (grayscale + peregangan kontras persentil, cadangan Otsu) dengan OCR 2-pass otomatis dan pemilihan hasil terbaik; field Filling Point tidak lagi digunakan/ditampilkan di form, riwayat, maupun ekspor; field No Delivery Note ditambahkan setelah Tanggal Delivery Note dan dipisahkan dari Order Number; parser OCR berjalan di klien, toleran terhadap salah baca label (mis. `Driver`→`Orver`/`Oriver`, `Seal`→`Seat`, `Order number/date`→`Order numberidate`), menormalkan plat nomor, menolak nilai driver dari kolom lain (`Ship From`/`Sales UPJ`, `Driver number`, noise `ftom`), mengoreksi salah baca satu karakter pada nama driver umum berawalan sama (mis. `Fojar`→`Fajar`), memvalidasi silang No. Order dengan `Reference number`, mengoreksi nomor segel yang kehilangan/salah baca awalan `0`, mencocokkan Nama Curah ke Master Curah secara fuzzy, membaca format ribuan/desimal Qty, serta membuang teks stempel/lokasi dari Segel Bawah; riwayat ditampilkan per halaman (10/20/50/100 entri) dan dapat difilter per bulan/tahun atau Semua Waktu di sisi klien berdasarkan tanggal Loading Order melalui filter Periode Data maupun filter bulan/tahun di kartu Riwayat Loading Order; dropdown Export menyediakan Excel `.xlsx` (ExcelJS lokal), CSV, dan PDF (dialog cetak browser, landscape A4) yang dibuat 100% di klien dari data riwayat sesuai filter dan pencarian aktif tanpa mengirim data ke server; setelah simpan/edit, filter periode & halaman di klien diarahkan ke data yang baru disimpan agar langsung tampil |
| Report Loading Order (Warehouse) | Rekap dihitung 100% di browser dari data Loading Order (tanpa endpoint/tabel baru); akses menu dibatasi sub-izin `wh-loading-report` (mengikuti aturan sub-izin modul Warehouse); filter Curah & Customer multi-pilih (TOYOTA, DAIHATSU, SOKONINDO) serta rentang tanggal (maks. 92 hari) dan filter di modal pie memakai state yang sama dengan kartu laporan; tampilan tabel, legenda/pie, filter, dan ekspor hanya menampilkan nama curah/material (kode curah tetap kunci internal); angka Qty ditampilkan tanpa huruf satuan `L`; ekspor XLSX/CSV dibuat di sisi klien memakai pustaka lokal `vendor/`; tabel Riwayat Loading Order tidak menampilkan badge ID/Kode Curah |
| QC Lab (Quality) | Tanda tangan master tetap untuk PIC **Jajang Nardo**, **Eko Prasetyo**, **Deden Maqsudi**, **Arif Firmansyah**, dan **Andi Fadilah** disimpan sebagai aset statis di `assets/ttd/` dan otomatis dipakai di form serta cetak sesuai nama PIC; server hanya menerima path `/kaizen/assets/ttd/[A-Za-z0-9._-]+` untuk kolom tanda tangan setelah memastikan berkas ada, PIC lain tetap memakai unggah manual; nilai Reproducibility Result tetap `0.6` dan `0.0012`; kolom SADIKUN Hasil Analisa dihitung otomatis di browser dari rata-rata Viscosity 1/2/3 yang terisi (cukup 1–2 nilai tetap dihitung, 2 desimal) dan dipakai konsisten pada form, simpan, serta cetak; tidak ada endpoint baru |
| CSP (Report-Only) | `script-src` ditambah `'wasm-unsafe-eval'` dan `worker-src 'self'` agar Web Worker + WebAssembly OCR Loading Order sesuai kebijakan (header masih Report-Only, belum memblokir) |
| User database aplikasi | `kaizen_app` hanya SELECT/INSERT/UPDATE/DELETE di 1 database |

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
| Password user aplikasi | 46 karakter acak (di `config.php`, jangan diunggah) |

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
Audit ulang setelah pembaruan database 16 Desember 2026 (16 akun, satu akun
baru: `fadilah` dengan password kuat) menyisakan **5 akun** yang passwordnya
masih sangat mudah ditebak: `admin`, `andre`, `deden_maqsudi`,
`Eko Prasetyo`, dan `winda veronica` (pola `1234`). Akun `berri` sudah
mengganti password dan sekarang memakai hash kuat.

Kebijakan password baru sudah diberlakukan (min. 8 karakter + huruf/angka),
tetapi password lama **tidak berubah otomatis**. Minta pemilik akun mengganti
password lewat menu profil, atau reset oleh admin. Prioritaskan akun yang
belum mengaktifkan MFA.

### f. Repo GitHub masih publik
`https://github.com/ibnuchomsin/chomsin` dapat dibaca siapa saja. Tidak ada
kredensial di dalamnya (config.php & data di-ignore), tetapi source code dan
detail endpoint ikut terbuka. Disarankan mengganti visibilitas repo menjadi
**Private** (Settings > General > Danger Zone > Change visibility).

---

## 3. Verifikasi cepat

```powershell
# Dari PC sendiri
curl.exe -k -s -o NUL -w "%{http_code}`n" https://localhost/kaizen/          # 200
curl.exe -k -s -o NUL -w "%{http_code}`n" https://localhost/kaizen/.git/config # 403
curl.exe -k -s -o NUL -w "%{http_code}`n" https://localhost/phpmyadmin/        # 401

# Service account
Get-CimInstance Win32_Service -Filter "Name='Apache2.4' OR Name='mysql'" |
  Select-Object Name, StartName, State

# Database
C:\xampp\mysql\bin\mysql.exe -u root -p -e "SELECT user,host FROM mysql.user;"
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
