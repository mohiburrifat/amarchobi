@echo off
cd /d "%~dp0"
title AmarChobi
set "PHP=php"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if exist "%~dp0..\..\php\php.exe" set "PHP=%~dp0..\..\php\php.exe"

if not exist ".env" (
  echo Run setup.bat first.
  goto bad
)
netstat -ano | findstr /r /c:":8000 .*LISTENING" >nul
if not errorlevel 1 (
  echo Port 8000 is already in use, so AmarChobi is probably running. To restart it, run stop.bat first.
  goto open
)

"%PHP%" artisan config:clear >nul
"%PHP%" artisan migrate --force
if errorlevel 1 (
  echo.
  echo The database did not answer. Start MySQL in the XAMPP control panel, then run start.bat again.
  goto bad
)
rem Settings are read once here. After a change in .env run stop.bat and start.bat
"%PHP%" artisan config:cache >nul

start "AmarChobi site" /min cmd /c "%~dp0site.bat"
start "AmarChobi worker" /min cmd /c "%~dp0worker.bat"
start "AmarChobi tidy" /min cmd /c "%~dp0tidy.bat"

echo Starting
for /l %%i in (1,1,20) do (
  netstat -ano | findstr /r /c:":8000 .*LISTENING" >nul && goto open
  timeout /t 1 /nobreak >nul
)
echo The site did not start. Look in storage\logs\web.log
goto bad

:open
start "" http://localhost:8000
exit /b 0
:bad
pause
exit /b 1
