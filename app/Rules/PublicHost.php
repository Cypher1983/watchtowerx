<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\SystemServices\PublicAddressGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects hosts that do not resolve or resolve to a private / reserved address,
 * so server-side connections (e.g. IMAP) cannot be aimed at internal services.
 */
class PublicHost implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! app(PublicAddressGuard::class)->isPublicHost($value)) {
            $fail('The :attribute must resolve to a public address (not private, reserved or unresolvable).');
        }
    }
}
