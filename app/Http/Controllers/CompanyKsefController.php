<?php

namespace App\Http\Controllers;

use App\Exceptions\KsefException;
use App\Http\Requests\UpdateKsefCredentialRequest;
use App\Models\Company;
use App\Models\KsefCredential;
use App\Models\KsefSyncRun;
use App\Services\AuditLogger;
use App\Services\Ksef\KsefAuthenticator;
use App\Services\Ksef\KsefCertificate;
use App\Services\Ksef\KsefInvoiceSyncService;
use App\Services\Ksef\KsefInvoiceXmlFetcher;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * KSeF spółki: certyfikat, test połączenia, pobieranie faktur za okres i historia pobrań.
 *
 * Certyfikat przychodzi klasycznym formularzem (nie uploadem Livewire), żeby klucz
 * prywatny nie lądował w katalogu plików tymczasowych — czytamy go z requestu w pamięci.
 */
class CompanyKsefController extends Controller
{
    private const MAX_SYNC_DAYS = 366;

    public function show(Company $company, Request $request): View
    {
        // Alias pod uprawnieniem ksef-invoices.view — ten sam UI co zakładka KSeF.
        return app(CompanyController::class)->renderShow($company, $request, 'ksef');
    }

    private function configRedirect(Company $company): RedirectResponse
    {
        return redirect()->route('companies.show', [
            'company' => $company,
            'tab' => 'ksef',
        ]);
    }

    public function update(UpdateKsefCredentialRequest $request, Company $company, KsefAuthenticator $authenticator): RedirectResponse
    {
        $credential = $company->ksefCredential;
        $before = $credential ? $this->auditable($credential) : null;

        try {
            $certificate = $request->hasNewCertificate() ? $this->certificateFromRequest($request) : null;
        } catch (KsefException $e) {
            return back()->withErrors(['certificate' => $e->getMessage()])->withInput($request->safe()->only(['environment', 'subject_identifier_type', 'certificate_format']));
        }

        if ($certificate === null && $credential === null) {
            return back()->withErrors(['certificate' => 'Wgraj certyfikat — spółka nie ma jeszcze zapisanego dostępu do KSeF.'])->withInput($request->safe()->only(['environment', 'subject_identifier_type', 'certificate_format']));
        }

        $credential ??= new KsefCredential(['company_id' => $company->id, 'created_by' => $request->user()?->id]);
        $credential->fill([
            'environment' => $request->validated('environment'),
            'subject_identifier_type' => $request->validated('subject_identifier_type'),
            'updated_by' => $request->user()?->id,
        ]);
        if ($certificate !== null) {
            $credential->fill(KsefCredential::certificateAttributes($certificate));
        }

        if (! $credential->exists || $credential->isDirty(['environment', 'subject_identifier_type', 'certificate_fingerprint'])) {
            $credential->forgetTokens();
            $credential->forceFill([
                'status' => KsefCredential::STATUS_UNVERIFIED,
                'last_error' => null,
                'throttled_until' => null,
            ]);
        }

        $credential->save();
        AuditLogger::log($credential, $before === null ? 'created' : 'updated', $before, $this->auditable($credential));

        return $this->verify($company, $credential, $authenticator, 'Zapisano dostęp do KSeF');
    }

    public function destroy(Company $company): RedirectResponse
    {
        $credential = $company->ksefCredential;
        if ($credential) {
            AuditLogger::log($credential, 'deleted', $this->auditable($credential), null);
            $credential->delete();
        }

        return $this->configRedirect($company)
            ->with('success', 'Usunięto certyfikat KSeF spółki. Pobrane faktury zostają w systemie.');
    }

    public function test(Company $company, KsefAuthenticator $authenticator): RedirectResponse
    {
        $credential = $company->ksefCredential;
        if (! $credential) {
            return back()->with('error', KsefException::notConfigured($company->name)->getMessage());
        }

        try {
            KsefCredential::assertEnvironmentAllowed($credential->environment);
        } catch (KsefException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->verify($company, $credential, $authenticator, 'Połączenie z KSeF działa');
    }

    public function sync(
        Request $request,
        Company $company,
        KsefInvoiceSyncService $sync,
        KsefInvoiceXmlFetcher $fetcher,
    ): RedirectResponse {
        $data = $request->validate([
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'date_type' => ['required', 'string', Rule::in(array_keys(KsefSyncRun::dateTypeOptions()))],
        ], [], [
            'date_from' => 'początek okresu',
            'date_to' => 'koniec okresu',
            'date_type' => 'typ daty',
        ]);

        $from = CarbonImmutable::parse($data['date_from']);
        $to = CarbonImmutable::parse($data['date_to']);
        if ($from->diffInDays($to) > self::MAX_SYNC_DAYS) {
            return back()->withErrors(['date_to' => 'Jednorazowo można pobrać maksymalnie rok — KSeF ma niskie limity zapytań.'])->withInput();
        }

        $credential = $company->ksefCredential;
        if (! $credential) {
            return back()->with('error', KsefException::notConfigured($company->name)->getMessage());
        }

        try {
            KsefCredential::assertEnvironmentAllowed($credential->environment);
            $run = $sync->syncPeriod($company, $from, $to, $request->user(), $data['date_type']);
        } catch (KsefException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        if ($run->status === KsefSyncRun::STATUS_FAILED) {
            return back()->with('error', 'Pobieranie przerwane: '.$run->error)->withInput();
        }

        $summary = "Pobrano okres {$run->date_from->format('d.m.Y')}–{$run->date_to->format('d.m.Y')}: "
            ."znaleziono {$run->found_count}, nowych {$run->created_count}, już w systemie {$run->existing_count}.";

        if ($run->created_count > 0) {
            $xml = $fetcher->fetchPending($credential->fresh());
            $summary .= " Pliki XML: pobrano {$xml['fetched']} od razu, reszta dociągnie się w tle.";
        }

        return $this->configRedirect($company)->with('success', $summary);
    }

    private function verify(Company $company, KsefCredential $credential, KsefAuthenticator $authenticator, string $successPrefix): RedirectResponse
    {
        $redirect = $this->configRedirect($company);

        try {
            $authenticator->authenticate($credential);
        } catch (KsefException $e) {
            return $redirect->with('error', "{$successPrefix}, ale logowanie do KSeF nie powiodło się: {$e->getMessage()}");
        }

        return $redirect->with('success', "{$successPrefix} — zalogowano do KSeF ({$credential->environmentLabel()}) w kontekście NIP {$company->nip}.");
    }

    private function certificateFromRequest(UpdateKsefCredentialRequest $request): KsefCertificate
    {
        if ($request->input('certificate_format') === 'p12') {
            return KsefCertificate::fromPkcs12(
                (string) $request->file('p12_file')->get(),
                (string) $request->input('p12_password', ''),
            );
        }

        return KsefCertificate::fromPem(
            (string) $request->file('certificate_file')->get(),
            (string) $request->file('private_key_file')->get(),
            $request->filled('private_key_password') ? (string) $request->input('private_key_password') : null,
        );
    }

    /**
     * Do audytu tylko pola jawne — nigdy certyfikat, klucz ani tokeny.
     *
     * @return array<string, mixed>
     */
    private function auditable(KsefCredential $credential): array
    {
        return [
            'environment' => $credential->environment,
            'subject_identifier_type' => $credential->subject_identifier_type,
            'certificate_fingerprint' => $credential->certificate_fingerprint,
            'certificate_identifier' => $credential->certificate_identifier,
            'certificate_valid_to' => $credential->certificate_valid_to?->toDateString(),
        ];
    }
}
