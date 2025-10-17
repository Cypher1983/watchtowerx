<?php

namespace App\Models;

use App\Models\MonitoredSystem;
use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    protected $fillable = ['system_id', 'alert_type', 'message'];

    public function system() {
        return $this->belongsTo(MonitoredSystem::class, 'system_id');
    }
}
