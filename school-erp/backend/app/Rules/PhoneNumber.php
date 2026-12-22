<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Indian mobile or landline: 10 digits, optionally with +91 or 0 in front. */
final class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^(\+91|0)?[1-9]\d{9}$/', $value) !== 1) {
            $fail('api.phone')->translate();
        }
    }
}
