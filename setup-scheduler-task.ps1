# PowerShell script to create Windows scheduled task for Laravel
# Run this as Administrator in PowerShell

$TaskName = "Laravel-Scheduler"
$TaskDescription = "Laravel Monitoring App Scheduler"
$ScriptPath = "C:\htdocs\monitoring-app\run-scheduler.bat"
$WorkingDirectory = "C:\htdocs\monitoring-app"

# Create the scheduled task action
$Action = New-ScheduledTaskAction -Execute $ScriptPath -WorkingDirectory $WorkingDirectory

# Create the scheduled task trigger (every minute)
$Trigger = New-ScheduledTaskTrigger -RepetitionInterval (New-TimeSpan -Minutes 1) -RepetitionDuration (New-TimeSpan -Days 3650) -At "00:00" -Daily

# Create the scheduled task settings
$Settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -RunOnlyIfNetworkAvailable

# Register the scheduled task
Register-ScheduledTask -TaskName $TaskName -Action $Action -Trigger $Trigger -Settings $Settings -Description $TaskDescription -Force

Write-Host "Scheduled task '$TaskName' has been created successfully!"
Write-Host "The task will run every minute and execute Laravel's scheduled commands."
Write-Host "You can view the task in Task Scheduler under 'Task Scheduler Library'."