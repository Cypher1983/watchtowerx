<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Blade;
use App\Services\SystemServices\TimezoneService;

class TimezoneServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register Blade directives for timezone handling
        Blade::directive('datetime', function ($expression) {
            return '<?php echo \\App\\Services\\SystemServices\\TimezoneService::formatForDisplay(' . $expression . '); ?>';
        });

        Blade::directive('datetimeFormat', function ($expression) {
            $parts = explode(',', $expression, 2);
            $datetime = trim($parts[0]);
            $format = isset($parts[1]) ? trim($parts[1], " ' \"") : 'Y-m-d H:i:s';
            return '<?php echo \\App\\Services\\SystemServices\\TimezoneService::formatForDisplay(' . $datetime . ', \'' . $format . '\'); ?>';
        });

        Blade::directive('appTimezone', function () {
            return '<?php echo \\App\\Services\\SystemServices\\TimezoneService::getAppTimezone(); ?>';
        });
    }
}
