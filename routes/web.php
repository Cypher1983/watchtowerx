<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardsController;
use App\Http\Controllers\ProfileController;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardsController::class, 'index'])->name('dashboard');
    Route::get('/recent-alerts', [DashboardsController::class, 'recentalerts'])->name('recent-alerts');
    Route::get('/telegram-activity', [DashboardsController::class, 'telegramactivity'])->name('telegram-activity');
    
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    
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
});

require __DIR__.'/auth.php';
