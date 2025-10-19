@echo off
:loop
cd /d "C:\htdocs\monitoring-app"
php artisan schedule:run >> storage/logs/scheduler.log 2>&1
timeout /t 60 /nobreak > nul
goto loop