@echo off
rem Deletes expired photos and old visitor records
cd /d "%~dp0"
title AmarChobi tidy
set "PHP=php"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if exist "%~dp0..\..\php\php.exe" set "PHP=%~dp0..\..\php\php.exe"

:again
"%PHP%" artisan schedule:work
timeout /t 2 /nobreak >nul
goto again
