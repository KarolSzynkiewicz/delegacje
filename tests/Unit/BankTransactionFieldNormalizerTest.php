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

    public function test_shortens_sg_carte_type_and_extracts_merchant(): void
    {
        $tx = new BankTransaction([
            'transaction_type' => 'CARTE X6523 01/10 IKEA DUMMY 1.498,97',
            'counterparty_name' => null,
            'information' => "CARTE X6523 01/10 IKEA DUMMY 1.498,97\nREF: ABC",
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);

        $this->assertSame('CARTE', $result['attributes']['transaction_type']);
        $this->assertSame('IKEA DUMMY', $result['attributes']['counterparty_name']);
        $this->assertContains('shorten_carte_type', $result['rules']);
        $this->assertContains('counterparty_from_carte_type', $result['rules']);
    }

    public function test_clears_counterparty_equal_to_information(): void
    {
        $tx = new BankTransaction([
            'information' => 'Frais Conf Virt SMS',
            'counterparty_name' => 'Frais Conf Virt SMS',
        ]);

        $result = (new BankTransactionFieldNormalizer)->changesFor($tx);

        $this->assertNull($result['attributes']['counterparty_name']);
        $this->assertContains('clear_counterparty_equals_info', $result['rules']);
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

    public function test_preview_fields_include_unchanged_information_as_context(): void
    {
        $info = 'FORUM GDANSK';
        $tx = new BankTransaction([
            'id' => 269,
            'information' => $info,
            'counterparty_name' => $info,
            'title' => null,
            'transaction_type' => null,
            'value_date' => '2026-10-29',
            'amount' => '0.69',
            'currency' => 'EUR',
            'debit_credit' => 'D',
        ]);

        $method = new \ReflectionMethod(BankTransactionFieldNormalizer::class, 'previewFields');
        $method->setAccessible(true);
        $proposal = (new BankTransactionFieldNormalizer)->changesFor($tx);
        $fields = $method->invoke(new BankTransactionFieldNormalizer, $tx, $proposal['attributes']);

        $byKey = collect($fields)->keyBy('key');
        $this->assertTrue($byKey->has('information'));
        $this->assertFalse($byKey['information']['changed']);
        $this->assertSame($info, $byKey['information']['old']);
        $this->assertTrue($byKey->has('counterparty_name'));
        $this->assertTrue($byKey['counterparty_name']['changed']);
        $this->assertNull($byKey['counterparty_name']['new']);
    }
}
