@echo off
REM ============================================================================
REM Setup Windows Task Scheduler untuk SatuSehat PHP Service (Terpisah)
REM   1. SatuSehat_PHP_Encounter_5Min -> HANYA Encounter setiap 5 menit (AKTIF)
REM   2. SatuSehat_PHP_Full_4Hour     -> Kirim Full setiap 4 jam (NONAKTIF default)
REM Jalankan file ini dengan "Run as Administrator"
REM ============================================================================

set PHP_EXE=C:\xampp\php\php.exe
set CLI_SCRIPT=%~dp0run_cli.php

REM Hapus jadwal lama jika ada
schtasks /Delete /TN "SatuSehat_PHP_Fast_4Min" /F >nul 2>&1
schtasks /Delete /TN "SatuSehat_PHP_Fast_5Min" /F >nul 2>&1

echo [1/2] Mendaftarkan jadwal HANYA Encounter setiap 5 menit (AKTIF)...
schtasks /Create /TN "SatuSehat_PHP_Encounter_5Min" ^
  /TR "\"%PHP_EXE%\" \"%CLI_SCRIPT%\" --mode=module --module=encounter --trigger=scheduler" ^
  /SC MINUTE /MO 5 /F

echo [2/2] Mendaftarkan jadwal Kirim Full setiap 4 jam (terpisah, NONAKTIF default)...
schtasks /Create /TN "SatuSehat_PHP_Full_4Hour" ^
  /TR "\"%PHP_EXE%\" \"%CLI_SCRIPT%\" --mode=full --trigger=scheduler" ^
  /SC HOURLY /MO 4 /ST 00:01 /F
schtasks /Change /TN "SatuSehat_PHP_Full_4Hour" /DISABLE >nul 2>&1

echo.
echo Selesai!
echo   - SatuSehat_PHP_Encounter_5Min : AKTIF (khusus Encounter tiap 5 menit)
echo   - SatuSehat_PHP_Full_4Hour     : TERPASANG namun NONAKTIF (data lain dicek manual dulu)
echo.
echo Untuk mengaktifkan auto Full kapan saja (Run as Admin):
echo   schtasks /Change /TN "SatuSehat_PHP_Full_4Hour" /ENABLE
echo.
pause
