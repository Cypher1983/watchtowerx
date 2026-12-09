<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The environment a system or server runs in, as stored in env_type. Pages
 * filter by it (?env=production, ?env=all) and alerts follow its policy.
 */
enum Environment: string
{
    case Production = 'Production';
    case Staging = 'Staging';
    case Development = 'Development';

    /** What a page shows when the address names no environment. */
    public const DEFAULT = self::Production;

    /** The ?env= value for every environment. */
    public const ALL = 'all';

    /**
     * The environment a ?env= value names (any case), null for "all", and the
     * default for a missing or unknown value.
     */
    public static function fromQuery(?string $value): ?self
    {
        if ($value === self::ALL) {
            return null;
        }

        foreach (self::cases() as $case) {
            if ($value !== null && strcasecmp($case->value, $value) === 0) {
                return $case;
            }
        }

        return self::DEFAULT;
    }

    /**
     * An env_type value (any case) as an environment, or null when unset or unknown.
     */
    public static function fromValue(?string $value): ?self
    {
        foreach (self::cases() as $case) {
            if ($value !== null && strcasecmp($case->value, $value) === 0) {
                return $case;
            }
        }

        return null;
    }

    /** The ?env= value for this environment. */
    public function queryValue(): string
    {
        return strtolower($this->value);
    }

    public function isProduction(): bool
    {
        return $this === self::Production;
    }
}
