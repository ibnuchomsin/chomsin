@echo off
setlocal
title KAIZEN - Tunnel Publik (Cloudflare)

set "CF=%LOCALAPPDATA%\cloudflared\cloudflared.exe"
set "PS1=C:\cloudflared\start-tunnel.ps1"

rem Pakai skrip tunnel yang sudah terpasang di PC ini bila ada,
rem supaya tidak ada dua tunnel yang berjalan bersamaan.
if exist "%PS1%" (
    echo Menjalankan skrip tunnel yang sudah ada...
    powershell -NoProfile -ExecutionPolicy Bypass -File "%PS1%"
    echo.
    echo ============================================================
    type "C:\cloudflared\alamat-portal.txt"
    echo ============================================================
    echo.
    echo Tunnel berjalan di latar belakang.
    echo Untuk menghentikan: tutup proses cloudflared di Task Manager,
    echo atau jalankan ulang skrip ini (otomatis mengganti tunnel lama).
    echo.
    pause
    exit /b 0
)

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
