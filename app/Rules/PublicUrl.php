<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\SystemServices\PublicAddressGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects URLs whose host does not resolve or resolves to a private / reserved
 * address (IPv4 or IPv6), so monitored URLs cannot be used to probe internal hosts.
 */
class PublicUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! app(PublicAddressGuard::class)->isPublicUrl($value)) {
            $fail('The :attribute must resolve to a public address (not private, reserved or unresolvable).');
        }
    }
}
