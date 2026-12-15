<?php

namespace Tests\Unit;

use App\Services\Bank\Mt940Parser;
use Tests\TestCase;

class Mt940ParserTest extends TestCase
{
    public function test_parses_classic_mt940_statement_with_debit_and_credit(): void
    {
        $content = <<<'MT'
{4:
:20:STARTUMSE
:25:PL61109010140000071219812874
:28C:255/1
:60F:C231001PLN1000,00
:61:2310021002DR250,50NTRFNONREF//BK001
:86:PRZELEW ZA CZYNSZ
Elektrownia S.A.
PL58109024029437857419845687
:61:2310031003CR120,00NTRFINV/9//BK002
Opis dodatkowy
:86:~32~Warsztat Testowy~31~1234567890
:62F:C231003PLN869,50
-}
MT;

        $statements = (new Mt940Parser)->parse($content);

        $this->assertCount(1, $statements);
        $statement = $statements[0];
        $this->assertSame('STARTUMSE', $statement['transaction_reference']);
        $this->assertSame('PL61109010140000071219812874', $statement['account_identification']);
        $this->assertSame('255', $statement['statement_number']);
        $this->assertSame(1, $statement['statement_sequence']);
        $this->assertSame('2023-10-01', $statement['opening_balance_date']);
        $this->assertSame('C', $statement['opening_balance_dc']);
        $this->assertSame('1000.00', $statement['opening_balance']);
        $this->assertSame('PLN', $statement['currency']);
        $this->assertSame('869.50', $statement['closing_balance']);
        $this->assertCount(2, $statement['transactions']);

        $debit = $statement['transactions'][0];
        $this->assertSame('2023-10-02', $debit['value_date']);
        $this->assertSame('D', $debit['debit_credit']);
        $this->assertSame('250.50', $debit['amount']);
        $this->assertSame('NTRF', $debit['transaction_type']);
        $this->assertNull($debit['customer_reference']);
        $this->assertSame('BK001', $debit['bank_reference']);
        $this->assertStringContainsString('PRZELEW ZA CZYNSZ', (string) $debit['information']);
        $this->assertSame('Elektrownia S.A.', $debit['counterparty_name']);
        $this->assertSame('PL58109024029437857419845687', $debit['counterparty_iban']);

        $credit = $statement['transactions'][1];
        $this->assertSame('C', $credit['debit_credit']);
        $this->assertSame('120.00', $credit['amount']);
        $this->assertSame('INV/9', $credit['customer_reference']);
        $this->assertSame('Opis dodatkowy', $credit['supplementary_details']);
        $this->assertSame('Warsztat Testowy', $credit['counterparty_name']);
        $this->assertNotSame($debit['fingerprint'], $credit['fingerprint']);
    }

    public function test_parses_structured_gvc_card_and_sepa_fields(): void
    {
        $content = <<<'MT'
{4:
:20:STRUCT
:25:PL79160011141856214500000003
:28C:1/1
:60F:C261001EUR5000,00
:61:2610021002DR496,00N052NONREF//PSD1
:86:052>00TRANS.BEZGOT. KARTĄ DEBET.
:61:2610061006DR94,05NS53NONREF//CEN1
:86:S53>00PRZELEW SEPA WYSŁANY
>20Proforma invoice no. P3/09/>212026
>30>31LT633250070989772624
>321/LUKASZ DARIUSZ SWIATEK 3/>33LT
:62F:C261006EUR4410,00
-}
MT;

        $txs = (new Mt940Parser)->parse($content)[0]['transactions'];

        $this->assertSame('TRANS.BEZGOT. KARTĄ DEBET.', $txs[0]['information']);
        $this->assertNull($txs[0]['counterparty_name']);

        $this->assertSame('Proforma invoice no. P3/09/2026', $txs[1]['information']);
        $this->assertSame('PRZELEW SEPA WYSŁANY', $txs[1]['operation_label']);
        $this->assertSame('LUKASZ DARIUSZ SWIATEK', $txs[1]['counterparty_name']);
        $this->assertSame('LT633250070989772624', $txs[1]['counterparty_iban']);
    }

    public function test_ss53_maps_to_sepa_outgoing_label(): void
    {
        $raw86 = "S53>00PRZELEW SEPA WYSŁANY\n>20Facture No : LAB 108\n>30>31FR7615589297050868490744038\n>321/Ei Helene Breton 2/Lieu d>33it Kerhuon 3/FR/Tregourez,2";
        $parsed = Mt940Parser::interpretInformation($raw86);

        $this->assertSame('Facture No : LAB 108', $parsed['information']);
        $this->assertSame('PRZELEW SEPA WYSŁANY', $parsed['operation_label']);
        $this->assertSame('Ei Helene Breton', $parsed['counterparty_name']);

        $tx = new \App\Models\BankTransaction([
            'transaction_type' => 'SS53',
            'raw_86' => $raw86,
            'information' => $raw86,
        ]);
        $this->assertSame('Przelew SEPA wysłany', $tx->displayTypeLabel());
        $this->assertSame('SEPA', $tx->listTypeLabel());
        $this->assertSame('sepa', $tx->listTypeKey());
        $this->assertSame('FR7615589297050868490744038', $tx->displayCounterpartyIban());
    }

    public function test_list_type_label_shortens_statement_codes(): void
    {
        $this->assertSame('Karta', (new \App\Models\BankTransaction(['transaction_type' => '052']))->listTypeLabel());
        $this->assertSame('Instant', (new \App\Models\BankTransaction(['transaction_type' => 'T78']))->listTypeLabel());
        $this->assertSame('FX', (new \App\Models\BankTransaction(['transaction_type' => '140']))->listTypeLabel());
        $this->assertSame('Karta', (new \App\Models\BankTransaction([
            'transaction_type' => 'VBE - płatność kartą - zagranica',
        ]))->listTypeLabel());
        $this->assertSame('Karta', (new \App\Models\BankTransaction([
            'transaction_type' => 'Opłata za użytkowanie karty debetowej Visa Business',
        ]))->listTypeLabel());
        $this->assertSame('Karta', (new \App\Models\BankTransaction([
            'transaction_type' => 'Płatność kartą',
        ]))->listTypeLabel());
        $this->assertSame('Karta', (new \App\Models\BankTransaction(['transaction_type' => 'Carte']))->listTypeLabel());
        $this->assertSame('Karta', (new \App\Models\BankTransaction(['transaction_type' => 'CARTE']))->listTypeLabel());
        $this->assertSame('Karta', (new \App\Models\BankTransaction(['transaction_type' => 'Paiement CB']))->listTypeLabel());
        $this->assertSame('Przelew', (new \App\Models\BankTransaction(['transaction_type' => 'Transférer']))->listTypeLabel());
        $this->assertSame('Przelew', (new \App\Models\BankTransaction(['transaction_type' => 'Transfer']))->listTypeLabel());
        $this->assertSame('FX', (new \App\Models\BankTransaction(['transaction_type' => 'FFEX']))->listTypeLabel());
        $this->assertSame('Instant', (new \App\Models\BankTransaction(['transaction_type' => 'SA60']))->listTypeLabel());
        $this->assertSame('Instant', (new \App\Models\BankTransaction(['transaction_type' => 'SA61']))->listTypeLabel());
        $this->assertSame('Instant', (new \App\Models\BankTransaction([
            'transaction_type' => 'SA60',
            'raw_86' => 'A60~00BA60OBCIĄŻ. NATYCH. TRANSAK',
            'information' => 'OBCIĄŻ. NATYCH. TRANSAK',
        ]))->listTypeLabel());
        $this->assertSame('FX', (new \App\Models\BankTransaction([
            'transaction_type' => 'OBCIĄŻ. NATYCH. TRANSAKCJA WALUT.',
        ]))->listTypeLabel());
    }

    public function test_interprets_caret_subfields_like_gt_dialect(): void
    {
        $raw = 'S53^00Przelew - wymiana walut^20Wymiana EUR na PLN^32ODDZIAL FX';
        $parsed = Mt940Parser::interpretInformation($raw);

        $this->assertSame('Wymiana EUR na PLN', $parsed['information']);
        $this->assertSame('Przelew - wymiana walut', $parsed['operation_label']);
        $this->assertSame('ODDZIAL FX', $parsed['counterparty_name']);
    }

    public function test_list_primary_strips_sepa_tail_and_truncates(): void
    {
        $long = 'VIR SETA RGLT FACT ACOMPTEMK TECHN IC/SEPA/032026300877356460000001 //+//03397NA202680012047183 //+CEN2610280452873';
        $tx = new \App\Models\BankTransaction([
            'transaction_type' => 'SS53',
            'information' => $long,
            'raw_86' => $long,
        ]);

        $this->assertSame('VIR SETA RGLT FACT ACOMPTEMK TECHN IC', $tx->displayListPrimary(80));
        $this->assertSame('VIR SETA RGLT FACT ACOMPTEMK TECHN IC', $tx->displayListPrimary(42));
        $this->assertStringEndsWith('…', $tx->displayListPrimary(20));
        $this->assertLessThanOrEqual(20, mb_strlen($tx->displayListPrimary(20)));
    }

    public function test_rejects_empty_file(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Mt940Parser)->parse("   \n");
    }

    public function test_converts_windows_1250_polish_characters_to_utf8(): void
    {
        // \xA5 = „Ą” w Windows-1250 (jak w wyciągach bankowych).
        $content = "{4:\n"
            .":20:ENC\n"
            .":25:PL61109010140000071219812874\n"
            .":28C:1/1\n"
            .":60F:C261001EUR1000,00\n"
            .":61:2610021002DR496,00N052NONREF//PSD1\n"
            .":86:052>00TRANS.BEZGOT. KART\xA5 DEBET.\n"
            .":62F:C261002EUR504,00\n"
            .'-}';

        $statements = (new Mt940Parser)->parse($content);
        $info = (string) $statements[0]['transactions'][0]['information'];

        $this->assertSame('TRANS.BEZGOT. KARTĄ DEBET.', $info);
        $this->assertNull($statements[0]['transactions'][0]['counterparty_name']);
        $this->assertTrue(mb_check_encoding($info, 'UTF-8'));
    }

    public function test_parses_mbank_tilde_subfields_and_prefers_richer_86(): void
    {
        $content = <<<'MT'
:20:MBANK1
:25:PL83114000000000000000000001
:28C:1/1
:60F:C261001PLN1000,00
:61:2610011001C1902,83S15000000000077
:86:150
:86:150~00B150PRZELEW ZEWNETRZNY PRZY
~20FAKTURA TEST/123
~32BOOKING.COM B.V.
~38PL61109010140000071219812874
:62F:C261001PLN2902,83
MT;

        $tx = (new Mt940Parser)->parse($content)[0]['transactions'][0];

        $this->assertSame('FAKTURA TEST/123', $tx['information']);
        $this->assertSame('PRZELEW ZEWNETRZNY PRZY', $tx['operation_label']);
        $this->assertSame('BOOKING.COM B.V.', $tx['counterparty_name']);
        $this->assertSame('PL61109010140000071219812874', $tx['counterparty_iban']);
    }

    public function test_parses_revolut_caret_merchant_card(): void
    {
        $content = <<<'MT'
{4:
:20:REV1
:25:LT123250000000000000
:28C:1/1
:60F:C261001EUR500,00
:61:261029D12,50NMSCFORUM GDANSK
:86:^20FORUM GDANSK
^22/OCMT/PLN 55.00/RATE/4.40
^23MASTERCARD 516760XXXXXX8298
:62F:C261029EUR487,50
-}
MT;

        $tx = (new Mt940Parser)->parse($content)[0]['transactions'][0];

        $this->assertSame('FORUM GDANSK', $tx['information']);
        $this->assertSame('FORUM GDANSK', $tx['counterparty_name']);
        $this->assertSame('12.50', $tx['amount']);
        $this->assertSame('D', $tx['debit_credit']);
    }

    public function test_nest_ns_tags_do_not_pollute_statement_number(): void
    {
        $content = <<<'MT'
:20:261201
:25:PL79187010452078105291310001
:28C:262
:NS:22MK TECHNIC SPOLKA Z OGRANICZONA ODP
:NS:23BIZnest Konto
:60F:C261101PLN121,46
:61:2611241124DN32,49NTRFNONREF//26/11/24/422326/1
:86:020
<00Przelew wewnetrzny
<101974128022
<20P24 /OPT/X/////P24-N7D-G7U-U4A OD  4834300774
<21
<22
<23
<27P24 /OPT/X/////P24-N7D-G7U-U4A OD
<28
<29PayPro S.A. ul. Pastelowa 8 60-198
<3025300008
<312057100670960001
<32
<3853253000082057100670960001
<60Poznan Polska
<63REF26/11/24/422326/1
:62F:C261130PLN88,97
MT;

        $statement = (new Mt940Parser)->parse($content)[0];

        $this->assertSame('262', $statement['statement_number']);
        $this->assertNull($statement['statement_sequence']);
        $this->assertSame('PL79187010452078105291310001', $statement['account_identification']);
        $this->assertSame('121.46', $statement['opening_balance']);
        $this->assertSame('88.97', $statement['closing_balance']);
        $this->assertCount(1, $statement['transactions']);

        $tx = $statement['transactions'][0];
        $this->assertSame('D', $tx['debit_credit']);
        $this->assertSame('32.49', $tx['amount']);
        $this->assertStringContainsString('P24 /OPT/X/////P24-N7D-G7U-U4A OD', (string) $tx['information']);
        $this->assertSame('Przelew wewnetrzny', $tx['operation_label']);
        $this->assertStringNotContainsString(':NS:', (string) $statement['statement_number']);
        $this->assertLessThanOrEqual(32, strlen((string) $statement['statement_number']));
    }

    public function test_parses_wise_supplementary_when_86_is_technical(): void
    {
        $content = <<<'MT'
{4:
:20:WISE1
:25:BE12905123456789
:28C:1/1
:60F:C261001EUR1000,00
:61:261030D7,07FMSCNONREF
CARD-4541077145
:86:/EXCH/4,39545/
/CHGS/EUR0,03/
:61:261028D3000,FTRFNONREF
TRANSFER-2458902954
:62F:D261030EUR2007,07
-}
MT;

        $txs = (new Mt940Parser)->parse($content)[0]['transactions'];

        $this->assertSame('CARD-4541077145', $txs[0]['information']);
        $this->assertSame('7.07', $txs[0]['amount']);
        $this->assertSame('TRANSFER-2458902954', $txs[1]['information']);
        $this->assertSame('3000.00', $txs[1]['amount']);
    }

    public function test_identical_same_day_fees_get_distinct_fingerprints(): void
    {
        // BNP/Nest: dwie opłaty egzekucyjne 6,89 z tym samym :61: i :86:.
        $content = <<<'MT'
:20:1
:25:/PL71160014621860639270000007
:28C:11/2026/M
:60F:C261101EUR000000000000,00
:61:2611181118DR000000001711,46N221NONREF//CEN2611180771169
:86:221^00PRZELEW                    ^34000
^20RZ Splata
:61:2611181118DR000000000006,89N293NONREF//5632-39D4RA-040
:86:293^00OPLATA-REALIZACJA EGZEKUCJI^34000
^20Oplata za realizacje zajecia
:61:2611181118DR000000000731,86N221NONREF//CEN2611180772590
:86:221^00PRZELEW                    ^34000
^20RZ Splata 2
:61:2611181118DR000000000006,89N293NONREF//5632-39D4RA-040
:86:293^00OPLATA-REALIZACJA EGZEKUCJI^34000
^20Oplata za realizacje zajecia
:62F:C261130EUR000000000129,92
-
MT;

        $txs = (new Mt940Parser)->parse($content)[0]['transactions'];

        $this->assertCount(4, $txs);
        $fees = array_values(array_filter($txs, fn (array $tx) => $tx['amount'] === '6.89'));
        $this->assertCount(2, $fees);
        $this->assertNotSame($fees[0]['fingerprint'], $fees[1]['fingerprint']);
    }
}
