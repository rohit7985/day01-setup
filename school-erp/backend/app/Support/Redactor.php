<?php

declare(strict_types=1);

namespace App\Support;

/** Removes secrets and contact data from audit rows and log lines (PRV-6, SEC-12). */
final class Redactor
{
    private const SECRET_KEYS = '/(password|secret|token|authorization|cookie|otp|mfa_code|recovery|bank_account|ifsc|aadhaar|\bpan\b)/i';

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function redact(array $data, bool $maskContacts = false): array
    {
        foreach ($data as $key => $value) {
            $data[$key] = match (true) {
                is_string($key) && preg_match(self::SECRET_KEYS, $key) === 1 => '[redacted]',
                is_array($value) => self::redact($value, $maskContacts),
                $maskContacts && is_string($value) => self::maskText($value),
                default => $value,
            };
        }

        return $data;
    }

    public static function maskText(string $text): string
    {
        return (string) preg_replace(
            ['/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '/(?<!\d)(?:\+?91[\s-]?)?[6-9]\d{9}(?!\d)/', '/\b\d+\|[A-Za-z0-9]{40,}\b/', '/Bearer\s+\S+/i'],
            ['[email]', '[phone]', '[token]', 'Bearer [token]'],
            $text,
        );
    }
}
