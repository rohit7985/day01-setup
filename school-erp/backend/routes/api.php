<?php

declare(strict_types=1);

use App\Http\Controllers\Api\v1\Academics\CatalogueController;
use App\Http\Controllers\Api\v1\Academics\StructureController;
use App\Http\Controllers\Api\v1\Admissions\AdmissionController;
use App\Http\Controllers\Api\v1\Attendance\AttendanceController;
use App\Http\Controllers\Api\v1\Auth\AccountController;
use App\Http\Controllers\Api\v1\Auth\RecoveryController;
use App\Http\Controllers\Api\v1\Auth\SessionController;
use App\Http\Controllers\Api\v1\Platform\ConsoleController;
use App\Http\Controllers\Api\v1\Platform\SchoolController;
use App\Http\Controllers\Api\v1\School\BranchController;
use App\Http\Controllers\Api\v1\School\MemberController;
use App\Http\Controllers\Api\v1\School\OverviewController;
use App\Http\Controllers\Api\v1\School\RoleController;
use App\Http\Controllers\Api\v1\SchoolProfileController;
use App\Http\Controllers\Api\v1\Students\PromotionController;
use App\Http\Controllers\Api\v1\Students\ReportController;
use App\Http\Controllers\Api\v1\Students\StudentController;
use App\Http\Controllers\Api\v1\Students\StudentImportController;
use App\Http\Controllers\Api\v1\Students\StudentRecordController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (docs/API_DOCUMENTATION.md)
|--------------------------------------------------------------------------
| Every tenant and platform route names its permission. The few that need only
| a session are listed in tests/Feature/Architecture/RouteProtectionTest.php;
| any other route without a permission fails that test.
*/

Route::get('health', [ConsoleController::class, 'probe'])->middleware('throttle:api');

// ---- Public: sign-in and emailed links ----
Route::prefix('auth')->middleware('throttle:public-auth')->group(function (): void {
    Route::post('login', [SessionController::class, 'store']);
    Route::post('password/forgot', [RecoveryController::class, 'forgot'])->middleware('throttle:password-email');
    Route::post('password/reset', [RecoveryController::class, 'reset']);
    Route::post('invitations/preview', [RecoveryController::class, 'invitation']);
    Route::post('accept-invite', [RecoveryController::class, 'accept']);
});

// ---- Own session; also reachable while a platform admin is still enrolling MFA ----
Route::prefix('auth')->middleware(['auth:sanctum', 'account:mfa-setup', 'throttle:api'])->group(function (): void {
    Route::get('me', [SessionController::class, 'show']);
    Route::post('logout', [SessionController::class, 'destroy']);
    Route::post('mfa/setup', [AccountController::class, 'mfaSetup']);
    Route::post('mfa/enable', [AccountController::class, 'mfaEnable'])->middleware('throttle:public-auth');
});

// ---- Own account ----
Route::prefix('auth')->middleware(['auth:sanctum', 'account', 'throttle:api'])->group(function (): void {
    Route::post('logout-all', [SessionController::class, 'destroyAll']);
    Route::post('switch-tenant', [SessionController::class, 'switchTenant']);
    Route::patch('profile', [AccountController::class, 'update']);
    Route::post('password/change', [AccountController::class, 'changePassword']);
    Route::post('mfa/disable', [AccountController::class, 'mfaDisable']);
    Route::post('mfa/recovery-codes', [AccountController::class, 'mfaRecoveryCodes']);
    Route::get('tokens', [AccountController::class, 'sessions']);
    Route::delete('tokens/{session}', [AccountController::class, 'revokeSession'])->whereNumber('session');
});

// ---- Active school ----
Route::middleware(['auth:sanctum', 'account', 'tenant.resolve', 'throttle:api'])->group(function (): void {
    // Open to every member of the school.
    Route::get('dashboard', [OverviewController::class, 'dashboard']);
    Route::get('school/logo', [SchoolProfileController::class, 'logo']);

    // Tickets stay open when a subscription has lapsed: that is when schools need help.
    Route::get('support-tickets', [OverviewController::class, 'tickets'])->middleware('permission:support_ticket.view');
    Route::post('support-tickets', [OverviewController::class, 'openTicket'])->middleware('permission:support_ticket.create');

    Route::middleware('subscription.writable')->group(function (): void {
        Route::get('school/profile', [SchoolProfileController::class, 'show'])->middleware('permission:school.view');
        Route::put('school/profile', [SchoolProfileController::class, 'update'])->middleware('permission:school.update');
        Route::put('school/branding', [SchoolProfileController::class, 'branding'])->middleware('permission:school.branding.update');
        Route::post('school/logo', [SchoolProfileController::class, 'uploadLogo'])->middleware('permission:school.branding.update');
        Route::get('school/settings', [SchoolProfileController::class, 'settings'])->middleware('permission:school.settings.view');
        Route::put('school/settings', [SchoolProfileController::class, 'updateSettings'])->middleware('permission:school.settings.update');
        Route::get('school/setup', [SchoolProfileController::class, 'setup'])->middleware('permission:school.update');
        Route::post('school/setup/complete', [SchoolProfileController::class, 'completeSetup'])->middleware('permission:school.update');

        Route::get('branches', [BranchController::class, 'index'])->middleware('permission:branch.view');
        Route::post('branches', [BranchController::class, 'store'])->middleware(['permission:branch.create', 'feature:multi_branch']);
        Route::patch('branches/{branch}', [BranchController::class, 'update'])->middleware('permission:branch.update')->whereNumber('branch');

        Route::get('members', [MemberController::class, 'index'])->middleware('permission:member.view');
        Route::put('members/{member}/roles', [MemberController::class, 'updateRoles'])->middleware('permission:member.manage')->whereNumber('member');
        Route::put('members/{member}/status', [MemberController::class, 'updateStatus'])->middleware('permission:member.manage')->whereNumber('member');
        Route::get('invitations', [MemberController::class, 'invitations'])->middleware('permission:member.view');
        Route::post('invitations', [MemberController::class, 'invite'])->middleware('permission:member.manage');
        Route::post('invitations/{invitation}/resend', [MemberController::class, 'resend'])->middleware('permission:member.manage')->whereNumber('invitation');
        Route::delete('invitations/{invitation}', [MemberController::class, 'revoke'])->middleware('permission:member.manage')->whereNumber('invitation');

        Route::get('roles', [RoleController::class, 'index'])->middleware('permission:role.view');
        Route::get('roles/assignable', [RoleController::class, 'assignable'])->middleware('permission:member.manage');
        Route::post('roles', [RoleController::class, 'store'])->middleware('permission:role.manage');
        Route::patch('roles/{role}', [RoleController::class, 'update'])->middleware('permission:role.manage')->whereNumber('role');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:role.manage')->whereNumber('role');
        Route::get('permissions', [RoleController::class, 'permissions'])->middleware('permission:role.view');

        // Academic setup (W2)
        Route::get('academic-sessions', [StructureController::class, 'sessions'])->middleware('permission:academic_structure.view');
        Route::post('academic-sessions', [StructureController::class, 'storeSession'])->middleware('permission:academic_session.manage');
        Route::patch('academic-sessions/{academicSession}', [StructureController::class, 'updateSession'])->middleware('permission:academic_session.manage')->whereNumber('academicSession');
        Route::post('academic-sessions/{academicSession}/activate', [StructureController::class, 'activateSession'])->middleware('permission:academic_session.manage')->whereNumber('academicSession');
        Route::get('classes', [StructureController::class, 'classes'])->middleware('permission:academic_structure.view');
        Route::post('classes', [StructureController::class, 'storeClasses'])->middleware('permission:class.manage');
        Route::get('classes/{schoolClass}', [StructureController::class, 'showClass'])->middleware('permission:academic_structure.view')->whereNumber('schoolClass');
        Route::patch('classes/{schoolClass}', [StructureController::class, 'updateClass'])->middleware('permission:class.manage')->whereNumber('schoolClass');
        Route::delete('classes/{schoolClass}', [StructureController::class, 'destroyClass'])->middleware('permission:class.manage')->whereNumber('schoolClass');
        Route::put('classes/{schoolClass}/subjects', [StructureController::class, 'setSubjects'])->middleware('permission:subject.manage')->whereNumber('schoolClass');
        Route::post('classes/{schoolClass}/sections', [StructureController::class, 'storeSection'])->middleware('permission:section.manage')->whereNumber('schoolClass');
        Route::patch('sections/{section}', [StructureController::class, 'updateSection'])->middleware('permission:section.manage')->whereNumber('section');
        Route::delete('sections/{section}', [StructureController::class, 'destroySection'])->middleware('permission:section.manage')->whereNumber('section');
        Route::get('teachers', [StructureController::class, 'teachers'])->middleware('permission:academic_structure.view');
        Route::put('sections/{section}/class-teacher', [StructureController::class, 'setClassTeacher'])->middleware('permission:class_teacher.assign')->whereNumber('section');
        Route::post('sections/{section}/teachers', [StructureController::class, 'addSubjectTeacher'])->middleware('permission:subject_teacher.assign')->whereNumber('section');
        Route::delete('teacher-assignments/{teacherAssignment}', [StructureController::class, 'endAssignment'])->middleware('permission:subject_teacher.assign')->whereNumber('teacherAssignment');
        Route::get('subjects', [CatalogueController::class, 'subjects'])->middleware('permission:academic_structure.view');
        Route::post('subjects', [CatalogueController::class, 'storeSubject'])->middleware('permission:subject.manage');
        Route::patch('subjects/{subject}', [CatalogueController::class, 'updateSubject'])->middleware('permission:subject.manage')->whereNumber('subject');
        Route::delete('subjects/{subject}', [CatalogueController::class, 'destroySubject'])->middleware('permission:subject.manage')->whereNumber('subject');
        Route::get('streams', [CatalogueController::class, 'streams'])->middleware('permission:academic_structure.view');
        Route::post('streams', [CatalogueController::class, 'storeStream'])->middleware('permission:stream.manage');
        Route::patch('streams/{stream}', [CatalogueController::class, 'updateStream'])->middleware('permission:stream.manage')->whereNumber('stream');
        Route::delete('streams/{stream}', [CatalogueController::class, 'destroyStream'])->middleware('permission:stream.manage')->whereNumber('stream');
        Route::get('holidays', [CatalogueController::class, 'holidays'])->middleware('permission:academic_structure.view');
        Route::post('holidays', [CatalogueController::class, 'storeHoliday'])->middleware('permission:holiday_calendar.manage');
        Route::patch('holidays/{holiday}', [CatalogueController::class, 'updateHoliday'])->middleware('permission:holiday_calendar.manage')->whereNumber('holiday');
        Route::delete('holidays/{holiday}', [CatalogueController::class, 'destroyHoliday'])->middleware('permission:holiday_calendar.manage')->whereNumber('holiday');

        // Students (FR-STU). Rows are limited further by StudentAccess.
        Route::get('students', [StudentController::class, 'index'])->middleware('permission:student.view');
        Route::post('students', [StudentController::class, 'store'])->middleware('permission:student.create');
        Route::get('students/export', [StudentController::class, 'export'])->middleware('permission:student.export');
        Route::get('students/import/template', [StudentImportController::class, 'template'])->middleware('permission:admission.bulk_import');
        Route::post('students/import', [StudentImportController::class, 'preview'])->middleware('permission:admission.bulk_import');
        Route::get('students/import/{studentImport}', [StudentImportController::class, 'show'])->middleware('permission:admission.bulk_import')->whereNumber('studentImport');
        Route::post('students/import/{studentImport}/confirm', [StudentImportController::class, 'confirm'])->middleware('permission:admission.bulk_import')->whereNumber('studentImport');
        Route::get('students/{student}', [StudentController::class, 'show'])->middleware('permission:student.view')->whereNumber('student');
        Route::patch('students/{student}', [StudentController::class, 'update'])->middleware('permission:student.update')->whereNumber('student');
        Route::put('students/{student}/place', [StudentController::class, 'place'])->middleware('permission:student.transfer')->whereNumber('student');
        Route::post('students/{student}/leave', [StudentController::class, 'leave'])->middleware('permission:student.deactivate')->whereNumber('student');
        Route::post('students/{student}/return', [StudentController::class, 'comeBack'])->middleware('permission:student.deactivate')->whereNumber('student');
        Route::get('guardians', [StudentRecordController::class, 'guardians'])->middleware('permission:student.sibling_link');
        Route::post('students/{student}/guardians', [StudentRecordController::class, 'addGuardian'])->middleware('permission:student.update')->whereNumber('student');
        Route::put('students/{student}/guardians/{guardian}', [StudentRecordController::class, 'linkGuardian'])->middleware('permission:student.sibling_link')->whereNumber(['student', 'guardian']);
        Route::patch('students/{student}/guardians/{guardian}', [StudentRecordController::class, 'updateGuardian'])->middleware('permission:student.update')->whereNumber(['student', 'guardian']);
        Route::delete('students/{student}/guardians/{guardian}', [StudentRecordController::class, 'removeGuardian'])->middleware('permission:student.update')->whereNumber(['student', 'guardian']);
        Route::put('students/{student}/consents', [StudentRecordController::class, 'consents'])->middleware('permission:student.update')->whereNumber('student');
        Route::get('students/{student}/photo', [StudentRecordController::class, 'photo'])->middleware('permission:student.view')->whereNumber('student');
        Route::post('students/{student}/photo', [StudentRecordController::class, 'savePhoto'])->middleware('permission:student.update')->whereNumber('student');
        Route::delete('students/{student}/photo', [StudentRecordController::class, 'deletePhoto'])->middleware('permission:student.update')->whereNumber('student');
        Route::get('students/{student}/documents', [StudentRecordController::class, 'documents'])->middleware('permission:student.document.upload')->whereNumber('student');
        Route::post('students/{student}/documents', [StudentRecordController::class, 'addDocument'])->middleware('permission:student.document.upload')->whereNumber('student');
        Route::get('student-documents/{studentDocument}', [StudentRecordController::class, 'document'])->middleware('permission:student.document.upload')->whereNumber('studentDocument');
        Route::patch('student-documents/{studentDocument}', [StudentRecordController::class, 'verifyDocument'])->middleware('permission:student.document.upload')->whereNumber('studentDocument');
        Route::delete('student-documents/{studentDocument}', [StudentRecordController::class, 'deleteDocument'])->middleware('permission:student.document.upload')->whereNumber('studentDocument');
        Route::post('sections/{section}/roll-numbers', [StudentController::class, 'numberSection'])->middleware('permission:roll_number.assign')->whereNumber('section');

        // Admissions (W3)
        Route::get('enquiries', [AdmissionController::class, 'enquiries'])->middleware('permission:enquiry.view');
        Route::post('enquiries', [AdmissionController::class, 'storeEnquiry'])->middleware('permission:enquiry.create');
        Route::patch('enquiries/{enquiry}', [AdmissionController::class, 'updateEnquiry'])->middleware('permission:enquiry.create')->whereNumber('enquiry');
        Route::post('enquiries/{enquiry}/application', [AdmissionController::class, 'convert'])->middleware('permission:enquiry.convert')->whereNumber('enquiry');
        Route::get('applications', [AdmissionController::class, 'applications'])->middleware('permission:application.view');
        Route::post('applications', [AdmissionController::class, 'store'])->middleware('permission:application.create');
        Route::get('applications/{application}', [AdmissionController::class, 'show'])->middleware('permission:application.view')->whereNumber('application');
        Route::patch('applications/{application}', [AdmissionController::class, 'update'])->middleware('permission:application.update')->whereNumber('application');
        Route::post('applications/{application}/submit', [AdmissionController::class, 'submit'])->middleware('permission:application.update')->whereNumber('application');
        Route::post('applications/{application}/verify', [AdmissionController::class, 'verify'])->middleware('permission:admission_document.verify')->whereNumber('application');
        Route::post('applications/{application}/assess', [AdmissionController::class, 'assess'])->middleware('permission:admission_document.verify')->whereNumber('application');
        Route::post('applications/{application}/approve', [AdmissionController::class, 'approve'])->middleware('permission:application.approve')->whereNumber('application');
        Route::post('applications/{application}/reject', [AdmissionController::class, 'reject'])->middleware('permission:application.reject')->whereNumber('application');
        Route::post('applications/{application}/withdraw', [AdmissionController::class, 'withdraw'])->middleware('permission:application.update')->whereNumber('application');
        Route::post('applications/{application}/enrol', [AdmissionController::class, 'enrol'])->middleware('permission:admission.enroll')->whereNumber('application');
        Route::post('applications/{application}/documents', [AdmissionController::class, 'addDocument'])->middleware('permission:application.update')->whereNumber('application');
        Route::get('applications/{application}/documents/{studentDocument}', [AdmissionController::class, 'document'])->middleware('permission:application.view')->whereNumber(['application', 'studentDocument']);
        Route::patch('applications/{application}/documents/{studentDocument}', [AdmissionController::class, 'verifyDocument'])->middleware('permission:admission_document.verify')->whereNumber(['application', 'studentDocument']);
        Route::delete('applications/{application}/documents/{studentDocument}', [AdmissionController::class, 'deleteDocument'])->middleware('permission:application.update')->whereNumber(['application', 'studentDocument']);
        Route::get('document-requirements', [AdmissionController::class, 'requirements'])->middleware('permission:application.view');
        Route::post('document-requirements', [AdmissionController::class, 'storeRequirement'])->middleware('permission:school.settings.update');
        Route::patch('document-requirements/{documentRequirement}', [AdmissionController::class, 'updateRequirement'])->middleware('permission:school.settings.update')->whereNumber('documentRequirement');
        Route::delete('document-requirements/{documentRequirement}', [AdmissionController::class, 'destroyRequirement'])->middleware('permission:school.settings.update')->whereNumber('documentRequirement');

        // Attendance (W4). Teachers are limited to their own sections by StudentAccess.
        Route::get('attendance', [AttendanceController::class, 'day'])->middleware('permission:attendance.view');
        Route::put('attendance', [AttendanceController::class, 'mark'])->middleware('permission:attendance.mark');
        Route::get('attendance/overview', [AttendanceController::class, 'overview'])->middleware('permission:attendance.view');
        Route::get('attendance/month', [AttendanceController::class, 'month'])->middleware('permission:attendance.view');
        Route::get('attendance/month/export', [AttendanceController::class, 'exportMonth'])->middleware('permission:attendance.export');
        Route::get('attendance/corrections', [AttendanceController::class, 'corrections'])->middleware('permission:attendance.view');
        Route::post('attendance/corrections', [AttendanceController::class, 'requestCorrection'])->middleware('permission:attendance.correct');
        Route::put('attendance/corrections/{correction}', [AttendanceController::class, 'decide'])->middleware('permission:attendance.correct.approve')->whereNumber('correction');
        Route::get('students/{student}/attendance', [AttendanceController::class, 'student'])->middleware('permission:attendance.view')->whereNumber('student');

        // The next year, and reports
        Route::get('promotions', [PromotionController::class, 'propose'])->middleware('permission:promotion.run');
        Route::post('promotions', [PromotionController::class, 'run'])->middleware('permission:promotion.run');
        Route::get('reports/strength', [ReportController::class, 'strength'])->middleware('permission:report.view_basic');
        Route::get('reports/strength/export', [ReportController::class, 'exportStrength'])->middleware('permission:report.export');
        Route::get('reports/register', [ReportController::class, 'register'])->middleware('permission:admission_register.view');
        Route::get('reports/register/export', [ReportController::class, 'exportRegister'])->middleware('permission:report.export');

        Route::get('subscription', [OverviewController::class, 'subscription'])->middleware('permission:subscription.view');
        Route::get('audit-logs', [OverviewController::class, 'auditLogs'])->middleware('permission:audit.view');
    });
});

// ---- Platform console (MFA enforced) ----
Route::prefix('platform')->middleware(['auth:sanctum', 'account', 'platform', 'throttle:api'])->group(function (): void {
    Route::get('dashboard', [ConsoleController::class, 'dashboard'])->middleware('permission:platform.dashboard');
    Route::get('health', [ConsoleController::class, 'health'])->middleware('permission:platform.health.view');

    Route::get('schools', [SchoolController::class, 'index'])->middleware('permission:platform.schools.view');
    Route::post('schools', [SchoolController::class, 'store'])->middleware('permission:platform.schools.create');
    Route::get('schools/{school}', [SchoolController::class, 'show'])->middleware('permission:platform.schools.view')->whereNumber('school');
    Route::post('schools/{school}/suspend', [SchoolController::class, 'suspend'])->middleware('permission:platform.schools.suspend')->whereNumber('school');
    Route::post('schools/{school}/resume', [SchoolController::class, 'resume'])->middleware('permission:platform.schools.resume')->whereNumber('school');
    Route::post('schools/{school}/owner-invitation/resend', [SchoolController::class, 'resendOwnerInvitation'])->middleware('permission:platform.schools.create')->whereNumber('school');
    Route::put('schools/{school}/subscription', [SchoolController::class, 'updateSubscription'])->middleware('permission:platform.subscriptions.update')->whereNumber('school');
    Route::get('subscriptions', [SchoolController::class, 'subscriptions'])->middleware('permission:platform.subscriptions.view');

    Route::get('plans', [ConsoleController::class, 'plans'])->middleware('permission:platform.plans.view');
    Route::put('plans/{plan}', [ConsoleController::class, 'updatePlan'])->middleware('permission:platform.plans.update')->whereNumber('plan');

    Route::get('support-access-grants', [ConsoleController::class, 'grants'])->middleware('permission:platform.support.grant');
    Route::post('support-access-grants', [ConsoleController::class, 'grant'])->middleware('permission:platform.support.grant');
    Route::post('support-access-grants/{grant}/activate', [ConsoleController::class, 'activateGrant'])->middleware('permission:platform.support.grant')->whereNumber('grant');
    Route::delete('support-access-grants/{grant}', [ConsoleController::class, 'revokeGrant'])->middleware('permission:platform.support.grant')->whereNumber('grant');

    Route::get('tickets', [ConsoleController::class, 'tickets'])->middleware('permission:platform.tickets.view');
    Route::patch('tickets/{ticket}', [ConsoleController::class, 'updateTicket'])->middleware('permission:platform.tickets.update')->whereNumber('ticket');
    Route::get('audit-logs', [ConsoleController::class, 'auditLogs'])->middleware('permission:platform.audit.view');
});
