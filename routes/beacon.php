<?php

declare(strict_types=1);

use App\Http\Controllers\BeaconController;
use App\Http\Middleware\AuthenticateBeacon;
use Illuminate\Support\Facades\Route;

/*
| BeaconX agent endpoint. Registered outside the "web" group (see bootstrap/app.php)
| so machine-to-machine reports authenticate by X-Beacon-Token only: no session,
| cookies, CSRF or Inertia sharing on every heartbeat.
*/
Route::post('/v1/report', [BeaconController::class, 'store'])
    ->middleware(['throttle:beacon', AuthenticateBeacon::class])
    ->name('beacon.report');
