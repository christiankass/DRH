<?php

use App\Modules\Attendance\Http\Controllers\AbsenceRecordController;
use App\Modules\Attendance\Http\Controllers\AttendanceAdjustmentController;
use App\Modules\Attendance\Http\Controllers\AttendanceDeviceController;
use App\Modules\Attendance\Http\Controllers\AttendanceEventController;
use App\Modules\Attendance\Http\Controllers\AttendanceSummaryController;
use App\Modules\Attendance\Http\Controllers\DeviceEnrollmentController;
use App\Modules\Attendance\Http\Controllers\EmployeeScheduleController;
use App\Modules\Attendance\Http\Controllers\MyAttendanceController;
use App\Modules\Attendance\Http\Controllers\OvertimeRecordController;
use App\Modules\Attendance\Http\Controllers\PublicHolidayController;
use App\Modules\Attendance\Http\Controllers\ShiftAssignmentController;
use App\Modules\Attendance\Http\Controllers\TeamController;
use App\Modules\Attendance\Http\Controllers\TeamMemberController;
use App\Modules\Attendance\Http\Controllers\WorkScheduleController;
use App\Modules\Attendance\Http\Controllers\WorkShiftController;
use App\Modules\Career\Http\Controllers\CareerEventController;
use App\Modules\Career\Http\Controllers\CareerHistoryController;
use App\Modules\Career\Http\Controllers\ContractController;
use App\Modules\Career\Http\Controllers\ContractTypeController;
use App\Modules\Core\Audit\AuditLogController;
use App\Modules\Core\Http\HealthController;
use App\Modules\Discipline\Http\Controllers\AwardController;
use App\Modules\Discipline\Http\Controllers\DisciplinaryCaseController;
use App\Modules\Edge\Http\Controllers\EdgeNodeController;
use App\Modules\Edge\Http\Controllers\EdgeSyncController;
use App\Modules\Edge\Http\Controllers\SyncBatchController;
use App\Modules\Exits\Http\Controllers\EmployeeExitController;
use App\Modules\Identity\Http\Controllers\Admin\RoleController;
use App\Modules\Identity\Http\Controllers\Admin\UserController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Leave\Http\Controllers\LeaveBalanceController;
use App\Modules\Leave\Http\Controllers\LeaveRequestController;
use App\Modules\Leave\Http\Controllers\LeaveTypeController;
use App\Modules\Leave\Http\Controllers\MyLeaveController;
use App\Modules\Missions\Http\Controllers\MissionController;
use App\Modules\Missions\Http\Controllers\MissionExpenseController;
use App\Modules\Missions\Http\Controllers\MissionParticipantController;
use App\Modules\Missions\Http\Controllers\MissionReportController;
use App\Modules\Organization\Http\Controllers\DepartmentController;
use App\Modules\Organization\Http\Controllers\JobCategoryController;
use App\Modules\Organization\Http\Controllers\JobGradeController;
use App\Modules\Organization\Http\Controllers\OrganizationController;
use App\Modules\Organization\Http\Controllers\OrgUnitTypeController;
use App\Modules\Organization\Http\Controllers\PlatformOrganizationController;
use App\Modules\Organization\Http\Controllers\PositionController;
use App\Modules\Organization\Http\Controllers\ReferenceValueController;
use App\Modules\Organization\Http\Controllers\SettingController;
use App\Modules\Organization\Http\Controllers\SiteController;
use App\Modules\Payroll\Http\Controllers\CurrencyRateController;
use App\Modules\Payroll\Http\Controllers\EmployeeCompensationController;
use App\Modules\Payroll\Http\Controllers\EmployeePaymentMethodController;
use App\Modules\Payroll\Http\Controllers\PaymentBatchController;
use App\Modules\Payroll\Http\Controllers\PayrollAdjustmentController;
use App\Modules\Payroll\Http\Controllers\PayrollComponentController;
use App\Modules\Payroll\Http\Controllers\PayrollPeriodController;
use App\Modules\Payroll\Http\Controllers\PayrollRuleController;
use App\Modules\Payroll\Http\Controllers\PayrollRunController;
use App\Modules\Payroll\Http\Controllers\PayslipController;
use App\Modules\Payroll\Http\Controllers\SalaryGridController;
use App\Modules\Payroll\Http\Controllers\SalaryScaleController;
use App\Modules\Performance\Http\Controllers\PerformanceCriterionController;
use App\Modules\Performance\Http\Controllers\PerformanceCycleController;
use App\Modules\Performance\Http\Controllers\PerformanceObjectiveController;
use App\Modules\Performance\Http\Controllers\PerformanceReviewController;
use App\Modules\Personnel\Http\Controllers\DocumentController;
use App\Modules\Personnel\Http\Controllers\DocumentTypeController;
use App\Modules\Personnel\Http\Controllers\EmployeeController;
use App\Modules\Recruitment\Http\Controllers\ApplicationController;
use App\Modules\Recruitment\Http\Controllers\CandidateController;
use App\Modules\Recruitment\Http\Controllers\CandidateEvaluationController;
use App\Modules\Recruitment\Http\Controllers\RecruitmentNeedController;
use App\Modules\Recruitment\Http\Controllers\RecruitmentOfferController;
use App\Modules\Recruitment\Http\Controllers\RecruitmentPlanController;
use App\Modules\Reporting\Http\Controllers\DataExportController;
use App\Modules\Reporting\Http\Controllers\ReportController;
use App\Modules\Training\Http\Controllers\CompetencyController;
use App\Modules\Training\Http\Controllers\EmployeeCertificationController;
use App\Modules\Training\Http\Controllers\EmployeeCompetencyController;
use App\Modules\Training\Http\Controllers\EmployeeTrainingController;
use App\Modules\Training\Http\Controllers\TrainingNeedController;
use App\Modules\Training\Http\Controllers\TrainingProgramController;
use App\Modules\Training\Http\Controllers\TrainingSessionController;
use App\Modules\Workflow\Http\Controllers\InboxController;
use App\Modules\Workflow\Http\Controllers\WorkflowDefinitionController;
use App\Modules\Workflow\Http\Controllers\WorkflowStepController;
use Illuminate\Support\Facades\Route;

/*
| API SIGRH v1 — docs/architecture/03-specification-api.md et openapi.yaml.
| Préfixe /api/v1 (bootstrap/app.php).
*/

Route::get('health', HealthController::class)->name('health');

// ---------------------------------------------------------------- authentification (public)
Route::middleware('throttle:login')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('auth/mfa/verify', [AuthController::class, 'verifyMfa'])->name('auth.mfa.verify');
});
Route::middleware('throttle:password')->group(function () {
    Route::post('auth/password/forgot', [AuthController::class, 'forgotPassword'])->name('auth.password.forgot');
    Route::post('auth/password/check', [AuthController::class, 'inspectResetToken'])->name('auth.password.check');
    Route::post('auth/password/reset', [AuthController::class, 'resetPassword'])->name('auth.password.reset');
});

// Synchronisation Edge (M18) : authentifiée par la clé du serveur Edge, pas par un compte.
Route::middleware('throttle:edge')->group(function () {
    Route::post('edge/sync', [EdgeSyncController::class, 'sync'])->name('edge.sync');
    Route::get('edge/config', [EdgeSyncController::class, 'config'])->name('edge.config');
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    // Routes utilisables sans institution active (compte national sans rattachement).
    Route::middleware('organization:optional')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::put('me/locale', [MeController::class, 'updateLocale'])->name('me.locale');
        Route::put('me/password', [MeController::class, 'changePassword'])->middleware('throttle:password')->name('me.password');
        Route::get('me/mfa', [MeController::class, 'mfaStatus'])->name('me.mfa');
        Route::post('me/mfa/setup', [MeController::class, 'mfaSetup'])->name('me.mfa.setup');
        Route::post('me/mfa/confirm', [MeController::class, 'mfaConfirm'])->middleware('throttle:mfa')->name('me.mfa.confirm');
        Route::post('me/mfa/disable', [MeController::class, 'mfaDisable'])->middleware('throttle:mfa')->name('me.mfa.disable');
        Route::post('me/mfa/recovery-codes', [MeController::class, 'mfaRecoveryCodes'])->middleware('throttle:mfa')->name('me.mfa.recovery');
        Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');
        Route::get('provinces', [OrganizationController::class, 'provinces'])->name('provinces.index');
        Route::get('currencies', [OrganizationController::class, 'currencies'])->name('currencies.index');

        // Administration nationale (multi-organisations).
        Route::get('platform/organizations', [PlatformOrganizationController::class, 'index'])->name('platform.organizations.index');
        Route::post('platform/organizations', [PlatformOrganizationController::class, 'store'])->name('platform.organizations.store');
        Route::patch('platform/organizations/{organization}', [PlatformOrganizationController::class, 'update'])->name('platform.organizations.update');
    });

    // Routes métier : institution active obligatoire.
    Route::middleware('organization')->group(function () {
        Route::get('organizations/current', [OrganizationController::class, 'current'])->name('organizations.current');
        Route::get('organizations/{organization}', [OrganizationController::class, 'show'])
            ->whereUuid('organization')->name('organizations.show');

        // M02 Organisation et structure administrative
        Route::apiResource('sites', SiteController::class);
        Route::apiResource('org-unit-types', OrgUnitTypeController::class)->parameters(['org-unit-types' => 'id']);
        Route::post('departments/{department}/close', [DepartmentController::class, 'close'])->name('departments.close');
        Route::apiResource('departments', DepartmentController::class);
        Route::apiResource('job-categories', JobCategoryController::class)->parameters(['job-categories' => 'id']);
        Route::apiResource('job-grades', JobGradeController::class)->parameters(['job-grades' => 'id']);
        Route::apiResource('positions', PositionController::class);

        // M01 Administration : utilisateurs, rôles, permissions
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
        Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::put('users/{user}/roles', [UserController::class, 'updateRoles'])->name('users.roles');
        Route::post('users/{user}/unlock', [UserController::class, 'unlock'])->name('users.unlock');
        Route::post('users/{user}/reset-mfa', [UserController::class, 'resetMfa'])->name('users.reset_mfa');
        Route::post('users/{user}/invitation', [UserController::class, 'resendInvitation'])->name('users.invitation');
        Route::get('permissions', [RoleController::class, 'permissions'])->name('permissions.index');
        Route::apiResource('roles', RoleController::class);

        // M01 Paramètres : listes de valeurs et paramètres versionnés
        Route::apiResource('reference-values', ReferenceValueController::class)->parameters(['reference-values' => 'id']);
        Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
        Route::get('settings/rdc-defaults', [SettingController::class, 'rdcDefaults'])->name('settings.rdc_defaults');
        Route::post('settings/rdc-defaults', [SettingController::class, 'applyRdcDefaults'])->name('settings.rdc_defaults.apply');
        Route::put('settings/{key}', [SettingController::class, 'update'])->where('key', '[a-z_.]+')->name('settings.update');

        // M03 Dossiers agents
        Route::get('employees/lookup', [EmployeeController::class, 'lookup'])->name('employees.lookup');
        Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::post('employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
        Route::patch('employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::post('employees/{employee}/status', [EmployeeController::class, 'changeStatus'])->name('employees.status');
        Route::put('employees/{employee}/account', [EmployeeController::class, 'linkAccount'])->name('employees.account');
        Route::post('employees/{employee}/contacts', [EmployeeController::class, 'storeContact'])->name('employees.contacts.store');
        Route::patch('employees/{employee}/contacts/{contact}', [EmployeeController::class, 'updateContact'])->name('employees.contacts.update');
        Route::delete('employees/{employee}/contacts/{contact}', [EmployeeController::class, 'destroyContact'])->name('employees.contacts.destroy');

        // M16 Gestion documentaire
        Route::apiResource('document-types', DocumentTypeController::class)->parameters(['document-types' => 'id']);
        Route::get('documents/missing', [DocumentController::class, 'missing'])->name('documents.missing');
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
        Route::patch('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
        Route::post('documents/{document}/versions', [DocumentController::class, 'newVersion'])->name('documents.version');
        Route::post('documents/{document}/archive', [DocumentController::class, 'archive'])->name('documents.archive');
        Route::get('documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');

        // M05 Contrats et statuts
        Route::apiResource('contract-types', ContractTypeController::class)->parameters(['contract-types' => 'id']);
        Route::post('contracts/{id}/renew', [ContractController::class, 'renew'])->name('contracts.renew');
        Route::post('contracts/{id}/{action}', [ContractController::class, 'action'])
            ->whereIn('action', ['submit', 'approve', 'suspend', 'resume', 'end', 'terminate', 'cancel'])->name('contracts.action');
        Route::apiResource('contracts', ContractController::class)->parameters(['contracts' => 'id']);

        // M06 Carrières
        Route::post('career-events/{id}/submit', [CareerEventController::class, 'submit'])->name('career-events.submit');
        Route::post('career-events/{id}/approve', [CareerEventController::class, 'approve'])->name('career-events.approve');
        Route::post('career-events/{id}/reject', [CareerEventController::class, 'reject'])->name('career-events.reject');
        Route::post('career-events/{id}/cancel', [CareerEventController::class, 'cancel'])->name('career-events.cancel');
        Route::apiResource('career-events', CareerEventController::class)->parameters(['career-events' => 'id']);
        Route::get('employees/{employee}/career', [CareerHistoryController::class, 'show'])->whereUuid('employee')->name('employees.career');
        Route::get('me/career', [CareerHistoryController::class, 'mine'])->name('me.career');

        // M07 Temps et présences
        foreach ([
            'teams' => TeamController::class, 'team-members' => TeamMemberController::class, 'public-holidays' => PublicHolidayController::class,
            'work-schedules' => WorkScheduleController::class, 'work-shifts' => WorkShiftController::class,
            'employee-schedules' => EmployeeScheduleController::class, 'shift-assignments' => ShiftAssignmentController::class,
            'attendance-devices' => AttendanceDeviceController::class, 'device-enrollments' => DeviceEnrollmentController::class,
            'absence-records' => AbsenceRecordController::class,
        ] as $uri => $controller) {
            Route::apiResource($uri, $controller)->parameters([$uri => 'id']);
        }
        Route::post('attendance-events/import', [AttendanceEventController::class, 'import'])->name('attendance-events.import');
        Route::post('attendance-events/{id}/match', [AttendanceEventController::class, 'match'])->name('attendance-events.match');
        Route::post('attendance-events/{id}/adjust', [AttendanceEventController::class, 'adjust'])->name('attendance-events.adjust');
        Route::apiResource('attendance-events', AttendanceEventController::class)->only(['index', 'show', 'store'])->parameters(['attendance-events' => 'id']);
        Route::post('attendance-adjustments/{id}/approve', [AttendanceAdjustmentController::class, 'approve'])->name('attendance-adjustments.approve');
        Route::post('attendance-adjustments/{id}/reject', [AttendanceAdjustmentController::class, 'reject'])->name('attendance-adjustments.reject');
        Route::post('attendance-adjustments/{id}/cancel', [AttendanceAdjustmentController::class, 'cancel'])->name('attendance-adjustments.cancel');
        Route::apiResource('attendance-adjustments', AttendanceAdjustmentController::class)->parameters(['attendance-adjustments' => 'id']);
        Route::post('overtime-records/{id}/approve', [OvertimeRecordController::class, 'approve'])->name('overtime-records.approve');
        Route::post('overtime-records/{id}/reject', [OvertimeRecordController::class, 'reject'])->name('overtime-records.reject');
        Route::apiResource('overtime-records', OvertimeRecordController::class)->parameters(['overtime-records' => 'id']);
        Route::get('attendance-summaries/monthly', [AttendanceSummaryController::class, 'monthly'])->name('attendance-summaries.monthly');
        Route::post('attendance-summaries/consolidate', [AttendanceSummaryController::class, 'consolidate'])->name('attendance-summaries.consolidate');
        Route::post('attendance-summaries/validate', [AttendanceSummaryController::class, 'validateDays'])->name('attendance-summaries.validate');
        Route::post('attendance-summaries/{id}/validate', [AttendanceSummaryController::class, 'validateOne'])->name('attendance-summaries.validate-one');
        Route::get('attendance-summaries', [AttendanceSummaryController::class, 'index'])->name('attendance-summaries.index');
        Route::get('attendance-summaries/{id}', [AttendanceSummaryController::class, 'show'])->name('attendance-summaries.show');
        Route::get('me/attendance', [MyAttendanceController::class, 'show'])->name('me.attendance');
        Route::post('me/attendance/check', [MyAttendanceController::class, 'check'])->name('me.attendance.check');
        Route::post('me/attendance/adjustments', [MyAttendanceController::class, 'requestAdjustment'])->name('me.attendance.adjustments');

        // Circuits de validation (§6) et boîte de validation
        Route::apiResource('workflow-definitions', WorkflowDefinitionController::class)->parameters(['workflow-definitions' => 'id']);
        Route::apiResource('workflow-steps', WorkflowStepController::class)->parameters(['workflow-steps' => 'id']);
        Route::get('workflow/inbox', [InboxController::class, 'index'])->name('workflow.inbox');

        // M08 Congés et permissions
        Route::apiResource('leave-types', LeaveTypeController::class)->parameters(['leave-types' => 'id']);
        foreach (['submit' => 'submit', 'approve' => 'approve', 'reject' => 'reject', 'return' => 'sendBack', 'cancel' => 'cancel', 'interrupt' => 'interrupt'] as $uri => $method) {
            Route::post("leave-requests/{id}/{$uri}", [LeaveRequestController::class, $method])->name("leave-requests.{$uri}");
        }
        Route::apiResource('leave-requests', LeaveRequestController::class)->parameters(['leave-requests' => 'id']);
        Route::get('leave-balances', [LeaveBalanceController::class, 'index'])->name('leave-balances.index');
        Route::post('leave-balances/grant', [LeaveBalanceController::class, 'grant'])->name('leave-balances.grant');
        Route::post('leave-balances/carry-over', [LeaveBalanceController::class, 'carryOver'])->name('leave-balances.carry-over');
        Route::get('leave-movements', [LeaveBalanceController::class, 'movements'])->name('leave-movements.index');
        Route::post('leave-movements', [LeaveBalanceController::class, 'storeMovement'])->name('leave-movements.store');
        Route::get('me/leave', [MyLeaveController::class, 'show'])->name('me.leave');
        Route::post('me/leave-requests', [MyLeaveController::class, 'store'])->name('me.leave-requests.store');

        // M09-M10 Paie intégrée et avantages
        foreach (['currency-rates' => CurrencyRateController::class, 'salary-grids' => SalaryGridController::class, 'salary-scales' => SalaryScaleController::class,
            'payroll-components' => PayrollComponentController::class, 'payroll-rules' => PayrollRuleController::class,
            'employee-compensations' => EmployeeCompensationController::class, 'employee-payment-methods' => EmployeePaymentMethodController::class,
            'payroll-periods' => PayrollPeriodController::class, 'payroll-adjustments' => PayrollAdjustmentController::class] as $uri => $controller) {
            Route::apiResource($uri, $controller)->parameters([$uri => 'id']);
        }
        Route::post('salary-grids/{id}/approve', [SalaryGridController::class, 'approve'])->name('salary-grids.approve');
        Route::post('salary-grids/{id}/retire', [SalaryGridController::class, 'retire'])->name('salary-grids.retire');
        Route::get('payroll-rule-variables', [PayrollRuleController::class, 'variables'])->name('payroll-rules.variables');
        Route::post('payroll-rules/{id}/approve', [PayrollRuleController::class, 'approve'])->name('payroll-rules.approve');
        Route::post('payroll-rules/{id}/retire', [PayrollRuleController::class, 'retire'])->name('payroll-rules.retire');
        Route::post('payroll-rules/{id}/new-version', [PayrollRuleController::class, 'newVersion'])->name('payroll-rules.new-version');
        Route::post('employee-compensations/{id}/approve', [EmployeeCompensationController::class, 'approve'])->name('employee-compensations.approve');
        Route::post('employee-compensations/{id}/end', [EmployeeCompensationController::class, 'end'])->name('employee-compensations.end');
        Route::post('employee-compensations/{id}/cancel', [EmployeeCompensationController::class, 'cancel'])->name('employee-compensations.cancel');
        Route::post('employee-payment-methods/{id}/verify', [EmployeePaymentMethodController::class, 'verify'])->name('employee-payment-methods.verify');
        Route::post('payroll-periods/{id}/lock', [PayrollPeriodController::class, 'lock'])->name('payroll-periods.lock');
        Route::post('payroll-periods/{id}/unlock', [PayrollPeriodController::class, 'unlock'])->name('payroll-periods.unlock');
        Route::get('payroll-periods/{id}/readiness', [PayrollPeriodController::class, 'readiness'])->name('payroll-periods.readiness');
        Route::post('payroll-periods/{id}/sync-waivers', [PayrollPeriodController::class, 'waive'])->name('payroll-periods.sync-waivers');
        Route::post('payroll-adjustments/{id}/approve', [PayrollAdjustmentController::class, 'approve'])->name('payroll-adjustments.approve');
        Route::post('payroll-adjustments/{id}/reject', [PayrollAdjustmentController::class, 'reject'])->name('payroll-adjustments.reject');
        Route::post('payroll-adjustments/{id}/cancel', [PayrollAdjustmentController::class, 'cancel'])->name('payroll-adjustments.cancel');
        Route::get('payroll-runs', [PayrollRunController::class, 'index'])->name('payroll-runs.index');
        Route::post('payroll-runs', [PayrollRunController::class, 'store'])->name('payroll-runs.store');
        Route::get('payroll-runs/{id}', [PayrollRunController::class, 'show'])->name('payroll-runs.show');
        Route::get('payroll-runs/{id}/items', [PayrollRunController::class, 'items'])->name('payroll-runs.items');
        foreach (['calculate' => 'calculate', 'submit' => 'submit', 'approve' => 'approve', 'return' => 'sendBack', 'reject' => 'reject', 'close' => 'close', 'cancel' => 'cancel'] as $uri => $method) {
            Route::post("payroll-runs/{id}/{$uri}", [PayrollRunController::class, $method])->name("payroll-runs.{$uri}");
        }
        Route::post('payroll-runs/{id}/payment-batches', [PaymentBatchController::class, 'generate'])->name('payroll-runs.payment-batches');
        Route::get('payroll-run-items/{id}', [PayslipController::class, 'item'])->name('payroll-run-items.show');
        Route::post('payroll-run-items/{id}/exclude', [PayslipController::class, 'exclude'])->name('payroll-run-items.exclude');
        Route::post('payroll-run-items/{id}/include', [PayslipController::class, 'include'])->name('payroll-run-items.include');
        Route::get('payslips/{id}', [PayslipController::class, 'show'])->name('payslips.show');
        Route::get('payment-batches', [PaymentBatchController::class, 'index'])->name('payment-batches.index');
        Route::get('payment-batches/{id}', [PaymentBatchController::class, 'show'])->name('payment-batches.show');
        foreach (['approve', 'cancel', 'confirm'] as $action) {
            Route::post("payment-batches/{id}/{$action}", [PaymentBatchController::class, $action])->name("payment-batches.{$action}");
        }
        Route::get('payment-batches/{id}/export', [PaymentBatchController::class, 'export'])->name('payment-batches.export');
        Route::get('me/payslips', [PayslipController::class, 'mine'])->name('me.payslips');
        Route::get('me/payslips/{id}', [PayslipController::class, 'showMine'])->name('me.payslips.show');

        // M04 Recrutement
        Route::post('recruitment-plans/{id}/{action}', [RecruitmentPlanController::class, 'transition'])
            ->whereIn('action', ['submit', 'approve', 'close'])->name('recruitment-plans.transition');
        Route::apiResource('recruitment-plans', RecruitmentPlanController::class)->parameters(['recruitment-plans' => 'id']);
        Route::post('recruitment-needs/{id}/validate', [RecruitmentNeedController::class, 'validateNeed'])->name('recruitment-needs.validate');
        Route::post('recruitment-needs/{id}/reject', [RecruitmentNeedController::class, 'reject'])->name('recruitment-needs.reject');
        Route::post('recruitment-needs/{id}/cancel', [RecruitmentNeedController::class, 'cancel'])->name('recruitment-needs.cancel');
        Route::apiResource('recruitment-needs', RecruitmentNeedController::class)->parameters(['recruitment-needs' => 'id']);
        Route::post('recruitment-offers/{id}/rank', [RecruitmentOfferController::class, 'rank'])->name('recruitment-offers.rank');
        Route::post('recruitment-offers/{id}/{action}', [RecruitmentOfferController::class, 'transition'])
            ->whereIn('action', ['publish', 'close', 'selection', 'complete', 'cancel'])->name('recruitment-offers.transition');
        Route::apiResource('recruitment-offers', RecruitmentOfferController::class)->parameters(['recruitment-offers' => 'id']);
        Route::apiResource('candidates', CandidateController::class)->parameters(['candidates' => 'id']);
        foreach (['shortlist', 'select', 'reject', 'withdraw', 'hire'] as $action) {
            Route::post("applications/{id}/{$action}", [ApplicationController::class, $action])->name("applications.{$action}");
        }
        Route::get('applications/{id}/engagement', [ApplicationController::class, 'engagement'])->name('applications.engagement');
        Route::apiResource('applications', ApplicationController::class)->parameters(['applications' => 'id']);
        Route::apiResource('candidate-evaluations', CandidateEvaluationController::class)->parameters(['candidate-evaluations' => 'id']);

        // M11 Formations et compétences
        Route::apiResource('competencies', CompetencyController::class)->parameters(['competencies' => 'id']);
        Route::get('competency-matrix', [EmployeeCompetencyController::class, 'matrix'])->name('competency-matrix');
        Route::apiResource('employee-competencies', EmployeeCompetencyController::class)->parameters(['employee-competencies' => 'id']);
        Route::apiResource('training-programs', TrainingProgramController::class)->parameters(['training-programs' => 'id']);
        Route::post('training-sessions/{id}/{action}', [TrainingSessionController::class, 'transition'])
            ->whereIn('action', ['open', 'start', 'complete', 'cancel'])->name('training-sessions.transition');
        Route::apiResource('training-sessions', TrainingSessionController::class)->parameters(['training-sessions' => 'id']);
        Route::post('employee-trainings/{id}/result', [EmployeeTrainingController::class, 'result'])->name('employee-trainings.result');
        Route::post('employee-trainings/{id}/cancel', [EmployeeTrainingController::class, 'cancel'])->name('employee-trainings.cancel');
        Route::apiResource('employee-trainings', EmployeeTrainingController::class)->parameters(['employee-trainings' => 'id']);
        Route::apiResource('employee-certifications', EmployeeCertificationController::class)->parameters(['employee-certifications' => 'id']);
        Route::post('training-needs/{id}/{action}', [TrainingNeedController::class, 'transition'])
            ->whereIn('action', ['plan', 'address', 'dismiss'])->name('training-needs.transition');
        Route::apiResource('training-needs', TrainingNeedController::class)->parameters(['training-needs' => 'id']);
        Route::get('me/trainings', [EmployeeTrainingController::class, 'mine'])->name('me.trainings');

        // M12 Évaluations des performances
        Route::post('performance-cycles/{id}/{action}', [PerformanceCycleController::class, 'transition'])
            ->whereIn('action', ['objectives', 'start', 'review', 'close'])->name('performance-cycles.transition');
        Route::apiResource('performance-cycles', PerformanceCycleController::class)->parameters(['performance-cycles' => 'id']);
        Route::apiResource('performance-criteria', PerformanceCriterionController::class)->parameters(['performance-criteria' => 'id']);
        Route::post('performance-objectives/{id}/agree', [PerformanceObjectiveController::class, 'agree'])->name('performance-objectives.agree');
        Route::post('performance-objectives/{id}/assess', [PerformanceObjectiveController::class, 'assess'])->name('performance-objectives.assess');
        Route::post('performance-objectives/{id}/cancel', [PerformanceObjectiveController::class, 'cancel'])->name('performance-objectives.cancel');
        Route::apiResource('performance-objectives', PerformanceObjectiveController::class)->parameters(['performance-objectives' => 'id']);
        Route::put('performance-reviews/{id}/scores', [PerformanceReviewController::class, 'scores'])->name('performance-reviews.scores');
        Route::post('performance-reviews/{id}/submit', [PerformanceReviewController::class, 'submit'])->name('performance-reviews.submit');
        Route::post('performance-reviews/{id}/finalize', [PerformanceReviewController::class, 'finalize'])->name('performance-reviews.finalize');
        Route::apiResource('performance-reviews', PerformanceReviewController::class)->parameters(['performance-reviews' => 'id']);
        Route::get('me/performance-reviews', [PerformanceReviewController::class, 'mine'])->name('me.performance-reviews');
        Route::post('me/performance-reviews', [PerformanceReviewController::class, 'storeMine'])->name('me.performance-reviews.store');
        Route::get('me/performance-reviews/{id}', [PerformanceReviewController::class, 'showMine'])->name('me.performance-reviews.show');
        Route::put('me/performance-reviews/{id}/scores', [PerformanceReviewController::class, 'scoresMine'])->name('me.performance-reviews.scores');
        Route::post('me/performance-reviews/{id}/submit', [PerformanceReviewController::class, 'submitMine'])->name('me.performance-reviews.submit');
        Route::post('me/performance-reviews/{id}/{response}', [PerformanceReviewController::class, 'respondMine'])
            ->whereIn('response', ['acknowledge', 'contest'])->name('me.performance-reviews.respond');

        // M14 Discipline et distinctions (données sensibles)
        Route::post('disciplinary-cases/{id}/hearing', [DisciplinaryCaseController::class, 'hearing'])->name('disciplinary-cases.hearing');
        Route::post('disciplinary-cases/{id}/decisions', [DisciplinaryCaseController::class, 'decide'])->name('disciplinary-cases.decide');
        Route::post('disciplinary-cases/{id}/{action}', [DisciplinaryCaseController::class, 'transition'])
            ->whereIn('action', ['deliberate', 'appeal', 'close', 'dismiss'])->name('disciplinary-cases.transition');
        Route::apiResource('disciplinary-cases', DisciplinaryCaseController::class)->parameters(['disciplinary-cases' => 'id']);
        Route::apiResource('awards', AwardController::class)->parameters(['awards' => 'id']);

        // M13 Missions
        Route::post('missions/{id}/submit', [MissionController::class, 'submit'])->name('missions.submit');
        Route::post('missions/{id}/cancel', [MissionController::class, 'cancel'])->name('missions.cancel');
        Route::post('missions/{id}/{action}', [MissionController::class, 'action'])
            ->whereIn('action', ['approve', 'reject', 'send-back', 'start', 'complete', 'close'])->name('missions.action');
        Route::apiResource('missions', MissionController::class)->parameters(['missions' => 'id']);
        Route::apiResource('mission-participants', MissionParticipantController::class)->parameters(['mission-participants' => 'id']);
        Route::post('mission-expenses/{id}/{decision}', [MissionExpenseController::class, 'review'])
            ->whereIn('decision', ['accept', 'reject'])->name('mission-expenses.review');
        Route::apiResource('mission-expenses', MissionExpenseController::class)->parameters(['mission-expenses' => 'id']);
        Route::post('mission-reports/{id}/accept', [MissionReportController::class, 'accept'])->name('mission-reports.accept');
        Route::apiResource('mission-reports', MissionReportController::class)->parameters(['mission-reports' => 'id']);
        Route::get('me/missions', [MissionController::class, 'mine'])->name('me.missions');
        Route::post('me/missions/{id}/reports', [MissionController::class, 'reportMine'])->name('me.missions.report');

        // M15 Départs et retraites
        Route::get('retirement-forecast', [EmployeeExitController::class, 'forecast'])->name('retirement-forecast');
        Route::post('employee-exits/{id}/validate', [EmployeeExitController::class, 'validateExit'])->name('employee-exits.validate');
        Route::post('employee-exits/{id}/settle', [EmployeeExitController::class, 'settle'])->name('employee-exits.settle');
        Route::post('employee-exits/{id}/archive', [EmployeeExitController::class, 'archive'])->name('employee-exits.archive');
        Route::post('employee-exits/{id}/cancel', [EmployeeExitController::class, 'cancel'])->name('employee-exits.cancel');
        Route::apiResource('employee-exits', EmployeeExitController::class)->parameters(['employee-exits' => 'id']);

        // M17 Reporting et exports contrôlés
        foreach (['overview', 'workforce', 'positions', 'attendance', 'retirements'] as $report) {
            Route::get("reports/{$report}", [ReportController::class, $report])->name("reports.{$report}");
        }
        Route::get('data-exports', [DataExportController::class, 'index'])->name('data-exports.index');
        Route::post('data-exports', [DataExportController::class, 'store'])->name('data-exports.store');
        Route::get('data-exports/{id}/download', [DataExportController::class, 'download'])->name('data-exports.download');

        // M18 Audit et serveurs Edge
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::post('edge-nodes/{id}/key', [EdgeNodeController::class, 'issueKey'])->name('edge-nodes.key');
        Route::apiResource('edge-nodes', EdgeNodeController::class)->parameters(['edge-nodes' => 'id']);
        Route::get('sync-batches', [SyncBatchController::class, 'index'])->name('sync-batches.index');
        Route::get('sync-batches/{id}', [SyncBatchController::class, 'show'])->name('sync-batches.show');

        // Portail agent (§4) : mon dossier et mes documents
        Route::get('me/employee', [EmployeeController::class, 'mine'])->name('me.employee');
        Route::get('me/documents', [DocumentController::class, 'mine'])->name('me.documents');
        Route::get('me/documents/{document}/download', [DocumentController::class, 'downloadMine'])->name('me.documents.download');
    });
});
