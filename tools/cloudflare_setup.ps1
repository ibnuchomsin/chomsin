# =====================================================================
#  KAIZEN - Aktifkan domain permanen + Cloudflare Access
#  Tujuan:
#    1. DNS record kaizen.kaizensystem.my.id -> CNAME ke tunnel
#       kaizen-portal, status PROXIED (awan oranye). Saat ini record
#       masih DNS-only sehingga hanya menjawab IPv6 privat
#       fd10:aec2:5dae:: (tidak bisa dibuka dari internet).
#    2. Membuat aplikasi Cloudflare Access (Self-hosted) untuk
#       kaizen.kaizensystem.my.id dengan kebijakan Allow berdasarkan
#       daftar email, sehingga pengunjung wajib verifikasi email (OTP)
#       SEBELUM sampai ke halaman login KAIZEN.
#
#  Yang perlu disiapkan (tidak di-commit ke git):
#    D:\Backups\kaizen\cloudflare_api_token.txt
#        token=API_TOKEN_CLOUDFLARE
#      (opsional: zone_id=... dan account_id=...)
#      Token dibuat di https://dash.cloudflare.com/profile/api-tokens
#      dengan izin: Zone > DNS > Edit, Account > Access: Apps and
#      Policies > Edit, Zone > Zone > Read, Account > Account Settings > Read
#
#    D:\Backups\kaizen\cloudflare_access_emails.txt
#        satu email per baris (mis. admin@perusahaan.co.id)
#
#  Pemakaian:
#    powershell -NoProfile -ExecutionPolicy Bypass -File cloudflare_setup.ps1
#    powershell ... -File cloudflare_setup.ps1 -SkipAccess     (DNS saja)
#    powershell ... -File cloudflare_setup.ps1 -SkipDns        (Access saja)
# =====================================================================
param(
    [string]$TokenFile         = 'D:\Backups\kaizen\cloudflare_api_token.txt',
    [string]$AllowedEmailsFile = 'D:\Backups\kaizen\cloudflare_access_emails.txt',
    [string]$ZoneName          = 'kaizensystem.my.id',
    [string]$Hostname          = 'kaizen.kaizensystem.my.id',
    [string]$TunnelTarget      = 'b5cb643e-c5f7-4ed3-a07f-2eb2572fe9bc.cfargotunnel.com',
    [string]$TunnelName        = 'kaizen-portal',
    [string]$AppName           = 'KAIZEN IT System & HSE Portal',
    [string]$SessionDuration   = '24h',
    [switch]$SkipAccess,
    [switch]$SkipDns
)

$ErrorActionPreference = 'Stop'
$ApiBase = 'https://api.cloudflare.com/client/v4'

function Write-Info {
    param([string]$Message)
    Write-Host ((Get-Date -Format 'HH:mm:ss') + '  ' + $Message)
}

# ---------- Baca token ----------
if (-not (Test-Path $TokenFile)) {
    Write-Host ('TOKEN BELUM ADA: ' + $TokenFile)
    Write-Host ''
    Write-Host 'Buat file tersebut berisi:'
    Write-Host '  token=API_TOKEN_CLOUDFLARE'
    Write-Host ''
    Write-Host 'Cara membuat token (sekali saja):'
    Write-Host '  1. Buka https://dash.cloudflare.com/profile/api-tokens'
    Write-Host '  2. Create Token > Custom token'
    Write-Host '  3. Izin: Zone > DNS > Edit; Account > Access: Apps and Policies > Edit;'
    Write-Host '           Zone > Zone > Read; Account > Account Settings > Read'
    Write-Host '  4. Simpan token ke file di atas (ACL folder D:\Backups\kaizen sudah terbatas).'
    Write-Host ''
    Write-Host 'Alternatif tanpa token (manual di dashboard): lihat SECURITY.md poin 2a (DNS Proxied) dan 2d (Cloudflare Access).'
    exit 2
}

$token = ''
$conf = @{}
Get-Content $TokenFile | ForEach-Object {
    if ($_ -match '^\s*([A-Za-z_]+)\s*=\s*(.+?)\s*$') { $conf[$Matches[1]] = $Matches[2] }
}
if ($conf.ContainsKey('token')) { $token = $conf['token'] } else { $token = (Get-Content $TokenFile -Raw).Trim() }
if (-not $token) { Write-Host ('Token kosong di ' + $TokenFile); exit 1 }
$Headers = @{ Authorization = 'Bearer ' + $token; 'Content-Type' = 'application/json' }

function Invoke-Cf {
    param([string]$Method, [string]$Path, $Body = $null)
    $uri = $ApiBase + $Path
    $params = @{ Method = $Method; Uri = $uri; Headers = $Headers; TimeoutSec = 45 }
    if ($null -ne $Body) { $params.Body = ($Body | ConvertTo-Json -Depth 12 -Compress) }
    try {
        $resp = Invoke-RestMethod @params
    }
    catch {
        $detail = $_.Exception.Message
        try {
            $stream = $_.Exception.Response.GetResponseStream()
            if ($stream) {
                $reader = New-Object System.IO.StreamReader($stream)
                $detail = $detail + ' | ' + $reader.ReadToEnd()
                $reader.Close()
            }
        } catch { }
        throw ("Cloudflare API $Method $Path gagal: " + $detail)
    }
    if (-not $resp.success) {
        throw ("Cloudflare API $Method $Path tidak sukses: " + ($resp.errors | ConvertTo-Json -Compress))
    }
    return $resp.result
}

$exitCode = 0
try {
    # ---------- Zona & akun ----------
    $zoneId = ''
    $accountId = ''
    if ($conf.ContainsKey('zone_id')) { $zoneId = $conf['zone_id'] }
    if ($conf.ContainsKey('account_id')) { $accountId = $conf['account_id'] }
    if (-not $zoneId -or -not $accountId) {
        $zones = @(Invoke-Cf -Method GET -Path ('/zones?name=' + $ZoneName))
        if ($zones.Count -eq 0) { throw "Zona $ZoneName tidak ditemukan di akun Cloudflare token ini" }
        $zoneId = $zones[0].id
        $accountId = $zones[0].account.id
    }
    Write-Info ("Zone ID    : " + $zoneId)
    Write-Info ("Account ID : " + $accountId)

    # ---------- 1) DNS record -> Proxied ----------
    if (-not $SkipDns) {
        $recs = @(Invoke-Cf -Method GET -Path ("/zones/$zoneId/dns_records?name=" + $Hostname))
        if ($recs.Count -eq 0) {
            $body = @{ type = 'CNAME'; name = $Hostname; content = $TunnelTarget; proxied = $true; ttl = 1; comment = 'KAIZEN portal - Cloudflare Tunnel ' + $TunnelName }
            $r = Invoke-Cf -Method POST -Path ("/zones/$zoneId/dns_records") -Body $body
            Write-Info ("DNS DIBUAT : CNAME " + $Hostname + " -> " + $TunnelTarget + " (proxied=true)")
        }
        else {
            $rec = $recs[0]
            Write-Info ("DNS SEBELUM: " + $rec.type + " " + $rec.name + " -> " + $rec.content + " | proxied=" + $rec.proxied)
            if ($rec.type -ne 'CNAME' -or $rec.content -ne $TunnelTarget -or -not $rec.proxied) {
                $body = @{ type = 'CNAME'; name = $Hostname; content = $TunnelTarget; proxied = $true; ttl = 1; comment = 'KAIZEN portal - Cloudflare Tunnel ' + $TunnelName }
                $r = Invoke-Cf -Method PATCH -Path ("/zones/$zoneId/dns_records/" + $rec.id) -Body $body
                Write-Info ("DNS DIUBAH : CNAME " + $Hostname + " -> " + $TunnelTarget + " (proxied=true)")
            }
            else {
                Write-Info 'DNS SUDAH OK: record sudah CNAME ke tunnel dan proxied=true'
            }
        }
    }

    # ---------- 2) Cloudflare Access ----------
    if (-not $SkipAccess) {
        $emails = @()
        if (Test-Path $AllowedEmailsFile) {
            $emails = @(Get-Content $AllowedEmailsFile | ForEach-Object { $_.Trim() } | Where-Object { $_ -and $_ -notmatch '^#' -and $_ -match '@' } | Select-Object -Unique)
        }
        if ($emails.Count -eq 0) {
            Write-Info ('EMAIL BELUM ADA: isi ' + $AllowedEmailsFile + ' dengan satu email per baris, lalu jalankan ulang.')
            $exitCode = 1
        }
        else {
            $apps = @(Invoke-Cf -Method GET -Path ("/accounts/$accountId/access/apps"))
            $existing = $apps | Where-Object { $_.domain -eq $Hostname } | Select-Object -First 1
            if ($existing) {
                Write-Info ("ACCESS SUDAH ADA: " + $existing.name + " (id " + $existing.id + ", domain " + $existing.domain + ")")
                Write-Info ("  Kebijakan saat ini: " + (($existing.policies | ForEach-Object { $_.name + ' [' + $_.decision + ']' }) -join '; '))
                Write-Info '  (ubah daftar email di dashboard Zero Trust > Access > Applications bila perlu)'
            }
            else {
                $include = @($emails | ForEach-Object { @{ email = @{ email = $_ } } })
                $body = @{
                    name                 = $AppName
                    domain               = $Hostname
                    type                 = 'self_hosted'
                    session_duration     = $SessionDuration
                    app_launcher_visible = $false
                    policies             = @(
                        @{
                            name       = 'Izinkan pengguna terdaftar KAIZEN'
                            decision   = 'allow'
                            precedence = 1
                            include    = $include
                        }
                    )
                }
                $app = Invoke-Cf -Method POST -Path ("/accounts/$accountId/access/apps") -Body $body
                Write-Info ("ACCESS DIBUAT: " + $app.name + " (id " + $app.id + ", domain " + $app.domain + ")")
                Write-Info ("  Email diizinkan (" + $emails.Count + "): " + ($emails -join ', '))
            }
            Write-Info 'Catatan: login method "One-time PIN" harus aktif di Zero Trust > Settings > Authentication.'
        }
    }

    # ---------- 3) Verifikasi DNS + HTTP ----------
    Write-Info 'Verifikasi DNS (DoH Cloudflare):'
    try {
        $ans = (Invoke-RestMethod -Uri ('https://cloudflare-dns.com/dns-query?name=' + $Hostname + '&type=A') -Headers @{ accept = 'application/dns-json' } -TimeoutSec 20).Answer
        $ips = @($ans | Where-Object { $_.type -eq 1 } | ForEach-Object { $_.data })
        if ($ips.Count -gt 0) { Write-Info ('  A record : ' + ($ips -join ', ')) } else { Write-Info '  A record : belum ada (tunggu 1-2 menit / cek proxy status)' }
    } catch { Write-Info ('  cek DNS gagal: ' + $_.Exception.Message) }
    try {
        $r = & curl.exe -s -m 25 -o NUL -w '%{http_code} %{redirect_url}' ('https://' + $Hostname + '/kaizen/')
        Write-Info ('  HTTP     : ' + $r + '  (302 ke *.cloudflareaccess.com = Access aktif)')
    } catch { Write-Info '  cek HTTP gagal' }

    Write-Info 'SELESAI OK'
}
catch {
    Write-Info ('GAGAL: ' + $_.Exception.Message)
    $exitCode = 1
}
exit $exitCode
