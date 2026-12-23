<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Support;

/** Known school settings with defaults and validation (FR-TEN-4). Unknown keys are refused. */
final class SettingsCatalogue
{
    /** @var array<string, array{default: mixed, rules: list<string>, each?: list<string>}> */
    public const DEFINITIONS = [
        'academic_year.start_month' => ['default' => 4, 'rules' => ['integer', 'between:1,12']],
        'working_days' => [
            'default' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
            'rules' => ['array', 'min:1', 'max:7'],
            'each' => ['string', 'distinct', 'in:mon,tue,wed,thu,fri,sat,sun'],
        ],
        'school_day.start' => ['default' => '08:00', 'rules' => ['date_format:H:i']],
        'school_day.end' => ['default' => '14:00', 'rules' => ['date_format:H:i']],
        'attendance.cutoff_days' => ['default' => 1, 'rules' => ['integer', 'between:0,14']],
        'attendance.late_counts_as' => ['default' => 'present', 'rules' => ['string', 'in:present,half_day']],
        'attendance.leave_counts_as' => ['default' => 'excluded', 'rules' => ['string', 'in:excluded,absent']],
        'admissions.assessment' => ['default' => false, 'rules' => ['boolean']],
        'locale.default' => ['default' => 'en', 'rules' => ['string', 'in:en,hi']],
        'documents.language' => ['default' => 'en', 'rules' => ['string', 'in:en,hi,both']],
        'notifications.absence_alerts' => ['default' => true, 'rules' => ['boolean']],
        'notifications.fee_reminders' => ['default' => true, 'rules' => ['boolean']],
    ];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return array_map(static fn (array $definition): mixed => $definition['default'], self::DEFINITIONS);
    }
}
