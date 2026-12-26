@echo off
cd /d "%~dp0"
set "PHP=php"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if exist "%~dp0..\..\php\php.exe" set "PHP=%~dp0..\..\php\php.exe"

"%PHP%" -r "exit(PHP_VERSION_ID >= 80200 ? 0 : 1);"
if errorlevel 1 (
  echo PHP 8.2 or newer was not found. Install XAMPP with PHP 8.2, then run this again.
  goto end
)
if not exist "vendor\autoload.php" (
  echo Laravel is not in this folder. Installing it with Composer.
  where composer >nul 2>nul || (
    echo Composer was not found. The easiest way is to download the ready ZIP from the Releases page on GitHub.
    goto end
  )
  call composer install --no-dev --optimize-autoloader
)
if not exist "vendor\autoload.php" goto end
echo Setting up the photo engine. This takes a few minutes the first time.
if not exist "engine\.venv\Scripts\python.exe" (
  py -3 -m venv engine\.venv 2>nul || python -m venv engine\.venv
)
if not exist "engine\.venv\Scripts\python.exe" (
  echo Python was not found. Install 64-bit Python 3.10 to 3.13 from python.org, then run this again.
  goto end
)
"engine\.venv\Scripts\python.exe" -m pip install --upgrade pip -q
"engine\.venv\Scripts\python.exe" -m pip install -r engine\requirements.txt
if errorlevel 1 (
  echo The engine packages did not install. Check the internet connection and run this again.
  goto end
)
if not exist ".env" copy ".env.example" ".env" >nul
findstr /b /c:"APP_KEY=base64" .env >nul || "%PHP%" artisan key:generate --force
"%PHP%" artisan config:clear >nul
"%PHP%" artisan amarchobi:install
if errorlevel 1 (
  echo.
  echo Something above needs attention. Fix it and run setup.bat again.
  goto end
)
echo.
echo Ready. Run start.bat to open the site.
:end
pause
