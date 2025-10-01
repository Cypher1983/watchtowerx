<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Http;

Route::get('/', function () {
    return view('welcome');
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
