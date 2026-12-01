@echo off
rem Saves the database into database\saved, then stops the MySQL server that start.bat started. Close the start.bat window to stop the website itself.
setlocal
set "XAMPP=C:\xampp"
set "MYSQL_BIN=%XAMPP%\mysql\bin"
call "%~dp0database\save-data.bat"
"%MYSQL_BIN%\mysqladmin.exe" -u root shutdown >nul 2>&1
if errorlevel 1 (
  echo MySQL was not running.
) else (
  echo MySQL stopped.
)
timeout /t 3 >nul
