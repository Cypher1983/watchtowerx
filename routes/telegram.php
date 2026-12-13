<?php

declare(strict_types=1);

use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

/*
| Telegram bot webhook. Registered outside the "web" and "api" groups (see
| bootstrap/app.php): Telegram authenticates with the secret header only, so
| there is no session, cookie or CSRF token to check.
*/
Route::post('/telegram/webhook/{telegramConfig}', TelegramWebhookController::class)
    ->middleware(['throttle:telegram-webhook', SubstituteBindings::class])
    ->name('telegram.webhook');
