@echo off
REM ============================================================================
REM Setup Windows Task Scheduler untuk SatuSehat PHP Service (pengganti JAR)
REM Jalankan file ini dengan "Run as Administrator"
REM ============================================================================

set PHP_EXE=C:\xampp\php\php.exe
set CLI_SCRIPT=%~dp0run_cli.php

REM Hapus jadwal lama 4 menit jika pernah terdaftar agar tidak dobel
schtasks /Delete /TN "SatuSehat_PHP_Fast_4Min" /F >nul 2>&1

echo [1/2] Mendaftarkan jadwal cepat setiap 5 menit (Encounter Otomatis + Radiologi)...
schtasks /Create /TN "SatuSehat_PHP_Fast_5Min" ^
  /TR "\"%PHP_EXE%\" \"%CLI_SCRIPT%\" --mode=fast --trigger=scheduler" ^
  /SC MINUTE /MO 5 /F

echo [2/2] Mendaftarkan jadwal lengkap setiap 4 jam (seluruh modul SatuSehat)...
schtasks /Create /TN "SatuSehat_PHP_Full_4Hour" ^
  /TR "\"%PHP_EXE%\" \"%CLI_SCRIPT%\" --mode=full --trigger=scheduler" ^
  /SC HOURLY /MO 4 /ST 00:01 /F

echo.
echo Selesai! Cek status jadwal di Windows Task Scheduler:
schtasks /Query /TN "SatuSehat_PHP_Fast_5Min" /FO LIST
schtasks /Query /TN "SatuSehat_PHP_Full_4Hour" /FO LIST
echo.
pause
