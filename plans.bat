@echo off
rem Double-click: one menu for the subscription plans and their users (seedplans.php, planusers.php, planlogins.php).
rem Starts on the main site, http://localhost/tipps_excel; 7 switches to the tipps site and back. For a local copy only.
rem Everything that changes the site first shows what it would do and asks.
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
set "OUT=%TEMP%\plans.txt"
:main
set "TENANT="
set "SITE=http://localhost/tipps_excel"
goto menu
:tipps
set "TENANT=tipps"
set "SITE=http://tipps.localhost/tipps_excel"
:menu
echo.
echo ==============================================================
echo  Site: %SITE%
echo ==============================================================
echo  1  Show the users with their plans, roles and courses
echo  2  Give the plans to the existing users
echo  3  Take back the plans given with 2
echo  4  Add the plans, demo courses and 27 test users (the feed is then for subscribers only)
echo  5  Delete the 27 test users
echo  6  Repair the logins of the test users (password Admin@123)
echo  7  Switch between the main site and the tipps site
echo  8  Open the login page
echo  9  Test subscribing, reading and writing the feed (test data is undone)
echo  0  Close
echo.
set "PICK="
set /p "PICK=Type a number and press Enter: "
if "%PICK%"=="1" goto show
if "%PICK%"=="2" goto give
if "%PICK%"=="3" goto undo
if "%PICK%"=="4" goto add
if "%PICK%"=="5" goto remove
if "%PICK%"=="6" goto logins
if "%PICK%"=="7" goto switch
if "%PICK%"=="8" goto open
if "%PICK%"=="9" goto flow
if "%PICK%"=="0" goto :eof
if not defined PICK set /a EMPTY+=1
if defined PICK set "EMPTY=0"
if "%EMPTY%"=="5" goto :eof
echo Please type a number from 0 to 9.
goto menu

:show
echo Getting the list, please wait...
"%PHP%" planusers.php --all > "%OUT%" 2>&1
start "" notepad "%OUT%"
goto menu

:give
"%PHP%" seedplans.php --existing
if errorlevel 1 goto failed
call :ask "Give these plans to these users?"
if errorlevel 1 goto menu
"%PHP%" seedplans.php --existing --yes > "%OUT%" 2>&1
start "" notepad "%OUT%"
goto menu

:undo
"%PHP%" seedplans.php --undo
if errorlevel 1 goto failed
call :ask "End these subscriptions?"
if errorlevel 1 goto menu
"%PHP%" seedplans.php --undo --yes
goto menu

:add
"%PHP%" seedplans.php
if errorlevel 1 goto failed
call :ask "Upgrade the database and add everything marked new?"
if errorlevel 1 goto menu
"%PHP%" admin/cli/upgrade.php --non-interactive > "%OUT%" 2>&1
if errorlevel 1 goto addshow
"%PHP%" seedplans.php --yes --password=Admin@123 >> "%OUT%" 2>&1
if errorlevel 1 goto addshow
"%PHP%" planusers.php --all >> "%OUT%" 2>&1
:addshow
start "" notepad "%OUT%"
goto menu

:remove
"%PHP%" seedplans.php --removeusers
if errorlevel 1 goto failed
call :ask "Delete these test users? This cannot be undone."
if errorlevel 1 goto menu
"%PHP%" seedplans.php --removeusers --yes
goto menu

:logins
call :ask "Set the password of the test users to Admin@123 and unlock them?"
if errorlevel 1 goto menu
"%PHP%" planlogins.php
goto menu

:switch
if defined TENANT goto main
goto tipps

:open
start "" "%SITE%/login/index.php"
goto menu

:flow
echo Testing, please wait...
"%PHP%" feedflowtest.php > "%OUT%" 2>&1
start "" notepad "%OUT%"
goto menu

:failed
echo.
echo That did not work, see the message above. Nothing was changed.
goto menu

rem Asks a question; errorlevel 0 only for Y.
:ask
echo.
set "OK="
set /p "OK=%~1 Type Y and press Enter: "
if /i "%OK%"=="Y" (
    echo Working, please wait...
    exit /b 0
)
echo Nothing was changed.
exit /b 1
