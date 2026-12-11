<?php

namespace Tests\Unit;

use App\Services\Bank\CreditAgricoleDetailParser;
use Tests\TestCase;

class CreditAgricoleDetailParserTest extends TestCase
{
    public function test_parses_ca24_sepa_block_into_structured_fields(): void
    {
        $block = <<<'TXT'
Usługa reprezentatywna: Polecenie przelewu
Rachunek odbiorcy: PL86291000060000000010557281 Nazwa kanału: Serwis internetowy CA24
Bank odbiorcy: BMPBPLPPXXX
Odbiorca: ARKADIUSZ MILER 12 marca 159a 84-200 Wejherowo PL
Nadawca: MK-TECHNIC.EU UL.ALEJA GRUNWALDZKA 56/113 80-241 GDANSK PL
Tytuł operacji: Zaliczka pazdziernik 2026
Numer identyfikacyjny przelewu: NOTPROVIDED
Kwota w EUR: 400
Kurs: 1.0000
Data waluty: 2026-11-03
TXT;

        $parsed = (new CreditAgricoleDetailParser)->parse($block, 'Przelew SEPA z rachunku', 'D');

        $this->assertTrue($parsed['matched']);
        $this->assertSame('ARKADIUSZ MILER', $parsed['counterparty_name']);
        $this->assertSame('PL86291000060000000010557281', $parsed['counterparty_iban']);
        $this->assertSame('86291000060000000010557281', $parsed['counterparty_account']);
        $this->assertSame('BMPBPLPPXXX', $parsed['counterparty_bic']);
        $this->assertSame('Zaliczka pazdziernik 2026', $parsed['payment_title']);
        $this->assertNull($parsed['bank_reference']);
        $this->assertSame("Przelew SEPA z rachunku\nZaliczka pazdziernik 2026", $parsed['information']);
        $this->assertStringNotContainsString('Nazwa kanału', (string) $parsed['information']);
        $this->assertStringNotContainsString('Kurs', (string) $parsed['information']);
    }

    public function test_parses_incoming_fx_with_wplacajacy(): void
    {
        $block = <<<'TXT'
"Drugi" rachunek: 91194010763294290900000000
Wpłacający: ALEKSANDER KROCZ
Tytuł operacji: przelew – wymiana walut
Identyfikator operacji: bed14285
TXT;

        $parsed = (new CreditAgricoleDetailParser)->parse($block, 'Przelew - wymiana walut', 'C');

        $this->assertSame('ALEKSANDER KROCZ', $parsed['counterparty_name']);
        $this->assertSame('PL91194010763294290900000000', $parsed['counterparty_iban']);
        $this->assertSame('bed14285', $parsed['bank_reference']);
        $this->assertSame('przelew – wymiana walut', $parsed['payment_title']);
    }
}
