<?php

declare(strict_types=1);

namespace App\Support\Logging;

use App\Support\Redactor;
use Illuminate\Log\Logger;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;

/** Log channel tap: masks secrets and contact data in every record. */
final class RedactingTap
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if (! $monolog instanceof MonologLogger) {
            return;
        }

        $monolog->pushProcessor(static fn (LogRecord $record): LogRecord => $record->with(
            message: Redactor::maskText($record->message),
            context: self::clean($record->context),
            extra: self::clean($record->extra),
        ));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private static function clean(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value instanceof \Throwable) {
                // Query exceptions carry bound values; keep only class, masked message and origin.
                $data[$key] = [
                    'class' => $value::class,
                    'message' => Redactor::maskText($value->getMessage()),
                    'at' => $value->getFile().':'.$value->getLine(),
                    'trace' => array_slice(explode("\n", $value->getTraceAsString()), 0, 15),
                ];
            }
        }

        return Redactor::redact($data, maskContacts: true);
    }
}
