@echo off
rem Double-click: shows every user with their role and courses (listusers.php, main site). Reads only.
cd /d "%~dp0"
C:\xampp\php\php.exe listusers.php %*
echo.
pause
