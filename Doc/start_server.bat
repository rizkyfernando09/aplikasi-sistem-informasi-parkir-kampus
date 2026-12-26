@echo off
setlocal EnableExtensions
title Parkir Kampus UBP - Local Server
cd /d "%~dp0"

set "HOST=localhost"
set "PORT=8000"
set "CUSTOM_PORT=0"
set "NO_BROWSER=0"
set "DB_HOST=localhost"
set "DB_PORT=3306"

rem --- Baca argumen opsional: start_server.bat [port] [--no-browser] ---
if not "%~1"=="" (
    if /I "%~1"=="--no-browser" (
        set "NO_BROWSER=1"
    ) else (
        echo(%~1| findstr /R "^[1-9][0-9]*$" >nul 2>&1
        if errorlevel 1 (
            echo [ERROR] Nomor port tidak valid: "%~1"
            echo         Penggunaan: %~nx0 [port] [--no-browser]
            echo         Contoh    : %~nx0 8080
            echo.
            pause
            exit /b 1
        )
        set "PORT=%~1"
        set "CUSTOM_PORT=1"
    )
)
if /I "%~2"=="--no-browser" set "NO_BROWSER=1"

if "%CUSTOM_PORT%"=="1" (
    if %PORT% GTR 65535 (
        echo [ERROR] Nomor port harus antara 1 sampai 65535.
        echo.
        pause
        exit /b 1
    )
)

rem --- Baca DB_HOST dan DB_PORT dari .env jika tersedia ---
if exist ".env" (
    for /f "usebackq eol=# tokens=1,* delims==" %%A in (".env") do (
        if /I "%%~A"=="DB_HOST" set "DB_HOST=%%~B"
        if /I "%%~A"=="DB_PORT" set "DB_PORT=%%~B"
    )
)
for /f "tokens=1" %%V in ("%DB_HOST%") do set "DB_HOST=%%V"
for /f "tokens=1" %%V in ("%DB_PORT%") do set "DB_PORT=%%V"
set "DB_HOST=%DB_HOST:'=%"
set "DB_PORT=%DB_PORT:'=%"
if "%DB_HOST%"=="" set "DB_HOST=localhost"
if "%DB_PORT%"=="" set "DB_PORT=3306"

echo ======================================================
echo   Parkir Kampus UBP Karawang - Local Server
echo ======================================================
echo.

rem --- 1. Cari PHP ---
set "PHP_EXE="
for /f "delims=" %%I in ('where php 2^>nul') do (
    if not defined PHP_EXE set "PHP_EXE=%%~fI"
)
if not defined PHP_EXE (
    for /d %%D in ("C:\laragon\bin\php\*") do (
        if exist "%%~fD\php.exe" set "PHP_EXE=%%~fD\php.exe"
    )
)
if not defined PHP_EXE (
    for /d %%D in ("D:\laragon\bin\php\*") do (
        if exist "%%~fD\php.exe" set "PHP_EXE=%%~fD\php.exe"
    )
)
if not defined PHP_EXE if exist "C:\xampp\php\php.exe" set "PHP_EXE=C:\xampp\php\php.exe"
if not defined PHP_EXE if exist "D:\xampp\php\php.exe" set "PHP_EXE=D:\xampp\php\php.exe"
if not defined PHP_EXE (
    for /d %%D in ("C:\wamp64\bin\php\php*") do (
        if exist "%%~fD\php.exe" set "PHP_EXE=%%~fD\php.exe"
    )
)
if not defined PHP_EXE if exist "C:\php\php.exe" set "PHP_EXE=C:\php\php.exe"

if not defined PHP_EXE (
    echo [ERROR] PHP tidak ditemukan di PATH, Laragon, XAMPP, maupun WAMP.
    echo         Pastikan PHP terinstal lalu jalankan ulang script ini.
    echo.
    pause
    exit /b 1
)
echo [OK] PHP ditemukan: %PHP_EXE%

rem --- 2. Cek / Jalankan MySQL jika DB lokal ---
set "IS_LOCAL_DB=0"
if /I "%DB_HOST%"=="localhost" set "IS_LOCAL_DB=1"
if /I "%DB_HOST%"=="127.0.0.1" set "IS_LOCAL_DB=1"
if "%IS_LOCAL_DB%"=="1" call :ensure_mysql

rem --- 3. Cari port server yang kosong ---
:check_port_loop
netstat -ano 2>nul | findstr /R /C:":%PORT% .*LISTENING" >nul 2>&1
if errorlevel 1 goto :port_ready
if "%CUSTOM_PORT%"=="1" (
    echo [ERROR] Port %PORT% sedang digunakan oleh proses lain.
    echo         Coba jalankan dengan port lain, contoh: %~nx0 8080
    echo.
    pause
    exit /b 1
)
echo [INFO] Port %PORT% sedang digunakan, mencoba port berikutnya...
set /a PORT+=1
if %PORT% GTR 8010 (
    echo [ERROR] Port 8000-8010 semuanya sedang digunakan.
    echo         Jalankan dengan port kustom, contoh: %~nx0 8080
    echo.
    pause
    exit /b 1
)
goto :check_port_loop

:port_ready
echo.
echo ------------------------------------------------------
echo   URL Aplikasi : http://%HOST%:%PORT%
echo   Folder Root  : %CD%
echo   Hentikan     : Tekan Ctrl + C di jendela ini
echo ------------------------------------------------------
echo.

if "%NO_BROWSER%"=="0" (
    start "" /B cmd /c "ping -n 3 127.0.0.1 >nul & start http://%HOST%:%PORT%"
)

"%PHP_EXE%" -d upload_max_filesize=10M -d post_max_size=12M -S %HOST%:%PORT% -t .
set "EXIT_CODE=%ERRORLEVEL%"

if not "%EXIT_CODE%"=="0" (
    echo.
    echo [ERROR] Local server berhenti dengan kode error %EXIT_CODE%.
    pause
)
exit /b %EXIT_CODE%

:ensure_mysql
netstat -ano 2>nul | findstr /R /C:":%DB_PORT% .*LISTENING" >nul 2>&1
if not errorlevel 1 (
    echo [OK] MySQL sudah aktif di port %DB_PORT%.
    goto :eof
)
echo [..] MySQL belum aktif di port %DB_PORT%, mencoba menjalankan MySQL...
set "MYSQLD_EXE="
set "MYSQL_INI="
for /d %%D in ("C:\laragon\bin\mysql\*") do (
    if exist "%%~fD\bin\mysqld.exe" (
        set "MYSQLD_EXE=%%~fD\bin\mysqld.exe"
        set "MYSQL_INI="
        if exist "%%~fD\my.ini" set "MYSQL_INI=%%~fD\my.ini"
    )
)
if not defined MYSQLD_EXE (
    for /d %%D in ("D:\laragon\bin\mysql\*") do (
        if exist "%%~fD\bin\mysqld.exe" (
            set "MYSQLD_EXE=%%~fD\bin\mysqld.exe"
            set "MYSQL_INI="
            if exist "%%~fD\my.ini" set "MYSQL_INI=%%~fD\my.ini"
        )
    )
)
if not defined MYSQLD_EXE if exist "C:\xampp\mysql\bin\mysqld.exe" (
    set "MYSQLD_EXE=C:\xampp\mysql\bin\mysqld.exe"
    if exist "C:\xampp\mysql\bin\my.ini" set "MYSQL_INI=C:\xampp\mysql\bin\my.ini"
)
if not defined MYSQLD_EXE if exist "D:\xampp\mysql\bin\mysqld.exe" (
    set "MYSQLD_EXE=D:\xampp\mysql\bin\mysqld.exe"
    if exist "D:\xampp\mysql\bin\my.ini" set "MYSQL_INI=D:\xampp\mysql\bin\my.ini"
)
if not defined MYSQLD_EXE (
    for /f "delims=" %%I in ('where mysqld 2^>nul') do (
        if not defined MYSQLD_EXE set "MYSQLD_EXE=%%~fI"
    )
)
if not defined MYSQLD_EXE (
    echo [PERINGATAN] mysqld.exe tidak ditemukan otomatis.
    echo              Aktifkan MySQL lewat Laragon/XAMPP jika muncul error database.
    goto :eof
)
if defined MYSQL_INI (
    start "MySQL Server - Parkir Kampus" /MIN "%MYSQLD_EXE%" --defaults-file="%MYSQL_INI%"
) else (
    start "MySQL Server - Parkir Kampus" /MIN "%MYSQLD_EXE%"
)
set "WAIT_COUNT=0"
:wait_mysql_loop
netstat -ano 2>nul | findstr /R /C:":%DB_PORT% .*LISTENING" >nul 2>&1
if not errorlevel 1 (
    echo [OK] MySQL berhasil dijalankan di port %DB_PORT%.
    goto :eof
)
set /a WAIT_COUNT+=1
if %WAIT_COUNT% GEQ 15 (
    echo [PERINGATAN] MySQL belum terdeteksi di port %DB_PORT% setelah 15 detik.
    echo              Aktifkan MySQL lewat Laragon/XAMPP jika muncul error database.
    goto :eof
)
ping -n 2 127.0.0.1 >nul
goto :wait_mysql_loop
