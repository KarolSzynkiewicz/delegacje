<?php

namespace App\Services\Ksef;

use App\Exceptions\KsefException;
use App\Models\KsefCredential;
use App\Models\KsefInvoice;
use App\Models\KsefInvoiceXml;

/**
 * Dociąga oryginalny XML jednej faktury, która ma już zapisane metadane.
 *
 * GET /invoices/ksef/{numer} ma niski limit godzinowy, więc wołamy go tylko
 * na żądanie przy konkretnej fakturze.
 */
class KsefInvoiceXmlFetcher
{
    public function __construct(private readonly KsefCompanyGateway $gateway) {}

    /**
     * Ręczne dobranie porcji. Nie jest wołane z harmonogramu ani z pobrania okresu.
     *
     * @return array{fetched: int, failed: int, stopped: ?string}
     */
    public function fetchPending(KsefCredential $credential, ?int $limit = null): array
    {
        $limit ??= (int) config('ksef.xml_fetch_per_run', 10);
        $maxAttempts = (int) config('ksef.xml_fetch_max_attempts', 5);
        $result = ['fetched' => 0, 'failed' => 0, 'stopped' => null];

        $invoices = KsefInvoice::query()
            ->where('company_id', $credential->company_id)
            ->where('environment', $credential->environment)
            ->where('xml_status', KsefInvoice::XML_PENDING)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($invoices as $invoice) {
            try {
                $this->pull($credential, $invoice, $maxAttempts);
            } catch (KsefException $e) {
                $result['stopped'] = $e->getMessage();

                break;
            }

            $result[$invoice->xml_status === KsefInvoice::XML_FETCHED ? 'fetched' : 'failed']++;
        }

        return $result;
    }

    public function fetchInvoice(KsefInvoice $invoice): void
    {
        if ($invoice->xml_status === KsefInvoice::XML_FETCHED && $invoice->xml()->exists()) {
            return;
        }

        $credential = KsefCredential::query()
            ->where('company_id', $invoice->company_id)
            ->first();

        if ($credential === null || $credential->environment !== $invoice->environment) {
            $invoice->loadMissing('company');
            throw KsefException::notConfigured($invoice->company?->name ?? 'spółki');
        }

        KsefCredential::assertEnvironmentAllowed($credential->environment);

        $this->pull($credential, $invoice, (int) config('ksef.xml_fetch_max_attempts', 5));
        $invoice->refresh();

        if ($invoice->xml_status !== KsefInvoice::XML_FETCHED) {
            throw new KsefException($invoice->xml_error ?: 'Nie udało się pobrać pliku tej faktury z KSeF.');
        }
    }

    private function pull(KsefCredential $credential, KsefInvoice $invoice, int $maxAttempts): void
    {
        try {
            $xml = $this->gateway->call(
                $credential,
                'invoice',
                fn (KsefClient $client, string $token) => $client->invoiceXml($token, $invoice->ksef_number),
            );
        } catch (KsefException $e) {
            if ($e->isRateLimit() || $e->kind === KsefException::KIND_TRANSPORT || $e->kind === KsefException::KIND_AUTH) {
                throw $e;
            }

            $this->recordFailure($invoice, $e->getMessage(), $maxAttempts);

            return;
        }

        $hash = base64_encode(hash('sha256', $xml, true));
        if ($invoice->invoice_hash !== '' && ! hash_equals($invoice->invoice_hash, $hash)) {
            $this->recordFailure($invoice, 'Skrót pobranego XML nie zgadza się ze skrótem z KSeF.', $maxAttempts);

            return;
        }

        KsefInvoiceXml::updateOrCreate(
            ['ksef_invoice_id' => $invoice->id],
            ['content' => $xml, 'sha256' => hash('sha256', $xml)],
        );

        $invoice->forceFill([
            'xml_status' => KsefInvoice::XML_FETCHED,
            'xml_fetched_at' => now(),
            'xml_error' => null,
        ])->save();
    }

    private function recordFailure(KsefInvoice $invoice, string $message, int $maxAttempts): void
    {
        $attempts = $invoice->xml_attempts + 1;

        $invoice->forceFill([
            'xml_attempts' => $attempts,
            'xml_error' => mb_substr($message, 0, 1000),
            'xml_status' => $attempts >= $maxAttempts ? KsefInvoice::XML_FAILED : KsefInvoice::XML_PENDING,
        ])->save();
    }
}
