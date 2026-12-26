@echo off
rem Cleans the photos. Continues a set that was cut off by a restart
cd /d "%~dp0"
title AmarChobi worker
set "PHP=php"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if exist "%~dp0..\..\php\php.exe" set "PHP=%~dp0..\..\php\php.exe"

"%PHP%" artisan amarchobi:resume
:again
"%PHP%" artisan queue:work --timeout=0 --memory=512 --max-time=3600
timeout /t 2 /nobreak >nul
goto again
