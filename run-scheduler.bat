@echo off
cd /d "C:\htdocs\monitoring-app"
php artisan schedule:run >> storage/logs/scheduler.log 2>&1