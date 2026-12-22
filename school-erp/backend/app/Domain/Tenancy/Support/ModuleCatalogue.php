<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Support;

/** Module codes that plans switch on and off (ADR-014). School setup, roles and audit are never gated. */
final class ModuleCatalogue
{
    public const STARTER = ['students', 'admissions', 'attendance', 'fees', 'reports_basic'];

    public const PROFESSIONAL = [
        ...self::STARTER, 'hrms', 'payroll', 'examinations', 'parent_portal', 'timetable', 'communication',
    ];

    public const ENTERPRISE = [
        ...self::PROFESSIONAL, 'multi_branch', 'transport', 'library', 'inventory', 'reports_advanced', 'integrations',
    ];

    public const LIMITS = ['students', 'staff', 'branches'];
}
