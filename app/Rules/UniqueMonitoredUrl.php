<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\MonitoredSystem;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * URLs are unique across all systems, deleted ones included: a soft-deleted
 * system still owns its monitoring history. When the URL belongs to a deleted
 * system, say so, so it is restored instead of re-created without its history.
 */
class UniqueMonitoredUrl implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $owner = MonitoredSystem::withTrashed()
            ->where('url', $value)
            ->when($this->ignoreId !== null, fn ($query) => $query->whereKeyNot($this->ignoreId))
            ->first(['id', 'name', 'deleted_at']);

        if ($owner === null) {
            return;
        }

        $fail($owner->trashed()
            ? "This URL belongs to the deleted site \"{$owner->name}\". Restore that site instead, so its history is kept."
            : 'This URL is already being monitored.');
    }
}
