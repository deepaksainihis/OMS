@echo off
REM ---------------------------------------------------------------
REM  OMS local development launcher
REM  1. Starts MySQL 8.4 (port 3307) if it is not already running
REM  2. Starts the Laravel server with PHP 8.3 on http://127.0.0.1:8000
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
echo  Super Admin portal : http://127.0.0.1:8000/admin     (superadmin@oms.test / Admin@12345)
echo  Business portal    : http://127.0.0.1:8000/business  (code SHARMA or GREEN, user owner / Demo@123)
echo  Press Ctrl+C to stop the web server.
echo.

cd /d "%~dp0backend"
"%PHP83%" artisan serve --host=127.0.0.1 --port=8000
