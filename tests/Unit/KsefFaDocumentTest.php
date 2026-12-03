<?php

namespace Tests\Unit;

use App\Services\Ksef\KsefFaDocument;
use Tests\TestCase;

class KsefFaDocumentTest extends TestCase
{
    public function test_reads_lines_address_and_payment_and_skips_negative_flags(): void
    {
        $document = KsefFaDocument::fromXml(<<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Faktura xmlns="http://crd.gov.pl/wzor/2025/06/25/13775/">
  <Podmiot1>
    <Adres><KodKraju>PL</KodKraju><AdresL1>ul. Testowa 1</AdresL1></Adres>
  </Podmiot1>
  <Podmiot2>
    <Adres><KodKraju>DE</KodKraju><AdresL1>Berlin 2</AdresL1></Adres>
  </Podmiot2>
  <Fa>
    <P_1M>Warszawa</P_1M>
    <P_6>2026-12-02</P_6>
    <Adnotacje>
      <P_16>2</P_16>
      <P_18A>1</P_18A>
      <Zwolnienie><P_19N>1</P_19N></Zwolnienie>
    </Adnotacje>
    <FaWiersz>
      <P_7>Usługa hostingu</P_7>
      <P_8A>szt.</P_8A>
      <P_8B>1</P_8B>
      <P_9A>400.00</P_9A>
      <P_11>400.00</P_11>
      <P_12>23</P_12>
    </FaWiersz>
    <Platnosc>
      <TerminPlatnosci><Termin>2026-12-16</Termin></TerminPlatnosci>
      <FormaPlatnosci>6</FormaPlatnosci>
      <RachunekBankowy>
        <NrRB>PL12345678901234567890123456</NrRB>
        <NazwaBanku>Bank Test</NazwaBanku>
      </RachunekBankowy>
    </Platnosc>
  </Fa>
</Faktura>
XML);

        $this->assertNotNull($document);
        $this->assertSame('ul. Testowa 1', $document->sellerAddress);
        $this->assertSame('DE, Berlin 2', $document->buyerAddress);
        $this->assertSame('2026-12-02', $document->saleDate);
        $this->assertSame('Warszawa', $document->issuePlace);
        $this->assertSame([
            [
                'name' => 'Usługa hostingu',
                'quantity' => '1',
                'unit' => 'szt.',
                'unitPrice' => '400,00',
                'vatRate' => '23%',
                'net' => '400,00',
                'gross' => null,
                'discount' => null,
                'pkwiu' => null,
                'gtu' => null,
                'gtin' => null,
                'index' => null,
            ],
        ], $document->lines);
        $this->assertSame(['Mechanizm podzielonej płatności'], $document->notes);
        $this->assertSame('Przelew', $document->paymentMethod);
        $this->assertSame('2026-12-16', $document->paymentDue);
        $this->assertSame('Bank Test', $document->bankName);
        $this->assertStringContainsString('1234', (string) $document->bankAccount);
    }

    public function test_broken_xml_does_not_produce_a_document(): void
    {
        $this->assertNull(KsefFaDocument::fromXml('<Faktura>'));
        $this->assertNull(KsefFaDocument::fromXml(null));
    }
}
