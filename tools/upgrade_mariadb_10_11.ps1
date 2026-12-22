# =====================================================================
#  KAIZEN - Upgrade MariaDB 10.4.32 (XAMPP) -> 10.11.20 LTS
#  Alasan : MariaDB 10.4 sudah EOL (tidak ada patch keamanan lagi).
#  Status : Smart App Control sudah OFF, binary 10.11 bisa berjalan.
#           Jalur upgrade ini SUDAH DIUJI di salinan data produksi
#           (19 tabel, 16 user, 566 qc_records, grant kaizen_app tetap
#            DML-only, login aplikasi dengan config.php berhasil).
#
#  WAJIB dijalankan sebagai Administrator:
#    klik kanan PowerShell > Run as administrator, lalu:
#    powershell -NoProfile -ExecutionPolicy Bypass -File C:\xampp\htdocs\kaizen\tools\upgrade_mariadb_10_11.ps1
#
#  Mode lain:
#    ... upgrade_mariadb_10_11.ps1 -Check      (cek kesiapan, tanpa ubah apa pun)
#    ... upgrade_mariadb_10_11.ps1 -Rollback   (kembalikan MariaDB 10.4.32 lama)
#
#  Yang dilakukan (tanpa -Check):
#    1. Backup logis via tools\backup_otomatis.ps1 (DB + uploads + kode)
#    2. Hentikan service mysql; salin fisik data ke D:\Backups\kaizen\dbdata-pre-upgrade-10.11_<waktu>
#    3. Tukar folder C:\xampp\mysql -> C:\xampp\mysql_10.4.32_lama, pasang 10.11 + my.ini + data
#    4. Start service + jalankan mariadb-upgrade
#    5. Verifikasi versi, jumlah tabel/baris, grant kaizen_app, login aplikasi
#    6. Bila ada yang gagal -> rollback otomatis ke 10.4.32
# =====================================================================
param(
    [string]$ZipFile       = 'D:\Backups\installers\mariadb-10.11.20-winx64.zip',
    [string]$MysqlDir      = 'C:\xampp\mysql',
    [string]$OldDirName    = 'C:\xampp\mysql_10.4.32_lama',
    [string]$BackupDir     = 'D:\Backups\kaizen',
    [string]$RootCredFile  = 'D:\Backups\kaizen\kredensial_root_mysql.txt',
    [string]$ConfigFile    = 'C:\xampp\htdocs\kaizen\config.php',
    [string]$BackupScript  = 'C:\xampp\htdocs\kaizen\tools\backup_otomatis.ps1',
    [string]$SevenZip      = 'C:\Program Files\7-Zip\7z.exe',
    [switch]$Check,
    [switch]$Rollback
)

$ErrorActionPreference = 'Stop'
$ts      = Get-Date -Format 'yyyyMMdd_HHmm'
$LogFile = Join-Path $BackupDir 'upgrade_mariadb_10_11.log'

function Write-Log {
    param([string]$Message)
    $line = (Get-Date -Format 'yyyy-MM-dd HH:mm:ss') + '  ' + $Message
    Write-Host $line
    try { Add-Content -Path $LogFile -Value $line -Encoding UTF8 } catch { }
}

function Test-IsAdmin {
    return ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

function Get-ExeVersion {
    param([string]$Exe)
    try { return ((& $Exe --version 2>&1 | Out-String).Trim()) } catch { return '' }
}

function New-ClientCnf {
    param([string]$User, [string]$Pass, [int]$Port = 3306, [string]$Name = 'client')
    $path = Join-Path $env:TEMP ('kaizen_' + $Name + '_' + [guid]::NewGuid().ToString('N') + '.cnf')
    $txt = "[client]`r`nuser=$User`r`npassword=`"$Pass`"`r`nhost=127.0.0.1`r`nport=$Port`r`nprotocol=TCP`r`n"
    Set-Content -Path $path -Value $txt -Encoding ASCII
    return $path
}

function Get-RootCred {
    param([string]$Path)
    if (-not (Test-Path $Path)) { throw "File kredensial root tidak ada: $Path" }
    $cred = @{}
    Get-Content $Path | ForEach-Object {
        if ($_ -match '^\s*([A-Za-z_]+)\s*=\s*(.+?)\s*$') { $cred[$Matches[1]] = $Matches[2] }
    }
    if (-not $cred['user'] -or -not $cred['pass']) { throw "Format kredensial root tidak valid: $Path" }
    return $cred
}

function Test-DbAlive {
    param([string]$BinDir, [string]$Cnf)
    try {
        & (Join-Path $BinDir 'mysql.exe') "--defaults-extra-file=$Cnf" -N -B -e "SELECT 1" 2>$null | Out-Null
        return ($LASTEXITCODE -eq 0)
    } catch { return $false }
}

function Wait-DbReady {
    param([string]$BinDir, [string]$Cnf, [int]$Seconds = 90)
    for ($i = 0; $i -lt $Seconds; $i++) {
        if (Test-DbAlive -BinDir $BinDir -Cnf $Cnf) { return $true }
        Start-Sleep -Seconds 1
    }
    return $false
}

# =====================================================================
#  MODE -Check (tidak butuh admin, tidak mengubah apa pun)
# =====================================================================
if ($Check) {
    Write-Host '=== CEK KESIAPAN UPGRADE MARIADB 10.11 ==='
    Write-Host ('Admin sekarang        : ' + (Test-IsAdmin))
    Write-Host ('Paket ZIP 10.11       : ' + (Test-Path $ZipFile) + '  ' + $ZipFile)
    Write-Host ('7-Zip                 : ' + (Test-Path $SevenZip))
    Write-Host ('Folder mysql          : ' + (Test-Path $MysqlDir))
    $svc = Get-Service mysql -ErrorAction SilentlyContinue
    Write-Host ('Service mysql         : ' + $(if ($svc) { $svc.Status } else { 'TIDAK ADA' }))
    Write-Host ('Versi sekarang        : ' + (Get-ExeVersion (Join-Path $MysqlDir 'bin\mysqld.exe')))
    Write-Host ('Kredensial root       : ' + (Test-Path $RootCredFile))
    Write-Host ('Folder rollback lama  : ' + (Test-Path $OldDirName) + '  ' + $OldDirName)
    $freeC = [math]::Round((Get-PSDrive C).Free / 1GB, 1)
    $freeD = [math]::Round((Get-PSDrive D).Free / 1GB, 1)
    Write-Host ("Ruang bebas           : C: $freeC GB, D: $freeD GB (butuh >= 2 GB)")
    Write-Host ('Catatan: upgrade butuh hak Administrator (stop/start service mysql).')
    exit 0
}

if (-not (Test-IsAdmin)) {
    Write-Host 'GAGAL: skrip ini harus dijalankan sebagai Administrator.'
    Write-Host 'Klik kanan PowerShell > Run as administrator, lalu jalankan ulang:'
    Write-Host ('  powershell -NoProfile -ExecutionPolicy Bypass -File ' + $PSCommandPath)
    Write-Host 'Atau jalankan dulu dengan -Check (tidak butuh admin).'
    exit 1
}

if (-not (Test-Path $BackupDir)) { New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null }

# =====================================================================
#  ROLLBACK MANUAL (-Rollback)
# =====================================================================
if ($Rollback) {
    Write-Log '========== ROLLBACK MARIADB 10.11 -> 10.4.32 DIMULAI =========='
    try {
        if (-not (Test-Path $OldDirName)) { throw "Folder lama tidak ditemukan: $OldDirName" }
        $svc = Get-Service mysql -ErrorAction SilentlyContinue
        if ($svc -and $svc.Status -ne 'Stopped') {
            Stop-Service mysql -Force
            $svc.WaitForStatus('Stopped', '00:01:00')
        }
        if (Test-Path $MysqlDir) {
            $failedDir = 'C:\xampp\mysql_10.11_gagal_' + $ts
            Rename-Item -Path $MysqlDir -NewName $failedDir
            Write-Log ("Folder 10.11 dipindah ke: $failedDir")
        }
        Rename-Item -Path $OldDirName -NewName $MysqlDir
        Start-Service mysql
        $cred = Get-RootCred $RootCredFile
        $cnf = New-ClientCnf -User $cred['user'] -Pass $cred['pass'] -Name 'rollback'
        try {
            if (-not (Wait-DbReady -BinDir (Join-Path $MysqlDir 'bin') -Cnf $cnf -Seconds 90)) { throw 'Service mysql tidak merespons setelah rollback' }
            $ver = & (Join-Path $MysqlDir 'bin\mysql.exe') "--defaults-extra-file=$cnf" -N -B -e "SELECT VERSION()"
            Write-Log ("ROLLBACK OK. Versi aktif: " + ($ver -join ' '))
        }
        finally { Remove-Item $cnf -Force -ErrorAction SilentlyContinue }
        Write-Log '========== ROLLBACK SELESAI OK =========='
        exit 0
    }
    catch {
        Write-Log ('ROLLBACK GAGAL: ' + $_.Exception.Message)
        Write-Log '========== ROLLBACK GAGAL - CEK MANUAL =========='
        exit 1
    }
}

# =====================================================================
#  UPGRADE
# =====================================================================
Write-Log '========== UPGRADE MARIADB 10.4.32 -> 10.11.20 DIMULAI =========='
$cnf = ''
$cnfApp = ''
$extractDir = ''
$swapped = $false
$exitCode = 0

function Invoke-AutoRollback {
    param([string]$Reason)
    Write-Log ('ROLLBACK OTOMATIS: ' + $Reason)
    try {
        $svc = Get-Service mysql -ErrorAction SilentlyContinue
        if ($svc -and $svc.Status -ne 'Stopped') {
            Stop-Service mysql -Force -ErrorAction SilentlyContinue
            $svc.WaitForStatus('Stopped', '00:01:00')
        }
        if (Test-Path $OldDirName) {
            if (Test-Path $MysqlDir) {
                $failedDir = 'C:\xampp\mysql_10.11_gagal_' + $ts
                Rename-Item -Path $MysqlDir -NewName $failedDir -ErrorAction Stop
                Write-Log ("Folder 10.11 gagal dipindah ke: $failedDir")
            }
            Rename-Item -Path $OldDirName -NewName $MysqlDir -ErrorAction Stop
            Start-Service mysql -ErrorAction Stop
            if ($cnf -and (Wait-DbReady -BinDir (Join-Path $MysqlDir 'bin') -Cnf $cnf -Seconds 90)) {
                $ver = (& (Join-Path $MysqlDir 'bin\mysql.exe') "--defaults-extra-file=$cnf" -N -B -e "SELECT VERSION()") -join ' '
                Write-Log ("ROLLBACK OTOMATIS OK. Versi aktif kembali: $ver")
            }
            else {
                Write-Log 'ROLLBACK OTOMATIS: service menyala tetapi DB belum merespons - cek manual!'
            }
        }
        else {
            Write-Log 'ROLLBACK OTOMATIS TIDAK BISA: folder C:\xampp\mysql_10.4.32_lama tidak ditemukan!'
        }
    }
    catch {
        Write-Log ('ROLLBACK OTOMATIS GAGAL: ' + $_.Exception.Message)
        Write-Log ('Folder lama: ' + $OldDirName + ' | Folder 10.11: ' + $MysqlDir)
    }
}

try {
    if (-not (Test-Path $ZipFile)) { throw "Paket ZIP 10.11 tidak ada: $ZipFile" }
    if (-not (Test-Path $SevenZip)) { throw "7-Zip tidak ada: $SevenZip" }
    if (-not (Test-Path $RootCredFile)) { throw "Kredensial root tidak ada: $RootCredFile" }
    $verNow = Get-ExeVersion (Join-Path $MysqlDir 'bin\mysqld.exe')
    Write-Log ("Versi terpasang sekarang: $verNow")
    if ($verNow -match '10\.11\.') { throw 'MariaDB sudah versi 10.11 - upgrade tidak diperlukan' }
    if ((Test-Path $OldDirName)) { throw "Folder $OldDirName sudah ada. Hapus/pindahkan dulu bila memang sisa upgrade sebelumnya." }

    $cred = Get-RootCred $RootCredFile
    $cnf = New-ClientCnf -User $cred['user'] -Pass $cred['pass'] -Name 'root'

    # ---- 1. Backup logis terbaru (DB + uploads + kode)
    Write-Log 'TAHAP 1: backup logis via backup_otomatis.ps1 ...'
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $BackupScript
    if ($LASTEXITCODE -ne 0) { throw "backup_otomatis.ps1 gagal (exit $LASTEXITCODE)" }
    Write-Log 'TAHAP 1 OK: backup logis selesai'

    # ---- Catat jumlah data sebelum upgrade
    $pre = @(& (Join-Path $MysqlDir 'bin\mysql.exe') "--defaults-extra-file=$cnf" -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='kaizen_hse_portal'; SELECT COUNT(*) FROM kaizen_hse_portal.users; SELECT COUNT(*) FROM kaizen_hse_portal.qc_records;")
    $preTables = [int]$pre[0]; $preUsers = [int]$pre[1]; $preQc = [int]$pre[2]
    Write-Log ("Data sebelum upgrade     : tabel=$preTables users=$preUsers qc_records=$preQc")

    # ---- 2. Ekstrak paket 10.11
    Write-Log 'TAHAP 2: ekstrak paket 10.11 ...'
    $extractDir = Join-Path $env:TEMP ('mariadb1011_install_' + $ts)
    if (Test-Path $extractDir) { Remove-Item $extractDir -Recurse -Force }
    New-Item -ItemType Directory -Path $extractDir | Out-Null
    & $SevenZip x $ZipFile "-o$extractDir" -y | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Gagal ekstrak $ZipFile (7-Zip exit $LASTEXITCODE)" }
    $inner = Get-ChildItem $extractDir -Directory | Where-Object { Test-Path (Join-Path $_.FullName 'bin\mysqld.exe') } | Select-Object -First 1
    if (-not $inner) { throw 'Struktur ZIP 10.11 tidak dikenali (bin\mysqld.exe tidak ada)' }
    $verNew = Get-ExeVersion (Join-Path $inner.FullName 'bin\mysqld.exe')
    Write-Log ("Paket baru               : $verNew")
    if ($verNew -notmatch '10\.11\.') { throw "Paket bukan MariaDB 10.11: $verNew" }

    # ---- 3. Stop service mysql
    Write-Log 'TAHAP 3: hentikan service mysql (situs tidak tersedia sementara) ...'
    Stop-Service mysql -Force
    (Get-Service mysql).WaitForStatus('Stopped', '00:01:00')
    Start-Sleep -Seconds 2
    Write-Log 'TAHAP 3 OK: service mysql berhenti'

    # ---- 4. Salin fisik data (rollback) + my.ini
    Write-Log 'TAHAP 4: salin data fisik ke folder backup ...'
    $dataBackup = Join-Path $BackupDir ("dbdata-pre-upgrade-10.11_" + $ts)
    & robocopy.exe (Join-Path $MysqlDir 'data') $dataBackup /E /R:2 /W:2 /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "robocopy data gagal (exit $LASTEXITCODE)" }
    Copy-Item (Join-Path $MysqlDir 'bin\my.ini') (Join-Path $BackupDir ("my.ini.pre-upgrade-10.11_" + $ts)) -Force
    Write-Log ("TAHAP 4 OK: data dicadangkan ke $dataBackup")

    # ---- 5. Tukar folder: lama -> cadangan, baru -> C:\xampp\mysql
    Write-Log 'TAHAP 5: pasang MariaDB 10.11 (folder lama dipertahankan untuk rollback) ...'
    Rename-Item -Path $MysqlDir -NewName $OldDirName
    if (-not (Test-Path $MysqlDir)) { New-Item -ItemType Directory -Path $MysqlDir | Out-Null }
    & robocopy.exe $inner.FullName $MysqlDir /E /R:2 /W:2 /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "robocopy binary 10.11 gagal (exit $LASTEXITCODE)" }
    Copy-Item (Join-Path $OldDirName 'bin\my.ini') (Join-Path $MysqlDir 'bin\my.ini') -Force
    & robocopy.exe (Join-Path $OldDirName 'data') (Join-Path $MysqlDir 'data') /E /R:2 /W:2 /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "robocopy data ke instalasi baru gagal (exit $LASTEXITCODE)" }
    $swapped = $true
    Write-Log ("TAHAP 5 OK: MariaDB 10.11 terpasang; 10.4.32 lama di $OldDirName")

    # ---- 6. Start service + cek hidup
    Write-Log 'TAHAP 6: jalankan service mysql 10.11 ...'
    Start-Service mysql
    if (-not (Wait-DbReady -BinDir (Join-Path $MysqlDir 'bin') -Cnf $cnf -Seconds 90)) {
        throw 'Service mysql 10.11 tidak merespons dalam 90 detik'
    }
    Write-Log 'TAHAP 6 OK: service mysql 10.11 berjalan'

    # ---- 7. Upgrade tabel sistem
    Write-Log 'TAHAP 7: jalankan mariadb-upgrade ...'
    $upgExe = Join-Path $MysqlDir 'bin\mariadb-upgrade.exe'
    if (-not (Test-Path $upgExe)) { $upgExe = Join-Path $MysqlDir 'bin\mysql_upgrade.exe' }
    $upgOut = & $upgExe "--defaults-extra-file=$cnf" 2>&1
    $upgCode = $LASTEXITCODE
    $upgLog = Join-Path $BackupDir ("mariadb-upgrade_" + $ts + ".log")
    $upgOut | Set-Content -Path $upgLog -Encoding UTF8
    if ($upgCode -ne 0) { throw "mariadb-upgrade gagal (exit $upgCode) - lihat $upgLog" }
    Write-Log ("TAHAP 7 OK: mariadb-upgrade selesai (log: $upgLog)")

    # ---- 8. Verifikasi
    Write-Log 'TAHAP 8: verifikasi ...'
    $ver = (& (Join-Path $MysqlDir 'bin\mysql.exe') "--defaults-extra-file=$cnf" -N -B -e "SELECT VERSION()") -join ' '
    if ($ver -notmatch '10\.11\.') { throw "Versi server tidak sesuai setelah upgrade: $ver" }
    Write-Log ("  versi server           : $ver")

    $post = @(& (Join-Path $MysqlDir 'bin\mysql.exe') "--defaults-extra-file=$cnf" -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='kaizen_hse_portal'; SELECT COUNT(*) FROM kaizen_hse_portal.users; SELECT COUNT(*) FROM kaizen_hse_portal.qc_records;")
    $postTables = [int]$post[0]; $postUsers = [int]$post[1]; $postQc = [int]$post[2]
    Write-Log ("  data sesudah upgrade   : tabel=$postTables users=$postUsers qc_records=$postQc")
    if ($postTables -ne $preTables -or $postUsers -lt $preUsers -or $postQc -lt $preQc) {
        throw "Jumlah data tidak sesuai (sebelum: tabel=$preTables users=$preUsers qc=$preQc)"
    }

    $grants = @(& (Join-Path $MysqlDir 'bin\mysql.exe') "--defaults-extra-file=$cnf" -N -B -e "SHOW GRANTS FOR 'kaizen_app'@'localhost'; SHOW GRANTS FOR 'kaizen_app'@'127.0.0.1';")
    $badGrant = @($grants | Where-Object { $_ -match 'ALL PRIVILEGES' })
    if ($badGrant.Count -gt 0) { throw 'Grant kaizen_app berubah menjadi ALL PRIVILEGES' }
    if ($grants.Count -lt 2) { throw 'Akun kaizen_app tidak ditemukan setelah upgrade' }
    Write-Log '  grant kaizen_app       : OK (DML-only, kedua host ada)'

    $cfgTxt = Get-Content $ConfigFile -Raw
    if ($cfgTxt -match "define\('DB_USER',\s*'([^']+)'\)") { $appUser = $Matches[1] } else { throw 'DB_USER tidak terbaca di config.php' }
    if ($cfgTxt -match "define\('DB_PASS',\s*'([^']+)'\)") { $appPass = $Matches[1] } else { throw 'DB_PASS tidak terbaca di config.php' }
    $cnfApp = New-ClientCnf -User $appUser -Pass $appPass -Name 'app'
    $appCnt = & (Join-Path $MysqlDir 'bin\mysql.exe') "--defaults-extra-file=$cnfApp" -N -B -e "SELECT COUNT(*) FROM kaizen_hse_portal.users"
    if ($LASTEXITCODE -ne 0 -or -not ($appCnt -match '^\d+$')) { throw 'Login aplikasi (kaizen_app) gagal setelah upgrade' }
    Write-Log ("  login aplikasi         : OK ($appUser, users=$appCnt)")

    $httpCode = & curl.exe -k -s -m 15 -o NUL -w "%{http_code}" https://localhost/kaizen/
    Write-Log ("  HTTP lokal /kaizen/    : $httpCode")
    if ($httpCode -ne '200') { Write-Log '  PERINGATAN: HTTP lokal bukan 200 - cek Apache/konfigurasi (DB sudah OK, tidak di-rollback)' }

    Write-Log 'CATATAN: folder C:\xampp\mysql_10.4.32_lama disimpan untuk rollback.'
    Write-Log '         Setelah 3-7 hari pemakaian normal, folder lama boleh dihapus manual.'
    Write-Log '========== UPGRADE MARIADB SELESAI OK =========='
}
catch {
    Write-Log ('ERROR: ' + $_.Exception.Message)
    if ($swapped) { Invoke-AutoRollback $_.Exception.Message }
    $exitCode = 1
    Write-Log '========== UPGRADE MARIADB GAGAL =========='
}
finally {
    if ($cnf)    { Remove-Item $cnf -Force -ErrorAction SilentlyContinue }
    if ($cnfApp) { Remove-Item $cnfApp -Force -ErrorAction SilentlyContinue }
    if ($extractDir -and (Test-Path $extractDir)) { Remove-Item $extractDir -Recurse -Force -ErrorAction SilentlyContinue }
}
exit $exitCode
