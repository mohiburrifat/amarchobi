@echo off
rem Keeps the website running. If the server ever stops, it is started again
cd /d "%~dp0"
title AmarChobi site
set "PHP=php"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if exist "%~dp0..\..\php\php.exe" set "PHP=%~dp0..\..\php\php.exe"
for %%i in ("%PHP%") do set "PHPDIR=%%~dpi"
set "HTTPD=%PHPDIR%..\apache\bin\httpd.exe"
set "PATH=%PHPDIR%;%PATH%"
set "CONF=%~dp0storage\app\web.conf"
if not exist "%HTTPD%" goto simple
"%PHP%" artisan amarchobi:web --port=8000
if errorlevel 1 goto simple
"%HTTPD%" -t -f "%CONF%"
if errorlevel 1 goto simple

:apache
echo %date% %time% site started with Apache
"%HTTPD%" -f "%CONF%"
echo %date% %time% site stopped, starting it again
timeout /t 2 /nobreak >nul
goto apache

:simple
echo Apache could not be used, so PHP's own small server is running instead.
cd public
:again
"%PHP%" -d upload_max_filesize=32M -d post_max_size=40M -d memory_limit=512M -d max_execution_time=0 -d output_buffering=0 -S 0.0.0.0:8000 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
echo %date% %time% site stopped, starting it again
timeout /t 2 /nobreak >nul
goto again
