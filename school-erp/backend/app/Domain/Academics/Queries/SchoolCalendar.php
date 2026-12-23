<?php

declare(strict_types=1);

namespace App\Domain\Academics\Queries;

use App\Domain\Academics\Models\Holiday;
use App\Domain\Tenancy\Queries\SchoolSettings;
use Carbon\CarbonImmutable;

/** Which days the school is open: an extra working day wins, then a holiday, then the normal week (FR-ATT-2). */
final class SchoolCalendar
{
    public function __construct(private readonly SchoolSettings $settings) {}

    public function isOpen(CarbonImmutable $day): bool
    {
        return $this->openDays($day, $day) !== [];
    }

    /** @return list<string> dates (Y-m-d) from $from to $to, both included */
    public function openDays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $special = Holiday::query()->where('type', '!=', Holiday::OPTIONAL)
            ->where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->get();
        $week = (array) $this->settings->all()['working_days'];
        $open = [];

        for ($day = $from->startOfDay(); $day->lte($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $today = $special->filter(static fn (Holiday $h): bool => $h->starts_on->toDateString() <= $date && $h->ends_on->toDateString() >= $date);
            $isOpen = $today->contains('type', Holiday::WORKING_DAY)
                || ($today->isEmpty() && in_array(strtolower($day->locale('en')->format('D')), $week, true));

            if ($isOpen) {
                $open[] = $date;
            }
        }

        return $open;
    }
}
