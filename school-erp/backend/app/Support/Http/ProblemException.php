<?php

declare(strict_types=1);

namespace App\Support\Http;

use RuntimeException;

/** A business-rule failure with a stable, documented error code (API_DOCUMENTATION §1). */
final class ProblemException extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $params  translation parameters
     * @param  array<string, string>  $headers
     * @param  array<string, array<int, string>>  $errors
     */
    public function __construct(
        public readonly string $problem,
        public readonly int $status,
        public readonly array $params = [],
        public readonly array $headers = [],
        public readonly array $errors = [],
    ) {
        parent::__construct($problem);
    }

    public static function forbidden(string $problem = 'forbidden'): self
    {
        return new self($problem, 403);
    }

    public static function conflict(string $problem): self
    {
        return new self($problem, 409);
    }

    /** @param array<string, string|int> $params */
    public static function field(string $field, string $messageKey, array $params = []): self
    {
        return new self('validation', 422, errors: [$field => [(string) __('api.'.$messageKey, $params)]]);
    }
}
