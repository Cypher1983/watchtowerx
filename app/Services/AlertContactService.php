<?php

declare(strict_types=1);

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
                $q->doesntHave('monitoredSystems')
                  ->orWhereHas('monitoredSystems', fn ($q) => $q->where('monitored_systems.id', $system->id));
            })
            ->pluck('email')
            ->unique()
            ->values();
    }

    public function getGlobalContacts(): Collection
    {
        return AlertContact::doesntHave('monitoredSystems')
            ->orderBy('name')
            ->get();
    }

    public function getContactsForSystem(MonitoredSystem $system): Collection
    {
        return AlertContact::whereHas('monitoredSystems', fn ($q) => $q->where('monitored_systems.id', $system->id))
            ->orderBy('name')
            ->get();
    }
}
