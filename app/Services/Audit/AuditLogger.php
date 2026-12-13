<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;

/**
 * Writes the audit log. Only a change a signed-in person makes is recorded
 * (the web or an API token): the monitor's own updates are not changes anyone
 * made. Secrets are never stored: a changed token or password shows only that
 * it changed.
 */
class AuditLogger
{
    public const REDACTED = '[redacted]';

    /** Attribute names holding a secret, matched anywhere in the name. */
    private const SECRET_MARKERS = ['password', 'token', 'secret', 'private_key', 'api_key'];

    private const LABEL_ATTRIBUTES = ['name', 'task_name', 'title', 'environment', 'email', 'url'];

    private const TEXT_LIMIT = 500;

    private const LABEL_LIMIT = 255;

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    public function record(Model $subject, string $event, array $changes = []): ?AuditLog
    {
        $user = Auth::user();

        if ($user === null) {
            return null;
        }

        return AuditLog::create([
            'user_id' => $user->getAuthIdentifier(),
            'user_name' => $user->name ?? null,
            'event' => $event,
            'subject_type' => class_basename($subject),
            'subject_id' => $subject->getKey(),
            'subject_label' => $this->label($subject),
            'changes' => $changes === [] ? null : $this->clean($changes),
            'ip_address' => Request::ip(),
        ]);
    }

    /**
     * Records a change to a list kept outside the model's columns, such as a
     * user's roles or a role's permissions, as its old and new names; nothing
     * when the list did not change.
     *
     * @param  iterable<string>  $before
     * @param  iterable<string>  $after
     */
    public function recordList(Model $subject, string $list, iterable $before, iterable $after): ?AuditLog
    {
        $old = collect($before)->unique()->sort()->values()->all();
        $new = collect($after)->unique()->sort()->values()->all();

        if ($old === $new) {
            return null;
        }

        return $this->record($subject, 'updated', [$list => ['old' => $old, 'new' => $new]]);
    }

    /**
     * Old and new values of the attributes a save changed, minus the ignored ones.
     *
     * @param  list<string>  $ignored
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function diff(Model $subject, array $ignored): array
    {
        $changes = [];

        foreach (array_keys($subject->getChanges()) as $attribute) {
            if (in_array($attribute, $ignored, true)) {
                continue;
            }

            $changes[$attribute] = ['old' => $subject->getOriginal($attribute), 'new' => $subject->getAttribute($attribute)];
        }

        return $changes;
    }

    public function isSecret(string $attribute): bool
    {
        return Str::contains(strtolower($attribute), self::SECRET_MARKERS);
    }

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function clean(array $changes): array
    {
        $clean = [];

        foreach ($changes as $attribute => $change) {
            $clean[$attribute] = $this->isSecret($attribute)
                ? ['old' => self::REDACTED, 'new' => self::REDACTED]
                : ['old' => $this->value($change['old']), 'new' => $this->value($change['new'])];
        }

        return $clean;
    }

    private function value(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if (is_string($value)) {
            return Str::limit($value, self::TEXT_LIMIT);
        }

        return is_scalar($value) || $value === null || is_array($value) ? $value : (string) json_encode($value);
    }

    private function label(Model $subject): ?string
    {
        foreach (self::LABEL_ATTRIBUTES as $attribute) {
            $value = $subject->getAttribute($attribute);

            if ($value instanceof \BackedEnum) {
                $value = $value->value;
            }

            if (is_string($value) && $value !== '') {
                return Str::limit($value, self::LABEL_LIMIT - 3);
            }
        }

        return null;
    }
}
