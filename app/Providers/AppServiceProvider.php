<?php

namespace App\Providers;

use App\Contracts\Llm\LlmClient;
use App\Contracts\Llm\LlmCredentialRepository;
use App\Livewire\Pulse\UserRouteUsage;
use App\Livewire\Pulse\UserRouteVisits;
use App\Models\AccommodationAssignment;
use App\Models\Adjustment;
use App\Models\Advance;
use App\Models\ApprovalRequest;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\CommentLike;
use App\Models\CommentMention;
use App\Models\Employee;
use App\Models\FixedCostEntry;
use App\Models\LogisticsEvent;
use App\Models\LogisticsEventParticipant;
use App\Models\Payroll;
use App\Models\ProcedureRun;
use App\Models\ProcedureTemplate;
use App\Models\ProjectAssignment;
use App\Models\ProjectHourlyRate;
use App\Models\ProjectTask;
use App\Models\ProjectVariableCost;
use App\Models\RecruitmentCandidate;
use App\Models\Sprint;
use App\Models\SprintDodItem;
use App\Models\SprintMilestone;
use App\Models\SprintReadinessItem;
use App\Models\TaskSubtask;
use App\Models\TransportCost;
use App\Models\User;
use App\Models\VehicleAssignment;
use App\Models\VehicleRepair;
use App\Models\WarehouseDispatch;
use App\Observers\AdvancesProcedureOnApproval;
use App\Observers\AuditableModelObserver;
use App\Observers\DispatchesApprovalEvents;
use App\Observers\DispatchesCommentLikeEvents;
use App\Observers\DispatchesWorkItemNotificationEvents;
use App\Observers\ProcedureTemplateObserver;
use App\Observers\SyncsCostRegistry;
use App\Observers\SyncsWorkItems;
use App\Repositories\Llm\DatabaseLlmCredentialRepository;
use App\Services\Llm\LlmManager;
use App\Services\SystemBootstrapService;
use App\Session\HashedDatabaseSessionHandler;
use App\Support\ProductionSessionDriver;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Warstwa AI: aplikacja zależy tylko od interfejsów, konkretny dostawca
        // wynika z config/llm.php i klucza zapisanego w Akcjach systemowych.
        $this->app->singleton(LlmCredentialRepository::class, DatabaseLlmCredentialRepository::class);
        $this->app->singleton(LlmManager::class);
        $this->app->singleton(LlmClient::class, fn ($app) => $app->make(LlmManager::class));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Plikowe sesje giną przy każdym nowym kontenerze Railway.
        config([
            'session.driver' => ProductionSessionDriver::resolve(
                (string) config('app.env'),
                (string) config('session.driver')
            ),
        ]);

        Session::extend('database', function ($app) {
            $config = $app['config'];

            return new HashedDatabaseSessionHandler(
                $app['db']->connection($config->get('session.connection')),
                $config->get('session.table'),
                $config->get('session.lifetime'),
                $app
            );
        });

        // Force debug mode if enabled via cache (for production debugging)
        if (\Illuminate\Support\Facades\Cache::get('force_debug_mode', false)) {
            config(['app.debug' => true]);
        }

        // Railway (i inne reverse proxy) serwują inny host niż APP_URL
        // (np. delegacje-production-b45f.up.railway.app vs wpisany w env).
        // Absolute route() wtedy robi cross-origin fetch bez ciasteczka sesji → CSRF mismatch.
        if (! $this->app->runningInConsole()) {
            $request = request();
            if ($request && $request->getHost()) {
                \Illuminate\Support\Facades\URL::forceRootUrl($request->getSchemeAndHttpHost());
            }
        }

        // Force HTTPS for all URLs in production (Railway uses HTTPS)
        if (config('app.env') === 'production' || request()->isSecure()) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Auto-configure secure session cookies for HTTPS
        // This is critical for Railway where APP_URL is HTTPS but SESSION_SECURE_COOKIE might not be set
        if (config('app.env') === 'production' || str_starts_with(config('app.url', ''), 'https://')) {
            config(['session.secure' => true]);
        }

        // Custom morph map for assignment models and User (for Spatie Permission)
        // This ensures polymorphic assignments only point to valid assignment models
        // User is included because Spatie Permission uses morphedByMany for User model
        Employee::observe(AuditableModelObserver::class);
        LogisticsEvent::observe(AuditableModelObserver::class);
        VehicleAssignment::observe(AuditableModelObserver::class);
        ProjectAssignment::observe(AuditableModelObserver::class);
        ProjectHourlyRate::observe(AuditableModelObserver::class);
        AccommodationAssignment::observe(AuditableModelObserver::class);
        TransportCost::observe(AuditableModelObserver::class);
        Adjustment::observe(AuditableModelObserver::class);
        LogisticsEventParticipant::observe(AuditableModelObserver::class);
        RecruitmentCandidate::observe(AuditableModelObserver::class);
        ProjectTask::observe(AuditableModelObserver::class);
        TaskSubtask::observe(AuditableModelObserver::class);
        Comment::observe(AuditableModelObserver::class);
        Sprint::observe(AuditableModelObserver::class);
        SprintMilestone::observe(AuditableModelObserver::class);
        SprintReadinessItem::observe(AuditableModelObserver::class);
        SprintDodItem::observe(AuditableModelObserver::class);
        Attachment::observe(AuditableModelObserver::class);

        ProcedureTemplate::observe(ProcedureTemplateObserver::class);

        ProjectTask::observe(SyncsWorkItems::class);
        TaskSubtask::observe(SyncsWorkItems::class);
        ProcedureRun::observe(SyncsWorkItems::class);
        WarehouseDispatch::observe(SyncsWorkItems::class);
        CommentMention::observe(SyncsWorkItems::class);
        ApprovalRequest::observe(SyncsWorkItems::class);
        ApprovalRequest::observe(DispatchesApprovalEvents::class);
        ApprovalRequest::observe(AdvancesProcedureOnApproval::class);

        ProjectTask::observe(DispatchesWorkItemNotificationEvents::class);
        TaskSubtask::observe(DispatchesWorkItemNotificationEvents::class);
        CommentMention::observe(DispatchesWorkItemNotificationEvents::class);
        CommentLike::observe(DispatchesCommentLikeEvents::class);

        // Rejestr kosztów: każdy koszt źródłowy ma swoją otoczkę w cost_entries.
        FixedCostEntry::observe(SyncsCostRegistry::class);
        ProjectVariableCost::observe(SyncsCostRegistry::class);
        TransportCost::observe(SyncsCostRegistry::class);
        VehicleRepair::observe(SyncsCostRegistry::class);
        Payroll::observe(SyncsCostRegistry::class);
        Advance::observe(SyncsCostRegistry::class);
        \App\Models\AccommodationLease::observe(SyncsCostRegistry::class);

        Relation::enforceMorphMap([
            'project_assignment' => \App\Models\ProjectAssignment::class,
            'vehicle_assignment' => \App\Models\VehicleAssignment::class,
            'accommodation_assignment' => \App\Models\AccommodationAssignment::class,
            'rotation' => \App\Models\Rotation::class,
            'user' => \App\Models\User::class, // Required for Spatie Permission morphedByMany
            // Commentable models
            'project' => \App\Models\Project::class,
            'project_task' => \App\Models\ProjectTask::class,
            'vehicle' => \App\Models\Vehicle::class,
            'accommodation' => \App\Models\Accommodation::class,
            'logistics_event' => \App\Models\LogisticsEvent::class,
            'location' => \App\Models\Location::class,
            'employee' => \App\Models\Employee::class,
            'company' => \App\Models\Company::class,
            'client' => \App\Models\Client::class,
            'recruitment_process' => \App\Models\RecruitmentProcess::class,
            'recruitment_candidate' => \App\Models\RecruitmentCandidate::class,
            'warehouse_dispatch' => \App\Models\WarehouseDispatch::class,
            'comment' => \App\Models\Comment::class,
            'comment_mention' => \App\Models\CommentMention::class,
            'task_subtask' => \App\Models\TaskSubtask::class,
            'sprint' => \App\Models\Sprint::class,
            'procedure_run' => \App\Models\ProcedureRun::class,
            'work_item' => \App\Models\WorkItem::class,
            'approval_request' => \App\Models\ApprovalRequest::class,
            'forum_post' => \App\Models\ForumPost::class,
            'planning_week' => \App\Models\PlanningWeek::class,
            // Źródła rejestru kosztów (cost_entries.source_type)
            'fixed_cost_entry' => \App\Models\FixedCostEntry::class,
            'project_variable_cost' => \App\Models\ProjectVariableCost::class,
            'transport_cost' => \App\Models\TransportCost::class,
            'vehicle_repair' => \App\Models\VehicleRepair::class,
            'payroll' => \App\Models\Payroll::class,
            'advance' => \App\Models\Advance::class,
            'accommodation_lease' => \App\Models\AccommodationLease::class,
            'transport' => \App\Models\Transport::class,
            // Future assignments (e.g., EquipmentAssignment) must be added here
        ]);

        // Auto-bootstrap system if uninitialized (only in non-production)
        // This is a state check, not a user action - no HTTP endpoint exposed
        // System transitions from "uninitialized" to "initialized" state automatically
        if (config('app.env') !== 'production') {
            try {
                $this->app->make(SystemBootstrapService::class)->ensureInitialized();
            } catch (\Exception $e) {
                // Silently fail - system might not be ready yet (DB not migrated)
                // Will retry on next request
            }
        }

        Gate::define('viewPulse', function (?User $user) {
            return $user instanceof User && $user->isAdmin();
        });

        Livewire::component('pulse.user-route-visits', UserRouteVisits::class);
        Livewire::component('pulse.user-route-usage', UserRouteUsage::class);
        Livewire::componentHook(\App\Livewire\Hooks\IgnoreWireToJson::class);
    }
}
