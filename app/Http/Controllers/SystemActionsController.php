<?php

namespace App\Http\Controllers;

use App\Enums\LocationPurposeType;
use App\Models\Accommodation;
use App\Models\Location;
use App\Models\LogisticsEvent;
use App\Models\Project;
use App\Models\Vehicle;
use App\Models\VehicleRepair;
use App\Models\Warehouse;
use App\Services\Bank\BankTransactionFieldNormalizer;
use App\Services\CostRegistryService;
use App\Services\RoutePermissionService;
use App\Services\WorkItemSync;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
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
     * Run database migrations.
     */
    public function runMigrations(): RedirectResponse
    {
        try {
            Artisan::call('migrate', [
                '--force' => true,
                '--no-interaction' => true,
            ]);

            $output = Artisan::output();

            return redirect()->route('system-actions.index')
                ->with('success', 'Migracje uruchomione pomyślnie! '.($output ?: 'Brak nowych migracji do uruchomienia.'));
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd podczas uruchamiania migracji: '.$e->getMessage());
        }
    }

    /**
     * Toggle debug mode on.
     */
    public function debugOn(): RedirectResponse
    {
        try {
            Cache::put('force_debug_mode', true, now()->addHour());

            return redirect()->route('system-actions.index')
                ->with('success', '🐛 Debug mode WŁĄCZONY na 1 godzinę! Odśwież stronę aby zobaczyć szczegółowe błędy.');
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd: '.$e->getMessage());
        }
    }

    /**
     * Toggle debug mode off.
     */
    public function debugOff(): RedirectResponse
    {
        try {
            Cache::forget('force_debug_mode');

            return redirect()->route('system-actions.index')
                ->with('success', '✅ Debug mode WYŁĄCZONY! Błędy znów ukryte.');
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd: '.$e->getMessage());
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
     * Jednorazowy backfill indeksu /tasks2. Stare project_tasks sprzed tabeli
     * work_items nie mają wiersza w backlogu, dopóki ktoś ich nie edytuje —
     * stąd grid na produkcji pokazuje tylko dzisiejsze zadania.
     */
    public function syncWorkItems(WorkItemSync $sync): RedirectResponse
    {
        try {
            set_time_limit(0);

            $count = $sync->backfill();

            return redirect()->route('system-actions.index')
                ->with('success', "Backfill «Utworzono przez» zakończony. Zapisano {$count} wierszy backlogu. Odśwież /tasks2.");
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd backfillu zadań: '.$e->getMessage());
        }
    }

    /**
     * Jednorazowy backfill typów Spotkanie / Oddzwonienie na work_items.
     * Stare karty zgadywane z nazwy albo starts_at zostają Zadaniem, dopóki
     * ktoś nie odpali tej akcji — sync przy edycji już nie nadpisuje typu.
     */
    public function backfillMeetingTypes(WorkItemSync $sync): RedirectResponse
    {
        try {
            set_time_limit(0);

            $stats = $sync->backfillMeetingTypes();

            return redirect()->route('system-actions.index')
                ->with(
                    'success',
                    "Backfill typów zakończony. Spotkania: {$stats['meetings']}, oddzwonienia: {$stats['callbacks']}."
                );
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd backfillu typów: '.$e->getMessage());
        }
    }

    /**
     * Dopisz do rejestru kosztów wypłacone payrollki i zaliczki z wybranego zakresu dat.
     */
    public function backfillPaidLaborCosts(Request $request, CostRegistryService $registry): RedirectResponse
    {
        $validated = $request->validate([
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
        ], [
            'date_from.required' => 'Podaj początek okresu.',
            'date_to.required' => 'Podaj koniec okresu.',
            'date_to.after_or_equal' => 'Koniec okresu nie może być wcześniejszy niż początek.',
        ]);

        try {
            set_time_limit(0);

            $from = Carbon::parse($validated['date_from'])->startOfDay();
            $to = Carbon::parse($validated['date_to'])->startOfDay();
            $created = $registry->backfillPaidLabor($from, $to);

            return redirect()->route('system-actions.index')
                ->with(
                    'success',
                    "Backfill kosztów zakończony ({$from->toDateString()} – {$to->toDateString()}). "
                    ."Nowe pozycje: payroll {$created['payroll']}, zaliczki {$created['advance']}."
                );
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd backfillu kosztów: '.$e->getMessage());
        }
    }

    /**
     * Podgląd normalizacji pól wyciągów (zawsze dry-run) → zatwierdzenie na osobnej stronie.
     */
    public function previewNormalizeBankTransactionFields(
        Request $request,
        BankTransactionFieldNormalizer $normalizer,
    ): View|RedirectResponse {
        $validated = $this->validateBankFieldNormalizeDates($request);

        try {
            set_time_limit(0);

            [$from, $to] = $this->parseBankFieldNormalizeDates($validated);
            $stats = $normalizer->run($from, $to, dryRun: true, sampleLimit: 80);

            return view('system-actions.normalize-bank-fields', [
                'stats' => $stats,
                'dateFrom' => $validated['date_from'] ?? null,
                'dateTo' => $validated['date_to'] ?? null,
                'periodLabel' => $this->bankFieldNormalizePeriodLabel($from, $to),
                'ruleLabels' => $this->bankFieldNormalizeRuleLabels(),
                'fieldLabels' => [
                    'title' => 'Tytuł',
                    'information' => 'Opis z wyciągu',
                    'counterparty_name' => 'Kontrahent',
                    'counterparty_iban' => 'IBAN kontrahenta',
                    'counterparty_account' => 'Rachunek kontrahenta',
                    'counterparty_bic' => 'BIC kontrahenta',
                    'transaction_type' => 'Typ',
                    'customer_reference' => 'Ref. klienta',
                    'bank_reference' => 'Ref. banku',
                ],
            ]);
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd podglądu normalizacji wyciągów: '.$e->getMessage());
        }
    }

    /**
     * Zapis normalizacji po zatwierdzeniu podglądu (wybrane ID albo cały zakres).
     */
    public function applyNormalizeBankTransactionFields(
        Request $request,
        BankTransactionFieldNormalizer $normalizer,
    ): RedirectResponse {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'transaction_ids' => ['nullable', 'array'],
            'transaction_ids.*' => ['integer', 'min:1'],
            'apply_all' => ['nullable', 'boolean'],
        ], [
            'date_to.after_or_equal' => 'Koniec okresu nie może być wcześniejszy niż początek.',
        ]);

        try {
            set_time_limit(0);

            [$from, $to] = $this->parseBankFieldNormalizeDates($validated);
            $applyAll = $request->boolean('apply_all');
            $ids = array_values(array_unique(array_map('intval', $validated['transaction_ids'] ?? [])));

            if (! $applyAll && $ids === []) {
                return redirect()->route('system-actions.index')
                    ->with('error', 'Nie wybrano żadnej transakcji do zatwierdzenia.');
            }

            $stats = $normalizer->run(
                $from,
                $to,
                dryRun: false,
                sampleLimit: 0,
                onlyIds: $applyAll ? null : $ids,
            );
            $rules = collect($stats['by_rule'])
                ->map(fn (int $n, string $rule) => ($this->bankFieldNormalizeRuleLabels()[$rule] ?? $rule).": {$n}")
                ->implode(', ');
            $scope = $applyAll
                ? $this->bankFieldNormalizePeriodLabel($from, $to)
                : (count($ids) === 1 ? 'ID '.$ids[0] : count($ids).' zaznaczonych');

            return redirect()->route('system-actions.index')
                ->with(
                    'success',
                    'Zapisano normalizację wyciągów ('.$scope.'). '
                    ."Przeskanowano {$stats['scanned']}, zmieniono {$stats['updated']}"
                    .($rules !== '' ? " ({$rules})." : '.')
                );
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd zapisu normalizacji wyciągów: '.$e->getMessage());
        }
    }

    /**
     * @return array{date_from?: string|null, date_to?: string|null}
     */
    private function validateBankFieldNormalizeDates(Request $request): array
    {
        return $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ], [
            'date_to.after_or_equal' => 'Koniec okresu nie może być wcześniejszy niż początek.',
        ]);
    }

    /**
     * @param  array{date_from?: string|null, date_to?: string|null}  $validated
     * @return array{0: \Carbon\Carbon|null, 1: \Carbon\Carbon|null}
     */
    private function parseBankFieldNormalizeDates(array $validated): array
    {
        $from = filled($validated['date_from'] ?? null)
            ? Carbon::parse($validated['date_from'])->startOfDay()
            : null;
        $to = filled($validated['date_to'] ?? null)
            ? Carbon::parse($validated['date_to'])->startOfDay()
            : null;

        return [$from, $to];
    }

    private function bankFieldNormalizePeriodLabel(?Carbon $from, ?Carbon $to): string
    {
        if ($from && $to) {
            return $from->toDateString().' – '.$to->toDateString();
        }
        if ($from) {
            return 'od '.$from->toDateString();
        }
        if ($to) {
            return 'do '.$to->toDateString();
        }

        return 'cała baza';
    }

    /**
     * @return array<string, string>
     */
    private function bankFieldNormalizeRuleLabels(): array
    {
        return [
            'clear_title_mirrors_info' => 'Czyść tytuł = opis',
            'split_ca_counterparty' => 'CA: kontrahent z bloba',
            'split_ca_iban' => 'CA: IBAN z bloba',
            'split_ca_account' => 'CA: rachunek z bloba',
            'split_ca_bic' => 'CA: BIC banku odbiorcy',
            'split_ca_bank_ref' => 'CA: ID operacji → ref banku',
            'split_ca_payment_title' => 'CA: tytuł operacji → ref',
            'split_ca_title' => 'CA: krótki tytuł',
            'split_ca_type' => 'CA: typ operacji',
            'split_ca_information' => 'CA: posprzątany opis',
            'shorten_carte_type' => 'Skróć typ CARTE',
            'counterparty_from_carte' => 'Merchant z CARTE → kontrahent',
            'strip_amount_from_carte_info' => 'CARTE: opis bez kwoty',
            'title_from_carte_merchant' => 'CARTE: tytuł = merchant',
            'clear_carte_title' => 'CARTE: czyść tytuł-linię',
            'strip_amount_from_type' => 'Obetnij kwotę z typu',
            'move_iban_from_counterparty' => 'IBAN z kontrahenta → IBAN',
            'iban_from_information' => 'IBAN z opisu',
            'counterparty_from_de_pour' => 'Kontrahent z DE:/POUR:',
            'clear_fee_as_counterparty' => 'Czyść opłatę jako kontrahenta',
        ];
    }

    /**
     * Fix location names: where location.name == location.address, replace with the linked accommodation name.
     */
    public function fixLocationNames(): RedirectResponse
    {
        try {
            $fixed = 0;

            Accommodation::whereNotNull('location_id')
                ->with('location')
                ->get()
                ->each(function (Accommodation $acc) use (&$fixed) {
                    $loc = $acc->location;
                    if (! $loc) {
                        return;
                    }

                    // Jeśli nazwa lokalizacji wygląda jak adres (= pole address lub city lokalizacji)
                    $looksLikeAddress = $loc->address && trim($loc->name) === trim($loc->address);

                    if ($looksLikeAddress) {
                        $loc->update(['name' => $acc->name]);
                        $fixed++;
                    }
                });

            return redirect()->route('system-actions.index')
                ->with('success', "Naprawiono nazw lokalizacji: {$fixed}.");
        } catch (\Exception $e) {
            return redirect()->route('system-actions.index')
                ->with('error', 'Błąd: '.$e->getMessage());
        }
    }

    /**
     * Sync location purposes based on actual data:
     * - accommodations → QUARTER
     * - projects        → PROJECT
     */
    public function syncLocationPurposes(): RedirectResponse
    {
        try {
            $stats = ['quarter' => 0, 'project' => 0, 'workshop' => 0, 'warehouse' => 0, 'other' => 0];

            // Lokalizacje z mieszkaniami → Kwatera
            Accommodation::whereNotNull('location_id')
                ->with('location')
                ->get()
                ->each(function (Accommodation $acc) use (&$stats) {
                    if ($acc->location) {
                        $acc->location->addPurposes([LocationPurposeType::QUARTER]);
                        $stats['quarter']++;
                    }
                });

            // Lokalizacje z projektami → Projekt
            Project::whereNotNull('location_id')
                ->with('location')
                ->get()
                ->each(function (Project $project) use (&$stats) {
                    if ($project->location) {
                        $project->location->addPurposes([LocationPurposeType::PROJECT]);
                        $stats['project']++;
                    }
                });

            // Lokalizacje z naprawami pojazdów → Warsztat
            VehicleRepair::whereNotNull('location_id')
                ->with('location')
                ->get()
                ->each(function (VehicleRepair $repair) use (&$stats) {
                    if ($repair->location) {
                        $repair->location->addPurposes([LocationPurposeType::WORKSHOP]);
                        $stats['workshop']++;
                    }
                });

            // Lokalizacje z magazynami → Magazyn
            Warehouse::whereNotNull('location_id')
                ->with('location')
                ->get()
                ->each(function (Warehouse $warehouse) use (&$stats) {
                    if ($warehouse->location) {
                        $warehouse->location->addPurposes([LocationPurposeType::WAREHOUSE]);
                        $stats['warehouse']++;
                    }
                });

            // Lokalizacje widoczne w logistyce / pojazdach, które nie mają żadnego typu → Inne
            $locationIdsFromLogistics = LogisticsEvent::query()
                ->selectRaw('from_location_id as location_id')
                ->union(LogisticsEvent::query()->selectRaw('to_location_id as location_id'))
                ->pluck('location_id')
                ->filter()
                ->unique()
                ->values();

            $locationIdsFromVehicles = Vehicle::query()
                ->whereNotNull('current_location_id')
                ->pluck('current_location_id')
                ->filter()
                ->unique()
                ->values();

            $fallbackLocationIds = $locationIdsFromLogistics
                ->merge($locationIdsFromVehicles)
                ->unique()
                ->values();

            if ($fallbackLocationIds->isNotEmpty()) {
                Location::whereIn('id', $fallbackLocationIds)
                    ->withCount('purposes')
                    ->get()
                    ->each(function (Location $loc) use (&$stats) {
                        if (($loc->purposes_count ?? 0) === 0) {
                            $loc->addPurposes([LocationPurposeType::OTHER]);
                            $stats['other']++;
                        }
                    });
            }

            // Ostateczny fallback: wszystkie lokalizacje bez żadnego typu → Inne
            Location::withCount('purposes')
                ->get()
                ->each(function (Location $loc) use (&$stats) {
                    if (($loc->purposes_count ?? 0) === 0) {
                        $loc->addPurposes([LocationPurposeType::OTHER]);
                        $stats['other']++;
                    }
                });

            $msg = 'Typy lokalizacji zaktualizowane — '
                ."kwatery: {$stats['quarter']}, "
                ."projekty: {$stats['project']}, "
                ."warsztaty: {$stats['workshop']}, "
                ."magazyny: {$stats['warehouse']}, "
                ."inne: {$stats['other']}.";

            return redirect()->route('system-actions.index')
                ->with('success', $msg);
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
