@echo off
setlocal EnableExtensions DisableDelayedExpansion
pushd "%~dp0" || exit /b 1

set "STEP=Menyiapkan lingkungan Laragon"
rem Utamakan PHP, Composer, dan Node.js dari Laragon bila proyek ada di folder www Laragon.
for %%I in ("%~dp0..\..") do set "LARAGON_ROOT=%%~fI"
set "PHP_READY="
if exist "%LARAGON_ROOT%\bin\php\php84\php.exe" (
    "%LARAGON_ROOT%\bin\php\php84\php.exe" -r "exit(PHP_VERSION_ID >= 80401 ? 0 : 1);" >nul 2>&1 && (
        set "PATH=%LARAGON_ROOT%\bin\php\php84;%PATH%"
        set "PHP_READY=1"
    )
)
if not defined PHP_READY for /d %%D in ("%LARAGON_ROOT%\bin\php\*") do (
    if not defined PHP_READY if exist "%%~fD\php.exe" (
        "%%~fD\php.exe" -r "exit(PHP_VERSION_ID >= 80401 ? 0 : 1);" >nul 2>&1 && (
            set "PATH=%%~fD;%PATH%"
            set "PHP_READY=1"
        )
    )
)
if exist "%LARAGON_ROOT%\bin\composer\composer.bat" set "PATH=%LARAGON_ROOT%\bin\composer;%PATH%"
for /d %%D in ("%LARAGON_ROOT%\bin\nodejs\*") do if exist "%%~fD\node.exe" set "PATH=%%~fD;%PATH%"
if exist "%LARAGON_ROOT%\bin\git\bin\git.exe" set "PATH=%PATH%;%LARAGON_ROOT%\bin\git\bin"

set "STEP=Memeriksa Git, PHP, Composer, Node.js, npm, PowerShell, dan curl"
for %%T in (git composer node npm powershell curl.exe) do (
    where %%T >nul 2>&1 || (
        echo %%T tidak ditemukan di PATH.
        goto :failed
    )
)
if defined PHP_READY goto :php_ready
php -r "exit(PHP_VERSION_ID >= 80401 ? 0 : 1);" >nul 2>&1
if not errorlevel 1 goto :php_ready
echo PHP 8.4.1 atau lebih baru diperlukan. Pasang PHP 8.4 di Laragon atau tambahkan ke PATH.
goto :failed

:php_ready
set "STEP=Memeriksa konfigurasi lokal"
if not exist .env (
    echo Siapkan .env dengan APP_KEY dan pengaturan database client.
    goto :failed
)
git rev-parse --show-toplevel >nul 2>&1 || (
    echo Jalankan file ini dari folder clone Git proyek.
    goto :failed
)

set "STEP=Memeriksa MySQL di port 3306"
set "MYSQLD="
for /d %%D in ("%LARAGON_ROOT%\bin\mysql\*") do if exist "%%~fD\bin\mysqld.exe" if exist "%%~fD\my.ini" set "MYSQLD=%%~fD"
powershell -NoProfile -Command "if ([Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners().Port -contains 3306) { exit 0 } else { exit 1 }"
if errorlevel 1 (
    if not defined MYSQLD (
        echo MySQL tidak berjalan dan MySQL Laragon tidak ditemukan. Jalankan MySQL lebih dulu.
        goto :failed
    )
    echo MySQL belum berjalan. Menjalankan MySQL Laragon di latar belakang...
    powershell -NoProfile -Command "Start-Process -WindowStyle Hidden -FilePath ($env:MYSQLD + '\bin\mysqld.exe') -ArgumentList ('--defaults-file=' + $env:MYSQLD + '\my.ini')"
    powershell -NoProfile -Command "$until = (Get-Date).AddSeconds(40); while ((Get-Date) -lt $until) { if ([Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners().Port -contains 3306) { exit 0 }; Start-Sleep -Milliseconds 500 }; exit 1" || (
        echo MySQL tidak siap dalam 40 detik. Periksa log di folder data MySQL Laragon.
        goto :failed
    )
)

rem IP bisa diisi manual, mis. saat laptop menjadi hotspot: start-client.bat 192.168.137.1
set "STEP=Mendeteksi alamat IP Wi-Fi atau LAN"
set "LAN_IP=%~1"
if not defined LAN_IP for /f "usebackq delims=" %%I in (`powershell -NoProfile -Command "Get-NetIPConfiguration | Where-Object { $_.IPv4DefaultGateway -and $_.NetAdapter.Status -eq 'Up' -and -not $_.NetAdapter.Virtual } | Sort-Object { $_.NetIPv4Interface.InterfaceMetric } | ForEach-Object { $_.IPv4Address.IPAddress } | Select-Object -First 1"`) do set "LAN_IP=%%I"
if not defined LAN_IP (
    echo IP Wi-Fi atau LAN tidak ditemukan. Sambungkan jaringan, atau jalankan: start-client.bat ALAMAT_IP
    goto :failed
)
rem Coba bind langsung ke LAN_IP agar port yang dicadangkan Windows (Hyper-V/WSL) ikut terdeteksi, lalu pakai port bebas berikutnya.
set "STEP=Mencari port server yang bebas mulai dari 8000"
set "APP_PORT="
for /f "usebackq delims=" %%P in (`powershell -NoProfile -Command "foreach ($p in 8000..8010) { try { $l = New-Object Net.Sockets.TcpListener([Net.IPAddress]::Parse($env:LAN_IP), $p); $l.Start(); $l.Stop(); $p; break } catch { } }"`) do set "APP_PORT=%%P"
if not defined APP_PORT (
    echo Port 8000-8010 tidak dapat dibuka di %LAN_IP%. Periksa dengan: netstat -ano ^| findstr :8000
    goto :failed
)
if not "%APP_PORT%"=="8000" echo Port 8000 tidak tersedia. Memakai port %APP_PORT%.
set "APP_URL=http://%LAN_IP%:%APP_PORT%"
set "STEP=Memeriksa perubahan lokal pada Git"
git diff --quiet -- && git diff --cached --quiet --
if errorlevel 1 (
    echo Ada perubahan lokal pada file yang dilacak Git. Simpan perubahan sebelum update.
    goto :failed
)

set "STEP=Memilih mode instalasi dependensi"
echo.
echo   1. Cepat   : tanpa composer install dan npm install
echo   2. Lengkap : dengan composer install dan npm install, bisa sangat lama
echo Pilih 2 untuk pemasangan pertama atau jika composer.lock / package-lock.json berubah.
choice /c 12 /n /m "Pilihan [1/2]: "
if errorlevel 3 goto :failed
if errorlevel 2 (set "INSTALL_DEPS=1") else if errorlevel 1 (set "INSTALL_DEPS=") else goto :failed
if defined INSTALL_DEPS goto :mode_ready
if not exist "vendor\autoload.php" goto :deps_missing
if not exist "node_modules" goto :deps_missing
goto :mode_ready

:deps_missing
echo Folder vendor atau node_modules belum ada. Jalankan lagi dan pilih 2.
goto :failed

:mode_ready
set "STEP=Memperbarui kode dari Git"
echo [1/5] %STEP%...
git pull --ff-only || goto :failed

set "STEP=Memasang dependensi PHP dan membersihkan cache konfigurasi"
echo [2/5] %STEP%...
if defined INSTALL_DEPS (
    call composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader || goto :failed
) else (
    echo composer install dilewati.
)
php artisan config:clear --no-interaction || goto :failed

set "STEP=Memasang dependensi frontend dan membangun aset"
echo [3/5] %STEP%...
if defined INSTALL_DEPS (
    call npm ci --include=dev || goto :failed
) else (
    echo npm install dilewati.
)
call npm run build || goto :failed
if exist "public\hot" del /q "public\hot"
if exist "public\hot" goto :failed

set "STEP=Menjalankan migrasi database"
echo [4/5] %STEP%...
php artisan migrate --force --no-interaction || goto :failed

set "STEP=Menjalankan server Laravel"
echo [5/5] %STEP%...
echo Browser akan terbuka di %APP_URL% saat server siap. Tekan Ctrl+C untuk berhenti.
echo.
echo Alamat API untuk aplikasi mobile: %APP_URL%/api/v1
echo HP harus berada di jaringan yang sama. Jika Windows Firewall bertanya, izinkan PHP.
echo.
start "" /b powershell -NoProfile -Command "curl.exe --noproxy '*' --fail --silent --output NUL --max-time 2 --retry 30 --retry-connrefused --retry-delay 1 --retry-max-time 35 ($env:APP_URL + '/up'); if ($LASTEXITCODE -eq 0) { Start-Process $env:APP_URL } else { Write-Host 'Server belum siap. Periksa keluaran Laravel.' }" || goto :failed
php artisan serve --host=%LAN_IP% --port=%APP_PORT% --tries=1 --no-reload --no-interaction || goto :failed

popd
exit /b 0

:failed
echo.
echo Gagal: %STEP%.
popd
pause
exit /b 1
