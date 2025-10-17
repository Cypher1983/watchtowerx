<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardsController;

Route::get('/', function () {
    return view('dashboards.dashboards');
});
Route::get('/telegram-test', function () {
    $response = Http::post(
        "https://api.telegram.org/bot" . config('app.telegram_bot_token') . "/sendMessage",
        [
            'chat_id' => config('app.telegram_chat_id'),
            'text' => 'Test message',
        ]
    );

    return $response->body();
});
Route::view('/recent-alerts', 'dashboards.recent-alerts')->name('recent-alerts');
Route::view('/telegram-activity', 'dashboards.telegram-activity')->name('telegram-activity');
Route::get('/', [DashboardsController::class, 'index'])->name('dashboard');
