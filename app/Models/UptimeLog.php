<?php

namespace App\Models;

use App\Models\MonitoredSystem;
use Illuminate\Database\Eloquent\Model;

class UptimeLog extends Model
{
    protected $fillable = ['system_id', 'log_date', 'uptime_percent'];

    public function system() {
        return $this->belongsTo(MonitoredSystem::class, 'system_id');
    }
}
