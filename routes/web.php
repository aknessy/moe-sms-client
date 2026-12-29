<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\FinanceAndAccountController;
use App\Http\Controllers\GapDelegateController;
use App\Http\Controllers\LeaveRosterController;
use App\Http\Controllers\HumanResourceController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PensionGratuityController;
use App\Http\Controllers\ProfileSettingsController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SelfServiceController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\VoterRegistryController;

Route::get('/', [LoginController::class, 'index'])->name('login');
Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function(){
    Route::get('/login', [LoginController::class, 'index'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Uploaded documents are staff records, so they sit behind the session too.
Route::middleware('auth.session')->get('/storage/{path}', function (string $path) {
    abort_unless(Storage::disk('local')->exists($path), 404);

    return Storage::disk('local')->response($path);
})->where('path', '.*')->name('storage.local');

// An administrator working as the staff member they are first. Outside the role
// wall below, because the way back has to stay reachable from staff view.
Route::middleware('auth.session')->group(function () {
    Route::post('/view/staff', [ProfileSettingsController::class, 'switchToStaffView'])->name('view.staff');
    Route::post('/view/admin', [ProfileSettingsController::class, 'switchToAdminView'])->name('view.admin');
});

// Everything past this point requires a valid session, and an account may only
// reach what its role's menu points at — see App\Support\Menu.
Route::middleware(['auth.session', 'within.role'])->prefix('dashboard')->group(function(){
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profile-settings', [ProfileSettingsController::class, 'index'])->name('profile-settings');
    Route::get('/change-password', [ProfileSettingsController::class, 'changePassword'])->name('change-password');
    Route::post('/change-password', [ProfileSettingsController::class, 'storePassword'])->name('change-password.store');

    /*
     * An officer's own records. Every page here is about whoever is signed in,
     * so none of them takes an officer as a parameter.
     */
    Route::prefix('me')->group(function(){
        Route::get('/leave', [SelfServiceController::class, 'leave'])->name('my-leave');
        Route::post('/leave', [SelfServiceController::class, 'store_leave'])->name('my-leave.store');
        Route::get('/leave/{ulid}', [SelfServiceController::class, 'show_leave'])->name('my-leave.show');

        Route::get('/training', [SelfServiceController::class, 'training'])->name('my-training');
        Route::post('/training', [SelfServiceController::class, 'indicate_interest'])->name('my-training.interest');

        Route::get('/payslip', [SelfServiceController::class, 'payslip'])->name('my-payslip');
        Route::get('/deductions', [SelfServiceController::class, 'deductions'])->name('my-deductions');

        Route::get('/bio-data', [SelfServiceController::class, 'bioData'])->name('my-bio-data');

        Route::get('/record-amendment', [SelfServiceController::class, 'recordAmendment'])->name('my-record-amendment');
        Route::post('/record-amendment', [SelfServiceController::class, 'store_record_amendment'])->name('my-record-amendment.store');

        Route::get('/bank-account', [SelfServiceController::class, 'bankAccount'])->name('my-bank-account');
        Route::post('/bank-account', [SelfServiceController::class, 'store_bank_account_request'])->name('my-bank-account.store');

        Route::get('/photo', [SelfServiceController::class, 'photo'])->name('my-photo');
        Route::post('/photo', [SelfServiceController::class, 'store_photo'])->name('my-photo.store');
        Route::get('/photo/view', [SelfServiceController::class, 'show_photo'])->name('my-photo.show');

        Route::get('/voluntary-retirement', [SelfServiceController::class, 'retirement'])->name('my-retirement');
        Route::post('/voluntary-retirement', [SelfServiceController::class, 'store_retirement'])->name('my-retirement.store');
    });

    // What is waiting for the account signed in. Addressed to them, so open to
    // every role.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
    Route::get('/notifications/{ulid}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

    Route::prefix('human-resources')->group(function(){
        Route::get('/leave-management', [HumanResourceController::class, 'leave'])->name('hr-leave');
        Route::post('/leave-management', [HumanResourceController::class, 'store_leave_application'])->name('hr-leave.store');
        Route::get('/leave-management/{ulid}', [HumanResourceController::class, 'show_leave_application'])->name('hr-leave.show');
        Route::get('/promotion-exercises', [HumanResourceController::class, 'promotions'])->name('hr-promotions');
        Route::get('/performance-appraisal', [HumanResourceController::class, 'appraisal'])->name('hr-appraisal');
        Route::post('/performance-appraisal/bio-data', [HumanResourceController::class, 'store_appraisal_bio_data'])->name('hr-appraisal.bio-data');
        Route::post('/performance-appraisal/career-history', [HumanResourceController::class, 'store_appraisal_career_history'])->name('hr-appraisal.career-history');
        Route::post('/performance-appraisal/qualifications', [HumanResourceController::class, 'store_appraisal_qualifications'])->name('hr-appraisal.qualifications');
        Route::post('/performance-appraisal/self-reporting', [HumanResourceController::class, 'store_appraisal_self_reporting'])->name('hr-appraisal.self-reporting');
        Route::post('/performance-appraisal/character-traits', [HumanResourceController::class, 'store_appraisal_character_traits'])->name('hr-appraisal.character-traits');
        Route::post('/performance-appraisal/commendations', [HumanResourceController::class, 'store_appraisal_commendations'])->name('hr-appraisal.commendations');
        Route::post('/performance-appraisal/sanctions', [HumanResourceController::class, 'store_appraisal_sanctions'])->name('hr-appraisal.sanctions');
        Route::post('/performance-appraisal/leadership-traits', [HumanResourceController::class, 'store_appraisal_leadership_traits'])->name('hr-appraisal.leadership-traits');
        Route::post('/performance-appraisal/general-remarks', [HumanResourceController::class, 'store_appraisal_general_remarks'])->name('hr-appraisal.general-remarks');
        Route::post('/performance-appraisal/suggestions', [HumanResourceController::class, 'store_appraisal_suggestions'])->name('hr-appraisal.suggestions');
        Route::post('/performance-appraisal/staff-declaration', [HumanResourceController::class, 'store_appraisal_staff_declaration'])->name('hr-appraisal.staff-declaration');
        Route::post('/performance-appraisal/reporting-officer-declaration', [HumanResourceController::class, 'store_appraisal_reporting_officer_declaration'])->name('hr-appraisal.reporting-officer-declaration');
        Route::post('/performance-appraisal/counter-signing-officer-report', [HumanResourceController::class, 'store_appraisal_counter_signing_officer_report'])->name('hr-appraisal.counter-signing-officer-report');
        Route::get('/recruitment', [HumanResourceController::class, 'recruitment'])->name('hr-recruitment');
        Route::get('/training', [HumanResourceController::class, 'training'])->name('hr-training');
        Route::get('/establishment-strength', [HumanResourceController::class, 'establishment'])->name('hr-establishment');
    });

    Route::prefix('staff')->group(function(){
        Route::get('/', [StaffController::class, 'index']);
        Route::get('/basic-info', [StaffController::class, 'index'])->name('basic-info');
        Route::get('/edu-progress', [StaffController::class, 'edu_progress'])->name('edu-progress');
        Route::get('/promotion', [StaffController::class, 'promotions'])->name('promotion');
        Route::get('/leave-record', [StaffController::class, 'leave'])->name('leave-record');
        Route::get('/referee', [StaffController::class, 'referee'])->name('referee');
        Route::get('/next-of-kin', [StaffController::class, 'next_of_kin'])->name('next-of-kin');
        Route::get('/career', [StaffController::class, 'career'])->name('career');

        Route::post('/create',[StaffController::class, 'create'])->name('create');
    });

    Route::prefix('registry')->group(function(){
        Route::get('/nominal-roll', [StaffController::class, 'nominal_roll'])->name('nominal-roll');
        Route::get('/nominal-roll/export', [StaffController::class, 'nominal_roll_export'])->name('nominal-roll.export');
        Route::get('/bio-data', [StaffController::class, 'bio_data'])->name('bio-data');

        Route::get('/posting-deployment', [StaffController::class, 'posting_deployment'])->name('posting-deployment');
        Route::post('/posting-deployment', [StaffController::class, 'store_posting'])->name('posting-deployment.store');

        Route::get('/confirmation', [StaffController::class, 'confirmation'])->name('confirmation');
        Route::post('/confirmation', [StaffController::class, 'store_confirmation'])->name('confirmation.store');

        Route::get('/record-of-service', [StaffController::class, 'record_of_service'])->name('record-of-service');

        Route::get('/promotion-brief', [StaffController::class, 'promotion_brief'])->name('promotion-brief');
        Route::post('/promotion-brief', [StaffController::class, 'store_promotion_brief'])->name('promotion-brief.store');
        Route::post('/promotion-brief/entry', [StaffController::class, 'store_promotion_brief_entry'])->name('promotion-brief.entry');
        Route::post('/promotion-brief/{ulid}/review', [StaffController::class, 'review_promotion_brief'])->name('promotion-brief.review');
        Route::delete('/promotion-brief/{ulid}', [StaffController::class, 'remove_promotion_brief_entry'])->name('promotion-brief.remove');

        Route::get('/query-discipline', [StaffController::class, 'query_discipline'])->name('query-discipline');
        Route::post('/query-discipline', [StaffController::class, 'store_query'])->name('query-discipline.store');
        Route::get('/query-discipline/{ulid}/response', [StaffController::class, 'query_response'])->name('query-response');
        Route::post('/query-discipline/{ulid}/decision', [StaffController::class, 'decide_query'])->name('query-response.decide');

        Route::get('/record-amendments', [StaffController::class, 'record_amendments'])->name('record-amendments');
        Route::post('/record-amendments', [StaffController::class, 'store_amendment'])->name('record-amendments.store');
        Route::post('/record-amendments/{ulid}/review', [StaffController::class, 'review_amendment'])->name('record-amendments.review');

        Route::get('/family-referees', [StaffController::class, 'family_referees'])->name('family-referees');
        Route::post('/family-referees/next-of-kin', [StaffController::class, 'store_next_of_kin'])->name('family-referees.next-of-kin.store');
        Route::post('/family-referees/next-of-kin/{nextOfKin}', [StaffController::class, 'update_next_of_kin'])->name('family-referees.next-of-kin.update');
        Route::post('/family-referees/next-of-kin/{nextOfKin}/remove', [StaffController::class, 'remove_next_of_kin'])->name('family-referees.next-of-kin.remove');
        Route::post('/family-referees/referees', [StaffController::class, 'store_referees'])->name('family-referees.referees.store');
    });

    Route::prefix('pension-gratuity')->group(function(){
        Route::get('/retirement-exit', [PensionGratuityController::class, 'retirement_exit'])->name('retirement-exit');
        Route::post('/retirement-exit', [PensionGratuityController::class, 'store_exit'])->name('retirement-exit.store');

        Route::get('/cps', [PensionGratuityController::class, 'cps'])->name('cps');
        Route::get('/deceased', [PensionGratuityController::class, 'deceased'])->name('deceased');
        Route::post('/deceased', [PensionGratuityController::class, 'store_deceased'])->name('deceased.store');
        Route::get('/deceased/export', [PensionGratuityController::class, 'deceased_export'])->name('deceased.export');

        Route::post('/benefit-payments', [PensionGratuityController::class, 'store_payment'])->name('benefit-payments.store');
        Route::get('/benefit-payments/{ulid}/receipt', [PensionGratuityController::class, 'receipt'])->name('benefit-payments.receipt');
    });

    // HOD GAP designates the officers who work alongside them as Registry
    // Officers. The controller refuses anyone else.
    Route::get('/gap-delegates', [GapDelegateController::class, 'index'])->name('gap-delegates');
    Route::post('/gap-delegates', [GapDelegateController::class, 'store'])->name('gap-delegates.store');
    Route::post('/gap-delegates/{ulid}/revoke', [GapDelegateController::class, 'revoke'])->name('gap-delegates.revoke');

    // The department's Leave Roster, put together by HOD GAP and the Registry
    // Officers they designate. The controller refuses anyone else.
    Route::get('/leave-roster', [LeaveRosterController::class, 'index'])->name('leave-roster');
    Route::post('/leave-roster', [LeaveRosterController::class, 'store'])->name('leave-roster.store');
    Route::post('/leave-roster/remind', [LeaveRosterController::class, 'remind'])->name('leave-roster.remind');
    Route::post('/leave-roster/{ulid}/remove', [LeaveRosterController::class, 'remove'])->name('leave-roster.remove');

    Route::prefix('finance-account')->group(function(){
        Route::get('/salary-structure', [FinanceAndAccountController::class, 'salaryStructure'])->name('salary-structure');
        Route::post('/salary-structure/switch', [FinanceAndAccountController::class, 'switchSalaryStructure'])->name('salary-structure.switch');
        Route::get('/allowances', [FinanceAndAccountController::class, 'allowances'])->name('allowances');
        Route::post('/allowances', [FinanceAndAccountController::class, 'storeAllowance'])->name('allowances.store');
        Route::get('/allowances/{allowance}/edit', [FinanceAndAccountController::class, 'editAllowance'])->name('allowances.edit');
        Route::post('/allowances/{allowance}', [FinanceAndAccountController::class, 'updateAllowance'])->name('allowances.update');
        Route::post('/allowances/{allowance}/remove', [FinanceAndAccountController::class, 'removeAllowance'])->name('allowances.remove');
        Route::get('/deductions', [FinanceAndAccountController::class, 'deductions'])->name('staff-deductions');
        Route::get('/loans-advances', [FinanceAndAccountController::class, 'loansAdvances'])->name('loans-advances');
        Route::get('/staff-accounts', [FinanceAndAccountController::class, 'staffAccounts'])->name('staff-accounts');
        Route::post('/staff-accounts', [FinanceAndAccountController::class, 'storeStaffAccount'])->name('staff-accounts.store');
        Route::post('/staff-accounts/{account}/transfer', [FinanceAndAccountController::class, 'transferStaffAccount'])->name('staff-accounts.transfer');
        Route::post('/staff-accounts/changes/{change}/review', [FinanceAndAccountController::class, 'reviewStaffAccountChange'])->name('staff-accounts.review');
        Route::get('/payroll', [FinanceAndAccountController::class, 'payroll'])->name('payroll');
        Route::get('/payslip', [FinanceAndAccountController::class, 'payslip'])->name('payslip');
        Route::get('/arrears-variations', [FinanceAndAccountController::class, 'arrearsVariations'])->name('arrears-variations');
        Route::get('/remittances', [FinanceAndAccountController::class, 'remittances'])->name('remittances');
    });

    Route::prefix('ict')->group(function(){
        Route::get('/', [VoterRegistryController::class, 'index'])->name('voter-registry');
        Route::get('/adhoc-staff', [VoterRegistryController::class, 'adhocStaff'])->name('adhoc-staff');
        Route::get('/voter-registration', [VoterRegistryController::class, 'voterRegistration'])->name('voter-registration');
        Route::get('/polling-units', [VoterRegistryController::class, 'pollingUnits'])->name('polling-units');
        Route::get('/device-register', [VoterRegistryController::class, 'deviceRegister'])->name('device-register');
    });

    Route::prefix('reports')->group(function(){
        Route::get('/nominal-roll', [ReportController::class, 'nominalRoll'])->name('nominal-roll-report');
        Route::get('/nominal-roll/export', [ReportController::class, 'nominalRollExport'])->name('nominal-roll-report.export');

        Route::get('/retirement-projection', [ReportController::class, 'retirementProjection'])->name('retirement-projection');
        Route::get('/retirement-projection/export', [ReportController::class, 'retirementProjectionExport'])->name('retirement-projection.export');

        Route::get('/payroll', [ReportController::class, 'payroll'])->name('payroll-report');

        Route::get('/headcount', [ReportController::class, 'headcount'])->name('headcount-report');
        Route::get('/headcount/export', [ReportController::class, 'headcountExport'])->name('headcount-report.export');
    });

    Route::prefix('docs')->group(function(){
        Route::get('/{uuid}', [DocumentController::class, 'index'])->name('docs');
        Route::get('/passport/{uuid}', [DocumentController::class, 'passport'])->name('passport');
    });

    Route::prefix('config')->group(function(){
        Route::get('/', [ConfigurationController::class, 'index'])->name('config');
        Route::post('/organisation', [ConfigurationController::class, 'storeSettings'])->name('config.organisation');
        Route::post('/rules', [ConfigurationController::class, 'storeRules'])->name('config.rules');
Route::post('/printing', [ConfigurationController::class, 'storePrinting'])->name('config.printing');
        Route::get('/salary-structures', [ConfigurationController::class, 'salaryStructures'])->name('salary-structures');
        Route::post('/salary-structures', [ConfigurationController::class, 'storeSalaryStructure'])->name('salary-structures.store');
        Route::get('/salary-structures/{structure}', [ConfigurationController::class, 'showSalaryStructure'])->name('salary-structures.show');
        Route::get('/salary-structures/{structure}/edit', [ConfigurationController::class, 'editSalaryStructure'])->name('salary-structures.edit');
        Route::post('/salary-structures/{structure}', [ConfigurationController::class, 'updateSalaryStructure'])->name('salary-structures.update');
        Route::post('/salary-structures/{structure}/remove', [ConfigurationController::class, 'removeSalaryStructure'])->name('salary-structures.remove');
        Route::get('/banks', [ConfigurationController::class, 'banks'])->name('banks');
        Route::post('/banks', [ConfigurationController::class, 'storeBank'])->name('banks.store');
        Route::post('/banks/{bank}', [ConfigurationController::class, 'updateBank'])->name('banks.update');
        Route::post('/banks/{bank}/remove', [ConfigurationController::class, 'removeBank'])->name('banks.remove');
        Route::get('/departments', [ConfigurationController::class, 'departments'])->name('departments');
        Route::post('/departments', [ConfigurationController::class, 'storeDepartment'])->name('config.departments');
        Route::post('/department-heads', [ConfigurationController::class, 'storeDepartmentHeads'])->name('config.department-heads');
        Route::post('/units', [ConfigurationController::class, 'storeUnit'])->name('config.units');
        // POST rather than DELETE: the button sits inside the form that
        // saves the heads, and a nested form cannot carry a spoofed method.
        Route::post('/units/{unit}/remove', [ConfigurationController::class, 'removeUnit'])->name('config.units.remove');
        Route::get('/users-roles', [ConfigurationController::class, 'usersRoles'])->name('users-roles');
        Route::post('/users-roles', [ConfigurationController::class, 'storeUser'])->name('users-roles.store');
        Route::post('/users-roles/{user}/toggle', [ConfigurationController::class, 'toggleUser'])->name('users-roles.toggle');
        Route::post('/users-roles/{user}/role', [ConfigurationController::class, 'updateUserRole'])->name('users-roles.role');
        Route::post('/users-roles/{user}/reset-password', [ConfigurationController::class, 'resetUserPassword'])->name('users-roles.reset-password');
        Route::post('/users-roles/roles/{role}/permissions', [ConfigurationController::class, 'storeRolePermissions'])->name('users-roles.permissions');
        Route::get('/audit-trail', [ConfigurationController::class, 'auditTrail'])->name('audit-trail');
        Route::get('/reference-data', [ConfigurationController::class, 'referenceData'])->name('reference-data');
        Route::get('/notification-templates', [ConfigurationController::class, 'notificationTemplates'])->name('notification-templates');
        Route::get('/backup-data', [ConfigurationController::class, 'backupData'])->name('backup-data');
    });

});
