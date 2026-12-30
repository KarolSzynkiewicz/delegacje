<?php

namespace App\Http\Middleware;

use App\Services\RoutePermissionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckResourcePermission
{
    public function __construct(
        protected RoutePermissionService $routePermissionService
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();
        $user = $request->user();

        // If user is not authenticated, let auth middleware handle it
        if (! $user) {
            return $next($request);
        }

        // Admin always has access
        if ($user->isAdmin()) {
            return $next($request);
        }

        $route = $request->route();
        $routeName = $route?->getName();

        // Akcje systemowe zostają przy administratorze — nie da się ich nadać roli.
        if (is_string($routeName) && str_starts_with($routeName, 'system-actions.')) {
            abort(403, 'Brak uprawnień do wykonania tej akcji.');
        }

        // If route has no name, allow (might be closure routes or special cases)
        if (! $route || ! $route->getName()) {
            return $next($request);
        }

        // Get permission for route using RoutePermissionService
        $permissionName = $this->routePermissionService->getPermissionForRouteObject($route);

        // If we can't determine permission, check if route is excluded
        if (! $permissionName) {
            $routeName = $route->getName();

            // If route is excluded from permission checking, allow access
            if ($this->routePermissionService->isExcluded($routeName)) {
                return $next($request);
            }

            // Route is not excluded but has no permission - this is an error
            if (app()->environment('local', 'testing')) {
                throw new \Exception("Cannot determine permission for route: {$routeName}. Route must have permission_type and resource in defaults.");
            }
            Log::error('Cannot determine permission for route', [
                'route' => $routeName,
                'uri' => $request->path(),
                'method' => $request->method(),
            ]);
            abort(500, 'Route configuration error');
        }

        // Check if user has permission
        $hasPermission = $user->hasPermission($permissionName);

        // Książka serwisowa: ten sam krąg co przypisania pojazdów (vehicle-repairs.* → fallback)
        if (! $hasPermission && $routeName && str_starts_with($routeName, 'vehicle-repairs.')) {
            $hasPermission = $user->hasPermission('vehicle-assignments.view');
        }

        // Legacy leases.* (sprzed scalenia z accommodations) — ten sam krąg co mieszkania
        if (! $hasPermission && is_string($permissionName) && str_starts_with($permissionName, 'leases.')) {
            $hasPermission = $user->hasPermission('accommodations.'.substr($permissionName, strlen('leases.')));
        }

        if (! $hasPermission) {
            Log::warning('CheckResourcePermission: Permission denied', [
                'route' => $routeName,
                'permission' => $permissionName,
                'user_id' => $user->id,
            ]);
            abort(403, 'Brak uprawnień do wykonania tej akcji.');
        }

        Log::info('CheckResourcePermission: Access granted', [
            'route' => $routeName,
            'permission' => $permissionName,
            'user_id' => $user->id,
        ]);

        return $next($request);
    }
}
