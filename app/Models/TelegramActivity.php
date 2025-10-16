<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramActivity extends Model
{
    protected $fillable = ['message_text', 'sent_at'];
}
