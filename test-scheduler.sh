#!/bin/bash

echo "=== Laravel Scheduler Test ==="
echo "Testing scheduled tasks setup..."
echo

# Test 1: Check if Laravel can run
echo "1. Testing Laravel artisan..."
cd /c/htdocs/monitoring-app
if php artisan --version > /dev/null 2>&1; then
    echo "✓ Laravel artisan is working"
    php artisan --version
else
    echo "✗ Laravel artisan failed"
    exit 1
fi

echo

# Test 2: Check scheduled tasks
echo "2. Checking scheduled tasks in database..."
php artisan tinker --execute="
if (Schema::hasTable('scheduled_tasks')) {
    \$tasks = App\Models\ScheduledTask::where('is_enabled', true)->get();
    echo 'Found ' . \$tasks->count() . ' enabled scheduled tasks:' . PHP_EOL;
    \$tasks->each(function(\$task) {
        echo '  - ' . \$task->command . ' (' . \$task->cron_expression . ')' . PHP_EOL;
    });
} else {
    echo 'Scheduled tasks table not found!' . PHP_EOL;
}
"

echo

# Test 3: Test scheduler command
echo "3. Testing schedule:run command..."
php artisan schedule:run -v

echo

# Test 4: Test one of the monitoring commands
echo "4. Testing monitor:urls command..."
if php artisan monitor:urls --list > /dev/null 2>&1; then
    echo "✓ monitor:urls command is working"
else
    echo "✗ monitor:urls command failed"
fi

echo

# Test 5: Check log files
echo "5. Checking log directory..."
if [ -d "storage/logs" ]; then
    echo "✓ Log directory exists"
    echo "Current log files:"
    ls -la storage/logs/
else
    echo "✗ Log directory not found"
fi

echo
echo "=== Test Complete ==="
echo
echo "Next steps:"
echo "1. Run the PowerShell script as Administrator: ./setup-scheduler-task.ps1"
echo "2. Or manually set up Windows Task Scheduler using the GUI"
echo "3. Monitor the logs in storage/logs/scheduler.log"