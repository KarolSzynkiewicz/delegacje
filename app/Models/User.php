<?php

namespace App\Models;

use App\Support\TasksGridUrlParams;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Passport\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasPushSubscriptions, HasRoles, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'image_path',
        'employee_id',
        'default_tasks_view',
        'default_tasks_grid_view_slug',
        'default_tasks_grid_query',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'default_tasks_grid_query' => 'array',
    ];

    /**
     * Get the employee associated with this user.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Profil kadrowy biura (nie mylić z Employee / stocznią).
     */
    public function officeProfile(): HasOne
    {
        return $this->hasOne(OfficeProfile::class);
    }

    public function headedDepartments(): HasMany
    {
        return $this->hasMany(Department::class, 'head_user_id');
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'department_user')->withTimestamps();
    }

    /**
     * Get the projects managed by this user.
     */
    public function managedProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_managers')
            ->withTimestamps();
    }

    /**
     * Get the IDs of projects managed by this user.
     */
    public function getManagedProjectIds(): array
    {
        return $this->managedProjects()->pluck('project_id')->toArray();
    }

    /**
     * Check if user manages a specific project.
     */
    public function managesProject(?int $projectId): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if (! $projectId) {
            return false;
        }

        return $this->managedProjects()->where('project_id', $projectId)->exists();
    }

    /**
     * Get the delegations for the user (employee).
     */
    public function delegations(): HasMany
    {
        // NOTE: Delegation model is not present in this codebase; keep relation disabled.
        return $this->hasMany(\App\Models\TimeLog::class, 'employee_id');
    }

    public function timeBlocks(): HasMany
    {
        return $this->hasMany(WorkItemTimeBlock::class);
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    public function reminderClock(): string
    {
        $raw = $this->deadline_reminder_time;
        if ($raw instanceof \DateTimeInterface) {
            return $raw->format('H:i');
        }

        $text = substr((string) $raw, 0, 5);

        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $text) ? $text : '09:00';
    }

    /**
     * Check if user is an admin.
     */
    public function isAdmin(): bool
    {
        return $this->hasRole('administrator');
    }

    /**
     * Check if user is a manager.
     * User is a manager if they manage at least one project (regardless of role).
     */
    public function isManager(): bool
    {
        return ! empty($this->getManagedProjectIds());
    }

    /**
     * Check if user is an employee.
     */
    public function isEmployee(): bool
    {
        return $this->hasRole('pracownik-biurowy');
    }

    /**
     * Check if user has a specific permission (using Spatie).
     * Wrapper method for backward compatibility.
     *
     * Logika:
     * 1. Rola - daje dostęp do zasobów bez scope (wszystkie projekty)
     * 2. Kierownik - daje dostęp do zasobów ze scope (tylko zarządzane projekty)
     * 3. Łączymy zbiory: jeśli user ma rolę (wszystkie) + jest kierownikiem (swoje),
     *    to widzi wszystkie (wszystkie + swoje = wszystkie)
     */
    public function hasPermission(string $permissionName): bool
    {
        // Admin zawsze ma wszystkie uprawnienia
        if ($this->isAdmin()) {
            return true;
        }

        // 1. Sprawdź uprawnienia z roli (bez scope - wszystkie zasoby)
        // Sprawdza wszystkie role użytkownika i ich uprawnienia
        $rolePermission = $this->checkPermissionTo($permissionName);
        if ($rolePermission) {
            return true; // Rola daje dostęp do wszystkich zasobów
        }

        // 2. Sprawdź uprawnienia z funkcji kierownika (ze scope - tylko zarządzane projekty)
        $managerPermission = $this->checkManagerPermission($permissionName);
        if ($managerPermission === true) {
            return true; // Kierownik ma dostęp do zasobów w swoim scope
        }

        // Jeśli żadne źródło nie daje dostępu, zwróć false
        return false;
    }

    /**
     * Sprawdź czy user zarządza projektem związanym z akcją kierownika.
     * Zwraca true jeśli ma dostęp, false jeśli nie, null jeśli to nie jest akcja kierownika.
     */
    protected function checkManagerPermission(string $permissionName): ?bool
    {
        // Sprawdź tylko dla konkretnych permissions kierownika
        $managerPermissions = [
            'employee-evaluations.view', // Dla viewAny i view
            'employee-evaluations.create',
            'employee-evaluations.update',
            'employee-evaluations.delete',
            'tasks.update', // Dla mark-in-progress, mark-completed, cancel
            'time-logs.update', // Dla bulk-update
        ];

        if (! in_array($permissionName, $managerPermissions)) {
            return null; // Nie nasza akcja - kontynuuj standardowe sprawdzanie
        }

        // Sprawdź czy user zarządza jakimkolwiek projektem
        $userProjectIds = $this->getManagedProjectIds();
        if (empty($userProjectIds)) {
            return null; // Nie zarządza projektami - kontynuuj standardowe sprawdzanie
        }

        // Sprawdź czy user zarządza projektem związanym z tym zasobem
        switch ($permissionName) {
            case 'employee-evaluations.view':
                // Jeśli user zarządza jakimkolwiek projektem, może widzieć listę ocen
                // Szczegółowa autoryzacja dla konkretnej oceny jest w Policy
                return true; // User zarządza projektami, więc może widzieć listę

            case 'employee-evaluations.create':
                // Sprawdź employee_id z requestu
                $employeeId = request()->input('employee_id');
                if ($employeeId) {
                    $hasAccess = \App\Models\ProjectAssignment::whereIn('project_id', $userProjectIds)
                        ->where('employee_id', $employeeId)
                        ->exists();

                    return $hasAccess;
                }
                break;

            case 'employee-evaluations.update':
            case 'employee-evaluations.delete':
                // Sprawdź employee_id z modelu w route
                $route = request()->route();
                if ($route) {
                    $evaluation = $route->parameter('employeeEvaluation') ?? $route->parameter('employee_evaluation');
                    if ($evaluation instanceof \App\Models\EmployeeEvaluation) {
                        $hasAccess = \App\Models\ProjectAssignment::whereIn('project_id', $userProjectIds)
                            ->where('employee_id', $evaluation->employee_id)
                            ->exists();

                        return $hasAccess;
                    }
                }
                break;

            case 'time-logs.update':
                // Sprawdź assignments z requestu (bulk-update)
                $entries = request()->input('entries', []);
                if (! empty($entries)) {
                    $assignmentIds = collect($entries)->pluck('assignment_id')->unique()->toArray();
                    $unauthorizedAssignments = \App\Models\ProjectAssignment::whereIn('id', $assignmentIds)
                        ->whereNotIn('project_id', $userProjectIds)
                        ->exists();

                    return ! $unauthorizedAssignments;
                }
                break;
        }

        // Jeśli nie udało się zweryfikować - kontynuuj standardowe sprawdzanie
        return null;
    }

    /**
     * Get the image URL for the user.
     */
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        return asset('storage/'.$this->image_path);
    }

    /**
     * Lista użytkowników do selectów / @wzmianek — raz na żądanie.
     *
     * @return Collection<int, User>
     */
    public static function orderedDirectory(): Collection
    {
        $key = 'users.ordered-directory';
        if (! app()->bound($key)) {
            app()->instance($key, static::query()->orderBy('name')->get(['id', 'name']));
        }

        return app($key);
    }

    /**
     * Get user initials for avatar.
     */
    public function getInitialsAttribute(): string
    {
        $parts = explode(' ', $this->name);
        $initials = '';
        foreach ($parts as $part) {
            $initials .= strtoupper(substr($part, 0, 1));
        }

        return $initials;
    }

    /**
     * Adres URL otwierany z pozycji menu „Zadania”.
     */
    public function tasksHomeUrl(): string
    {
        if (($this->default_tasks_view ?? 'cards') === 'grid') {
            $query = is_array($this->default_tasks_grid_query)
                ? TasksGridUrlParams::normalize($this->default_tasks_grid_query)
                : [];

            if ($query !== []) {
                return route('tasks.grid', $query);
            }

            if ($this->default_tasks_grid_view_slug) {
                $record = TaskGridView::findVisibleTo($this, $this->default_tasks_grid_view_slug);

                if ($record) {
                    return route('tasks.grid', $record->queryStringParams());
                }
            }

            return route('tasks.grid');
        }

        return route('tasks.index');
    }

    public function usesCardsAsDefaultTasksView(): bool
    {
        return ($this->default_tasks_view ?? 'cards') === 'cards';
    }

    /**
     * @param  array<string, mixed>|null  $currentQuery
     */
    public function usesGridAsDefaultTasksView(?array $currentQuery = null): bool
    {
        if (($this->default_tasks_view ?? 'cards') !== 'grid') {
            return false;
        }

        if ($currentQuery !== null) {
            $stored = is_array($this->default_tasks_grid_query)
                ? $this->default_tasks_grid_query
                : [];

            if ($stored !== []) {
                return TasksGridUrlParams::matches($stored, $currentQuery);
            }

            $defaultSlug = $this->default_tasks_grid_view_slug ?: null;
            $currentSlug = ($currentQuery['view'] ?? null) ?: null;

            return $defaultSlug === $currentSlug;
        }

        $defaultSlug = $this->default_tasks_grid_view_slug ?: null;

        return $defaultSlug === null && empty($this->default_tasks_grid_query);
    }
}
