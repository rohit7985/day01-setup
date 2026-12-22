<?php

declare(strict_types=1);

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
