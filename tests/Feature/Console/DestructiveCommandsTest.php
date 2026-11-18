<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\DB;

afterEach(function () {
    // The prohibition is static; reset it so RefreshDatabase in later tests can still run migrate:fresh.
    DB::prohibitDestructiveCommands(false);
});

function bootAppServiceProviderIn(string $environment): void
{
    app()->detectEnvironment(fn () => $environment);
    (new AppServiceProvider(app()))->boot();
}

it('prohibits destructive database commands in production', function (string $command) {
    bootAppServiceProviderIn('production');

    $this->artisan($command, ['--force' => true])->assertFailed();
})->with([
    'migrate:rollback',
    'migrate:fresh',
    'migrate:refresh',
    'migrate:reset',
    'db:wipe',
]);

it('leaves destructive commands available outside production', function () {
    bootAppServiceProviderIn('local');

    $this->artisan('migrate:rollback', ['--pretend' => true])->assertSuccessful();
});
