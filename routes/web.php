<?php

use App\Http\Controllers\AccommodationAssignmentController;
use App\Http\Controllers\AccommodationController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CompanyAssignmentController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectAssignmentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDemandController;
use App\Http\Controllers\PromptEngineController;
use App\Http\Controllers\RecruitmentAnalyticsController;
use App\Http\Controllers\RecruitmentConsentController;
use App\Http\Controllers\RecruitmentProcessController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RotationController;
use App\Http\Controllers\SystemActionsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserRoleController;
use App\Http\Controllers\VehicleAssignmentController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\WeeklyOverviewController;
use Illuminate\Support\Facades\Route;

// review
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Homepage - normal Laravel route (can have auth, middleware, etc.)
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return view('welcome');
})->name('home');

// Publiczny formularz rekrutacyjny (bez autoryzacji)
Route::get('/rekrutacja', function () {
    return view('recruitment.apply');
})->name('recruitment.apply');

Route::prefix('rekrutacja')->name('recruitment.')->group(function () {
    Route::get('/rodo', [RecruitmentConsentController::class, 'rodo'])->name('rodo');
    Route::get('/zgoda-rekrutacja', [RecruitmentConsentController::class, 'recruitmentProcessing'])->name('consent.recruitment');
    Route::get('/zgoda-marketingowa', [RecruitmentConsentController::class, 'marketing'])->name('consent.marketing');
});

// ui build helper
Route::get('/2', function () {
    return view('welcome2');
})->name('home2');

Route::middleware(['auth', 'verified', 'role.required', 'permission.check'])->group(function () {

    // ===== ACTION ROUTES =====
    // IMPORTANT: Action routes MUST be defined BEFORE resource routes to avoid route conflicts
    // Laravel matches routes in order, so specific routes (like /prepare) must come before parameterized routes (like /{id})

    Route::group(['defaults' => ['permission_type' => 'action']], function () {
        // System actions
        Route::post('/system-actions/clear-permissions', [SystemActionsController::class, 'clearPermissions'])
            ->name('system-actions.clear-permissions')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/sync-permissions', [SystemActionsController::class, 'syncPermissions'])
            ->name('system-actions.sync-permissions')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/run-migrations', [SystemActionsController::class, 'runMigrations'])
            ->name('system-actions.run-migrations')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/debug-on', [SystemActionsController::class, 'debugOn'])
            ->name('system-actions.debug-on')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/debug-off', [SystemActionsController::class, 'debugOff'])
            ->name('system-actions.debug-off')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/clear-cache', [SystemActionsController::class, 'clearCache'])
            ->name('system-actions.clear-cache')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/sync-location-purposes', [SystemActionsController::class, 'syncLocationPurposes'])
            ->name('system-actions.sync-location-purposes')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/fix-location-names', [SystemActionsController::class, 'fixLocationNames'])
            ->name('system-actions.fix-location-names')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/sync-work-items', [SystemActionsController::class, 'syncWorkItems'])
            ->name('system-actions.sync-work-items')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/backfill-meeting-types', [SystemActionsController::class, 'backfillMeetingTypes'])
            ->name('system-actions.backfill-meeting-types')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/backfill-paid-labor-costs', [SystemActionsController::class, 'backfillPaidLaborCosts'])
            ->name('system-actions.backfill-paid-labor-costs')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/normalize-bank-transaction-fields/preview', [SystemActionsController::class, 'previewNormalizeBankTransactionFields'])
            ->name('system-actions.normalize-bank-transaction-fields.preview')
            ->defaults('resource', 'system-actions');

        Route::post('/system-actions/normalize-bank-transaction-fields/apply', [SystemActionsController::class, 'applyNormalizeBankTransactionFields'])
            ->name('system-actions.normalize-bank-transaction-fields.apply')
            ->defaults('resource', 'system-actions');

        Route::get('/system-actions/backup-database', [SystemActionsController::class, 'backupDatabase'])
            ->name('system-actions.backup-database')
            ->defaults('resource', 'system-actions');

        Route::get('/system-actions/documents/merge', [\App\Http\Controllers\DocumentSystemActionController::class, 'mergeForm'])
            ->name('system-actions.documents.merge')
            ->defaults('resource', 'system-actions');
        Route::post('/system-actions/documents/merge/plan', [\App\Http\Controllers\DocumentSystemActionController::class, 'mergePlan'])
            ->name('system-actions.documents.merge.plan')
            ->defaults('resource', 'system-actions');
        Route::post('/system-actions/documents/merge/chunk', [\App\Http\Controllers\DocumentSystemActionController::class, 'mergeChunk'])
            ->name('system-actions.documents.merge.chunk')
            ->defaults('resource', 'system-actions');
        Route::get('/system-actions/documents/destroy', [\App\Http\Controllers\DocumentSystemActionController::class, 'destroyForm'])
            ->name('system-actions.documents.destroy')
            ->defaults('resource', 'system-actions');
        Route::post('/system-actions/documents/destroy', [\App\Http\Controllers\DocumentSystemActionController::class, 'destroy'])
            ->name('system-actions.documents.destroy.store')
            ->defaults('resource', 'system-actions');
        // Return Trips Actions - MUST BE BEFORE resource routes to avoid route conflict
        Route::post('return-trips/prepare', [\App\Http\Controllers\ReturnTripController::class, 'prepareFromForm'])
            ->name('return-trips.prepare-form')
            ->defaults('resource', 'return-trips');
        Route::get('return-trips/prepare', [\App\Http\Controllers\ReturnTripController::class, 'prepare'])
            ->name('return-trips.prepare')
            ->defaults('resource', 'return-trips');
        Route::match(['get', 'post'], 'return-trips/store-v2', [\App\Http\Controllers\ReturnTripController::class, 'storeV2'])
            ->name('return-trips.store-v2')
            ->defaults('resource', 'return-trips');

        Route::post('vehicle-repairs/prepare', [\App\Http\Controllers\VehicleRepairController::class, 'prepareFromForm'])
            ->name('vehicle-repairs.prepare-form')
            ->defaults('resource', 'vehicle-repairs');
        Route::get('vehicle-repairs/prepare', [\App\Http\Controllers\VehicleRepairController::class, 'prepare'])
            ->name('vehicle-repairs.prepare')
            ->defaults('resource', 'vehicle-repairs');
        Route::post('return-trips/{returnTrip}/cancel', [\App\Http\Controllers\ReturnTripController::class, 'cancel'])
            ->name('return-trips.cancel')
            ->defaults('resource', 'return-trips');
        Route::post('return-trips/{returnTrip}/participants/{employee}/remove', [\App\Http\Controllers\ReturnTripController::class, 'removeParticipant'])
            ->name('return-trips.participants.remove')
            ->defaults('resource', 'return-trips');
        Route::post('departures/{departure}/cancel', [\App\Http\Controllers\DepartureController::class, 'cancel'])
            ->name('departures.cancel')
            ->defaults('resource', 'departures');
        Route::get('departures/{departure}/prepare-cancellation', [\App\Http\Controllers\DepartureController::class, 'prepareCancellation'])
            ->name('departures.prepare-cancellation')
            ->defaults('resource', 'departures');
        Route::get('departures/{departure}/change-vehicle', [\App\Http\Controllers\DepartureController::class, 'changeVehicle'])
            ->name('departures.change-vehicle')
            ->defaults('resource', 'departures');
        Route::post('departures/{departure}/participants/{employee}/remove', [\App\Http\Controllers\DepartureController::class, 'removeParticipant'])
            ->name('departures.participants.remove')
            ->defaults('resource', 'departures');
        Route::get('departures/{departure}/participants/create', [\App\Http\Controllers\DepartureParticipantController::class, 'create'])
            ->name('departures.participants.create')
            ->defaults('resource', 'departures');
        Route::post('departures/{departure}/participants', [\App\Http\Controllers\DepartureParticipantController::class, 'store'])
            ->name('departures.participants.store')
            ->defaults('resource', 'departures');
        Route::get('departures/{departure}/participants/{employee}/edit', [\App\Http\Controllers\DepartureParticipantController::class, 'edit'])
            ->name('departures.participants.edit')
            ->defaults('resource', 'departures');
        Route::put('departures/{departure}/participants/{employee}', [\App\Http\Controllers\DepartureParticipantController::class, 'update'])
            ->name('departures.participants.update')
            ->defaults('resource', 'departures');
        Route::get('departures/{departure}/route-pdf', [\App\Http\Controllers\DepartureController::class, 'downloadRoutePdf'])
            ->name('departures.route-pdf')
            ->defaults('resource', 'departures');

        // New V2 departure form with Livewire
        Route::match(['get', 'post'], 'departures/store-v2', [\App\Http\Controllers\DepartureController::class, 'storeV2'])
            ->name('departures.store-v2')
            ->defaults('resource', 'departures');

        // Equipment Issues Actions
        Route::get('equipment-issues/{equipmentIssue}/return', [\App\Http\Controllers\EquipmentIssueController::class, 'returnForm'])
            ->name('equipment-issues.return')
            ->defaults('resource', 'equipment-issues');
        Route::post('equipment-issues/{equipmentIssue}/return', [\App\Http\Controllers\EquipmentIssueController::class, 'return'])
            ->name('equipment-issues.return.store')
            ->defaults('resource', 'equipment-issues');

        // Time Logs Actions
        Route::get('time-logs/monthly-grid', [\App\Http\Controllers\TimeLogController::class, 'monthlyGrid'])
            ->name('time-logs.monthly-grid')
            ->defaults('resource', 'time-logs');
        Route::get('time-logs/analytics', [\App\Http\Controllers\TimeLogController::class, 'analytics'])
            ->name('time-logs.analytics')
            ->defaults('resource', 'time-logs');
        Route::post('time-logs/bulk-update', [\App\Http\Controllers\TimeLogController::class, 'bulkUpdate'])
            ->name('time-logs.bulk-update')
            ->defaults('resource', 'time-logs');
        Route::get('time-logs/export-csv', [\App\Http\Controllers\TimeLogController::class, 'exportCsv'])
            ->name('time-logs.export-csv')
            ->defaults('resource', 'time-logs');

        // Payrolls Actions
        Route::get('payrolls/generate-batch', [\App\Http\Controllers\PayrollController::class, 'generateBatchForm'])
            ->name('payrolls.generate-batch')
            ->defaults('resource', 'payrolls');
        Route::post('payrolls/generate-batch', [\App\Http\Controllers\PayrollController::class, 'generateBatch'])
            ->name('payrolls.generate-batch.store')
            ->defaults('resource', 'payrolls');
        Route::post('payrolls/recalculate-all', [\App\Http\Controllers\PayrollController::class, 'recalculateAll'])
            ->name('payrolls.recalculate-all')
            ->defaults('resource', 'payrolls');
        Route::post('payrolls/{payroll}/recalculate', [\App\Http\Controllers\PayrollController::class, 'recalculate'])
            ->name('payrolls.recalculate')
            ->defaults('resource', 'payrolls');

        // Task actions
        Route::post('tasks/{task}/mark-in-progress', [\App\Http\Controllers\TaskController::class, 'markInProgress'])
            ->name('tasks.mark-in-progress')
            ->defaults('resource', 'tasks');
        Route::post('tasks/{task}/mark-completed', [\App\Http\Controllers\TaskController::class, 'markCompleted'])
            ->name('tasks.mark-completed')
            ->defaults('resource', 'tasks');
        Route::post('tasks/{task}/toggle-done', [\App\Http\Controllers\TaskController::class, 'toggleDone'])
            ->name('tasks.toggle-done')
            ->defaults('resource', 'tasks');
        Route::post('tasks/{task}/cancel', [\App\Http\Controllers\TaskController::class, 'cancel'])
            ->name('tasks.cancel')
            ->defaults('resource', 'tasks');

        // Geocoding API
        Route::get('api/geocoding/search', [\App\Http\Controllers\Api\GeocodingController::class, 'search'])
            ->name('api.geocoding.search');
        Route::post('api/geocoding/geocode', [\App\Http\Controllers\Api\GeocodingController::class, 'geocode'])
            ->name('api.geocoding.geocode');
    });

    // ===== RESOURCE ROUTES =====
    Route::group(['defaults' => ['permission_type' => 'resource']], function () {
        // Projects + nested demands + assignments
        Route::resource('projects', ProjectController::class);

        Route::group(['defaults' => ['resource' => 'projects']], function () {
            Route::resource('projects.site-leads', \App\Http\Controllers\ProjectSiteLeadController::class)
                ->except(['index', 'show'])
                ->parameters(['site-leads' => 'siteLead']);
            Route::post('projects/{project}/hourly-rates', [\App\Http\Controllers\ProjectHourlyRateController::class, 'update'])
                ->name('projects.hourly-rates.update');
        });

        // Project tabs - usunięte, teraz przez Livewire ProjectTabs z query string

        // Project files
        Route::post('projects/{project}/files', [\App\Http\Controllers\ProjectFileController::class, 'store'])
            ->name('projects.files.store');
        Route::delete('projects/{project}/files/{file}', [\App\Http\Controllers\ProjectFileController::class, 'destroy'])
            ->name('projects.files.destroy');
        Route::get('projects/{project}/files/{file}/download', [\App\Http\Controllers\ProjectFileController::class, 'download'])
            ->name('projects.files.download');

        // Procedures (SOP)
        Route::group(['defaults' => ['resource' => 'procedure-templates']], function () {
            Route::resource('procedure-templates', \App\Http\Controllers\ProcedureTemplateController::class)
                ->except(['create', 'edit']);
            Route::get('procedure-templates/{procedureTemplate}/editor',
                [\App\Http\Controllers\ProcedureTemplateController::class, 'editor'])
                ->name('procedure-templates.editor');
            Route::post('procedure-templates/{procedureTemplate}/chrono-flow',
                [\App\Http\Controllers\ProcedureTemplateController::class, 'chronoFlow'])
                ->name('procedure-templates.chrono-flow');
            Route::post('procedure-templates/{procedureTemplate}/import-flow',
                [\App\Http\Controllers\ProcedureTemplateController::class, 'importFlow'])
                ->name('procedure-templates.import-flow');
            Route::delete('procedure-templates/{procedureTemplate}/versions/{version}',
                [\App\Http\Controllers\ProcedureTemplateController::class, 'destroyVersion'])
                ->name('procedure-templates.versions.destroy');
        });
        Route::group(['defaults' => ['resource' => 'procedure-runs']], function () {
            Route::post('procedure-templates/{procedureTemplate}/runs',
                [\App\Http\Controllers\ProcedureRunController::class, 'store'])
                ->name('procedure-runs.store');
            Route::post('procedure-runs/{procedureRun}/advance',
                [\App\Http\Controllers\ProcedureRunController::class, 'advance'])
                ->name('procedure-runs.advance');
            Route::post('procedure-runs/{procedureRun}/back',
                [\App\Http\Controllers\ProcedureRunController::class, 'back'])
                ->name('procedure-runs.back');
            Route::post('procedure-runs/{procedureRun}/abandon',
                [\App\Http\Controllers\ProcedureRunController::class, 'abandon'])
                ->name('procedure-runs.abandon');
            Route::post('procedure-runs/{procedureRun}/comments',
                [\App\Http\Controllers\ProcedureRunController::class, 'storeComment'])
                ->name('procedure-runs.comments.store');
        });

        // Tasks — tasks2 przed resource, żeby uniknąć konfliktów z tasks/{task}
        Route::group(['defaults' => ['resource' => 'tasks']], function () {
            Route::resource('sprints', \App\Http\Controllers\SprintController::class);
            Route::get('tasks/home', [\App\Http\Controllers\TaskController::class, 'home'])
                ->name('tasks.home');
            Route::post('tasks/default-view', [\App\Http\Controllers\TaskController::class, 'setDefaultView'])
                ->name('tasks.default-view');
            Route::get('plan', [\App\Http\Controllers\PlanController::class, 'index'])
                ->name('work-items.plan');
            Route::get('tasks2', [\App\Http\Controllers\TaskController::class, 'grid'])
                ->name('tasks.grid');
            Route::get('tasks/grid', [\App\Http\Controllers\TaskController::class, 'grid'])
                ->name('tasks.grid.alias');
            Route::get('approval-requests/{approvalRequest}', [\App\Http\Controllers\ApprovalRequestController::class, 'show'])
                ->name('approval-requests.show')
                ->defaults('permission_type', 'view');
            Route::post('approval-requests/{approvalRequest}/decide', [\App\Http\Controllers\ApprovalRequestController::class, 'decide'])
                ->name('approval-requests.decide')
                ->defaults('permission_type', 'view');
        });

        Route::group(['defaults' => ['resource' => 'tasks']], function () {
            Route::resource('tasks', \App\Http\Controllers\TaskController::class)
                ->except(['create']);
        });

        // Comments (polymorphic)
        Route::post('comments', [\App\Http\Controllers\CommentController::class, 'store'])
            ->name('comments.store');
        Route::put('comments/{comment}', [\App\Http\Controllers\CommentController::class, 'update'])
            ->name('comments.update');
        Route::delete('comments/{comment}', [\App\Http\Controllers\CommentController::class, 'destroy'])
            ->name('comments.destroy');
        Route::post('comments/{comment}/like', [\App\Http\Controllers\CommentController::class, 'toggleLike'])
            ->name('comments.like');
        Route::post('comments/{comment}/pin', [\App\Http\Controllers\CommentController::class, 'togglePin'])
            ->name('comments.pin');
        Route::post('comments/{comment}/mention-task', [\App\Http\Controllers\CommentController::class, 'toggleMentionTask'])
            ->name('comments.mention-task.toggle');

        Route::get('attachments/{attachment}/preview', [\App\Http\Controllers\AttachmentController::class, 'preview'])
            ->name('attachments.preview');
        Route::get('attachments/{attachment}/download', [\App\Http\Controllers\AttachmentController::class, 'download'])
            ->name('attachments.download');
        Route::delete('attachments/{attachment}', [\App\Http\Controllers\AttachmentController::class, 'destroy'])
            ->name('attachments.destroy');

        Route::resource('projects.demands', ProjectDemandController::class)
            ->shallow()
            ->names([
                'show' => 'demands.show',
                'edit' => 'demands.edit',
                'update' => 'demands.update',
                'destroy' => 'demands.destroy',
            ]);

        // Global route for all demands (without project context)
        Route::get('project-demands', [ProjectDemandController::class, 'all'])
            ->name('project-demands.index');

        // Project assignments - standard resource route (inherits permission_type from group)
        Route::resource('project-assignments', ProjectAssignmentController::class)
            ->except(['index']);

        // Global route for all assignments (without project context)
        Route::get('project-assignments', [ProjectAssignmentController::class, 'all'])
            ->name('project-assignments.index');

        // Bulk assignment (project + vehicle + accommodation in one go)
        Route::post('bulk-assignments', [\App\Http\Controllers\BulkAssignmentController::class, 'store'])
            ->name('bulk-assignments.store')
            ->defaults('permission_type', 'resource')
            ->defaults('resource', 'project-assignments');

        // Recruitment processes (admin panel)
        Route::get('recruitment-processes', [RecruitmentProcessController::class, 'index'])
            ->name('recruitment-processes.index')
            ->defaults('resource', 'employees');
        Route::get('recruitment-processes/{recruitmentProcess}', [RecruitmentProcessController::class, 'show'])
            ->name('recruitment-processes.show')
            ->defaults('resource', 'employees');
        Route::patch('recruitment-processes/{recruitmentProcess}/status', [RecruitmentProcessController::class, 'updateStatus'])
            ->name('recruitment-processes.update-status')
            ->defaults('resource', 'employees');
        Route::post('recruitment-processes/{recruitmentProcess}/convert', [RecruitmentProcessController::class, 'convert'])
            ->name('recruitment-processes.convert')
            ->defaults('resource', 'employees');

        Route::get('recruitment-analytics', [RecruitmentAnalyticsController::class, 'index'])
            ->name('recruitment-analytics.index')
            ->defaults('resource', 'employees');

        // Employees + assignments + documents
        // Trasa 'destroy' celowo wyłączona — usuwanie pracowników jest zablokowane.
        // Employee model używa SoftDeletes; fizyczne usunięcie możliwe wyłącznie przez Tinker/DB.
        Route::resource('employees', EmployeeController::class)->except(['destroy']);

        // Employee tabs - usunięte, teraz przez Livewire EmployeeTabs z query string

        // Employee documents - globalne resource route z query params
        // Używamy osobnych route'ów zamiast resource() żeby mieć pełną kontrolę nad defaults
        Route::get('employee-documents/create', [EmployeeDocumentController::class, 'create'])
            ->name('employee-documents.create')
            ->defaults('permission_type', 'resource')
            ->defaults('resource', 'employee-documents');
        Route::post('employee-documents', [EmployeeDocumentController::class, 'store'])
            ->name('employee-documents.store')
            ->defaults('permission_type', 'resource')
            ->defaults('resource', 'employee-documents');
        Route::get('employee-documents/{employeeDocument}/edit', [EmployeeDocumentController::class, 'edit'])
            ->name('employee-documents.edit')
            ->defaults('permission_type', 'resource')
            ->defaults('resource', 'employee-documents');
        Route::get('employee-documents/{employeeDocument}', [EmployeeDocumentController::class, 'show'])
            ->name('employee-documents.show')
            ->defaults('permission_type', 'view')
            ->defaults('resource', 'employee-documents');
        Route::put('employee-documents/{employeeDocument}', [EmployeeDocumentController::class, 'update'])
            ->name('employee-documents.update')
            ->defaults('permission_type', 'resource')
            ->defaults('resource', 'employee-documents');
        Route::patch('employee-documents/{employeeDocument}', [EmployeeDocumentController::class, 'update'])
            ->name('employee-documents.update')
            ->defaults('permission_type', 'resource')
            ->defaults('resource', 'employee-documents');
        Route::delete('employee-documents/{employeeDocument}', [EmployeeDocumentController::class, 'destroy'])
            ->name('employee-documents.destroy')
            ->defaults('permission_type', 'resource')
            ->defaults('resource', 'employee-documents');

        // Download route for employee documents (with authorization)
        Route::get('employee-documents/{employeeDocument}/download', [EmployeeDocumentController::class, 'download'])
            ->name('employee-documents.download')
            ->defaults('permission_type', 'view')
            ->defaults('resource', 'employee-documents');

        // Inline preview route for employee documents (without forcing a download)
        Route::get('employee-documents/{employeeDocument}/preview', [EmployeeDocumentController::class, 'preview'])
            ->name('employee-documents.preview')
            ->defaults('permission_type', 'view')
            ->defaults('resource', 'employee-documents');

        // Rotations (global routes)
        Route::get('rotations', [RotationController::class, 'all'])->name('rotations.index');
        Route::get('rotations/create', [RotationController::class, 'createGlobal'])->name('rotations.create');
        Route::post('rotations', [RotationController::class, 'storeGlobal'])->name('rotations.store');

        // Employee rotations tab - usunięte, teraz przez Livewire EmployeeTabs

        // Rotations (nested under employees) - scoped for security
        Route::resource('employees.rotations', RotationController::class)
            ->scoped()
            ->parameters(['rotations' => 'rotation']);

        // Employee Documents (dokumenty pracowników - globalna lista)
        Route::get('employee-documents', [EmployeeDocumentController::class, 'index'])
            ->name('employee-documents.index')
            ->defaults('permission_type', 'view')
            ->defaults('resource', 'employee-documents');

        // Documents (słownik dokumentów)
        Route::resource('documents', \App\Http\Controllers\DocumentController::class);

        // Vehicle assignments - globalne resource route z query params
        Route::resource('vehicle-assignments', VehicleAssignmentController::class)
            ->except(['index']);

        // Accommodation assignments - globalne resource route z query params
        Route::resource('accommodation-assignments', AccommodationAssignmentController::class)
            ->except(['index']);

        // Global routes for all vehicle and accommodation assignments
        Route::get('vehicle-assignments', [VehicleAssignmentController::class, 'all'])
            ->name('vehicle-assignments.index');

        Route::get('accommodation-assignments', [AccommodationAssignmentController::class, 'all'])
            ->name('accommodation-assignments.index');

        // Vehicles, Accommodations, Companies (CRUD)
        Route::post('vehicles/{vehicle}/placement-correction', [VehicleController::class, 'correctPlacement'])
            ->name('vehicles.placement-correction')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'vehicles');
        Route::post('vehicles/{vehicle}/retire', [VehicleController::class, 'retire'])
            ->name('vehicles.retire')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'vehicles');
        Route::post('vehicles/{vehicle}/reinstate', [VehicleController::class, 'reinstate'])
            ->name('vehicles.reinstate')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'vehicles');
        Route::resource('vehicles', VehicleController::class);
        Route::resource('accommodations', AccommodationController::class);
        // Stare URL /clients → /counterparties (nazwy routów zostają clients.*).
        Route::permanentRedirect('clients', 'counterparties');
        Route::permanentRedirect('clients/create', 'counterparties/create');
        Route::permanentRedirect('clients/{client}/edit', 'counterparties/{client}/edit');
        Route::permanentRedirect('clients/{client}', 'counterparties/{client}');
        Route::resource('counterparties', \App\Http\Controllers\ClientController::class)
            ->parameters(['counterparties' => 'client'])
            ->names([
                'index' => 'clients.index',
                'create' => 'clients.create',
                'store' => 'clients.store',
                'show' => 'clients.show',
                'edit' => 'clients.edit',
                'update' => 'clients.update',
                'destroy' => 'clients.destroy',
            ]);
        // KSeF per spółka: podgląd = ksef-invoices.view, certyfikat = ksef-settings.*, pobieranie = ksef-invoices.update
        Route::get('companies/{company}/ksef', [\App\Http\Controllers\CompanyKsefController::class, 'show'])
            ->name('companies.ksef.show')
            ->defaults('resource', 'ksef-invoices');
        Route::put('companies/{company}/ksef', [\App\Http\Controllers\CompanyKsefController::class, 'update'])
            ->name('companies.ksef.update')
            ->defaults('resource', 'ksef-settings');
        Route::delete('companies/{company}/ksef', [\App\Http\Controllers\CompanyKsefController::class, 'destroy'])
            ->name('companies.ksef.destroy')
            ->defaults('resource', 'ksef-settings');
        Route::post('companies/{company}/ksef/test', [\App\Http\Controllers\CompanyKsefController::class, 'test'])
            ->name('companies.ksef.test')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'ksef-settings');
        Route::post('companies/{company}/ksef/sync', [\App\Http\Controllers\CompanyKsefController::class, 'sync'])
            ->name('companies.ksef.sync')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'ksef-invoices');
        Route::get('ksef-invoices', [\App\Http\Controllers\KsefInvoiceController::class, 'index'])
            ->name('ksef-invoices.index')
            ->defaults('resource', 'ksef-invoices');
        Route::get('ksef-invoices/{ksefInvoice}', [\App\Http\Controllers\KsefInvoiceController::class, 'show'])
            ->name('ksef-invoices.show')
            ->defaults('resource', 'ksef-invoices');
        Route::get('ksef-invoices/{ksefInvoice}/xml', [\App\Http\Controllers\KsefInvoiceController::class, 'xml'])
            ->name('ksef-invoices.xml')
            ->defaults('resource', 'ksef-invoices');
        Route::post('ksef-invoices/{ksefInvoice}/fetch-xml', [\App\Http\Controllers\KsefInvoiceController::class, 'fetchXml'])
            ->name('ksef-invoices.fetch-xml')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'ksef-invoices');

        Route::get('dashboard2', fn () => view('finance-dashboard.index'))
            ->name('finance-dashboard.index')
            ->defaults('resource', 'bank-transactions');
        Route::get('dashboard2/dopasowania', fn () => view('finance-dashboard.matching'))
            ->name('finance-dashboard.matching')
            ->defaults('resource', 'cost-links');
        Route::get('dashboard2/finanse', fn () => view('finance-dashboard.pnl'))
            ->name('finance-dashboard.pnl')
            ->defaults('resource', 'bank-transactions');

        // Wyciągi bankowe MT940: podgląd = bank-transactions.view, import = bank-statements.update
        Route::get('bank-transactions', [\App\Http\Controllers\BankTransactionController::class, 'index'])
            ->name('bank-transactions.index')
            ->defaults('resource', 'bank-transactions');
        Route::get('bank-transactions/{bankTransaction}', [\App\Http\Controllers\BankTransactionController::class, 'show'])
            ->name('bank-transactions.show')
            ->defaults('resource', 'bank-transactions');
        Route::get('bank-transactions/{bankTransaction}/invoice', [\App\Http\Controllers\BankTransactionController::class, 'invoice'])
            ->name('bank-transactions.invoice')
            ->defaults('resource', 'bank-transactions');
        Route::get('bank-transactions/{bankTransaction}/splits/{split}/invoice', [\App\Http\Controllers\BankTransactionController::class, 'splitInvoice'])
            ->name('bank-transactions.splits.invoice')
            ->defaults('resource', 'bank-transactions');
        Route::get('cost-matching', [\App\Http\Controllers\CostMatchingController::class, 'index'])
            ->name('cost-matching.index')
            ->defaults('resource', 'cost-links');
        // Rejestruje cost-links.update (akcje Livewire: powiąż / zatwierdź / odrzuć).
        Route::post('cost-matching/link', [\App\Http\Controllers\CostMatchingController::class, 'linkPermissionStub'])
            ->name('cost-matching.link')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'cost-links');
        Route::get('bank-statements/import', [\App\Http\Controllers\BankStatementImportController::class, 'create'])
            ->name('bank-statements.import')
            ->defaults('resource', 'bank-statements');
        Route::post('bank-statements/import', [\App\Http\Controllers\BankStatementImportController::class, 'store'])
            ->name('bank-statements.store')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'bank-statements');
        Route::get('companies/{company}/bank', [\App\Http\Controllers\CompanyBankController::class, 'show'])
            ->name('companies.bank.show')
            ->defaults('resource', 'bank-transactions');
        Route::post('companies/{company}/bank/accounts', [\App\Http\Controllers\CompanyBankController::class, 'storeAccount'])
            ->name('companies.bank.accounts.store')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'bank-statements');
        Route::put('companies/{company}/bank/accounts/{bankAccount}', [\App\Http\Controllers\CompanyBankController::class, 'updateAccount'])
            ->name('companies.bank.accounts.update')
            ->defaults('permission_type', 'action')
            ->defaults('resource', 'bank-statements');

        Route::resource('companies', CompanyController::class);
        Route::resource('company-assignments', CompanyAssignmentController::class);
        // Najmy = część mieszkania (te same uprawnienia co accommodations.*, nie osobny zasób leases.*)
        Route::post('accommodations/{accommodation}/leases', [AccommodationController::class, 'storeLease'])
            ->name('accommodations.leases.store')
            ->defaults('resource', 'accommodations');
        Route::put('accommodations/{accommodation}/leases/{lease}', [AccommodationController::class, 'updateLease'])
            ->name('accommodations.leases.update')
            ->defaults('resource', 'accommodations');
        Route::delete('accommodations/{accommodation}/leases/{lease}', [AccommodationController::class, 'destroyLease'])
            ->name('accommodations.leases.destroy')
            ->defaults('resource', 'accommodations');

        // Vehicle Repairs (książka serwisowa)
        Route::get('vehicle-repairs/{vehicleRepair}/complete', [\App\Http\Controllers\VehicleRepairController::class, 'completeForm'])
            ->name('vehicle-repairs.complete-form')
            ->defaults('resource', 'vehicle-repairs');
        Route::post('vehicle-repairs/{vehicleRepair}/complete', [\App\Http\Controllers\VehicleRepairController::class, 'complete'])
            ->name('vehicle-repairs.complete')
            ->defaults('resource', 'vehicle-repairs');
        Route::resource('vehicle-repairs', \App\Http\Controllers\VehicleRepairController::class);

        // Locations, Roles (CRUD)
        Route::get('locations/map', [LocationController::class, 'map'])->name('locations.map');
        Route::resource('locations', LocationController::class);
        Route::resource('roles', RoleController::class);

        // User Roles (RBAC)
        Route::resource('user-roles', UserRoleController::class);

        // Users Management
        Route::resource('users', UserController::class);

        Route::get('organization', [OrganizationController::class, 'index'])
            ->name('organization.index')
            ->defaults('resource', 'organization');
        Route::get('organization/costs', [OrganizationController::class, 'costs'])
            ->name('organization.costs')
            ->defaults('resource', 'organization');
        Route::put('organization', [OrganizationController::class, 'update'])
            ->name('organization.update')
            ->defaults('resource', 'organization');

        // Equipment
        Route::get('equipment/tab/stock', [\App\Http\Controllers\EquipmentController::class, 'index'])
            ->name('equipment.tab.stock')
            ->defaults('resource', 'equipment');
        Route::get('equipment/tab/archived', [\App\Http\Controllers\EquipmentController::class, 'indexArchived'])
            ->name('equipment.tab.archived')
            ->defaults('resource', 'equipment');
        Route::get('equipment/tab/issues', [\App\Http\Controllers\EquipmentController::class, 'indexIssues'])
            ->name('equipment.tab.issues')
            ->defaults('resource', 'equipment');
        Route::get('equipment/tab/orders', [\App\Http\Controllers\EquipmentController::class, 'indexOrders'])
            ->name('equipment.tab.orders')
            ->defaults('resource', 'equipment');
        Route::get('equipment/tab/warehouses', [\App\Http\Controllers\EquipmentController::class, 'indexWarehouses'])
            ->name('equipment.tab.warehouses')
            ->defaults('resource', 'equipment');
        Route::post('equipment/{equipment}/restore', [\App\Http\Controllers\EquipmentController::class, 'restore'])
            ->name('equipment.restore')
            ->defaults('resource', 'equipment');
        Route::resource('equipment', \App\Http\Controllers\EquipmentController::class);
        Route::get('warehouse-dispatches/{warehouseDispatch}', [\App\Http\Controllers\EquipmentIssueController::class, 'showDispatch'])
            ->name('warehouse-dispatches.show')
            ->defaults('resource', 'equipment-issues');
        Route::post('warehouse-dispatches/{warehouseDispatch}/fulfill', [\App\Http\Controllers\EquipmentIssueController::class, 'fulfillDispatch'])
            ->name('warehouse-dispatches.fulfill')
            ->defaults('resource', 'equipment-issues');
        Route::post('warehouse-dispatches/{warehouseDispatch}/cancel', [\App\Http\Controllers\EquipmentIssueController::class, 'cancelDispatch'])
            ->name('warehouse-dispatches.cancel')
            ->defaults('resource', 'equipment-issues');
        Route::post('warehouse-dispatches/{warehouseDispatch}/reverse', [\App\Http\Controllers\EquipmentIssueController::class, 'reverseDispatch'])
            ->name('warehouse-dispatches.reverse')
            ->defaults('resource', 'equipment-issues');
        Route::resource('equipment-issues', \App\Http\Controllers\EquipmentIssueController::class);
        Route::get('warehouses', [\App\Http\Controllers\WarehouseController::class, 'index'])
            ->name('warehouses.index')
            ->defaults('resource', 'equipment');
        Route::get('warehouses/create', [\App\Http\Controllers\WarehouseController::class, 'create'])
            ->name('warehouses.create')
            ->defaults('resource', 'equipment');
        Route::post('warehouses', [\App\Http\Controllers\WarehouseController::class, 'store'])
            ->name('warehouses.store')
            ->defaults('resource', 'equipment');
        Route::get('warehouses/{warehouse}/edit', [\App\Http\Controllers\WarehouseController::class, 'edit'])
            ->name('warehouses.edit')
            ->defaults('resource', 'equipment');
        Route::put('warehouses/{warehouse}', [\App\Http\Controllers\WarehouseController::class, 'update'])
            ->name('warehouses.update')
            ->defaults('resource', 'equipment');
        Route::delete('warehouses/{warehouse}', [\App\Http\Controllers\WarehouseController::class, 'destroy'])
            ->name('warehouses.destroy')
            ->defaults('resource', 'equipment');
        Route::get('equipment-consumptions', [\App\Http\Controllers\EquipmentConsumptionController::class, 'index'])
            ->name('equipment-consumptions.index')
            ->defaults('resource', 'equipment');
        Route::get('equipment-consumptions/create', [\App\Http\Controllers\EquipmentConsumptionController::class, 'create'])
            ->name('equipment-consumptions.create')
            ->defaults('resource', 'equipment');

        // Rejestr kosztów (jedna tablica nad kosztami ogólnofirmowymi / projektowymi / transportu / serwisu)
        Route::get('cost-registry/create-many', [\App\Http\Controllers\CostRegistryController::class, 'createMany'])
            ->name('cost-registry.create-many')
            ->defaults('resource', 'cost-registry');
        Route::post('cost-registry/store-many', [\App\Http\Controllers\CostRegistryController::class, 'storeMany'])
            ->name('cost-registry.store-many')
            ->defaults('resource', 'cost-registry');
        Route::get('cost-registry/export-csv', [\App\Http\Controllers\CostRegistryController::class, 'exportCsv'])
            ->name('cost-registry.export-csv')
            ->defaults('resource', 'cost-registry');
        Route::get('cost-registry/{cost_registry}/invoice', [\App\Http\Controllers\CostRegistryController::class, 'invoice'])
            ->name('cost-registry.invoice')
            ->defaults('resource', 'cost-registry');
        Route::resource('cost-registry', \App\Http\Controllers\CostRegistryController::class)
            ->only(['index', 'show', 'update']);

        // Transport Costs
        Route::resource('transport-costs', \App\Http\Controllers\TransportCostController::class);

        // Project Variable Costs
        Route::resource('project-variable-costs', \App\Http\Controllers\ProjectVariableCostController::class);

        // Fixed Costs
        Route::get('fixed-costs/generate', [\App\Http\Controllers\FixedCostController::class, 'generateForm'])
            ->name('fixed-costs.generate')
            ->defaults('resource', 'fixed-costs');
        Route::post('fixed-costs/generate', [\App\Http\Controllers\FixedCostController::class, 'generate'])
            ->name('fixed-costs.generate.store')
            ->defaults('resource', 'fixed-costs');

        // Fixed Costs Tabs
        Route::get('fixed-costs/tab/templates', [\App\Http\Controllers\FixedCostController::class, 'indexTemplates'])
            ->name('fixed-costs.tab.templates')
            ->defaults('resource', 'fixed-costs');
        Route::get('fixed-costs/tab/entries', [\App\Http\Controllers\FixedCostController::class, 'indexEntries'])
            ->name('fixed-costs.tab.entries')
            ->defaults('resource', 'fixed-costs');

        Route::resource('fixed-costs', \App\Http\Controllers\FixedCostController::class);

        // Exchange Rates (kursy walut — do przeliczeń orientacyjnych w kontrolingu)
        Route::resource('exchange-rates', \App\Http\Controllers\ExchangeRateController::class)
            ->except(['show']);

        // Fixed Cost Entries (koszty księgowe)
        Route::get('fixed-cost-entries/create', [\App\Http\Controllers\FixedCostController::class, 'createEntry'])
            ->name('fixed-cost-entries.create')
            ->defaults('resource', 'fixed-cost-entries');
        Route::get('fixed-cost-entries/create-many', [\App\Http\Controllers\FixedCostController::class, 'createManyEntries'])
            ->name('fixed-cost-entries.create-many')
            ->defaults('resource', 'fixed-cost-entries');
        Route::post('fixed-cost-entries/store-many', [\App\Http\Controllers\FixedCostController::class, 'storeManyEntries'])
            ->name('fixed-cost-entries.store-many')
            ->defaults('resource', 'fixed-cost-entries');
        Route::post('fixed-cost-entries', [\App\Http\Controllers\FixedCostController::class, 'storeEntry'])
            ->name('fixed-cost-entries.store')
            ->defaults('resource', 'fixed-cost-entries');
        Route::get('fixed-cost-entries/{entry}', [\App\Http\Controllers\FixedCostController::class, 'showEntry'])
            ->name('fixed-cost-entries.show')
            ->defaults('resource', 'fixed-cost-entries');
        Route::delete('fixed-cost-entries/{entry}', [\App\Http\Controllers\FixedCostController::class, 'destroyEntry'])
            ->name('fixed-cost-entries.destroy')
            ->defaults('resource', 'fixed-cost-entries');

        // Time Logs
        Route::resource('time-logs', \App\Http\Controllers\TimeLogController::class);

        // Employee Rates
        Route::resource('employee-rates', \App\Http\Controllers\EmployeeRateController::class);

        // Biuro (profile + godziny — osobno od Employee / time-logs stoczni)
        Route::resource('office-profiles', \App\Http\Controllers\OfficeProfileController::class)
            ->except(['show']);
        Route::get('office-hours', [\App\Http\Controllers\OfficeHoursController::class, 'index'])
            ->name('office-hours.index')
            ->defaults('resource', 'office-hours');
        Route::get('office-leave', [\App\Http\Controllers\OfficeLeaveController::class, 'index'])
            ->name('office-leave.index')
            ->defaults('resource', 'office-leave');

        Route::resource('employee-bank-accounts', \App\Http\Controllers\EmployeeBankAccountController::class)
            ->except(['index']);

        // Employee Evaluations
        Route::resource('employee-evaluations', \App\Http\Controllers\EmployeeEvaluationController::class);

        // Payroll
        Route::resource('payrolls', \App\Http\Controllers\PayrollController::class);

        // Adjustments (obciążenia / uznania)
        Route::resource('adjustments', \App\Http\Controllers\AdjustmentController::class);

        // Advances (Zaliczki)
        Route::resource('advances', \App\Http\Controllers\AdvanceController::class);

        // Return Trips (Zjazdy) - resource routes (MUST BE AFTER action routes to avoid route conflict)
        // Action routes like /return-trips/prepare must be registered before /return-trips/{id}
        Route::resource('return-trips', \App\Http\Controllers\ReturnTripController::class)->except(['destroy']);

        // V2 departure form route (must be before resource route to avoid conflict)
        Route::get('departures/create-v2', [\App\Http\Controllers\DepartureController::class, 'createV2'])
            ->name('departures.create-v2');

        Route::resource('departures', \App\Http\Controllers\DepartureController::class)->except(['destroy', 'edit', 'update', 'create', 'store']);

        // Transfers
        Route::group(['defaults' => ['resource' => 'transfers']], function () {
            Route::post('transfers/{transfer}/cancel', [\App\Http\Controllers\TransferController::class, 'cancel'])
                ->name('transfers.cancel')
                ->defaults('permission_type', 'action');

            Route::post('transfers/{transfer}/participants/{employee}/remove', [\App\Http\Controllers\TransferController::class, 'removeParticipant'])
                ->name('transfers.participants.remove')
                ->defaults('permission_type', 'action');

            Route::get('transfers/{transfer}/participants/create', [\App\Http\Controllers\TransferParticipantController::class, 'create'])
                ->name('transfers.participants.create');
            Route::post('transfers/{transfer}/participants', [\App\Http\Controllers\TransferParticipantController::class, 'store'])
                ->name('transfers.participants.store')
                ->defaults('permission_type', 'action');

            Route::get('transfers', [\App\Http\Controllers\TransferController::class, 'index'])
                ->name('transfers.index');
            Route::get('transfers/create', [\App\Http\Controllers\TransferController::class, 'create'])
                ->name('transfers.create');
            Route::get('transfers/{transfer}', [\App\Http\Controllers\TransferController::class, 'show'])
                ->name('transfers.show');
        });
    });

    // ===== VIEW ROUTES =====
    Route::group(['defaults' => ['permission_type' => 'view']], function () {
        Route::get('/dashboard', [\App\Http\Controllers\ForumPostController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/przeglad', [DashboardController::class, 'overview'])->name('dashboard.overview');
        Route::get('/dashboard/posts/create', [\App\Http\Controllers\ForumPostController::class, 'create'])->name('dashboard.posts.create');
        Route::post('/dashboard/posts/images', [\App\Http\Controllers\ForumPostController::class, 'uploadImage'])->name('dashboard.posts.images');
        Route::post('/dashboard/posts', [\App\Http\Controllers\ForumPostController::class, 'store'])->name('dashboard.posts.store');
        Route::get('/dashboard/posts/{forumPost}', [\App\Http\Controllers\ForumPostController::class, 'show'])->name('dashboard.posts.show');
        Route::get('/dashboard/posts/{forumPost}/edit', [\App\Http\Controllers\ForumPostController::class, 'edit'])->name('dashboard.posts.edit');
        Route::put('/dashboard/posts/{forumPost}', [\App\Http\Controllers\ForumPostController::class, 'update'])->name('dashboard.posts.update');
        Route::delete('/dashboard/posts/{forumPost}', [\App\Http\Controllers\ForumPostController::class, 'destroy'])->name('dashboard.posts.destroy');
        Route::post('/dashboard/posts/{forumPost}/like', [\App\Http\Controllers\ForumPostController::class, 'like'])->name('dashboard.posts.like');

        Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index'])
            ->name('notifications.index')
            ->defaults('resource', 'tasks');
        Route::get('/notifications/{notification}/open', [\App\Http\Controllers\NotificationController::class, 'open'])
            ->name('notifications.open')
            ->defaults('resource', 'tasks');
        Route::post('/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllRead'])
            ->name('notifications.read-all')
            ->defaults('resource', 'tasks');

        Route::get('/system-actions', function () {
            return view('system-actions');
        })->name('system-actions.index');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->name('audit-logs.index')
            ->defaults('resource', 'audit-logs');

        Route::get('/changelog', function () {
            return view('changelog.index');
        })->name('changelog.index')
            ->defaults('resource', 'audit-logs');

        Route::get('/prompts', [PromptEngineController::class, 'index'])
            ->name('prompts.index')
            ->defaults('resource', 'tasks');

        Route::get('/prompts/export/tasks', [PromptEngineController::class, 'exportTasks'])
            ->name('prompts.export.tasks')
            ->defaults('resource', 'tasks');

        Route::get('/prompts/export/assignments', [PromptEngineController::class, 'exportAssignments'])
            ->name('prompts.export.assignments')
            ->defaults('resource', 'tasks');

        Route::get('/prompts/export/costs', [PromptEngineController::class, 'exportCosts'])
            ->name('prompts.export.costs')
            ->defaults('resource', 'tasks');

        Route::get('/prompts/export/time-logs', [PromptEngineController::class, 'exportTimeLogs'])
            ->name('prompts.export.time-logs')
            ->defaults('resource', 'tasks');

        // Redirect old route to new one
        Route::get('/dashboard/profitability', function () {
            return redirect()->route('profitability.index');
        });

        Route::get('/profitability', [DashboardController::class, 'index'])
            ->name('profitability.index');

        Route::get('/profitability/export-csv', [DashboardController::class, 'exportCsv'])
            ->name('profitability.export-csv')
            ->defaults('resource', 'profitability');

        Route::get('/kalendarz', [\App\Http\Controllers\CalendarController::class, 'index'])
            ->name('calendar.index')
            ->defaults('resource', 'calendar');

        Route::get('/weekly-overview', [WeeklyOverviewController::class, 'index'])
            ->name('weekly-overview.index');

        Route::get('/weekly-overview/planner2', [WeeklyOverviewController::class, 'planner2'])
            ->name('weekly-overview.planner2');

        Route::get('/weekly-overview/planner3', [WeeklyOverviewController::class, 'planner3'])
            ->name('weekly-overview.planner3');
    });

    // Profile routes (excluded from permission checking)
    Route::prefix('profile')->name('profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'edit'])->name('edit');
        Route::patch('/', [ProfileController::class, 'update'])->name('update');
        Route::delete('/', [ProfileController::class, 'destroy'])->name('destroy');
        Route::delete('/sessions', [ProfileController::class, 'destroyOtherSessions'])->name('sessions.destroy-others');
        Route::delete('/sessions/{session}', [ProfileController::class, 'destroySession'])
            ->name('sessions.destroy')
            ->where('session', '[a-f0-9]{64}');
        Route::delete('/devices/{device}', [ProfileController::class, 'destroyDevice'])
            ->name('devices.destroy')
            ->whereNumber('device');
    });

    // Mine routes - projects managed by current user for manages of projects)
    Route::prefix('mine')->name('mine.')->group(function () {
        Route::get('projects', [\App\Http\Controllers\MineController::class, 'projects'])->name('projects.index');
        Route::get('projects/{project}', [\App\Http\Controllers\MineController::class, 'show'])->name('projects.show');
        Route::get('tasks', [\App\Http\Controllers\MineController::class, 'tasks'])->name('tasks.index');
        Route::get('time-logs', [\App\Http\Controllers\MineController::class, 'timeLogs'])->name('time-logs.index');
        Route::get('time-logs/monthly-grid', [\App\Http\Controllers\MineController::class, 'monthlyGrid'])->name('time-logs.monthly-grid');
        Route::get('office-hours', [\App\Http\Controllers\OfficeHoursController::class, 'mine'])->name('office-hours.index');
        Route::get('employees', [\App\Http\Controllers\MineController::class, 'employees'])->name('employees.index');
        Route::get('assignments', [\App\Http\Controllers\MineController::class, 'assignments'])->name('assignments.index');
        Route::get('employee-evaluations', [\App\Http\Controllers\MineController::class, 'employeeEvaluations'])->name('employee-evaluations.index');
    });
});

// Route for users without roles (must be outside role.required middleware)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/no-role', function () {
        return view('no-role');
    })->name('no-role');
});

// routes definied only for non-production enviroments.
if (! app()->environment('production')) {
    Route::middleware(['auth', 'verified', 'role.required', 'permission.check'])->group(function () {
        Route::post('/system-actions/seed-database', [SystemActionsController::class, 'seedDatabase'])
            ->name('system-actions.seed-database')
            ->defaults('resource', 'system-actions')
            ->defaults('permission_type', 'action');
    });
}

require __DIR__.'/auth.php';
