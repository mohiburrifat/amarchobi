@echo off
rem Closes the AmarChobi windows and what runs inside them. XAMPP keeps running
taskkill /f /t /fi "WINDOWTITLE eq AmarChobi site*" >nul 2>nul
taskkill /f /t /fi "WINDOWTITLE eq AmarChobi worker*" >nul 2>nul
taskkill /f /t /fi "WINDOWTITLE eq AmarChobi tidy*" >nul 2>nul
echo AmarChobi has stopped.
timeout /t 2 /nobreak >nul
