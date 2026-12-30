<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\PdfReportController;
use App\Http\Controllers\Api\Platform\RehabController;
use App\Http\Controllers\Api\Platform\DirectoryController as PlatformDirectoryController;
use App\Http\Controllers\Api\Platform\MailSettingsController as PlatformMailSettingsController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\ShareholderController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\Platform\SupportController as PlatformSupportController;
use Illuminate\Support\Facades\Route;

/*
| Session-cookie SPA auth (Sanctum stateful). The browser first calls GET /sanctum/csrf-cookie.
| Rehab routes run through 'rehab' (scopes every query to the signed-in user's own rehab),
| then 'secured' (forced password change / admin 2FA), then per-route 'permission:' checks.
*/

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::post('two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:20,1');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:10,1');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);

    // Own account — available even before the account is "secured".
    Route::put('profile', [ProfileController::class, 'update']);
    Route::put('profile/password', [ProfileController::class, 'changePassword'])->middleware('throttle:10,1');
    Route::post('profile/two-factor', [ProfileController::class, 'twoFactorBegin']);
    Route::post('profile/two-factor/confirm', [ProfileController::class, 'twoFactorConfirm'])->middleware('throttle:10,1');
    Route::post('profile/two-factor/fixed-code/send-otp', [ProfileController::class, 'fixedOtpSendCode'])->middleware('throttle:5,1');
    Route::put('profile/two-factor/fixed-code', [ProfileController::class, 'fixedOtp'])->middleware('throttle:10,1');
    Route::delete('profile/two-factor', [ProfileController::class, 'twoFactorDisable']);

    // Platform owner
    Route::prefix('platform')->middleware(['platform', 'secured'])->group(function () {
        Route::get('dashboard', [RehabController::class, 'dashboard']);
        Route::get('rehabs', [RehabController::class, 'index']);
        Route::post('rehabs', [RehabController::class, 'store']);
        Route::get('rehabs/{rehab}', [RehabController::class, 'show']);
        Route::put('rehabs/{rehab}', [RehabController::class, 'update']);
        Route::put('rehabs/{rehab}/status', [RehabController::class, 'setStatus']);
        Route::delete('rehabs/{rehab}', [RehabController::class, 'destroy']);
        Route::put('rehabs/{rehab}/subscription', [RehabController::class, 'updateSubscription']);
        Route::get('staff', [PlatformDirectoryController::class, 'staff']);
        Route::get('staff/{user}', [PlatformDirectoryController::class, 'staffShow']);
        Route::get('patients', [PlatformDirectoryController::class, 'patients']);
        Route::get('patients/{patient}', [PlatformDirectoryController::class, 'patientShow'])->whereNumber('patient');
        Route::put('rehabs/{rehab}/admins/{user}', [RehabController::class, 'updateAdmin'])->middleware('throttle:20,1');
        Route::put('rehabs/{rehab}/admins/{user}/fixed-otp', [RehabController::class, 'setFixedOtp'])->middleware('throttle:20,1');
        Route::put('rehabs/{rehab}/admins/{user}/reset', [RehabController::class, 'resetAdmin']);
        Route::get('audit', [RehabController::class, 'audit']);
        Route::get('mail-settings', [PlatformMailSettingsController::class, 'show']);
        Route::put('mail-settings', [PlatformMailSettingsController::class, 'update']);
        Route::post('mail-settings/test', [PlatformMailSettingsController::class, 'test'])->middleware('throttle:5,1');

        // Help center inbox
        Route::get('support', [PlatformSupportController::class, 'index']);
        Route::get('support/summary', [PlatformSupportController::class, 'summary']);
        Route::get('support/{id}', [PlatformSupportController::class, 'show'])->whereNumber('id');
        Route::post('support/{id}/reply', [PlatformSupportController::class, 'reply'])->whereNumber('id')->middleware('throttle:60,1');
        Route::put('support/{id}', [PlatformSupportController::class, 'update'])->whereNumber('id')->middleware('throttle:60,1');
        Route::get('support/attachments/{id}', [PlatformSupportController::class, 'attachment'])->whereNumber('id');
    });

    // ---- Inside a rehab ----
    Route::middleware(['rehab', 'secured'])->group(function () {
        Route::get('dashboard', DashboardController::class);
        Route::get('attendance', [\App\Http\Controllers\Api\AttendanceController::class, 'index']);
        Route::get('attendance/pdf', [PdfReportController::class, 'attendance']);
        Route::post('attendance', [\App\Http\Controllers\Api\AttendanceController::class, 'store']);
        Route::put('attendance/{id}', [\App\Http\Controllers\Api\AttendanceController::class, 'update'])->whereNumber('id');
        Route::get('clean-dates', [\App\Http\Controllers\Api\CleanDateController::class, 'index']);
        Route::post('clean-dates/relapse', [\App\Http\Controllers\Api\CleanDateController::class, 'relapse']);
        Route::get('credit-expenses', [\App\Http\Controllers\Api\CreditExpenseController::class, 'index']);
        Route::get('credit-expenses/pdf', [PdfReportController::class, 'creditExpenses'])->middleware('permission:expenses.view|expenses.manage');
        Route::post('credit-expenses', [\App\Http\Controllers\Api\CreditExpenseController::class, 'store']);
        Route::get('branding/{kind}', [SettingsController::class, 'image'])->whereIn('kind', ['logo', 'watermark']);

        // Patients (Patient Registration menu)
        Route::get('patients/options', [PatientController::class, 'options'])->middleware('permission:patients.view|patients.manage');
        Route::get('patients/pdf', [PdfReportController::class, 'patients'])->middleware('permission:patients.view|patients.manage');
        Route::get('patients', [PatientController::class, 'index'])->middleware('permission:patients.view|patients.manage');
        Route::post('patients', [PatientController::class, 'store'])->middleware('permission:patients.manage');
        Route::get('admissions', [PatientController::class, 'admissions'])->middleware('permission:patients.view');
        Route::get('patients/{id}', [PatientController::class, 'show'])->whereNumber('id')->middleware('permission:patients.view|patients.manage');
        Route::put('patients/{id}', [PatientController::class, 'update'])->whereNumber('id')->middleware('permission:patients.manage');
        Route::delete('patients/{id}', [PatientController::class, 'destroy'])->whereNumber('id')->middleware('permission:patients.delete');
        Route::post('patients/{id}/discharge', [PatientController::class, 'discharge'])->whereNumber('id')->middleware('permission:patients.manage');
        Route::put('patients/{id}/admissions/{admissionId}/discharge', [PatientController::class, 'updateDischarge'])->whereNumber(['id', 'admissionId'])->middleware('permission:patients.manage');
        Route::post('patients/{id}/readmit', [PatientController::class, 'readmit'])->whereNumber('id')->middleware('permission:patients.manage');
        Route::post('patients/{id}/category', [PatientController::class, 'changeCategory'])->whereNumber('id')->middleware('permission:patients.manage');

        // Patient files and photo
        Route::get('patients/{id}/documents', [DocumentController::class, 'patientIndex'])->whereNumber('id')->middleware('permission:patients.view|patients.manage');
        Route::post('patients/{id}/documents', [DocumentController::class, 'patientUpload'])->whereNumber('id')->middleware(['permission:patients.manage', 'throttle:30,1']);
        Route::get('patients/{id}/photo', [DocumentController::class, 'patientPhoto'])->whereNumber('id')->middleware('permission:patients.view|patients.manage|accounts.view');
        Route::post('patients/{id}/photo', [DocumentController::class, 'patientPhotoUpload'])->whereNumber('id')->middleware(['permission:patients.manage', 'throttle:30,1']);
        Route::delete('patients/{id}/photo', [DocumentController::class, 'patientPhotoDelete'])->whereNumber('id')->middleware('permission:patients.manage');
        Route::get('documents/{id}', [DocumentController::class, 'show'])->whereNumber('id');
        Route::delete('documents/{id}', [DocumentController::class, 'destroy'])->whereNumber('id');

        // Patient accounts (ledger)
        Route::prefix('accounts')->group(function () {
            Route::get('patients', [AccountController::class, 'search'])->middleware('permission:accounts.view|accounts.manage');
            Route::get('patients/{id}', [AccountController::class, 'show'])->whereNumber('id')->middleware('permission:accounts.view|accounts.manage');
            Route::post('patients/{id}/charges', [AccountController::class, 'storeCharge'])->whereNumber('id')->middleware(['permission:accounts.manage', 'throttle:60,1']);
            Route::post('patients/{id}/payments', [AccountController::class, 'storePayment'])->whereNumber('id')->middleware(['permission:accounts.manage', 'throttle:60,1']);
        });

        // Expenses
        Route::get('expenses', [ExpenseController::class, 'index'])->middleware('permission:expenses.view|expenses.manage');
        Route::get('expenses/pdf', [PdfReportController::class, 'expenses'])->middleware(['permission:expenses.view|expenses.manage', 'throttle:30,1']);
        Route::get('expenses/export', [ExpenseController::class, 'export'])->middleware(['permission:expenses.view|expenses.manage', 'throttle:30,1']);
        Route::post('expenses', [ExpenseController::class, 'store'])->middleware(['permission:expenses.manage', 'throttle:60,1']);
        Route::post('expenses/categories', [ExpenseController::class, 'storeCategory'])->middleware('permission:expenses.manage');

        // Staff
        Route::get('staff/options', [StaffController::class, 'options'])->middleware('permission:patients.manage|staff.manage');
        Route::get('staff', [StaffController::class, 'index'])->middleware('permission:staff.manage');
        Route::post('staff', [StaffController::class, 'store'])->middleware('permission:staff.manage');
        Route::get('staff/{id}', [StaffController::class, 'show'])->whereNumber('id')->middleware('permission:staff.manage');
        Route::put('staff/{id}', [StaffController::class, 'update'])->whereNumber('id')->middleware('permission:staff.manage');
        Route::put('staff/{id}/password', [StaffController::class, 'resetPassword'])->whereNumber('id')->middleware('permission:staff.manage');
        Route::get('staff/{id}/documents', [DocumentController::class, 'staffIndex'])->whereNumber('id')->middleware('permission:staff.manage');
        Route::post('staff/{id}/documents', [DocumentController::class, 'staffUpload'])->whereNumber('id')->middleware(['permission:staff.manage', 'throttle:30,1']);
        Route::get('staff/{id}/photo', [DocumentController::class, 'staffPhoto'])->whereNumber('id');
        Route::post('staff/{id}/photo', [DocumentController::class, 'staffPhotoUpload'])->whereNumber('id')->middleware(['permission:staff.manage', 'throttle:30,1']);
        Route::delete('staff/{id}/photo', [DocumentController::class, 'staffPhotoDelete'])->whereNumber('id')->middleware('permission:staff.manage');

        // Shareholders (optional investment & monthly profit sharing under Staff)
        Route::get('shareholders', [ShareholderController::class, 'index'])->middleware('permission:staff.manage');
        Route::get('shareholders/pdf', [PdfReportController::class, 'shareholders'])->middleware('permission:staff.manage');
        Route::put('shareholders/settings', [ShareholderController::class, 'updateSettings'])->middleware('permission:staff.manage');
        Route::post('shareholders', [ShareholderController::class, 'store'])->middleware('permission:staff.manage');
        Route::put('shareholders/{id}', [ShareholderController::class, 'update'])->whereNumber('id')->middleware('permission:staff.manage');
        Route::delete('shareholders/{id}', [ShareholderController::class, 'destroy'])->whereNumber('id')->middleware('permission:staff.manage');

        // Roles
        Route::get('roles', [RoleController::class, 'index'])->middleware('permission:roles.manage|staff.manage');
        Route::post('roles', [RoleController::class, 'store'])->middleware('permission:roles.manage');
        Route::put('roles/{id}', [RoleController::class, 'update'])->whereNumber('id')->middleware('permission:roles.manage');
        Route::delete('roles/{id}', [RoleController::class, 'destroy'])->whereNumber('id')->middleware('permission:roles.manage');

        // Settings
        Route::get('settings', [SettingsController::class, 'show'])->middleware('permission:settings.manage');
        Route::put('settings/general', [SettingsController::class, 'updateGeneral'])->middleware('permission:settings.manage');
        Route::post('settings/email/test', [SettingsController::class, 'testEmail'])->middleware(['permission:settings.manage', 'throttle:5,1']);
        Route::put('settings/branding', [SettingsController::class, 'updateBranding'])->middleware('permission:settings.manage');
        Route::post('settings/{kind}', [SettingsController::class, 'uploadImage'])->whereIn('kind', ['logo', 'watermark'])->middleware(['permission:settings.manage', 'throttle:20,1']);
        Route::delete('settings/{kind}', [SettingsController::class, 'deleteImage'])->whereIn('kind', ['logo', 'watermark'])->middleware('permission:settings.manage');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.view');
        Route::get('audit-logs/pdf', [PdfReportController::class, 'auditLogs'])->middleware('permission:audit.view');

        // Help center: every signed-in staff member can raise tickets (staff see their own, Rehab Admin sees all).
        Route::get('support/options', [SupportController::class, 'options']);
        Route::get('support/unread', [SupportController::class, 'unread']);
        Route::get('support', [SupportController::class, 'index']);
        Route::post('support', [SupportController::class, 'store'])->middleware('throttle:10,1');
        Route::get('support/{id}', [SupportController::class, 'show'])->whereNumber('id');
        Route::post('support/{id}/reply', [SupportController::class, 'reply'])->whereNumber('id')->middleware('throttle:30,1');
        Route::post('support/{id}/close', [SupportController::class, 'close'])->whereNumber('id');
        Route::get('support/attachments/{id}', [SupportController::class, 'attachment'])->whereNumber('id');
    });
});
