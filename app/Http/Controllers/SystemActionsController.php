<?php

namespace App\Http\Controllers;

use App\Services\RoutePermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SystemActionsController extends Controller
{
    public function __construct(
        private RoutePermissionService $routePermissionService
    ) {}

    /**
     * Clear permissions and route cache.
     */
    public function clearPermissions(): RedirectResponse
    {
        try {
            Artisan::call('permission:cache-reset');
            Artisan::call('route:clear');
            $this->routePermissionService->clearCache();

            return redirect()->route('system-actions.index')
                ->with('success', 'Cache uprawnień i route zostały odświeżone!');
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd: '.$e->getMessage());
        }
    }

    /**
     * Synchronize permissions from routes to database.
     * Creates new permissions and removes old ones that no longer exist in routes.
     */
    public function syncPermissions(): RedirectResponse
    {
        try {
            $routePerms = $this->routePermissionService->getAllPermissionsFromRoutes();

            // Get all permission names from routes
            $routePermissionNames = $routePerms->pluck('name')->toArray();

            // Get all existing permissions from database
            $existingPermissions = Permission::where('guard_name', 'web')->get();
            $existingPermissionNames = $existingPermissions->pluck('name')->toArray();

            // Find permissions to create and to delete
            $toCreate = array_diff($routePermissionNames, $existingPermissionNames);
            $toDelete = array_diff($existingPermissionNames, $routePermissionNames);

            $created = 0;
            $deleted = 0;

            // Create new permissions
            foreach ($toCreate as $permissionName) {
                Permission::create([
                    'name' => $permissionName,
                    'guard_name' => 'web',
                ]);
                $created++;
            }

            // Delete old permissions that no longer exist in routes
            if (! empty($toDelete)) {
                Permission::where('guard_name', 'web')
                    ->whereIn('name', $toDelete)
                    ->delete();
                $deleted = count($toDelete);
            }

            // Clear cache after sync
            Artisan::call('permission:cache-reset');
            $this->routePermissionService->clearCache();

            $message = 'Synchronizacja zakończona!';
            if ($created > 0) {
                $message .= " Utworzono: {$created}.";
            }
            if ($deleted > 0) {
                $message .= " Usunięto: {$deleted}.";
            }
            if ($created === 0 && $deleted === 0) {
                $message .= ' Wszystko aktualne.';
            }

            return redirect()->route('system-actions.index')
                ->with('success', $message);
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd synchronizacji: '.$e->getMessage());
        }
    }

    /**
     * Clear all cache.
     */
    public function clearCache(): RedirectResponse
    {
        try {
            Artisan::call('optimize:clear');
            Artisan::call('permission:cache-reset');
            Cache::flush();
            $this->routePermissionService->clearCache();

            return redirect()->route('system-actions.index')
                ->with('success', 'Wszystkie cache zostały wyczyszczone pomyślnie!');
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd: '.$e->getMessage());
        }
    }

    /**
     * Export a full JSON backup of all database tables (data only, no binary files).
     */
    public function backupDatabase(): StreamedResponse
    {
        $dbName = DB::getDatabaseName();
        $tablesRaw = DB::select('SHOW TABLES');
        $key = 'Tables_in_'.$dbName;

        $backup = [
            'generated_at' => now()->toIso8601String(),
            'app_env' => config('app.env'),
            'database' => $dbName,
            'tables' => [],
        ];

        foreach ($tablesRaw as $tableRow) {
            $tableName = $tableRow->$key;
            $backup['tables'][$tableName] = DB::table($tableName)->get()->toArray();
        }

        $filename = 'backup_'.$dbName.'_'.now()->format('Y-m-d_His').'.json';
        $json = json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response()->streamDownload(function () use ($json) {
            echo $json;
        }, $filename, [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    /**
     * Seed the database.
     * Only available in non-production environments.
     */
    public function seedDatabase(): RedirectResponse
    {
        // Double check environment (should be protected by route, but extra safety)
        if (app()->environment('production')) {
            abort(403, 'Seeding is not allowed in production environment.');
        }

        try {
            Artisan::call('db:seed', [
                '--force' => true,
                '--no-interaction' => true,
            ]);

            $output = Artisan::output();

            return redirect()->route('system-actions.index')
                ->with('success', 'Baza danych została zaseedowana pomyślnie! '.($output ?: ''));
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd podczas seedowania bazy danych: '.$e->getMessage());
        }
    }
}
