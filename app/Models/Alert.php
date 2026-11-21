<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\MonitoredSystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    protected $fillable = ['system_id', 'alert_type', 'message'];

    public function system(): BelongsTo {
        return $this->belongsTo(MonitoredSystem::class, 'system_id');
    }
}
