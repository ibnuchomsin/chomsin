# =====================================================================
#  KAIZEN IT SYSTEM & HSE PORTAL - Backup Offline Terenkripsi
#  Mitigasi ransomware: salinan backup terbaru dienkripsi AES-256
#  (7-Zip, header ikut terenkripsi) lalu disalin ke media USB/offline
#  dan diverifikasi SHA-256. Ada mode uji restore.
#
#  Pemakaian (PowerShell biasa, tidak wajib admin):
#    powershell -NoProfile -ExecutionPolicy Bypass -File salin_backup_offline.ps1
#        -> buat arsip terenkripsi di D:\Backups\kaizen-offline
#    powershell ... -File salin_backup_offline.ps1 -Target E:\KAIZEN-BACKUP
#        -> buat arsip + salin ke folder target (flashdisk / HDD eksternal)
#    powershell ... -File salin_backup_offline.ps1 -Auto
#        -> cari otomatis drive USB yang terpasang, salin ke <drive>:\KAIZEN-BACKUP
#    powershell ... -File salin_backup_offline.ps1 -RestoreTest
#        -> uji buka + validasi arsip terbaru (simulasi restore)
#
#  Kunci enkripsi : D:\Backups\kaizen\kunci_arsip_offline.txt
#                   (dibuat otomatis; WAJIB disimpan salinan cetaknya
#                    di luar PC. Tanpa kunci, arsip tidak bisa dibuka.)
# =====================================================================
param(
    [string]$SourceDir = 'D:\Backups\kaizen',
    [string]$WorkDir   = 'D:\Backups\kaizen-offline',
    [string]$Target    = '',
    [string]$KeyFile   = 'D:\Backups\kaizen\kunci_arsip_offline.txt',
    [switch]$Auto,
    [switch]$RestoreTest,
    [int]$Keep = 8
)

$ErrorActionPreference = 'Stop'
$SevenZip = 'C:\Program Files\7-Zip\7z.exe'
$LogFile  = Join-Path $SourceDir 'offline-copy.log'

function Write-Log {
    param([string]$Message)
    $line = (Get-Date -Format 'yyyy-MM-dd HH:mm:ss') + '  ' + $Message
    Write-Host $line
    try { Add-Content -Path $LogFile -Value $line -Encoding UTF8 } catch { }
}

function Get-Key {
    param([string]$Path)
    if (Test-Path $Path) {
        $txt = Get-Content -Path $Path -Raw
        if ($txt -match '(?m)^\s*pass\s*=\s*(.+?)\s*$') { return $Matches[1] }
        if ($txt.Trim().Length -ge 16) { return $txt.Trim() }
        throw "Format file kunci tidak valid: $Path"
    }
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#%+='
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $bytes = New-Object byte[] 32
    $rng.GetBytes($bytes)
    $rng.Dispose()
    $pwd = -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })
    $content = @(
        'KUNCI ARSIP BACKUP OFFLINE KAIZEN',
        'JANGAN DIBERIKAN KE SIAPA PUN. SIMPAN SALINAN CETAK DI LUAR PC.',
        'Tanpa kunci ini arsip .7z tidak bisa dibuka (AES-256).',
        ('dibuat=' + (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')),
        ('pass=' + $pwd)
    )
    Set-Content -Path $Path -Value $content -Encoding UTF8
    return $pwd
}

function Remove-OldArchives {
    param([string]$Dir, [int]$KeepCount)
    if (-not (Test-Path $Dir)) { return 0 }
    $old = Get-ChildItem -Path $Dir -Filter 'kaizen-backup-*.7z' -File -ErrorAction SilentlyContinue |
           Sort-Object Name -Descending | Select-Object -Skip $KeepCount
    $n = 0
    foreach ($f in $old) {
        Remove-Item $f.FullName -Force -ErrorAction SilentlyContinue
        Remove-Item ($f.FullName + '.sha256') -Force -ErrorAction SilentlyContinue
        $n++
    }
    return $n
}

function Test-Archive {
    param([string]$Archive, [string]$Password)
    $tmp = Join-Path $env:TEMP ('kaizen_restore_test_' + [guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Path $tmp | Out-Null
    try {
        $out = & $SevenZip x $Archive "-p$Password" "-o$tmp" -y 2>&1
        if ($LASTEXITCODE -ne 0) {
            throw ('Gagal ekstrak arsip (kunci salah / arsip rusak): ' + ($out | Select-Object -Last 2 | Out-String).Trim())
        }
        $sql  = Get-ChildItem $tmp -Recurse -Filter 'kaizen_db_*.sql'  -File | Select-Object -First 1
        $ups  = Get-ChildItem $tmp -Recurse -Filter 'kaizen_uploads_*.zip' -File | Select-Object -First 1
        $code = Get-ChildItem $tmp -Recurse -Filter 'kaizen_code_*.zip' -File | Select-Object -First 1
        if (-not $sql -or -not $ups -or -not $code) { throw 'Isi arsip tidak lengkap (DB / uploads / kode)' }

        $head = (Get-Content $sql.FullName -TotalCount 40) -join "`n"
        if ($head -notmatch 'CREATE TABLE') { throw 'File SQL tidak berisi CREATE TABLE' }

        Add-Type -AssemblyName System.IO.Compression.FileSystem
        $z1 = [System.IO.Compression.ZipFile]::OpenRead($ups.FullName)
        $n1 = $z1.Entries.Count
        $z1.Dispose()
        $z2 = [System.IO.Compression.ZipFile]::OpenRead($code.FullName)
        $n2 = $z2.Entries.Count
        $z2.Dispose()
        if ($n1 -lt 1 -or $n2 -lt 10) { throw "Isi ZIP tidak wajar (uploads=$n1, code=$n2)" }

        Write-Log ("RESTORE TEST OK : DB=" + $sql.Name + " (" + [math]::Round($sql.Length / 1KB, 0) + " KB), uploads=$n1 berkas, code=$n2 berkas")
        return $true
    }
    finally {
        Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue
    }
}

function Get-UsbDrives {
    $found = @()
    try {
        $disks = Get-CimInstance Win32_DiskDrive -ErrorAction Stop |
                 Where-Object { $_.InterfaceType -eq 'USB' -or $_.MediaType -match 'Removable' }
        foreach ($d in $disks) {
            try {
                $parts = Get-CimAssociatedInstance -InputObject $d -Association Win32_DiskDriveToDiskPartition -ErrorAction Stop
                foreach ($p in $parts) {
                    try {
                        $lds = Get-CimAssociatedInstance -InputObject $p -Association Win32_DiskPartitionToLogicalDisk -ErrorAction Stop
                        foreach ($ld in $lds) { $found += $ld }
                    } catch { }
                }
            } catch { }
        }
    } catch { }
    if ($found.Count -eq 0) {
        try {
            $found += Get-CimInstance Win32_LogicalDisk -Filter 'DriveType=2' -ErrorAction Stop
        } catch { }
    }
    return ($found | Where-Object { $_.DeviceID -and $_.DeviceID -ne 'C:' } | Sort-Object DeviceID -Unique)
}

# =====================================================================
#  MODE UJI RESTORE
# =====================================================================
if ($RestoreTest) {
    if (-not (Test-Path $WorkDir)) { throw "Folder arsip belum ada: $WorkDir" }
    $latest = Get-ChildItem -Path $WorkDir -Filter 'kaizen-backup-*.7z' -File |
              Sort-Object Name -Descending | Select-Object -First 1
    if (-not $latest) { throw "Belum ada arsip kaizen-backup-*.7z di $WorkDir" }
    $pwd = Get-Key -Path $KeyFile
    Write-Log ("RESTORE TEST    : " + $latest.Name + " (" + [math]::Round($latest.Length / 1MB, 2) + " MB)")
    $ok = Test-Archive -Archive $latest.FullName -Password $pwd
    if ($ok) { exit 0 } else { exit 1 }
}

# =====================================================================
#  MODE BUAT ARSIP + SALIN KE MEDIA OFFLINE
# =====================================================================
Write-Log '========== BACKUP OFFLINE MULAI =========='
try {
    if (-not (Test-Path $SevenZip)) { throw "7-Zip tidak ditemukan: $SevenZip" }
    if (-not (Test-Path $SourceDir)) { throw "Folder backup tidak ada: $SourceDir" }

    $db   = Get-ChildItem $SourceDir -Filter 'kaizen_db_*.sql'      -File | Sort-Object LastWriteTime -Descending | Select-Object -First 1
    $ups  = Get-ChildItem $SourceDir -Filter 'kaizen_uploads_*.zip' -File | Sort-Object LastWriteTime -Descending | Select-Object -First 1
    $code = Get-ChildItem $SourceDir -Filter 'kaizen_code_*.zip'    -File | Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if (-not $db -or -not $ups -or -not $code) { throw 'Backup harian belum lengkap (DB / uploads / kode)' }

    # Backup yang terlalu lama (> 36 jam) -> peringatkan
    $ageH = [math]::Round(((Get-Date) - $db.LastWriteTime).TotalHours, 1)
    if ($ageH -gt 36) { Write-Log "PERINGATAN      : backup DB terakhir berumur $ageH jam (cek task backup harian)" }

    if (-not (Test-Path $WorkDir)) { New-Item -ItemType Directory -Path $WorkDir | Out-Null }
    $pwd = Get-Key -Path $KeyFile

    $ts = Get-Date -Format 'yyyyMMdd_HHmm'
    $archiveName = "kaizen-backup-$ts.7z"
    $archive = Join-Path $WorkDir $archiveName

    if (Test-Path $archive) {
        Write-Log ("ARSIP           : $archiveName sudah ada, dipakai ulang")
    }
    else {
        $stage = Join-Path $env:TEMP ('kaizen_offline_stage_' + [guid]::NewGuid().ToString('N'))
        New-Item -ItemType Directory -Path $stage | Out-Null
        try {
            Copy-Item $db.FullName   (Join-Path $stage $db.Name)   -Force
            Copy-Item $ups.FullName  (Join-Path $stage $ups.Name)  -Force
            Copy-Item $code.FullName (Join-Path $stage $code.Name) -Force

            $appVer = 'tidak diketahui'
            $verFile = 'C:\xampp\htdocs\kaizen\version.txt'
            if (Test-Path $verFile) { $appVer = (Get-Content $verFile -Raw).Trim() }

            $info = @(
                'KAIZEN IT SYSTEM & HSE PORTAL - BACKUP OFFLINE TERENKRIPSI',
                ('dibuat=' + (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')),
                ('komputer=' + $env:COMPUTERNAME),
                ('versi_aplikasi=' + $appVer),
                ('db=' + $db.Name),
                ('uploads=' + $ups.Name),
                ('code=' + $code.Name),
                ('sha256_db=' + (Get-FileHash $db.FullName -Algorithm SHA256).Hash),
                ('sha256_uploads=' + (Get-FileHash $ups.FullName -Algorithm SHA256).Hash),
                ('sha256_code=' + (Get-FileHash $code.FullName -Algorithm SHA256).Hash),
                'Cara restore: buka dengan 7-Zip memakai kunci di kunci_arsip_offline.txt,',
                'lalu ikuti tools/README_BACKUP.md (restore DB = import file .sql).'
            )
            Set-Content -Path (Join-Path $stage 'INFO.txt') -Value $info -Encoding UTF8

            $out = & $SevenZip a -t7z "-p$pwd" -mhe=on -mx=5 $archive (Join-Path $stage '*') 2>&1
            if ($LASTEXITCODE -ne 0) {
                throw ('7-Zip gagal membuat arsip (kode ' + $LASTEXITCODE + '): ' + (($out | Select-Object -Last 3) -join ' / '))
            }
        }
        finally {
            Remove-Item $stage -Recurse -Force -ErrorAction SilentlyContinue
        }

        $t = & $SevenZip t "-p$pwd" $archive 2>&1
        if ($LASTEXITCODE -ne 0) { throw 'Arsip gagal uji integritas 7-Zip' }
        $sizeMB = [math]::Round((Get-Item $archive).Length / 1MB, 2)
        Write-Log ("ARSIP OK        : $archiveName ($sizeMB MB, AES-256 + header terenkripsi)")
    }

    $hash = (Get-FileHash $archive -Algorithm SHA256).Hash
    Set-Content -Path ($archive + '.sha256') -Value ("$hash  $archiveName") -Encoding ASCII

    $del = Remove-OldArchives -Dir $WorkDir -KeepCount $Keep
    if ($del -gt 0) { Write-Log "RETENSI LOKAL   : $del arsip lama dihapus (simpan $Keep terbaru)" }

    # ---------- Salin ke media offline ----------
    $destRoot = ''
    if ($Target) {
        $destRoot = $Target
    }
    elseif ($Auto) {
        $drives = @(Get-UsbDrives)
        foreach ($d in $drives) {
            try { $free = [int64]$d.FreeSpace } catch { $free = 0 }
            if ($free -gt 64MB) {
                $destRoot = (Join-Path ($d.DeviceID + '\') 'KAIZEN-BACKUP')
                Write-Log ("MEDIA USB       : " + $d.DeviceID + " (" + $d.VolumeName + ", bebas " + [math]::Round($free / 1GB, 1) + " GB)")
                break
            }
        }
        if (-not $destRoot) { Write-Log 'MEDIA USB       : tidak ada flashdisk/HDD USB terpasang' }
    }

    if ($destRoot) {
        $destDir = $destRoot
        if ($destDir -notmatch 'KAIZEN-BACKUP$') { $destDir = Join-Path $destDir 'KAIZEN-BACKUP' }
        if (-not (Test-Path $destDir)) { New-Item -ItemType Directory -Path $destDir -Force | Out-Null }
        $destArchive = Join-Path $destDir $archiveName
        Copy-Item $archive $destArchive -Force
        Copy-Item ($archive + '.sha256') ($destArchive + '.sha256') -Force
        $destHash = (Get-FileHash $destArchive -Algorithm SHA256).Hash
        if ($destHash -ne $hash) { throw 'Verifikasi SHA-256 salinan di media offline GAGAL (media rusak?)' }
        $ddel = Remove-OldArchives -Dir $destDir -KeepCount $Keep
        Write-Log ("SALIN OFFLINE OK: $destArchive (SHA-256 cocok)" + $(if ($ddel -gt 0) { ", $ddel arsip lama dihapus" } else { '' }))
    }
    else {
        Write-Log 'SALIN OFFLINE   : DITUNDA - colokkan flashdisk/HDD eksternal lalu jalankan:'
        Write-Log '                  powershell -NoProfile -ExecutionPolicy Bypass -File C:\xampp\htdocs\kaizen\tools\salin_backup_offline.ps1 -Auto'
    }

    Write-Log ("KUNCI           : $KeyFile (salinan cetak wajib disimpan di luar PC)")
    Write-Log '========== BACKUP OFFLINE SELESAI OK =========='
    exit 0
}
catch {
    Write-Log ('GAGAL           : ' + $_.Exception.Message)
    Write-Log '========== BACKUP OFFLINE GAGAL =========='
    exit 1
}
