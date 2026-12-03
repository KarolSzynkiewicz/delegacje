<?php

namespace App\Services\Ksef;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Czytelny wycinek faktury FA z oryginalnego XML.
 * Karta pokazuje te pola ludziom. Surowy plik zostaje tylko jako źródło.
 */
final class KsefFaDocument
{
    /**
     * @param  list<array{name: string, quantity: ?string, unit: ?string, unitPrice: ?string, vatRate: ?string, net: ?string}>  $lines
     * @param  list<string>  $notes
     */
    public function __construct(
        public readonly ?string $sellerAddress,
        public readonly ?string $buyerAddress,
        public readonly ?string $saleDate,
        public readonly ?string $saleFrom,
        public readonly ?string $saleTo,
        public readonly ?string $issuePlace,
        public readonly array $lines,
        public readonly array $notes,
        public readonly ?string $paymentMethod,
        public readonly ?string $paymentDue,
        public readonly ?string $paidOn,
        public readonly ?string $bankAccount,
        public readonly ?string $bankName,
        public readonly ?string $sellerContact,
        public readonly ?string $buyerContact,
        /** @var list<array{role: string, name: string, address: ?string}> */
        public readonly array $parties,
        /** @var list<array{label: string, net: string, vat: ?string}> */
        public readonly array $rates,
        /** @var list<array{label: string, value: string}> */
        public readonly array $facts,
    ) {}

    public static function fromXml(?string $xml): ?self
    {
        if ($xml === null || trim($xml) === '') {
            return null;
        }

        $doc = new DOMDocument;
        if (! @$doc->loadXML($xml, LIBXML_NONET)) {
            return null;
        }

        $xpath = new DOMXPath($doc);
        $seller = self::element($xpath, 'Podmiot1');
        $buyer = self::element($xpath, 'Podmiot2');
        $invoice = self::element($xpath, 'Fa');

        return new self(
            sellerAddress: self::address($xpath, $seller),
            buyerAddress: self::address($xpath, $buyer),
            saleDate: self::value($xpath, 'P_6', $invoice),
            saleFrom: self::value($xpath, 'P_6_Od', $invoice),
            saleTo: self::value($xpath, 'P_6_Do', $invoice),
            issuePlace: self::value($xpath, 'P_1M', $invoice),
            lines: self::lines($xpath, $invoice),
            notes: self::notes($xpath, $invoice),
            paymentMethod: self::paymentMethod($xpath, $invoice),
            paymentDue: self::value($xpath, 'Termin', $invoice),
            paidOn: self::value($xpath, 'Zaplacono', $invoice) === '1'
                ? (self::value($xpath, 'DataZaplaty', $invoice) ?? 'tak')
                : null,
            bankAccount: self::bankAccount(self::value($xpath, 'NrRB', $invoice)),
            bankName: self::value($xpath, 'NazwaBanku', $invoice),
            sellerContact: self::contact($xpath, $seller),
            buyerContact: self::contact($xpath, $buyer),
            parties: self::parties($xpath),
            rates: self::rates($xpath, $invoice),
            facts: self::facts($xpath, $invoice),
        );
    }

    public function lineHas(string $key): bool
    {
        foreach ($this->lines as $line) {
            if (($line[$key] ?? null) !== null && $line[$key] !== '') {
                return true;
            }
        }

        return false;
    }

    private static function contact(DOMXPath $xpath, ?DOMElement $party): ?string
    {
        $parts = array_values(array_filter([
            self::value($xpath, 'Email', $party),
            self::value($xpath, 'Telefon', $party),
        ]));

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * @return list<array{role: string, name: string, address: ?string}>
     */
    private static function parties(DOMXPath $xpath): array
    {
        $parties = [];
        foreach ($xpath->query('//*[local-name()="Podmiot3"]') ?: [] as $party) {
            if (! $party instanceof DOMElement) {
                continue;
            }
            $name = self::value($xpath, 'Nazwa', $party);
            if ($name === null) {
                continue;
            }
            $role = match (self::value($xpath, 'Rola', $party)) {
                '1' => 'Faktor',
                '2' => 'Odbiorca',
                '3' => 'Podmiot pierwotny',
                '4' => 'Dodatkowy nabywca',
                '5' => 'Wystawca',
                '6' => 'Płatnik',
                '7' => 'Jednostka samorządu — wystawca',
                '8' => 'Jednostka samorządu — odbiorca',
                '9' => 'Członek grupy VAT — wystawca',
                '10' => 'Członek grupy VAT — odbiorca',
                '11' => 'Pracownik',
                default => 'Inny podmiot',
            };
            $parties[] = [
                'role' => $role,
                'name' => $name,
                'address' => self::address($xpath, $party),
            ];
        }

        return $parties;
    }

    /**
     * @return list<array{label: string, net: string, vat: ?string}>
     */
    private static function rates(DOMXPath $xpath, ?DOMElement $invoice): array
    {
        $rates = [];
        foreach ([
            'P_13_1' => ['P_14_1', 'Stawka podstawowa'],
            'P_13_2' => ['P_14_2', 'Stawka 8%'],
            'P_13_3' => ['P_14_3', 'Stawka 5%'],
            'P_13_4' => ['P_14_4', 'Ryczałt taksówek'],
            'P_13_5' => ['P_14_5', 'Stawka specjalna'],
            'P_13_6_1' => [null, '0% w kraju'],
            'P_13_6_2' => [null, 'WDT'],
            'P_13_6_3' => [null, 'Eksport'],
            'P_13_7' => [null, 'Zwolniona'],
            'P_13_8' => [null, 'Poza terytorium kraju'],
            'P_13_9' => [null, 'Świadczenie usług art. 100'],
            'P_13_10' => [null, 'Odwrotne obciążenie'],
            'P_13_11' => [null, 'Marża'],
        ] as $netCode => [$vatCode, $label]) {
            $net = self::money(self::value($xpath, $netCode, $invoice));
            if ($net === null) {
                continue;
            }
            $rates[] = [
                'label' => $label,
                'net' => $net,
                'vat' => $vatCode ? self::money(self::value($xpath, $vatCode, $invoice)) : null,
            ];
        }

        return $rates;
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private static function facts(DOMXPath $xpath, ?DOMElement $invoice): array
    {
        if (! $invoice instanceof DOMElement) {
            return [];
        }

        $facts = [];
        $add = function (string $label, ?string $value) use (&$facts): void {
            if ($value !== null && $value !== '') {
                $facts[] = ['label' => $label, 'value' => $value];
            }
        };

        $add('Kurs waluty', self::value($xpath, 'KursWaluty', $invoice));
        $add('Zamówienie', self::joined($xpath, $invoice, 'NrZamowienia'));
        $add('Data zamówienia', self::joined($xpath, $invoice, 'DataZamowienia'));
        $add('Umowa', self::joined($xpath, $invoice, 'NrUmowy'));
        $add('Data umowy', self::joined($xpath, $invoice, 'DataUmowy'));
        $add('Faktura korygowana', self::joined($xpath, $invoice, 'NrFaKorygowanej'));
        $add('Data faktury korygowanej', self::joined($xpath, $invoice, 'DataWystFaKorygowanej'));
        $add('Stopka', self::value($xpath, 'StopkaFaktury', $invoice));

        return $facts;
    }

    private static function joined(DOMXPath $xpath, DOMElement $context, string $name): ?string
    {
        $values = [];
        foreach ($xpath->query('.//*[local-name()="'.$name.'"]', $context) ?: [] as $node) {
            $value = trim($node->textContent);
            if ($value !== '') {
                $values[] = $value;
            }
        }
        $values = array_values(array_unique($values));

        return $values === [] ? null : implode(', ', $values);
    }

    public function hasSalePeriod(): bool
    {
        return $this->saleDate !== null || $this->saleFrom !== null || $this->saleTo !== null;
    }

    public function hasPayment(): bool
    {
        return $this->paymentMethod !== null
            || $this->paymentDue !== null
            || $this->paidOn !== null
            || $this->bankAccount !== null;
    }

    /**
     * @return list<array{name: string, quantity: ?string, unit: ?string, unitPrice: ?string, vatRate: ?string, net: ?string}>
     */
    private static function lines(DOMXPath $xpath, ?DOMElement $invoice): array
    {
        if (! $invoice instanceof DOMElement) {
            return [];
        }

        $lines = [];
        foreach ($xpath->query('.//*[local-name()="FaWiersz"]', $invoice) ?: [] as $row) {
            if (! $row instanceof DOMElement) {
                continue;
            }
            $name = self::value($xpath, 'P_7', $row);
            if ($name === null) {
                continue;
            }
            $lines[] = [
                'name' => $name,
                'quantity' => self::quantity(self::value($xpath, 'P_8B', $row)),
                'unit' => self::value($xpath, 'P_8A', $row),
                'unitPrice' => self::money(self::value($xpath, 'P_9A', $row) ?? self::value($xpath, 'P_9B', $row)),
                'vatRate' => self::vatRate(self::value($xpath, 'P_12', $row)),
                'net' => self::money(self::value($xpath, 'P_11', $row) ?? self::value($xpath, 'P_11A', $row)),
                'gross' => self::money(self::value($xpath, 'P_11A', $row)),
                'discount' => self::money(self::value($xpath, 'P_10', $row)),
                'pkwiu' => self::value($xpath, 'PKWiU', $row),
                'gtu' => self::value($xpath, 'GTU', $row),
                'gtin' => self::value($xpath, 'GTIN', $row),
                'index' => self::value($xpath, 'Indeks', $row),
            ];
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private static function notes(DOMXPath $xpath, ?DOMElement $invoice): array
    {
        if (! $invoice instanceof DOMElement) {
            return [];
        }

        $notes = [];
        foreach ([
            'P_16' => 'Metoda kasowa',
            'P_17' => 'Samofakturowanie',
            'P_18' => 'Odwrotne obciążenie',
            'P_18A' => 'Mechanizm podzielonej płatności',
            'P_23' => 'Procedura trójstronna uproszczona',
        ] as $code => $label) {
            if (self::value($xpath, $code, $invoice) === '1') {
                $notes[] = $label;
            }
        }

        if (self::value($xpath, 'P_19', $invoice) === '1') {
            $reason = self::value($xpath, 'P_19A', $invoice)
                ?? self::value($xpath, 'P_19B', $invoice)
                ?? self::value($xpath, 'P_19C', $invoice);
            $notes[] = $reason ? 'Zwolnienie z VAT: '.$reason : 'Zwolnienie z VAT';
        }
        if (self::value($xpath, 'P_22', $invoice) === '1') {
            $notes[] = 'Nowy środek transportu';
        }
        if (self::value($xpath, 'P_PMarzy', $invoice) === '1') {
            $notes[] = match (true) {
                self::value($xpath, 'P_PMarzy_2', $invoice) === '1' => 'Marża: biura podróży',
                self::value($xpath, 'P_PMarzy_3_1', $invoice) === '1' => 'Marża: dzieła sztuki',
                self::value($xpath, 'P_PMarzy_3_2', $invoice) === '1' => 'Marża: przedmioty kolekcjonerskie i antyki',
                self::value($xpath, 'P_PMarzy_3', $invoice) === '1' => 'Marża: towary używane',
                default => 'Procedura marży',
            };
        }

        $reason = self::value($xpath, 'PrzyczynaKorekty', $invoice);
        if ($reason !== null) {
            $notes[] = 'Przyczyna korekty: '.$reason;
        }

        foreach ($xpath->query('.//*[local-name()="DodatkowyOpis"]', $invoice) ?: [] as $extra) {
            if (! $extra instanceof DOMElement) {
                continue;
            }
            $key = self::value($xpath, 'Klucz', $extra);
            $value = self::value($xpath, 'Wartosc', $extra);
            if ($value === null) {
                continue;
            }
            $notes[] = $key ? $key.': '.$value : $value;
        }

        return $notes;
    }

    private static function paymentMethod(DOMXPath $xpath, ?DOMElement $invoice): ?string
    {
        return match (self::value($xpath, 'FormaPlatnosci', $invoice)) {
            '1' => 'Gotówka',
            '2' => 'Karta',
            '3' => 'Bon',
            '4' => 'Czek',
            '5' => 'Kredyt',
            '6' => 'Przelew',
            '7' => 'Płatność mobilna',
            default => self::value($xpath, 'OpisPlatnosci', $invoice),
        };
    }

    private static function bankAccount(?string $number): ?string
    {
        if ($number === null) {
            return null;
        }

        $compact = preg_replace('/\s+/', '', $number) ?? $number;

        return trim(implode(' ', str_split($compact, 4)));
    }

    private static function address(DOMXPath $xpath, ?DOMElement $party): ?string
    {
        if (! $party instanceof DOMElement) {
            return null;
        }

        $country = self::value($xpath, 'KodKraju', $party);
        $lines = array_values(array_filter([
            self::value($xpath, 'AdresL1', $party),
            self::value($xpath, 'AdresL2', $party),
        ]));
        if ($country !== null && $country !== 'PL') {
            array_unshift($lines, $country);
        }

        return $lines === [] ? null : implode(', ', $lines);
    }

    private static function vatRate(?string $rate): ?string
    {
        if ($rate === null) {
            return null;
        }

        return match ($rate) {
            'zw' => 'zwolniony',
            'oo' => 'odwrotne obciążenie',
            'np' => 'niepodlegający',
            default => str_ends_with($rate, '%') || str_starts_with($rate, '0 ') ? $rate : $rate.'%',
        };
    }

    private static function money(?string $value): ?string
    {
        if ($value === null || ! is_numeric($value)) {
            return $value;
        }

        return number_format((float) $value, 2, ',', ' ');
    }

    private static function quantity(?string $value): ?string
    {
        if ($value === null || ! is_numeric($value)) {
            return $value;
        }

        $formatted = rtrim(rtrim(number_format((float) $value, 4, ',', ''), '0'), ',');

        return $formatted === '' ? '0' : $formatted;
    }

    private static function element(DOMXPath $xpath, string $name): ?DOMElement
    {
        $node = $xpath->query('//*[local-name()="'.$name.'"]')->item(0);

        return $node instanceof DOMElement ? $node : null;
    }

    private static function value(DOMXPath $xpath, string $name, ?DOMElement $context): ?string
    {
        if (! $context instanceof DOMElement) {
            return null;
        }

        $node = $xpath->query('.//*[local-name()="'.$name.'"]', $context)->item(0);
        if (! $node) {
            return null;
        }

        $value = trim($node->textContent);

        return $value === '' ? null : $value;
    }
}
