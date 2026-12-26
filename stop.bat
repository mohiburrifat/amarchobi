@echo off
rem Closes the AmarChobi windows of this folder and what runs inside them. XAMPP keeps running
set "APP=%~dp0"
powershell -NoProfile -Command "Get-CimInstance Win32_Process | Where-Object { $_.Name -eq 'cmd.exe' -and $_.CommandLine -and $_.CommandLine.Contains($env:APP) -and $_.CommandLine -match '(site|worker|tidy)\.bat' } | ForEach-Object { taskkill /f /t /pid $_.ProcessId } | Out-Null"
echo AmarChobi has stopped.
timeout /t 2 /nobreak >nul
