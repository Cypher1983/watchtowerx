<?php

namespace App\Services;

use App\Models\AlertContact;
use App\Models\MonitoredSystem;
use Illuminate\Support\Collection;

class AlertContactService
{
    public function getRecipientsForSystem(MonitoredSystem $system): Collection
    {
        return AlertContact::where('is_active', true)
            ->where(function ($q) use ($system) {
                $q->whereNull('monitored_system_id')
                  ->orWhere('monitored_system_id', $system->id);
            })
            ->pluck('email')
            ->unique()
            ->values();
    }

    public function getGlobalContacts(): Collection
    {
        return AlertContact::whereNull('monitored_system_id')
            ->orderBy('name')
            ->get();
    }

    public function getContactsForSystem(MonitoredSystem $system): Collection
    {
        return AlertContact::where('monitored_system_id', $system->id)
            ->orderBy('name')
            ->get();
    }
}
