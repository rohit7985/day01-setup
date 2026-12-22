<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/** SEC-A-1: at least 12 characters, not common, not built from the person's own name or email. */
final class StrongPassword implements ValidationRule
{
    private const COMMON = [
        'password', 'qwerty', 'letmein', 'welcome', 'admin', 'school', 'india', 'iloveyou', 'abc123', '123456', 'teacher', 'student',
    ];

    /** @param list<string|null> $personal */
    public function __construct(private readonly array $personal = []) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strlen($value) < 12 || mb_strlen($value) > 128) {
            $fail('api.password.length')->translate();

            return;
        }

        $plain = Str::lower((string) preg_replace('/[^a-z0-9]/i', '', $value));
        $words = collect($this->personal)
            ->filter()
            ->flatMap(static fn (string $text): array => preg_split('/[^a-z0-9]+/i', Str::before($text, '@')) ?: [])
            ->map(Str::lower(...))
            ->filter(static fn (string $word): bool => strlen($word) >= 4);

        // What is left once guessable words are taken out? "Password@123" and "AnitaVerma12" leave
        // almost nothing; a long passphrase that merely contains such a word is fine.
        $guessable = [...self::COMMON, ...$words];
        $left = str_replace($guessable, '', $plain);

        if (($left !== $plain && strlen($left) < 6) || count(array_unique(mb_str_split($value))) < 6) {
            $fail('api.password.guessable')->translate();
        }
    }
}
