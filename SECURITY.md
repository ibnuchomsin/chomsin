# Keamanan KAIZEN IT SYSTEM & HSE PORTAL

Dokumen ini mencatat pengamanan yang sudah diterapkan pada PC server (rumah/kantor)
dan hal yang masih perlu tindakan manual.

Terakhir diperbarui: 2026-11-27

---

## 1. Yang sudah diamankan

### Aplikasi web (repo ini)

| Item | Kondisi |
|---|---|
| Folder `.git` | Tidak bisa diakses dari web/tunnel (`403`) |
| `config.php`, `tools/`, `uploads/` | Tidak bisa diakses langsung (`403`) |
| File/folder tersembunyi (`.env`, `.htaccess`, dll.) | Diblokir di root `htdocs` dan `kaizen` |
| Halaman admin XAMPP (`/dashboard`, `/xampp`, `/server-status`, `/server-info`, `/licenses`, `/webalizer`) | Hanya bisa dari `localhost`, dari internet/LAN `403` |
| Halaman sambutan XAMPP di root | Dari internet hanya `/kaizen/` yang boleh |
| phpMyAdmin | Wajib login Basic Auth (401 tanpa kredensial) + login database |
| HTTPS | Dipaksa (redirect 301), HSTS aktif |
| Login aplikasi | bcrypt, rate limit, CSRF, MFA/OTP, session `httponly` + `secure` |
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
