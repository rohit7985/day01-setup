<?php

declare(strict_types=1);

namespace App\Domain\Attendance\Queries;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Queries\SchoolCalendar;
use App\Domain\Tenancy\Queries\SchoolSettings;
use Carbon\CarbonImmutable;

/** When a day may be marked, and how a percentage is counted. Both follow the school's settings (FR-ATT-2). */
final class AttendanceRules
{
    public function __construct(private readonly SchoolSettings $settings, private readonly SchoolCalendar $calendar) {}

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(config('erp.timezone'))->toDateString());
    }

    /** @return 'open'|'locked'|'year_closed'|'future'|'closed_day'|'outside_year' */
    public function state(AcademicSession $year, CarbonImmutable $day): string
    {
        return match (true) {
            $day->lt($year->start_date) || $day->gt($year->end_date) => 'outside_year',
            $year->status === AcademicSession::CLOSED => 'year_closed',
            $day->gt(self::today()) => 'future',
            ! $this->calendar->isOpen($day) => 'closed_day',
            $day->addDays((int) $this->settings->all()['attendance.cutoff_days'])->lt(self::today()) => 'locked',
            default => 'open',
        };
    }

    /**
     * Only marked days count. A half day is half; late and approved leave follow the settings.
     *
     * @param  array<string, int>  $counts  days by status
     */
    public function percentage(array $counts): ?float
    {
        $settings = $this->settings->all();
        $days = array_sum($counts) - ($settings['attendance.leave_counts_as'] === 'excluded' ? ($counts['on_leave'] ?? 0) : 0);

        if ($days <= 0) {
            return null;
        }

        $attended = ($counts['present'] ?? 0) + 0.5 * ($counts['half_day'] ?? 0)
            + ($settings['attendance.late_counts_as'] === 'present' ? 1 : 0.5) * ($counts['late'] ?? 0);

        return round(100 * $attended / $days, 1);
    }
}
