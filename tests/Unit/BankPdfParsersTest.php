<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Services\Bank\BanquePopulaireNordPdfParser;
use App\Services\Bank\BnpParibasPdfParser;
use App\Services\Bank\CreditAgricolePdfParser;
use App\Services\Bank\MbankPdfParser;
use App\Services\Bank\PdfTextExtractor;
use App\Services\Bank\QontoPdfParser;
use App\Services\Bank\RevolutPdfParser;
use App\Services\Bank\SocieteGeneralePdfParser;
use App\Services\Bank\WisePdfParser;
use Tests\TestCase;

class BankPdfParsersTest extends TestCase
{
    public function test_credit_agricole_pdf_text_has_rich_counterparty_and_card_place(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/credit_agricole.pdf.txt'));
        $statements = (new CreditAgricolePdfParser)->parse($text);
        $this->assertCount(2, $statements);

        $statement = $statements[0];
        $this->assertSame('PL62194010763293808700000000', $statement['account_identification']);
        $this->assertSame('PLN', $statement['currency']);
        $this->assertSame('20.00', $statement['opening_balance']);
        $this->assertCount(3, $statement['transactions']);

        $fx = $statement['transactions'][0];
        $this->assertSame('C', $fx['debit_credit']);
        $this->assertSame('20.01', $fx['amount']);
        $this->assertSame('JAN KOWALSKI', $fx['counterparty_name']);
        $this->assertSame('PL91194010763294290900000000', $fx['counterparty_iban']);
        $this->assertStringContainsString('przelew testowy', (string) $fx['information']);

        $card = $statement['transactions'][1];
        $this->assertSame('D', $card['debit_credit']);
        $this->assertSame('241.29', $card['amount']);
        $this->assertSame('RYANAIR TEST', $card['counterparty_name']);
        $this->assertStringContainsString('Płatność kartą', (string) $card['information']);
        $this->assertStringContainsString('Karta:', (string) $card['information']);

        $eur = $statements[1];
        $this->assertSame('PL91194010763294290900000000', $eur['account_identification']);
        $this->assertSame('EUR', $eur['currency']);
        $this->assertSame('1000.00', $eur['opening_balance']);
        $this->assertSame('750.00', $eur['closing_balance']);
        $this->assertCount(1, $eur['transactions']);
        $this->assertSame('DUMMY SUPPLIER', $eur['transactions'][0]['counterparty_name']);
        $this->assertSame('EUR', $eur['transactions'][0]['currency']);
    }

    public function test_real_ca_pdf_parses_ca24_iban_bic_and_clean_title_when_available(): void
    {
        $path = storage_path('app/tmp-pdf/ca-dual.pdf');
        if (! is_readable($path)) {
            $this->markTestSkipped('Lokalny PDF CA (PLN+EUR) niedostępny.');
        }

        $text = (new PdfTextExtractor)->extract((string) file_get_contents($path));
        $statements = (new CreditAgricolePdfParser)->parse($text);
        $eur = collect($statements)->firstWhere('currency', 'EUR');
        $this->assertNotNull($eur);

        $sepa = collect($eur['transactions'])->first(
            fn (array $tx) => ($tx['counterparty_iban'] ?? null) === 'PL34102052970000170203310109'
        );
        $this->assertNotNull($sepa, 'Oczekiwano SEPA z rachunkiem PL3410…');
        $this->assertSame('BPKOPLPWXXX', $sepa['counterparty_bic']);
        $this->assertSame('Wojciech Kruszyk', $sepa['counterparty_name']);
        $this->assertStringContainsString('Zaliczka', (string) $sepa['customer_reference']);
        $this->assertStringNotContainsString('Nazwa kanału', (string) $sepa['information']);
        $this->assertStringNotContainsString('NOTPROVIDED', (string) ($sepa['bank_reference'] ?? ''));
    }

    public function test_real_ca_pdf_splits_pln_and_eur_accounts_when_available(): void
    {
        $path = storage_path('app/tmp-pdf/ca-dual.pdf');
        if (! is_readable($path)) {
            $path = storage_path('app/tmp-pdf/ca2.pdf');
        }
        if (! is_readable($path)) {
            $this->markTestSkipped('Lokalny PDF CA (PLN+EUR) niedostępny.');
        }

        $text = (new PdfTextExtractor)->extract((string) file_get_contents($path));
        $statements = (new CreditAgricolePdfParser)->parse($text);
        $this->assertCount(2, $statements);

        $byCurrency = collect($statements)->keyBy('currency');
        $this->assertTrue($byCurrency->has('PLN'));
        $this->assertTrue($byCurrency->has('EUR'));
        $this->assertNotSame(
            $byCurrency['PLN']['account_identification'],
            $byCurrency['EUR']['account_identification']
        );
        $this->assertGreaterThan(0, count($byCurrency['PLN']['transactions']));
        $this->assertGreaterThan(0, count($byCurrency['EUR']['transactions']));
        $this->assertSame('EUR', $byCurrency['EUR']['transactions'][0]['currency']);
    }

    public function test_qonto_pdf_text_keeps_merchant_name(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/qonto.pdf.txt'));
        $statement = (new QontoPdfParser)->parse($text)[0];

        $this->assertSame('FR7610000000000000000000001', $statement['account_identification']);
        // 5 ops + 2 po stopce Apple Pay / Qonto SA (ACPR 16958. na końcu nie może ich wyciąć).
        $this->assertCount(7, $statement['transactions']);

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

        $afterLegal = collect($statement['transactions'])->first(
            fn (array $tx) => $tx['counterparty_name'] === 'DUMMY VIDANGEUR'
        );
        $this->assertNotNull($afterLegal);
        $this->assertSame('2026-10-20', $afterLegal['value_date']);
        $this->assertSame('310.86', $afterLegal['amount']);

        $this->assertSame([], array_values(array_filter(
            $statement['transactions'],
            fn (array $tx) => ($tx['counterparty_name'] ?? '') === '/2026'
                || str_starts_with((string) ($tx['counterparty_name'] ?? ''), '/')
        )));
    }

    public function test_real_qonto_nov_pdf_keeps_ops_after_split_legal_footer(): void
    {
        $path = storage_path('app/tmp-pdf/qonto-nov.pdf');
        if (! is_readable($path)) {
            $this->markTestSkipped('Lokalny PDF Qonto (listopad) niedostępny.');
        }

        $text = (new PdfTextExtractor)->extract((string) file_get_contents($path));
        $statement = (new QontoPdfParser)->parse($text)[0];

        $this->assertSame('FR7616958000014502419368871', $statement['account_identification']);
        $this->assertCount(57, $statement['transactions']);
        $this->assertSame('4415.56', $statement['opening_balance']);
        $this->assertSame('143949.12', $statement['closing_balance']);
        $last = $statement['transactions'][56];
        $this->assertSame('2026-11-30', $last['value_date']);
        $this->assertSame('3.51', $last['amount']);
        $this->assertSame('C', $last['debit_credit']);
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
        $this->assertNull($statement['transactions'][0]['counterparty_name']);
        $this->assertSame('EDF', $statement['transactions'][1]['counterparty_name']);
        $this->assertSame('DUMMY', $statement['transactions'][2]['counterparty_name']);
        $this->assertSame('4000.00', $statement['transactions'][2]['amount']);
        $this->assertSame('C', $statement['transactions'][2]['debit_credit']);
    }

    public function test_societe_generale_pdf_text_parses_debits_and_credits(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/societe_generale.pdf.txt'));
        $statement = (new SocieteGeneralePdfParser)->parse($text)[0];

        $this->assertSame('FR7630003007950002200299649', $statement['account_identification']);
        $this->assertSame(
            'FR7630003007950002200299649',
            BankAccount::frenchIbanFromRib('30003 00795 00022002996 49')
        );
        $this->assertSame('2739.64', $statement['opening_balance']);
        $this->assertSame('5130.17', $statement['closing_balance']);
        $this->assertCount(4, $statement['transactions']);

        $card = $statement['transactions'][1];
        $this->assertSame('D', $card['debit_credit']);
        $this->assertSame('1498.97', $card['amount']);
        $this->assertSame('CARTE', $card['transaction_type']);
        $this->assertSame('IKEA DUMMY', $card['counterparty_name']);

        $incoming = $statement['transactions'][2];
        $this->assertSame('C', $incoming['debit_credit']);
        $this->assertSame('78277.50', $incoming['amount']);
        $this->assertSame('DUMMY CLIENT', $incoming['counterparty_name']);

        $outgoing = $statement['transactions'][3];
        $this->assertSame('D', $outgoing['debit_credit']);
        $this->assertSame('5000.00', $outgoing['amount']);
        $this->assertSame('DUMMY SUPPLIER', $outgoing['counterparty_name']);
    }

    public function test_encrypted_sg_pdf_can_be_unlocked_when_ghostscript_present(): void
    {
        $path = storage_path('app/tmp-pdf/sg.pdf');
        if (! is_readable($path)) {
            $this->markTestSkipped('Lokalny zaszyfrowany PDF SG niedostępny.');
        }

        $binary = file_get_contents($path);
        $this->assertNotFalse($binary);
        $this->assertMatchesRegularExpression('/\/Encrypt\b/', $binary);

        $text = (new PdfTextExtractor)->extract($binary);
        $this->assertStringContainsString('Société Générale', $text);
        $this->assertStringContainsString('RELEVÉ DES OPÉRATIONS', $text);

        $statement = (new SocieteGeneralePdfParser)->parse($text)[0];
        $this->assertCount(38, $statement['transactions']);
        $this->assertSame('EUR', $statement['currency']);

        // Kwoty nie mogą pochodzić ze stopki „capital … 290,00”.
        $ikea = collect($statement['transactions'])->first(
            fn (array $tx) => str_contains((string) ($tx['counterparty_name'] ?? ''), 'IKEA')
                || str_contains((string) ($tx['information'] ?? ''), 'IKEA')
        );
        $this->assertNotNull($ikea);
        $this->assertSame('1498.97', $ikea['amount']);
        $this->assertSame('CARTE', $ikea['transaction_type']);

        $mcd = collect($statement['transactions'])->first(
            fn (array $tx) => str_contains((string) ($tx['counterparty_name'] ?? ''), 'MCDONALDS')
                || str_contains((string) ($tx['information'] ?? ''), 'MCDONALDS')
        );
        $this->assertNotNull($mcd);
        $this->assertSame('11.48', $mcd['amount']);
        $this->assertSame('CARTE', $mcd['transaction_type']);
    }

    public function test_november_sg_pdf_keeps_tab_split_card_amounts_when_available(): void
    {
        $path = storage_path('app/tmp-pdf/sg-nov.pdf');
        if (! is_readable($path)) {
            $this->markTestSkipped('Lokalny PDF SG (listopad) niedostępny.');
        }

        $binary = file_get_contents($path);
        $this->assertNotFalse($binary);
        $text = (new PdfTextExtractor)->extract($binary);
        $statement = (new SocieteGeneralePdfParser)->parse($text)[0];

        $this->assertCount(29, $statement['transactions']);
        $this->assertSame('FR7630003007950002200299649', $statement['account_identification']);
        $this->assertSame('1442.65', $statement['closing_balance']);
    }

    public function test_wise_pdf_text_parses_transfers_cards_and_cashback(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/wise.pdf.txt'));
        $statement = (new WisePdfParser)->parse($text)[0];

        $this->assertSame('BE64905263107352', $statement['account_identification']);
        $this->assertSame('EUR', $statement['currency']);
        $this->assertSame('10000.00', $statement['closing_balance']);
        $this->assertCount(4, $statement['transactions']);

        $out = $statement['transactions'][0];
        $this->assertSame('D', $out['debit_credit']);
        $this->assertSame('181.87', $out['amount']);
        $this->assertSame('DUMMY SUPPLIER', $out['counterparty_name']);
        $this->assertSame('2026-11-30', $out['value_date']);

        $in = $statement['transactions'][1];
        $this->assertSame('C', $in['debit_credit']);
        $this->assertSame('712.74', $in['amount']);
        $this->assertSame('DUMMY CLIENT', $in['counterparty_name']);

        $card = $statement['transactions'][2];
        $this->assertSame('D', $card['debit_credit']);
        $this->assertSame('42.14', $card['amount']);
        $this->assertSame('Dummy Shop MIJAS', $card['counterparty_name']);
        $this->assertSame('Card', $card['transaction_type']);

        $cashback = $statement['transactions'][3];
        $this->assertSame('C', $cashback['debit_credit']);
        $this->assertSame('94.16', $cashback['amount']);
        $this->assertSame('Cashback', $cashback['transaction_type']);
    }

    public function test_real_wise_pdf_parses_when_available_locally(): void
    {
        $path = storage_path('app/tmp-pdf/wise.pdf');
        if (! is_readable($path)) {
            $this->markTestSkipped('Lokalny PDF Wise niedostępny.');
        }

        $binary = file_get_contents($path);
        $this->assertNotFalse($binary);
        $text = (new PdfTextExtractor)->extract($binary);
        $statement = (new WisePdfParser)->parse($text)[0];

        $this->assertSame('BE64905263107352', $statement['account_identification']);
        $this->assertGreaterThanOrEqual(20, count($statement['transactions']));
        $this->assertSame('EUR', $statement['currency']);
    }

    public function test_bnp_paribas_pdf_text_parses_ops(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/bnp_paribas.pdf.txt'));
        $statement = (new BnpParibasPdfParser)->parse($text)[0];

        $this->assertSame('PL79160011141856214500000003', $statement['account_identification']);
        $this->assertSame('EUR', $statement['currency']);
        $this->assertSame('3382.44', $statement['opening_balance']);
        $this->assertSame('17486.44', $statement['closing_balance']);
        $this->assertCount(3, $statement['transactions']);

        $card = $statement['transactions'][0];
        $this->assertSame('D', $card['debit_credit']);
        $this->assertSame('496.00', $card['amount']);
        $this->assertSame('2026-11-02', $card['value_date']);

        $out = $statement['transactions'][1];
        $this->assertSame('D', $out['debit_credit']);
        $this->assertSame('400.00', $out['amount']);
        $this->assertSame('JAN KOWALSKI', $out['counterparty_name']);

        $in = $statement['transactions'][2];
        $this->assertSame('C', $in['debit_credit']);
        $this->assertSame('15000.00', $in['amount']);
        $this->assertSame('DUMMY CLIENT', $in['counterparty_name']);
    }

    public function test_bnp_paribas_business_pdf_parses_nrb_without_iban_label(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/bnp_paribas_business.pdf.txt'));
        $statement = (new BnpParibasPdfParser)->parse($text)[0];

        $this->assertSame('PL71160014621860639270000007', $statement['account_identification']);
        $this->assertSame('EUR', $statement['currency']);
        $this->assertSame('0.00', $statement['opening_balance']);
        $this->assertSame('129.92', $statement['closing_balance']);
        $this->assertSame('11/2026/M', $statement['statement_number']);
        $this->assertCount(3, $statement['transactions']);

        $fee = $statement['transactions'][0];
        $this->assertSame('D', $fee['debit_credit']);
        $this->assertSame('4.46', $fee['amount']);
        $this->assertSame('2026-11-26', $fee['value_date']);

        $zus = $statement['transactions'][1];
        $this->assertSame('D', $zus['debit_credit']);
        $this->assertSame('731.86', $zus['amount']);
        $this->assertStringContainsString('ZAKŁAD UBEZPIECZEŃ', (string) $zus['counterparty_name']);

        $in = $statement['transactions'][2];
        $this->assertSame('C', $in['debit_credit']);
        $this->assertSame('2600.00', $in['amount']);
        $this->assertSame('PL91194010763294290900000000', $in['counterparty_iban']);
    }

    public function test_real_bnp_business_pdf_when_available_locally(): void
    {
        $path = storage_path('app/tmp-pdf/bnp-business.pdf');
        if (! is_readable($path)) {
            $this->markTestSkipped('Lokalny PDF BNP Business niedostępny.');
        }

        $text = (new PdfTextExtractor)->extract((string) file_get_contents($path));
        $statement = (new BnpParibasPdfParser)->parse($text)[0];

        $this->assertSame('PL71160014621860639270000007', $statement['account_identification']);
        $this->assertSame('EUR', $statement['currency']);
        $this->assertCount(7, $statement['transactions']);
        $this->assertSame('129.92', $statement['closing_balance']);
    }

    public function test_broken_bnp_pdf_recovers_via_ghostscript_when_available(): void
    {
        $path = storage_path('app/tmp-pdf/bnp.pdf');
        if (! is_readable($path)) {
            $this->markTestSkipped('Lokalny PDF BNP niedostępny.');
        }

        $binary = file_get_contents($path);
        $this->assertNotFalse($binary);

        $text = (new PdfTextExtractor)->extract($binary);
        $this->assertStringContainsString('BNP Paribas', $text);

        $statement = (new BnpParibasPdfParser)->parse($text)[0];
        $this->assertSame('PL79160011141856214500000003', $statement['account_identification']);
        $this->assertGreaterThanOrEqual(20, count($statement['transactions']));
        $this->assertSame('EUR', $statement['currency']);
    }

    public function test_revolut_pdf_text_parses_cards_topup_and_fee(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/bank/revolut.pdf.txt'));
        $statement = (new RevolutPdfParser)->parse($text)[0];

        $this->assertSame('LT513250009308073755', $statement['account_identification']);
        $this->assertSame('EUR', $statement['currency']);
        $this->assertSame('1000.00', $statement['opening_balance']);
        $this->assertSame('3149.50', $statement['closing_balance']);
        $this->assertCount(6, $statement['transactions']);

        $fx = $statement['transactions'][0];
        $this->assertSame('D', $fx['debit_credit']);
        $this->assertSame('120.00', $fx['amount']);
        $this->assertSame('CAR', $fx['transaction_type']);
        $this->assertSame('Dummy Shop * Abc123', $fx['counterparty_name']);
        $this->assertSame('2026-11-28', $fx['value_date']);
        $this->assertStringContainsString('Kurs wymiany', (string) $fx['information']);

        $card = $statement['transactions'][1];
        $this->assertSame('D', $card['debit_credit']);
        $this->assertSame('51.76', $card['amount']);
        $this->assertSame('Omb Malaga', $card['counterparty_name']);

        $in = $statement['transactions'][2];
        $this->assertSame('C', $in['debit_credit']);
        $this->assertSame('2500.00', $in['amount']);
        $this->assertSame('MOA', $in['transaction_type']);
        $this->assertSame('DUMMY CLIENT FRANCE', $in['counterparty_name']);

        $fee = $statement['transactions'][3];
        $this->assertSame('D', $fee['debit_credit']);
        $this->assertSame('10.00', $fee['amount']);
        $this->assertSame('FEE', $fee['transaction_type']);
        $this->assertNull($fee['counterparty_name']);
        $this->assertStringContainsString('Opłata Revolut Business', (string) $fee['information']);
    }

    public function test_real_revolut_pdf_parses_when_available_locally(): void
    {
        $path = storage_path('app/tmp-pdf/revolut.pdf');
        if (! is_readable($path)) {
            $this->markTestSkipped('Lokalny PDF Revolut niedostępny.');
        }

        $binary = file_get_contents($path);
        $this->assertNotFalse($binary);
        $text = (new PdfTextExtractor)->extract($binary);
        $statement = (new RevolutPdfParser)->parse($text)[0];

        $this->assertSame('LT513250009308073755', $statement['account_identification']);
        $this->assertSame('EUR', $statement['currency']);
        $this->assertSame('78395.46', $statement['opening_balance']);
        $this->assertSame('95913.16', $statement['closing_balance']);
        $this->assertCount(11, $statement['transactions']);
    }
}
