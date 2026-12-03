<?php

namespace App\Services\Ksef;

use App\Exceptions\KsefException;
use App\Models\Company;
use App\Models\KsefCredential;
use App\Models\KsefInvoice;
use App\Models\KsefSyncRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Pobranie metadanych faktur spółki z KSeF za wskazany okres.
 *
 * Metadane mają wszystko, czego potrzeba do dopasowań (kontrahent, kwoty, waluta,
 * typ, daty), więc fakturę zapisujemy od razu. Oryginalny XML schodzi później,
 * tylko gdy ktoś poprosi o plik konkretnej faktury.
 *
 * Duble: unikalny klucz spółka + środowisko + rola + numer KSeF. Istniejących
 * faktur nie nadpisujemy — ponowne pobranie okresu tylko uzupełnia braki.
 */
class KsefInvoiceSyncService
{
    /** Bezpiecznik na wypadek niespójnych odpowiedzi stronicowania. */
    private const MAX_PAGES_PER_WINDOW = 200;

    public function __construct(
        private readonly KsefCompanyGateway $gateway,
        private readonly KsefCounterpartyRegistrar $counterparties,
    ) {}

    public function syncPeriod(
        Company $company,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?User $triggeredBy = null,
        string $dateType = KsefSyncRun::DATE_ISSUE,
        string $role = KsefInvoice::ROLE_BUYER,
    ): KsefSyncRun {
        $credential = $company->ksefCredential ?? throw KsefException::notConfigured($company->name);

        $timezone = config('app.timezone');
        $from = $from->setTimezone($timezone)->startOfDay();
        $to = $to->setTimezone($timezone)->endOfDay();
        if ($to->isFuture()) {
            $to = CarbonImmutable::now($timezone);
        }
        if ($from->greaterThan($to)) {
            throw new KsefException('Data początkowa okresu jest późniejsza niż końcowa.');
        }

        $run = KsefSyncRun::create([
            'company_id' => $company->id,
            'environment' => $credential->environment,
            'subject_role' => $role,
            'date_type' => $dateType,
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'status' => KsefSyncRun::STATUS_RUNNING,
            'found_count' => 0,
            'created_count' => 0,
            'existing_count' => 0,
            'triggered_by' => $triggeredBy?->id,
            'started_at' => now(),
        ]);

        /** @var array<string, true> $seen */
        $seen = [];

        try {
            foreach ($this->windows($from, $to) as [$windowFrom, $windowTo]) {
                $this->syncWindow($credential, $run, $windowFrom, $windowTo, $dateType, $role, $seen);
            }

            $run->forceFill(['status' => KsefSyncRun::STATUS_SUCCESS, 'finished_at' => now()])->save();
        } catch (KsefException $e) {
            $this->markFailed($run, $e->getMessage());
        } catch (\Throwable $e) {
            $this->markFailed($run, 'Nieoczekiwany błąd: '.$e->getMessage());

            throw $e;
        }

        return $run;
    }

    private function markFailed(KsefSyncRun $run, string $message): void
    {
        $run->forceFill([
            'status' => KsefSyncRun::STATUS_FAILED,
            'error' => mb_substr($message, 0, 2000),
            'finished_at' => now(),
        ])->save();
    }

    /**
     * @param  array<string, true>  $seen
     */
    private function syncWindow(
        KsefCredential $credential,
        KsefSyncRun $run,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $dateType,
        string $role,
        array &$seen,
    ): void {
        $pageSize = (int) config('ksef.query_page_size', 250);
        $pageOffset = 0;
        $cursor = $from;

        for ($page = 0; $page < self::MAX_PAGES_PER_WINDOW; $page++) {
            $filters = [
                'subjectType' => $role === KsefInvoice::ROLE_SELLER ? 'Subject1' : 'Subject2',
                'dateRange' => [
                    'dateType' => $dateType,
                    'from' => $cursor->toIso8601String(),
                    'to' => $to->toIso8601String(),
                ],
            ];

            $response = $this->gateway->call(
                $credential,
                'metadata',
                fn (KsefClient $client, string $token) => $client->queryInvoiceMetadata($token, $filters, $pageOffset, $pageSize),
            );

            $invoices = (array) ($response['invoices'] ?? []);
            $this->counterparties->ensureFromMetadata($role, $invoices);
            $this->store($run, $credential->company_id, $credential->environment, $role, $invoices, $seen);

            if (! ($response['hasMore'] ?? false) || $invoices === []) {
                return;
            }

            if ($response['isTruncated'] ?? false) {
                // Limit 10 000 rekordów na zestaw filtrów: zawężamy zakres od daty ostatniego rekordu.
                $last = end($invoices);
                $cursor = $this->recordDate($last, $dateType, $cursor);
                $pageOffset = 0;
            } else {
                $pageOffset++;
            }
        }

        throw new KsefException('Przerwano pobieranie: KSeF zwrócił więcej stron, niż się spodziewaliśmy. Zawęź okres i spróbuj ponownie.');
    }

    /**
     * @param  array<int, array<string, mixed>>  $invoices
     * @param  array<string, true>  $seen
     */
    private function store(KsefSyncRun $run, int $companyId, string $environment, string $role, array $invoices, array &$seen): void
    {
        $numbers = array_values(array_filter(array_map(fn (array $m) => $m['ksefNumber'] ?? null, $invoices)));
        if ($numbers === []) {
            return;
        }

        $existing = KsefInvoice::query()
            ->where('company_id', $companyId)
            ->where('environment', $environment)
            ->where('subject_role', $role)
            ->whereIn('ksef_number', $numbers)
            ->pluck('ksef_number')
            ->flip();

        $found = 0;
        $created = 0;
        $alreadyStored = 0;

        foreach ($invoices as $metadata) {
            $number = $metadata['ksefNumber'] ?? null;
            if (! $number || isset($seen[$number])) {
                continue;
            }
            $seen[$number] = true;
            $found++;

            if ($existing->has($number)) {
                $alreadyStored++;

                continue;
            }

            try {
                KsefInvoice::create(KsefInvoice::attributesFromMetadata($metadata) + [
                    'company_id' => $companyId,
                    'environment' => $environment,
                    'subject_role' => $role,
                    'xml_status' => KsefInvoice::XML_PENDING,
                    'ksef_sync_run_id' => $run->id,
                ]);
                $created++;
            } catch (UniqueConstraintViolationException) {
                // Równoległe pobranie tego samego okresu zdążyło zapisać fakturę.
                $alreadyStored++;
            }
        }

        $run->increment('found_count', $found);
        $run->increment('created_count', $created);
        $run->increment('existing_count', $alreadyStored);
    }

    /**
     * Okna do 90 dni — KSeF przyjmuje zakres maks. 100 dni.
     *
     * @return \Generator<int, array{CarbonImmutable, CarbonImmutable}>
     */
    private function windows(CarbonImmutable $from, CarbonImmutable $to): \Generator
    {
        $days = max(1, (int) config('ksef.query_window_days', 90));
        $start = $from;

        while ($start->lessThanOrEqualTo($to)) {
            $end = $start->addDays($days)->subSecond();
            if ($end->greaterThan($to)) {
                $end = $to;
            }

            yield [$start, $end];

            $start = $end->addSecond();
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordDate(array $metadata, string $dateType, CarbonImmutable $fallback): CarbonImmutable
    {
        $timezone = config('app.timezone');

        $value = match ($dateType) {
            KsefSyncRun::DATE_PERMANENT_STORAGE => $metadata['permanentStorageDate'] ?? null,
            'Invoicing' => $metadata['invoicingDate'] ?? null,
            default => isset($metadata['issueDate']) ? $metadata['issueDate'].'T00:00:00' : null,
        };

        if (! $value) {
            return $fallback;
        }

        $date = $dateType === KsefSyncRun::DATE_ISSUE
            ? CarbonImmutable::parse($value, $timezone)
            : CarbonImmutable::parse($value)->setTimezone($timezone);

        return $date->greaterThan($fallback) ? $date : $fallback;
    }
}
