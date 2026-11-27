<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCompanyRequest;
use App\Http\Requests\UpdateCompanyRequest;
use App\Models\Company;
use App\Models\KsefInvoice;
use App\Models\KsefSyncRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyController extends Controller
{
    public function index(): View
    {
        return view('companies.index');
    }

    public function create(): View
    {
        return view('companies.create');
    }

    public function store(StoreCompanyRequest $request): RedirectResponse
    {
        Company::create($request->validated());

        return redirect()->route('companies.index')
            ->with('success', 'Spółka została dodana.');
    }

    public function show(Company $company, Request $request): View
    {
        return $this->renderShow($company, $request);
    }

    /**
     * Wspólny render karty spółki (także alias /companies/{id}/ksef).
     */
    public function renderShow(
        Company $company,
        Request $request,
        ?string $forceTab = null,
    ): View {
        $filter = $request->get('filter', 'all');
        $rawTab = $forceTab ?? $request->get('tab');
        if ($rawTab === 'config') {
            $rawTab = in_array($request->get('section'), ['bank', 'ksef'], true)
                ? $request->get('section')
                : 'bank';
        }
        $tab = in_array($rawTab, ['overview', 'bank', 'ksef'], true) ? $rawTab : 'overview';

        $assignmentsQuery = $company->assignments()
            ->with('employee')
            ->orderBy('start_date', 'desc');

        if ($filter === 'active') {
            $assignmentsQuery->active();
        }

        $assignments = $assignmentsQuery->paginate(10)->withQueryString();
        $company->load(['comments.user', 'ksefCredential']);

        $bankAccounts = $company->bankAccounts()
            ->orderByDesc('is_active')
            ->orderBy('currency')
            ->orderBy('name')
            ->get();

        $credential = $company->ksefCredential;
        $invoiceStats = null;
        $runs = collect();
        $defaultFrom = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $defaultTo = now()->toDateString();

        if ($tab === 'ksef') {
            $environment = $credential?->environment;
            $invoiceStats = $environment === null ? null : KsefInvoice::query()
                ->where('company_id', $company->id)
                ->where('environment', $environment)
                ->selectRaw('COUNT(*) as total')
                ->selectRaw('SUM(CASE WHEN xml_status = ? THEN 1 ELSE 0 END) as xml_pending', [KsefInvoice::XML_PENDING])
                ->selectRaw('SUM(CASE WHEN xml_status = ? THEN 1 ELSE 0 END) as xml_failed', [KsefInvoice::XML_FAILED])
                ->first();

            $runs = $company->ksefSyncRuns()
                ->with('triggeredBy')
                ->latest('id')
                ->limit(10)
                ->get();

            $lastRun = $runs->firstWhere('status', KsefSyncRun::STATUS_SUCCESS);
            $defaultFrom = $lastRun?->date_to?->toDateString() ?? $defaultFrom;
        }

        return view('companies.show', [
            'company' => $company,
            'assignments' => $assignments,
            'filter' => $filter,
            'bankAccounts' => $bankAccounts,
            'credential' => $credential,
            'invoiceStats' => $invoiceStats,
            'runs' => $runs,
            'defaultFrom' => $defaultFrom,
            'defaultTo' => $defaultTo,
            'forcedTab' => $forceTab,
        ]);
    }

    public function edit(Company $company): RedirectResponse
    {
        return redirect()->route('companies.show', [
            'company' => $company,
            'edit' => 1,
        ]);
    }

    public function update(UpdateCompanyRequest $request, Company $company): RedirectResponse
    {
        $company->update($request->validated());

        return redirect()->route('companies.show', $company)
            ->with('success', 'Zapisano dane spółki.');
    }

    public function destroy(Company $company): RedirectResponse
    {
        $company->delete();

        return redirect()->route('companies.index')
            ->with('success', 'Spółka została usunięta.');
    }
}
