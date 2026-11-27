<?php

namespace App\Console\Commands;

use App\Models\KsefCredential;
use App\Models\KsefInvoice;
use App\Services\Ksef\KsefInvoiceXmlFetcher;
use Illuminate\Console\Command;

/**
 * Dociąga z KSeF oryginalne XML faktur, które mają już metadane.
 * Uruchamiane z harmonogramu porcjami, żeby zmieścić się w limicie godzinowym.
 */
class KsefFetchXmlCommand extends Command
{
    protected $signature = 'ksef:fetch-xml {--company= : ID spółki} {--limit= : Ile faktur na spółkę w tym uruchomieniu}';

    protected $description = 'Pobierz z KSeF brakujące pliki XML faktur (porcjami, w limitach KSeF)';

    public function handle(KsefInvoiceXmlFetcher $fetcher): int
    {
        $credentials = KsefCredential::query()
            ->with('company')
            ->where('status', KsefCredential::STATUS_CONNECTED)
            ->when($this->option('company'), fn ($q, $id) => $q->where('company_id', (int) $id))
            ->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('ksef_invoices')
                ->whereColumn('ksef_invoices.company_id', 'ksef_credentials.company_id')
                ->whereColumn('ksef_invoices.environment', 'ksef_credentials.environment')
                ->where('ksef_invoices.xml_status', KsefInvoice::XML_PENDING))
            ->get();

        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;

        foreach ($credentials as $credential) {
            if ($credential->isThrottled()) {
                $this->line("{$credential->company->name}: wstrzymane do {$credential->throttled_until->format('H:i')}");

                continue;
            }

            $result = $fetcher->fetchPending($credential, $limit);

            $line = "{$credential->company->name}: pobrano {$result['fetched']}, błędy {$result['failed']}";
            $this->line($result['stopped'] ? "{$line} — przerwano: {$result['stopped']}" : $line);
        }

        return self::SUCCESS;
    }
}
