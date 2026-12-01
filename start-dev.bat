@echo off
REM ---------------------------------------------------------------
REM  OMS local development launcher
REM  1. Starts MySQL 8.4 (port 3307) if it is not already running
REM  2. Starts the Laravel server with PHP 8.3 on port 8088 (8000 is used by another local project), reachable from
REM     this PC AND from phones on the same Wi-Fi (for the Android app).
REM     Windows Firewall may ask once: allow "Private networks" only.
REM ---------------------------------------------------------------
set PHP83=%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe

netstat -ano | findstr ":3307" | findstr "LISTENING" >nul
if errorlevel 1 (
    echo Starting MySQL 8.4 on port 3307...
    call "D:\mysql8\start-mysql.bat"
    timeout /t 8 /nobreak >nul
) else (
    echo MySQL is already running.
)

echo.
echo  Super Admin portal : http://127.0.0.1:8088/admin     (superadmin@oms.test / Admin@12345)
echo  Business portal    : http://127.0.0.1:8088/business  (code SHARMA or GREEN, user owner / Demo@123)
echo  Android app (phone): uses http://192.168.1.71:8088/api/v1  - phone must be on the same Wi-Fi
echo  Press Ctrl+C to stop the web server.
echo.

cd /d "%~dp0backend"
"%PHP83%" artisan serve --host=0.0.0.0 --port=8088
