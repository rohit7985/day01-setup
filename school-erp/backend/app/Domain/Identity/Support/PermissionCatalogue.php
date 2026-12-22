<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

/**
 * Platform-defined permission strings (USER_ROLES_PERMISSIONS §4). Schools assign
 * these to roles but cannot invent new ones.
 */
final class PermissionCatalogue
{
    /** @var array<string, list<string>> module => permissions a school role may hold */
    public const SCHOOL = [
        'school' => [
            'school.view', 'school.update', 'school.branding.update', 'school.settings.view', 'school.settings.update',
            'branch.view', 'branch.create', 'branch.update', 'academic_session.manage', 'holiday_calendar.manage',
            'timing.manage', 'department.manage', 'designation.manage', 'house.manage', 'classroom.manage',
            'policy.manage', 'document_template.manage',
        ],
        'access' => ['member.view', 'member.manage', 'role.view', 'role.manage'],
        'academics' => [
            'academic_structure.view', 'class.manage', 'section.manage', 'subject.manage', 'subject_group.manage',
            'stream.manage', 'roll_number.assign', 'class_teacher.assign', 'subject_teacher.assign',
            'academic_calendar.manage', 'promotion.run', 'homework.manage',
        ],
        'admissions' => [
            'enquiry.view', 'enquiry.create', 'enquiry.convert', 'application.view', 'application.create',
            'application.update', 'application.approve', 'application.reject', 'admission_document.verify',
            'admission.enroll', 'admission.bulk_import', 'admission_register.view',
        ],
        'students' => [
            'student.view', 'student.create', 'student.update', 'student.deactivate', 'student.transfer',
            'student.sibling_link', 'student.document.upload', 'student.export', 'student.view.self', 'student.view.child',
        ],
        'employees' => [
            'employee.view', 'employee.create', 'employee.update', 'employee.exit', 'employee.document.manage',
            'appraisal.manage', 'employee.confidential.view',
        ],
        'attendance' => [
            'attendance.view', 'attendance.mark', 'attendance.correct', 'attendance.correct.approve', 'attendance.export',
            'employee_attendance.view', 'employee_attendance.mark', 'employee_attendance.regularize.approve',
            'attendance.view.self', 'attendance.view.child',
        ],
        'leave' => [
            'leave.type.manage', 'leave.view_all', 'leave.approve', 'leave.reject', 'leave.balance.adjust',
            'leave.export', 'leave.request.self', 'leave.request.child', 'leave.view.self',
        ],
        'payroll' => [
            'payroll.structure.manage', 'payroll.view', 'payroll.run', 'payroll.approve', 'payroll.lock',
            'payroll.payment_export', 'payslip.view.self', 'payslip.generate', 'settlement.run', 'payroll.export',
        ],
        'fees' => [
            'fee_structure.manage', 'fee_concession.manage', 'fee_invoice.generate', 'fee.payment.record',
            'fee.receipt.view', 'fee.receipt.void', 'fee.receipt.cancel', 'fee.refund.process', 'fee.reminder.send',
            'fee.collection.view', 'fee.export', 'fee.view.child',
        ],
        'finance' => [
            'finance.view', 'cashbook.view', 'ledger.view', 'expense.create', 'expense.approve',
            'vendor_payment.process', 'budget.manage', 'finance.export',
        ],
        'examinations' => [
            'exam_type.manage', 'exam_schedule.manage', 'marks.entry', 'marks.bulk_import', 'marks.verify',
            'marks.approve', 'result.publish', 'result.correct', 'report_card.generate', 'exam_analysis.view',
            'result.view.self', 'result.view.child',
        ],
        'timetable' => [
            'timetable.view', 'timetable.manage', 'timetable.publish', 'timetable.export', 'timetable.view.self',
        ],
        'communication' => [
            'announcement.create', 'announcement.publish', 'notification.send', 'notification.template.manage',
            'message.thread.view', 'message.send', 'message.send.child',
        ],
        'library' => [
            'book.manage', 'membership.manage', 'library.issue_return', 'library.fine.manage', 'library.report.view',
            'library.issue.view.self',
        ],
        'transport' => [
            'vehicle.manage', 'vehicle_document.manage', 'route.manage', 'driver.manage', 'transport.allocate',
            'transport_fee.manage', 'transport_attendance.mark', 'transport.report.view',
        ],
        'inventory' => [
            'asset.manage', 'supplier.manage', 'purchase_request.create', 'purchase_request.approve', 'stock.manage',
            'maintenance.record', 'inventory.report.view',
        ],
        'reports' => [
            'report.view_basic', 'report.view_financial', 'report.view_hr', 'report.export', 'report.udise_export',
        ],
        'subscription' => ['subscription.view', 'subscription.manage', 'support_ticket.view', 'support_ticket.create'],
        'audit' => ['audit.view', 'audit.export'],
        'documents' => [
            'document.view', 'document.issue', 'document.void', 'document.verify', 'document.template.manage',
            'document.download',
        ],
    ];

    /** Held only by platform roles; can never be put on a school role. */
    public const PLATFORM = [
        'platform.dashboard', 'platform.schools.view', 'platform.schools.create', 'platform.schools.suspend',
        'platform.schools.resume', 'platform.plans.view', 'platform.plans.update', 'platform.subscriptions.view',
        'platform.subscriptions.update', 'platform.support.grant', 'platform.tickets.view', 'platform.tickets.update',
        'platform.audit.view', 'platform.health.view',
    ];

    /** Only a School Owner may put these on a role (§7.1). */
    public const OWNER_ONLY = ['audit.view', 'audit.export', 'subscription.manage'];

    /** What a support grant may cover: read access to non-confidential setup data. */
    public const SUPPORT_GRANTABLE = [
        'school.view', 'school.settings.view', 'branch.view', 'member.view', 'role.view',
        'subscription.view', 'support_ticket.view',
    ];

    /** @return list<string> */
    public static function school(): array
    {
        return array_merge(...array_values(self::SCHOOL));
    }

    /** @return list<string> */
    public static function all(): array
    {
        return [...self::school(), ...self::PLATFORM];
    }
}
