@echo off
rem Saves the lagalag database to database\saved\lagalag-data.sql, so the data travels with this folder to another computer.
rem start.bat and stop.bat run this. "save-data.bat wait 8090" first waits until the website on port 8090 stops.
setlocal
cd /d "%~dp0"
if not defined MYSQL_BIN set "MYSQL_BIN=C:\xampp\mysql\bin"
if /i not "%~1"=="wait" goto save
:wait
rem 5-second pause. ping, not timeout: timeout fails without a console or when a Git "timeout" comes first on PATH.
"%SystemRoot%\System32\ping.exe" -n 6 127.0.0.1 >nul
netstat -ano | findstr /r /c:":%~2 .*LISTENING" >nul
if not errorlevel 1 goto wait
:save
if not exist saved mkdir saved
rem Dump to a temporary file first: a failed dump never replaces the last good copy.
set "TMP_FILE=saved\lagalag-data-%RANDOM%.tmp"
"%MYSQL_BIN%\mysqldump.exe" -u root --single-transaction --routines --triggers --add-drop-database --default-character-set=utf8mb4 --databases lagalag --result-file="%TMP_FILE%"
if errorlevel 1 (
  del "%TMP_FILE%" 2>nul
  echo Could not save the database. The last saved copy in database\saved is kept.
  exit /b 1
)
move /y "%TMP_FILE%" saved\lagalag-data.sql >nul
>saved\saved-on.txt echo %COMPUTERNAME%
echo Database saved to database\saved\lagalag-data.sql
