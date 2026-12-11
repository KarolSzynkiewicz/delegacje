<?php

namespace Tests\Unit;

use App\Services\Bank\BanquePopulaireNordPdfParser;
use App\Services\Bank\CreditAgricolePdfParser;
use App\Services\Bank\MbankPdfParser;
use App\Services\Bank\QontoPdfParser;
use Tests\TestCase;

class BankPdfParsersTest extends TestCase
{
    public function test_credit_agricole_pdf_text_has_rich_counterparty_and_card_place(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/credit_agricole.pdf.txt'));
        $statement = (new CreditAgricolePdfParser)->parse($text)[0];

        $this->assertSame('PL62194010763293808700000000', $statement['account_identification']);
        $this->assertSame('PLN', $statement['currency']);
        $this->assertSame('20.00', $statement['opening_balance']);
        $this->assertCount(3, $statement['transactions']);

        $fx = $statement['transactions'][0];
        $this->assertSame('C', $fx['debit_credit']);
        $this->assertSame('20.01', $fx['amount']);
        $this->assertSame('JAN KOWALSKI', $fx['counterparty_name']);
        $this->assertStringContainsString('przelew testowy', (string) $fx['information']);

        $card = $statement['transactions'][1];
        $this->assertSame('D', $card['debit_credit']);
        $this->assertSame('241.29', $card['amount']);
        $this->assertSame('RYANAIR TEST', $card['counterparty_name']);
        $this->assertStringContainsString('Płatność kartą', (string) $card['information']);
        $this->assertStringContainsString('Karta:', (string) $card['information']);
    }

    public function test_qonto_pdf_text_keeps_merchant_name(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/qonto.pdf.txt'));
        $statement = (new QontoPdfParser)->parse($text)[0];

        $this->assertSame('FR7610000000000000000000001', $statement['account_identification']);
        $this->assertCount(5, $statement['transactions']);

        $hotel = $statement['transactions'][0];
        $this->assertSame('DUMMY HOTEL', $hotel['counterparty_name']);
        $this->assertSame('D', $hotel['debit_credit']);
        $this->assertSame('104.00', $hotel['amount']);
        $this->assertStringContainsString('Carte', (string) $hotel['information']);

        // Stopka „Du … au 31/10/2026” + 1/2 nie może ukraść kwoty z kolejnej strony.
        $auto = collect($statement['transactions'])->first(
            fn (array $tx) => $tx['counterparty_name'] === 'DUMMY AUTO BASE'
        );
        $this->assertNotNull($auto);
        $this->assertSame('2026-10-08', $auto['value_date']);
        $this->assertSame('3018.71', $auto['amount']);
        $this->assertSame([], array_values(array_filter(
            $statement['transactions'],
            fn (array $tx) => ($tx['counterparty_name'] ?? '') === '/2026'
                || str_starts_with((string) ($tx['counterparty_name'] ?? ''), '/')
        )));
    }

    public function test_mbank_pdf_text_keeps_invoice_title(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/mbank.pdf.txt'));
        $statement = (new MbankPdfParser)->parse($text)[0];

        $this->assertSame('PL09114020040000340286514531', $statement['account_identification']);
        $this->assertCount(3, $statement['transactions']);

        $out = $statement['transactions'][1];
        $this->assertSame('D', $out['debit_credit']);
        $this->assertSame('3976.82', $out['amount']);
        $this->assertSame('VEHIS DUMMY SP. Z O.O.', $out['counterparty_name']);
        $this->assertStringContainsString('FAKTURA NR', (string) $out['customer_reference']);
    }

    public function test_bpn_pdf_text_parses_amounts(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/bpn.pdf.txt'));
        $statement = (new BanquePopulaireNordPdfParser)->parse($text)[0];

        $this->assertSame('FR7613507001501234567890156', $statement['account_identification']);
        $this->assertCount(3, $statement['transactions']);
        $this->assertSame('0.79', $statement['transactions'][0]['amount']);
        $this->assertSame('D', $statement['transactions'][0]['debit_credit']);
        $this->assertSame('4000.00', $statement['transactions'][2]['amount']);
        $this->assertSame('C', $statement['transactions'][2]['debit_credit']);
    }
}
