<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The recent audit entries of one record, for the History tab of its page:
 * a user's own changes (their roles among them), and a role's changes plus
 * every user who was given or lost it.
 */
class AuditHistoryService
{
    /** Entries shown on a page; the audit log holds the rest. */
    public const LIMIT = 25;

    /** Users whose role lists mention a role are read in pages of this size. */
    private const SCAN_CHUNK = 200;

    /**
     * @return list<array<string, mixed>>
     */
    public function forUser(User $user): array
    {
        return $this->present($this->subject($user)->orderByDesc('id')->limit(self::LIMIT)->get()->all());
    }

    /**
     * The role's own entries and those of users whose roles gained or lost it,
     * newest first. Matched by the role's current name, which is what the
     * user entries recorded.
     *
     * @return list<array<string, mixed>>
     */
    public function forRole(Role $role): array
    {
        $own = $this->subject($role)->orderByDesc('id')->limit(self::LIMIT)->get()->all();
        $grants = [];

        AuditLog::query()
            ->where('subject_type', class_basename(User::class))
            ->where(fn (Builder $query) => $query
                ->whereJsonContains('changes->roles->old', $role->name)
                ->orWhereJsonContains('changes->roles->new', $role->name))
            ->orderByDesc('id')
            ->chunk(self::SCAN_CHUNK, function ($entries) use (&$grants, $role): bool {
                foreach ($entries as $entry) {
                    if ($this->roleChanged($entry, $role->name)) {
                        $grants[] = $entry;
                    }
                }

                return count($grants) < self::LIMIT;
            });

        $entries = [...$own, ...$grants];
        usort($entries, fn (AuditLog $a, AuditLog $b): int => $b->id <=> $a->id);

        return $this->present(array_slice($entries, 0, self::LIMIT), $role->name);
    }

    /** @return Builder<AuditLog> */
    private function subject(Model $subject): Builder
    {
        return AuditLog::query()
            ->where('subject_type', class_basename($subject))
            ->where('subject_id', $subject->getKey());
    }

    private function roleChanged(AuditLog $entry, string $role): bool
    {
        $roles = $entry->changes['roles'] ?? null;

        return is_array($roles)
            && in_array($role, (array) ($roles['old'] ?? []), true) !== in_array($role, (array) ($roles['new'] ?? []), true);
    }

    /**
     * @param  list<AuditLog>  $entries
     * @return list<array<string, mixed>>
     */
    private function present(array $entries, ?string $role = null): array
    {
        return array_map(fn (AuditLog $entry): array => [
            'id' => $entry->id,
            'event' => $entry->event,
            'user_name' => $entry->user_name,
            'subject_type' => $entry->subject_type,
            'subject_id' => $entry->subject_id,
            'subject_label' => $entry->subject_label,
            // On a role's page, a user entry says whether that user got the role or lost it.
            'role_change' => $role !== null && $entry->subject_type === class_basename(User::class)
                ? (in_array($role, (array) ($entry->changes['roles']['new'] ?? []), true) ? 'granted' : 'revoked')
                : null,
            'changes' => $entry->changes ?? [],
            'created_at' => $entry->created_at?->toIso8601String(),
        ], $entries);
    }
}
