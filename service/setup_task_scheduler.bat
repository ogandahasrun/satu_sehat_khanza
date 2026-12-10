@echo off
REM ============================================================================
REM Setup Windows Task Scheduler untuk SatuSehat PHP Service (pengganti JAR)
REM Jalankan file ini dengan "Run as Administrator"
REM ============================================================================

set PHP_EXE=C:\xampp\php\php.exe
set CLI_SCRIPT=C:\xampp\htdocs\satusehat\service\run_cli.php

echo [1/2] Mendaftarkan jadwal cepat setiap 4 menit (Encounter Radiologi + ServiceRequest Radiologi)...
schtasks /Create /TN "SatuSehat_PHP_Fast_4Min" ^
  /TR "\"%PHP_EXE%\" \"%CLI_SCRIPT%\" --mode=fast --trigger=scheduler" ^
  /SC MINUTE /MO 4 /F

echo [2/2] Mendaftarkan jadwal lengkap setiap 4 jam (26 modul SatuSehat)...
schtasks /Create /TN "SatuSehat_PHP_Full_4Hour" ^
  /TR "\"%PHP_EXE%\" \"%CLI_SCRIPT%\" --mode=full --trigger=scheduler" ^
  /SC HOURLY /MO 4 /ST 00:01 /F

echo.
echo Selesai! Cek status jadwal di Windows Task Scheduler:
schtasks /Query /TN "SatuSehat_PHP_Fast_4Min" /FO LIST
schtasks /Query /TN "SatuSehat_PHP_Full_4Hour" /FO LIST
echo.
pause
