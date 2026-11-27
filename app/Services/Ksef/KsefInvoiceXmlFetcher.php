<?php

namespace App\Services\Ksef;

use App\Exceptions\KsefException;
use App\Models\KsefCredential;
use App\Models\KsefInvoice;
use App\Models\KsefInvoiceXml;

/**
 * Dociąga oryginalne XML faktur, które mają już zapisane metadane.
 *
 * GET /invoices/ksef/{numer} ma niski limit godzinowy, więc pracujemy porcjami
 * i kończymy porcję przy pierwszym sygnale limitu — resztę weźmie kolejne uruchomienie.
 */
class KsefInvoiceXmlFetcher
{
    public function __construct(private readonly KsefCompanyGateway $gateway) {}

    /**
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
                $xml = $this->gateway->call(
                    $credential,
                    'invoice',
                    fn (KsefClient $client, string $token) => $client->invoiceXml($token, $invoice->ksef_number),
                );
            } catch (KsefException $e) {
                if ($e->isRateLimit() || $e->kind === KsefException::KIND_TRANSPORT || $e->kind === KsefException::KIND_AUTH) {
                    $result['stopped'] = $e->getMessage();

                    break;
                }

                $this->recordFailure($invoice, $e->getMessage(), $maxAttempts);
                $result['failed']++;

                continue;
            }

            $hash = base64_encode(hash('sha256', $xml, true));
            if ($invoice->invoice_hash !== '' && ! hash_equals($invoice->invoice_hash, $hash)) {
                $this->recordFailure($invoice, 'Skrót pobranego XML nie zgadza się ze skrótem z KSeF.', $maxAttempts);
                $result['failed']++;

                continue;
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
            $result['fetched']++;
        }

        return $result;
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
