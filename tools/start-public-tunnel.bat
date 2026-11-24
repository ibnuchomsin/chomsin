@echo off
setlocal
title KAIZEN - Tunnel Publik (Cloudflare)

set "CF=%LOCALAPPDATA%\cloudflared\cloudflared.exe"

if not exist "%CF%" (
    echo.
    echo [!] cloudflared belum terpasang di:
    echo     %CF%
    echo.
    echo Unduh sekali saja dari:
    echo     https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe
    echo lalu simpan sebagai file di atas.
    echo.
    pause
    exit /b 1
)

echo ============================================================
echo  KAIZEN IT SYSTEM ^& HSE PORTAL - akses dari luar jaringan
echo ============================================================
echo  Tunnel diarahkan ke https://localhost:443/kaizen/
echo  Pengunjung langsung masuk ke halaman login aplikasi Kaizen.
echo.
echo  URL publik akan muncul di bawah (baris "trycloudflare.com").
echo  URL berubah setiap kali skrip ini dijalankan ulang.
echo  Tekan Ctrl+C untuk menutup tunnel.
echo ============================================================
echo.

"%CF%" tunnel --url https://localhost:443 --no-tls-verify

echo.
echo Tunnel berhenti.
pause
