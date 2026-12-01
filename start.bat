@echo off
rem Starts Lagalag Mountain Resort without the XAMPP Control Panel and without copying the project into htdocs.
rem It uses XAMPP's MySQL and PHP programs, and PHP's built-in web server on http://localhost:8090
setlocal
title Lagalag Mountain Resort - local server
cd /d "%~dp0"

rem ---- Settings (change XAMPP if it is installed somewhere else) ----
set "XAMPP=C:\xampp"
set "PORT=8090"
set "PHP=%XAMPP%\php\php.exe"
set "MYSQL_BIN=%XAMPP%\mysql\bin"
rem Page the browser opens first. admin\start.bat sets it to the admin login.
if not defined START_PAGE set "START_PAGE=/"

if not exist "%PHP%" (
  echo Could not find PHP at %PHP%
  echo Install XAMPP, or edit the XAMPP line at the top of start.bat.
  pause
  exit /b 1
)

rem ---- 1. MySQL: start it in its own minimized window unless it is already running ----
"%MYSQL_BIN%\mysqladmin.exe" -u root ping >nul 2>&1
if not errorlevel 1 goto db_ready
echo Starting MySQL...
start "Lagalag MySQL (keep open)" /min "%MYSQL_BIN%\mysqld.exe" --defaults-file="%MYSQL_BIN%\my.ini" --standalone
set /a tries=0
:wait_db
timeout /t 1 /nobreak >nul
"%MYSQL_BIN%\mysqladmin.exe" -u root ping >nul 2>&1
if not errorlevel 1 goto db_ready
set /a tries+=1
if %tries% lss 30 goto wait_db
echo MySQL did not start. Is another MySQL using port 3306?
pause
exit /b 1
:db_ready
echo MySQL is running.

rem ---- 2. Database ----
rem MySQL keeps its data inside XAMPP, not in this folder. So start.bat also saves the data to database\saved\lagalag-data.sql
rem (now, and again when the website stops). Copy this whole folder to another computer and start.bat there loads that data.
set "SAVED=database\saved"
set "SAVED_ON="
if exist "%SAVED%\saved-on.txt" set /p SAVED_ON=<"%SAVED%\saved-on.txt"
"%MYSQL_BIN%\mysql.exe" -u root -e "USE lagalag" >nul 2>&1
if errorlevel 1 goto db_missing
rem The database exists here. Saved data from another computer is newer: copy this computer's data aside, then load it.
if not exist "%SAVED%\lagalag-data.sql" goto db_exists
if /i "%SAVED_ON%"=="%COMPUTERNAME%" goto db_exists
echo The saved data comes from another computer. This computer's old data goes to %SAVED%\before-load.sql first.
"%MYSQL_BIN%\mysqldump.exe" -u root --single-transaction --routines --triggers --add-drop-database --default-character-set=utf8mb4 --databases lagalag --result-file="%SAVED%\before-load.sql"
if errorlevel 1 (
  echo Could not copy this computer's data, so the saved data was not loaded.
  pause
  exit /b 1
)
goto db_load
:db_missing
if not exist "%SAVED%\lagalag-data.sql" goto db_create
:db_load
echo Loading the saved data from %SAVED%\lagalag-data.sql ...
"%MYSQL_BIN%\mysql.exe" -u root --default-character-set=utf8mb4 < "%SAVED%\lagalag-data.sql"
if errorlevel 1 (
  echo Could not load the saved data.
  pause
  exit /b 1
)
>"%SAVED%\saved-on.txt" echo %COMPUTERNAME%
goto db_exists
:db_create
echo Creating the lagalag database...
"%PHP%" database\install.php
if errorlevel 1 (
  pause
  exit /b 1
)
"%PHP%" database\create-admin.php pachocoguendulyn@sac.edu.ph Lagalag@2026 "Admin"
:db_exists
"%PHP%" database\upgrade.php
call database\save-data.bat

rem ---- 3. Web server ----
netstat -ano | findstr /r /c:":%PORT% .*LISTENING" >nul
if not errorlevel 1 (
  echo Port %PORT% is already in use. Close the other program, or change PORT at the top of start.bat.
  pause
  exit /b 1
)
echo.
echo   Website: http://localhost:%PORT%/
echo   Admin:   http://localhost:%PORT%/admin/login.php   (pachocoguendulyn@sac.edu.ph / Lagalag@2026)
echo.
echo   Keep this window open while you use the site. Close it, or press Ctrl+C, to stop the website.
echo   When the website stops, the database is saved to %SAVED%, ready to copy to another computer.
echo   Run stop.bat afterwards to stop MySQL.
echo.
if not defined NO_BROWSER start "" /min cmd /c "timeout /t 2 /nobreak >nul & start http://localhost:%PORT%%START_PAGE%"
rem Own minimized window, so it still runs after this window closes: waits for the website to stop, then saves the database.
start "Lagalag save on exit" /min cmd /c ""%~dp0database\save-data.bat" wait %PORT%"
"%PHP%" -S localhost:%PORT% -t "%~dp0." router.php
