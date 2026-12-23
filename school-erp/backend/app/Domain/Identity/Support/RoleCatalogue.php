<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

/**
 * The 17 default roles and their permissions (USER_ROLES_PERMISSIONS §2, §5).
 * 'M' = every permission of the module except personal .self/.child ones,
 * 'V' = view and export only, a list = exactly those permissions.
 */
final class RoleCatalogue
{
    public const PLATFORM_ADMIN = 'platform_super_admin';

    public const OWNER = 'school_owner';

    public const ADMIN = 'school_admin';

    public const PRINCIPAL = 'principal';

    public const TEACHERS = ['class_teacher', 'subject_teacher'];

    /** @var array<string, string> slug => English display name; schools may rename it */
    public const SCHOOL_ROLES = [
        'school_owner' => 'School Owner',
        'school_admin' => 'School Admin',
        'principal' => 'Principal',
        'vice_principal' => 'Vice Principal',
        'hr_manager' => 'HR Manager',
        'accountant' => 'Accountant',
        'admission_officer' => 'Admission Officer',
        'class_teacher' => 'Class Teacher',
        'subject_teacher' => 'Subject Teacher',
        'examination_controller' => 'Examination Controller',
        'librarian' => 'Librarian',
        'transport_manager' => 'Transport Manager',
        'receptionist' => 'Receptionist',
        'non_teaching_employee' => 'Non-Teaching Employee',
        'student' => 'Student',
        'parent_guardian' => 'Parent/Guardian',
    ];

    private const EMPLOYEE_SELF = ['leave.request.self', 'leave.view.self'];

    private const TEACHER = [
        'academics' => ['academic_structure.view', 'homework.manage'],
        'students' => ['student.view'],
        'attendance' => ['attendance.view', 'attendance.mark', 'attendance.correct'],
        'leave' => self::EMPLOYEE_SELF,
        'examinations' => ['marks.entry'],
        'timetable' => ['timetable.view.self'],
        'communication' => ['message.thread.view', 'message.send'],
        'reports' => ['report.view_basic'],
    ];

    /** @var array<string, array<string, string|list<string>>> */
    public const MATRIX = [
        'school_owner' => [
            'school' => 'M', 'access' => 'M', 'academics' => 'V', 'admissions' => 'V', 'students' => 'V',
            'employees' => 'V', 'attendance' => 'V', 'leave' => 'V', 'payroll' => 'V', 'fees' => 'M', 'finance' => 'M',
            'examinations' => 'V', 'timetable' => 'V', 'communication' => 'V', 'library' => 'V', 'transport' => 'V',
            'inventory' => 'V', 'reports' => 'M', 'subscription' => 'M', 'audit' => 'M', 'documents' => 'V',
        ],
        'school_admin' => [
            'school' => 'M', 'access' => 'M', 'academics' => 'M', 'admissions' => 'M', 'students' => 'M',
            'employees' => 'V', 'attendance' => 'M', 'leave' => 'M', 'fees' => 'M', 'finance' => 'V',
            'examinations' => 'M', 'timetable' => 'M', 'communication' => 'M', 'library' => 'V', 'transport' => 'V',
            'inventory' => 'V', 'reports' => 'M', 'documents' => 'M',
            'subscription' => ['subscription.view', 'support_ticket.view', 'support_ticket.create'],
        ],
        'principal' => [
            'school' => 'V', 'access' => ['member.view', 'member.manage', 'role.view'], 'academics' => 'M',
            'admissions' => 'V', 'students' => 'M', 'employees' => 'V', 'attendance' => 'V', 'leave' => 'M',
            'fees' => 'V', 'finance' => 'V', 'examinations' => 'M', 'timetable' => 'M', 'communication' => 'M',
            'library' => 'V', 'transport' => 'V', 'inventory' => 'V', 'reports' => 'M', 'documents' => 'M',
        ],
        'vice_principal' => [
            'school' => 'V', 'access' => 'V', 'academics' => 'M', 'admissions' => 'V', 'students' => 'M',
            'employees' => 'V', 'attendance' => 'V', 'leave' => 'M', 'examinations' => 'M', 'timetable' => 'M',
            'communication' => 'M', 'library' => 'V', 'transport' => 'V', 'inventory' => 'V',
            'reports' => ['report.view_basic', 'report.view_hr', 'report.export', 'report.udise_export'],
            'documents' => 'M',
        ],
        'hr_manager' => [
            'academics' => 'V', 'employees' => 'M', 'attendance' => 'M', 'leave' => 'M', 'payroll' => 'M',
            'timetable' => 'V', 'communication' => 'V', 'reports' => ['report.view_basic', 'report.view_hr'],
            'documents' => 'M',
        ],
        'accountant' => [
            'school' => 'V', 'admissions' => 'V', 'students' => 'V', 'employees' => 'V', 'attendance' => 'V',
            'payroll' => ['payroll.payment_export'], 'fees' => 'M', 'finance' => 'M', 'communication' => 'V',
            'transport' => 'V', 'inventory' => 'V',
            'reports' => ['report.view_basic', 'report.view_financial', 'report.export'], 'documents' => 'M',
        ],
        'admission_officer' => [
            'school' => 'V', 'academics' => 'V', 'admissions' => 'M', 'students' => 'M', 'attendance' => 'V',
            'fees' => ['fee.payment.record', 'fee.receipt.view'], 'communication' => 'V',
            'reports' => ['report.view_basic'], 'documents' => 'M',
        ],
        'class_teacher' => self::TEACHER,
        'subject_teacher' => self::TEACHER,
        'examination_controller' => [
            'academics' => 'V', 'students' => 'V', 'attendance' => 'V', 'examinations' => 'M', 'timetable' => 'V',
            'communication' => 'M', 'reports' => ['report.view_basic', 'report.export'], 'documents' => 'M',
        ],
        'librarian' => [
            'students' => ['student.view'], 'employees' => ['employee.view'], 'communication' => 'V', 'library' => 'M',
            'reports' => ['report.view_basic'], 'documents' => 'V',
        ],
        'transport_manager' => [
            'students' => ['student.view'], 'employees' => ['employee.view'], 'attendance' => ['attendance.view'],
            'fees' => ['fee.collection.view'], 'communication' => 'M', 'transport' => 'M',
            'reports' => ['report.view_basic'], 'documents' => 'M',
        ],
        'receptionist' => [
            'academics' => ['academic_structure.view'], // an enquiry names a year and class
            'admissions' => ['enquiry.view', 'enquiry.create', 'enquiry.convert'], 'students' => ['student.view'],
            'communication' => 'V', 'documents' => ['document.view'],
        ],
        'non_teaching_employee' => [
            'attendance' => ['attendance.view.self'], 'leave' => self::EMPLOYEE_SELF, 'payroll' => ['payslip.view.self'],
        ],
        'student' => [
            'students' => ['student.view.self'], 'attendance' => ['attendance.view.self'],
            'examinations' => ['result.view.self'], 'timetable' => ['timetable.view.self'],
            'library' => ['library.issue.view.self'],
        ],
        'parent_guardian' => [
            'students' => ['student.view.child'], 'attendance' => ['attendance.view.child'],
            'leave' => ['leave.request.child'], 'fees' => ['fee.view.child'], 'examinations' => ['result.view.child'],
            'timetable' => ['timetable.view.self'], 'communication' => ['message.send.child'],
        ],
    ];

    /** @return list<string> */
    public static function permissionsFor(string $slug): array
    {
        $granted = [];

        foreach (self::MATRIX[$slug] as $module => $level) {
            $all = PermissionCatalogue::SCHOOL[$module];
            $granted[] = match ($level) {
                'M' => array_filter($all, static fn (string $p): bool => ! self::isPersonal($p)),
                'V' => array_filter($all, self::isReadOnly(...)),
                default => $level,
            };
        }

        return array_values(array_unique(array_merge(...$granted)));
    }

    private static function isPersonal(string $permission): bool
    {
        return str_ends_with($permission, '.self') || str_ends_with($permission, '.child');
    }

    private static function isReadOnly(string $permission): bool
    {
        return ! self::isPersonal($permission)
            && $permission !== 'employee.confidential.view'
            && preg_match('/\.(view|view_all|export|view_basic|view_financial|view_hr)$/', $permission) === 1;
    }
}
