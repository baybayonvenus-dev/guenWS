@echo off
rem Starts the site exactly like ..\start.bat, but opens the admin login page in the browser.
set "START_PAGE=/admin/login.php"
call "%~dp0..\start.bat"
