<?php

namespace Tests\Unit;

use App\Models\BankTransaction;
use App\Services\Bank\BankTransactionFieldNormalizer;
use Tests\TestCase;

class BankTransactionFieldNormalizerTest extends TestCase
{
    public function test_clears_title_that_mirrors_information(): void
    {
        $info = 'PRZELEW Wychodzący do JAN KOWALSKI tytułem faktura 12/2026';
        $tx = new BankTransaction([
            'title' => mb_substr($info, 0, 255),
            'information' => $info,
            'transaction_type' => null,
            'counterparty_name' => 'JAN KOWALSKI',
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);

        $this->assertArrayHasKey('title', $result['attributes']);
        $this->assertNull($result['attributes']['title']);
        $this->assertContains('clear_title_mirrors_info', $result['rules']);
    }

    public function test_moves_iban_out_of_counterparty_name(): void
    {
        $tx = new BankTransaction([
            'counterparty_name' => 'PL61 1090 1014 0000 0712 1981 2874',
            'counterparty_iban' => null,
            'information' => 'przelew',
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);

        $this->assertSame('PL61109010140000071219812874', $result['attributes']['counterparty_iban']);
        $this->assertNull($result['attributes']['counterparty_name']);
        $this->assertContains('move_iban_from_counterparty', $result['rules']);
    }

    public function test_splits_carte_line_into_type_counterparty_and_info_without_amount(): void
    {
        $tx = new BankTransaction([
            'transaction_type' => 'CARTE X4611 16/11 LE COMPTOIR 38,50',
            'counterparty_name' => null,
            'information' => 'CARTE X4611 16/11 LE COMPTOIR 38,50',
            'amount' => '38.50',
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);

        $this->assertSame('CARTE', $result['attributes']['transaction_type']);
        $this->assertSame('LE COMPTOIR', $result['attributes']['counterparty_name']);
        $this->assertSame('CARTE X4611 16/11 LE COMPTOIR', $result['attributes']['information']);
        $this->assertContains('shorten_carte_type', $result['rules']);
        $this->assertContains('counterparty_from_carte', $result['rules']);
        $this->assertContains('strip_amount_from_carte_info', $result['rules']);
    }

    public function test_splits_credit_agricole_packed_blob_from_title(): void
    {
        $blob = '"Drugi" rachunek: 91194010763294290900000000Wpłacający: ALEKSANDER KROCZTytuł operacji: przelew – wymiana walutIdentyfikator operacji: bed14285';

        $tx = new BankTransaction([
            'title' => $blob,
            'information' => $blob,
            'counterparty_name' => null,
            'counterparty_iban' => null,
            'counterparty_account' => null,
            'bank_reference' => null,
            'customer_reference' => null,
            'transaction_type' => null,
            'debit_credit' => 'C',
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);
        $attrs = $result['attributes'];

        $this->assertSame('ALEKSANDER KROCZ', $attrs['counterparty_name']);
        $this->assertSame('PL91194010763294290900000000', $attrs['counterparty_iban']);
        $this->assertSame('91194010763294290900000000', $attrs['counterparty_account']);
        $this->assertSame('bed14285', $attrs['bank_reference']);
        $this->assertSame('przelew – wymiana walut', $attrs['title']);
        $this->assertStringContainsString('przelew – wymiana walut', (string) $attrs['information']);
        $this->assertStringNotContainsString('Wpłacający', (string) $attrs['information']);
        $this->assertContains('split_ca_counterparty', $result['rules']);
        $this->assertContains('split_ca_iban', $result['rules']);
    }

    public function test_normalizer_uses_shared_ca_parser_for_ca24_blob_in_raw86(): void
    {
        $raw = <<<'TXT'
Usługa reprezentatywna: Polecenie przelewu
Rachunek odbiorcy: PL34102052970000170203310109 Nazwa kanału: Serwis internetowy
CA24
Bank odbiorcy: BPKOPLPWXXX
Odbiorca: Wojciech Kruszyk Zawada 17c
56-500 Sycow PL
Tytuł operacji: Zaliczka na pazdzienik 2026
Numer identyfikacyjny przelewu: NOTPROVIDED
Kwota w EUR: 500
TXT;

        $tx = new BankTransaction([
            'information' => $raw,
            'raw_86' => $raw,
            'debit_credit' => 'D',
            'counterparty_name' => null,
            'counterparty_iban' => null,
            'counterparty_bic' => null,
        ]);

        $attrs = (new BankTransactionFieldNormalizer)->changesFor($tx)['attributes'];

        $this->assertSame('Wojciech Kruszyk', $attrs['counterparty_name']);
        $this->assertSame('PL34102052970000170203310109', $attrs['counterparty_iban']);
        $this->assertSame('BPKOPLPWXXX', $attrs['counterparty_bic']);
        $this->assertStringContainsString('Zaliczka', (string) $attrs['information']);
        $this->assertStringNotContainsString('Nazwa kanału', (string) $attrs['information']);
    }

    public function test_keeps_merchant_when_counterparty_equals_information(): void
    {
        $tx = new BankTransaction([
            'information' => 'LEROY MERLIN MARBELLA',
            'counterparty_name' => 'LEROY MERLIN MARBELLA',
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);

        $this->assertSame([], $result['attributes']);
    }

    public function test_clears_fee_label_as_counterparty(): void
    {
        $tx = new BankTransaction([
            'information' => 'XCPCB200 Commission',
            'counterparty_name' => 'Frais Achat Etranger DI',
            'transaction_type' => 'Frais et extournes',
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);

        $this->assertNull($result['attributes']['counterparty_name']);
        $this->assertContains('clear_fee_as_counterparty', $result['rules']);
    }

    public function test_is_idempotent_when_already_clean(): void
    {
        $tx = new BankTransaction([
            'title' => 'Ręczny skrót',
            'information' => 'Długi opis z wyciągu niebędący tytułem',
            'transaction_type' => 'CARTE',
            'counterparty_name' => 'IKEA DUMMY',
            'counterparty_iban' => 'FR7630003007950002200299649',
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);

        $this->assertSame([], $result['attributes']);
        $this->assertSame([], $result['rules']);
    }

    public function test_does_not_treat_rum_or_ics_as_iban(): void
    {
        $tx = new BankTransaction([
            'information' => 'MK TECHNIC FRANCE Ref EDF:708884448 RUM:MA970002382805 E 2026-11-09',
            'counterparty_name' => 'EDF',
            'counterparty_iban' => null,
        ]);
        $a = (new BankTransactionFieldNormalizer)->changesFor($tx);
        $this->assertArrayNotHasKey('counterparty_iban', $a['attributes']);

        $tx2 = new BankTransaction([
            'information' => 'RUM:XX415084499SEPA/ICS:FR75ZZZ108561- 0006924721202608050000002',
            'counterparty_name' => 'STE DES EAUX DE ST OMER',
            'counterparty_iban' => null,
        ]);
        $b = (new BankTransactionFieldNormalizer)->changesFor($tx2);
        $this->assertArrayNotHasKey('counterparty_iban', $b['attributes']);
    }

    public function test_extracts_real_iban_from_information(): void
    {
        $tx = new BankTransaction([
            'information' => "PRZELEW SEPA\nMK Technic France\nFR76 1695 8000 0145 0241 9368 871\nFaktura 1",
            'counterparty_iban' => null,
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);

        $this->assertSame('FR7616958000014502419368871', $result['attributes']['counterparty_iban']);
        $this->assertContains('iban_from_information', $result['rules']);
    }

    public function test_preview_fields_show_enrich_diff_for_carte(): void
    {
        $tx = new BankTransaction([
            'id' => 99,
            'information' => 'CARTE X4611 16/11 LE COMPTOIR 38,50',
            'counterparty_name' => null,
            'transaction_type' => 'CARTE X4611 16/11 LE COMPTOIR 38,50',
            'amount' => '38.50',
            'currency' => 'EUR',
            'debit_credit' => 'D',
        ]);

        $method = new \ReflectionMethod(BankTransactionFieldNormalizer::class, 'previewFields');
        $method->setAccessible(true);
        $proposal = (new BankTransactionFieldNormalizer)->changesFor($tx);
        $fields = $method->invoke(new BankTransactionFieldNormalizer, $tx, $proposal['attributes']);
        $byKey = collect($fields)->keyBy('key');

        $this->assertTrue($byKey['counterparty_name']['changed']);
        $this->assertNull($byKey['counterparty_name']['old']);
        $this->assertSame('LE COMPTOIR', $byKey['counterparty_name']['new']);
        $this->assertTrue($byKey['information']['changed']);
        $this->assertSame('CARTE X4611 16/11 LE COMPTOIR 38,50', $byKey['information']['old']);
        $this->assertSame('CARTE X4611 16/11 LE COMPTOIR', $byKey['information']['new']);
    }
}
