<?php

namespace App\Services\Bank;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Parser komunikatu SWIFT MT940 (wyciąg elektroniczny).
 *
 * Obsługuje klasyczne tagi :20: :25: :28C: :60F:/:60M: :61: :86: :62F:/:62M:
 * oraz Nest/Alior :NS: (narrative — nie doklejać do poprzedniego pola).
 * Opakowanie {4:…-}. Kwoty MT940 używają przecinka jako separatora dziesiętnego.
 *
 * Dialekty :86: (jeden kontrakt wyjściowy):
 * - mBank: podpola ~NN (często podwójne :86:)
 * - BNP Paribas / GVC: >NN albo ^NN
 * - Nest Bank: <NN
 * - Revolut: ^20 merchant / karta
 * - Wise: freeform + linia uzupełniająca :61: (CARD-/TRANSFER-)
 */
class Mt940Parser
{
    /**
     * @return list<array{
     *     transaction_reference: ?string,
     *     account_identification: string,
     *     statement_number: ?string,
     *     statement_sequence: ?int,
     *     opening_balance_date: ?string,
     *     opening_balance_dc: ?string,
     *     opening_balance: ?string,
     *     closing_balance_date: ?string,
     *     closing_balance_dc: ?string,
     *     closing_balance: ?string,
     *     currency: ?string,
     *     transactions: list<array{
     *         value_date: string,
     *         entry_date: ?string,
     *         debit_credit: string,
     *         amount: string,
     *         currency: string,
     *         funds_code: ?string,
     *         transaction_type: ?string,
     *         customer_reference: ?string,
     *         bank_reference: ?string,
     *         supplementary_details: ?string,
     *         information: ?string,
     *         counterparty_name: ?string,
     *         counterparty_iban: ?string,
     *         counterparty_account: ?string,
     *         counterparty_bic: ?string,
     *         fingerprint: string,
     *         raw_61: string,
     *         raw_86: ?string
     *     }>
     * }>
     */
    public function parse(string $content): array
    {
        $content = $this->normalize($content);
        if ($content === '') {
            throw new InvalidArgumentException('Plik MT940 jest pusty.');
        }

        $statements = [];
        foreach ($this->splitMessages($content) as $message) {
            $tags = $this->parseTags($message);
            if ($tags === []) {
                continue;
            }
            $statements[] = $this->buildStatement($tags);
        }

        if ($statements === []) {
            throw new InvalidArgumentException('Nie znaleziono żadnego komunikatu MT940.');
        }

        return $statements;
    }

    private function normalize(string $content): string
    {
        $content = $this->toUtf8($content);
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        // Niektóre banki dokładają BOM albo kończą linię znakiem '-}' bez nowej linii.
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        return trim($content);
    }

    /**
     * Polskie banki często oddają MT940 w Windows-1250; MySQL (utf8mb4) wymaga UTF-8.
     * mbstring w kontenerze nie ma CP1250 — używamy iconv.
     */
    private function toUtf8(string $content): string
    {
        if ($content === '' || mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        foreach (['CP1250', 'ISO-8859-2', 'ISO-8859-1'] as $from) {
            $converted = @iconv($from, 'UTF-8//IGNORE', $content);
            if (is_string($converted) && $converted !== '' && mb_check_encoding($converted, 'UTF-8')) {
                return $converted;
            }
        }

        return $content;
    }

    /**
     * @return list<string>
     */
    private function splitMessages(string $content): array
    {
        if (preg_match_all('/\{4:([\s\S]*?)-\}/', $content, $matches) && $matches[1] !== []) {
            return array_map('trim', $matches[1]);
        }

        // Surowy plik bez koperty SWIFT — jeden komunikat.
        return [$content];
    }

    /**
     * @return list<array{tag: string, value: string}>
     */
    private function parseTags(string $message): array
    {
        $lines = explode("\n", $message);
        $tags = [];
        $current = null;

        foreach ($lines as $line) {
            // :28C: / :60F: oraz literowe rozszerzenia typu Nest :NS:22….
            if (preg_match('/^:([0-9]{2}[A-Z]?|[A-Z]{2}):(.*)$/', $line, $m)) {
                if ($current !== null) {
                    $tags[] = $current;
                }
                $current = ['tag' => $m[1], 'value' => $m[2]];

                continue;
            }

            if ($current === null) {
                continue;
            }

            // Kontynuacja wieloliniowa (szczególnie :86:).
            if ($line === '-' || $line === '-}') {
                continue;
            }
            $current['value'] .= "\n".$line;
        }

        if ($current !== null) {
            $tags[] = $current;
        }

        return $tags;
    }

    /**
     * @param  list<array{tag: string, value: string}>  $tags
     * @return array<string, mixed>
     */
    private function buildStatement(array $tags): array
    {
        $statement = [
            'transaction_reference' => null,
            'account_identification' => '',
            'statement_number' => null,
            'statement_sequence' => null,
            'opening_balance_date' => null,
            'opening_balance_dc' => null,
            'opening_balance' => null,
            'closing_balance_date' => null,
            'closing_balance_dc' => null,
            'closing_balance' => null,
            'currency' => null,
            'transactions' => [],
        ];

        $pending61 = null;

        foreach ($tags as $tag) {
            $code = $tag['tag'];
            $value = trim($tag['value']);

            if ($code === '20') {
                $statement['transaction_reference'] = $value;
            } elseif ($code === '25') {
                $statement['account_identification'] = preg_replace('/\s+/', '', $value) ?? $value;
            } elseif ($code === '28C' || $code === '28') {
                // Tylko pierwsza linia — Nest dokłada potem :NS:, które bywało zjadane jako kontynuacja.
                $header = trim(explode("\n", $value, 2)[0]);
                if (preg_match('/^([^\/\s]+)(?:\/(\d+))?/', $header, $m)) {
                    $statement['statement_number'] = mb_substr($m[1], 0, 32);
                    $statement['statement_sequence'] = isset($m[2]) ? (int) $m[2] : null;
                } elseif ($header !== '') {
                    $statement['statement_number'] = mb_substr($header, 0, 32);
                }
            } elseif ($code === 'NS') {
                // Narrative Nest/Alior (np. nazwa rachunku) — pomijamy, nie psuje :28C:.
                continue;
            } elseif (in_array($code, ['60F', '60M'], true)) {
                $balance = $this->parseBalance($value);
                $statement['opening_balance_date'] = $balance['date'];
                $statement['opening_balance_dc'] = $balance['dc'];
                $statement['opening_balance'] = $balance['amount'];
                $statement['currency'] = $balance['currency'];
            } elseif (in_array($code, ['62F', '62M'], true)) {
                $balance = $this->parseBalance($value);
                $statement['closing_balance_date'] = $balance['date'];
                $statement['closing_balance_dc'] = $balance['dc'];
                $statement['closing_balance'] = $balance['amount'];
                $statement['currency'] ??= $balance['currency'];
            } elseif ($code === '61') {
                if ($pending61 !== null) {
                    $statement['transactions'][] = $this->finalizeTransaction($pending61, $statement['currency']);
                }
                $pending61 = $this->parseStatementLine($value);
            } elseif ($code === '86' && $pending61 !== null) {
                // mBank bywa z dwoma :86: (kod, potem ~NN). Bierzemy bogatsze.
                $chosen = self::preferRicher86((string) ($pending61['raw_86'] ?? ''), $value);
                $pending61['raw_86'] = $chosen;
                $pending61 = array_merge($pending61, self::interpretInformation($chosen));
            }
        }

        if ($pending61 !== null) {
            $statement['transactions'][] = $this->finalizeTransaction($pending61, $statement['currency']);
        }

        // BNP/Nest: dwie opłaty tego samego dnia z tym samym :61:/:86: (np. 2× 6,89)
        // dostawały identyczny fingerprint i druga ginęła przy imporcie.
        $statement['transactions'] = $this->disambiguateFingerprints($statement['transactions']);

        if ($statement['account_identification'] === '') {
            throw new InvalidArgumentException('Brak pola :25: (Account Identification) w komunikacie MT940.');
        }

        return $statement;
    }

    /**
     * Pierwsze wystąpienie zostawia fingerprint (stabilny reimport);
     * kolejne bliźniaki dostają sufiks occ:N.
     *
     * @param  list<array<string, mixed>>  $transactions
     * @return list<array<string, mixed>>
     */
    private function disambiguateFingerprints(array $transactions): array
    {
        $seen = [];
        foreach ($transactions as $i => $tx) {
            $base = (string) ($tx['fingerprint'] ?? '');
            if ($base === '') {
                continue;
            }
            $n = ($seen[$base] ?? 0) + 1;
            $seen[$base] = $n;
            if ($n > 1) {
                $transactions[$i]['fingerprint'] = hash('sha256', $base.'|occ:'.$n);
            }
        }

        return $transactions;
    }

    /**
     * @return array{date: string, dc: string, currency: string, amount: string}
     */
    private function parseBalance(string $value): array
    {
        // 1!a6!n3!a15d  → C231001PLN12345,67
        if (! preg_match('/^([DC])(\d{6})([A-Z]{3})([0-9]+,[0-9]*|[0-9]+)$/', $value, $m)) {
            throw new InvalidArgumentException("Niepoprawne saldo MT940: {$value}");
        }

        return [
            'dc' => $m[1],
            'date' => $this->parseYyMmDd($m[2])->toDateString(),
            'currency' => $m[3],
            'amount' => $this->parseAmount($m[4]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseStatementLine(string $value): array
    {
        // :61:YYMMDD[MMDD]D/C[funds]amountNxxx[customer]//[bank][\nsupplementary]
        $parts = explode("\n", $value, 2);
        $main = $parts[0];
        $supplementary = isset($parts[1]) ? trim($parts[1]) : null;

        // Typ operacji w MT940 to 4 znaki (np. NTRF, NCHK) — dłuższe dopasowanie
        // pożerałoby customer reference (NONREF / INV/9).
        if (! preg_match(
            '/^(\d{6})(\d{4})?([DR]?[DC])([A-Z])?(\d+,\d*|\d+)([A-Z][A-Z0-9]{3})(.*)$/',
            $main,
            $m
        )) {
            throw new InvalidArgumentException("Niepoprawna linia :61:: {$main}");
        }

        $valueDate = $this->parseYyMmDd($m[1]);
        $entryDate = $m[2] !== ''
            ? $this->parseEntryDate($m[2], $valueDate)
            : $valueDate;

        $dcRaw = $m[3];
        $dc = str_ends_with($dcRaw, 'D') ? 'D' : 'C';

        $rest = $m[7];
        $customerReference = null;
        $bankReference = null;
        if (str_contains($rest, '//')) {
            [$customerReference, $bankReference] = array_pad(explode('//', $rest, 2), 2, null);
        } else {
            $customerReference = $rest !== '' ? $rest : null;
        }

        $customerReference = $this->normalizeReference($customerReference);
        $bankReference = $this->normalizeReference($bankReference);

        return [
            'value_date' => $valueDate->toDateString(),
            'entry_date' => $entryDate->toDateString(),
            'debit_credit' => $dc,
            'amount' => $this->parseAmount($m[5]),
            'funds_code' => $m[4] !== '' ? $m[4] : null,
            'transaction_type' => $m[6] !== '' ? $m[6] : null,
            'customer_reference' => $customerReference,
            'bank_reference' => $bankReference,
            'supplementary_details' => $supplementary,
            'information' => null,
            'counterparty_name' => null,
            'counterparty_iban' => null,
            'counterparty_account' => null,
            'counterparty_bic' => null,
            'raw_61' => $value,
            'raw_86' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $tx
     * @return array<string, mixed>
     */
    private function finalizeTransaction(array $tx, ?string $statementCurrency): array
    {
        $tx['currency'] = $statementCurrency ?? 'PLN';

        // Wise: :86: bywa tylko /EXCH|/CHGS — wtedy opis z linii uzupełniającej :61: (CARD-… / TRANSFER-…).
        if (self::isTechnicalDetailsOnly($tx['information'] ?? null) && filled($tx['supplementary_details'] ?? null)) {
            $tx['information'] = mb_substr(trim((string) $tx['supplementary_details']), 0, 2000);
        } elseif (! filled($tx['information'] ?? null) && filled($tx['supplementary_details'] ?? null)) {
            $tx['information'] = mb_substr(trim((string) $tx['supplementary_details']), 0, 2000);
        }

        // Revolut: merchant czasem tylko w customer_reference linii :61:.
        if (! filled($tx['counterparty_name'] ?? null) && filled($tx['customer_reference'] ?? null)) {
            $ref = trim((string) $tx['customer_reference']);
            if ($ref !== '' && ! preg_match('/^(NONREF|CARD-|TRANSFER-)/i', $ref) && preg_match('/\p{L}/u', $ref)) {
                $tx['counterparty_name'] = mb_substr($ref, 0, 255);
                if (! filled($tx['information'] ?? null)) {
                    $tx['information'] = $tx['counterparty_name'];
                }
            }
        }

        // Fingerprint z raw_86 (nie z oczyszczonego information) — stabilny przy reimporcie.
        $tx['fingerprint'] = hash('sha256', implode('|', [
            $tx['value_date'],
            $tx['entry_date'] ?? '',
            $tx['debit_credit'],
            $tx['amount'],
            $tx['transaction_type'] ?? '',
            $tx['customer_reference'] ?? '',
            $tx['bank_reference'] ?? '',
            $tx['raw_86'] ?? $tx['information'] ?? '',
            $tx['raw_61'],
        ]));

        return $tx;
    }

    /**
     * Czytelne pola z :86: (także do wyświetlania już zapisanych surowych rekordów).
     *
     * Wspólny kontrakt niezależnie od banku:
     * information / operation_label / counterparty_* .
     *
     * @return array{
     *     information: ?string,
     *     operation_label: ?string,
     *     counterparty_name: ?string,
     *     counterparty_iban: ?string,
     *     counterparty_account: ?string,
     *     counterparty_bic: ?string
     * }
     */
    public static function interpretInformation(string $info): array
    {
        $info = trim($info);
        if ($info === '') {
            return self::emptyInterpretation();
        }

        // mBank: ~00…~38 (bez obowiązkowego drugiego tyldy: `~32NAZWA`).
        if (preg_match('/~\d{2}/', $info)) {
            return self::interpretTildeInformation($info);
        }

        // Paribas/GVC `>00`, Revolut/CA `^00`, Nest `<00` — ujednolicamy do `>`.
        $normalized = preg_replace('/[\^<](\d{2})/', '>$1', $info) ?? $info;
        if (preg_match('/>\d{2}/', $normalized)) {
            return self::interpretStructuredInformation($normalized);
        }

        return self::interpretFreeformInformation($info);
    }

    /**
     * @return array{
     *     information: ?string,
     *     operation_label: ?string,
     *     counterparty_name: ?string,
     *     counterparty_iban: ?string,
     *     counterparty_account: ?string,
     *     counterparty_bic: ?string
     * }
     */
    private static function emptyInterpretation(): array
    {
        return [
            'information' => null,
            'operation_label' => null,
            'counterparty_name' => null,
            'counterparty_iban' => null,
            'counterparty_account' => null,
            'counterparty_bic' => null,
        ];
    }

    private static function preferRicher86(string $previous, string $incoming): string
    {
        $previous = trim($previous);
        $incoming = trim($incoming);
        if ($previous === '') {
            return $incoming;
        }
        if ($incoming === '') {
            return $previous;
        }

        $score = static function (string $value): int {
            $score = strlen($value);
            if (preg_match('/~\d{2}/', $value) || preg_match('/[>^]\d{2}/', $value)) {
                $score += 1000;
            }

            return $score;
        };

        return $score($incoming) >= $score($previous) ? $incoming : $previous;
    }

    private static function isTechnicalDetailsOnly(mixed $information): bool
    {
        $text = trim((string) $information);
        if ($text === '') {
            return true;
        }

        $lines = preg_split('/\n+/', $text) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (! preg_match('#^/(EXCH|CHGS|OCMT|RATE)/#i', $line)) {
                return false;
            }
        }

        return true;
    }

    /**
     * mBank / niektóre PL: podpola `~NN` lub `~NN~`.
     *
     * @return array{
     *     information: ?string,
     *     operation_label: ?string,
     *     counterparty_name: ?string,
     *     counterparty_iban: ?string,
     *     counterparty_account: ?string,
     *     counterparty_bic: ?string
     * }
     */
    private static function interpretTildeInformation(string $info): array
    {
        $flat = preg_replace("/\r\n|\n|\r/", '', $info) ?? $info;
        $fields = [];
        // Split po granicy kolejnego ~NN — nie wolno zjadać tyldy następnego pola jako `~NN~`.
        if (preg_match_all('/~(\d{2})(.*?)(?=~\d{2}|$)/', $flat, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $code = $match[1];
                $value = $match[2];
                if (str_starts_with($value, '~')) {
                    $value = substr($value, 1);
                }
                $value = trim($value);
                if ($value === '' || $value === '#') {
                    continue;
                }
                $fields[$code] = ($fields[$code] ?? '').$value;
            }
        }

        return self::interpretationFromSubfields($fields);
    }

    /**
     * @return array{
     *     information: ?string,
     *     operation_label: ?string,
     *     counterparty_name: ?string,
     *     counterparty_iban: ?string,
     *     counterparty_account: ?string,
     *     counterparty_bic: ?string
     * }
     */
    private static function interpretStructuredInformation(string $info): array
    {
        $flat = preg_replace("/\r\n|\n|\r/", '', $info) ?? $info;
        // Odetnij kod GVC przed pierwszym >NN (np. 052, S53, T78).
        $body = preg_replace('/^[A-Za-z0-9]{1,4}(?=>\d{2})/', '', $flat) ?? $flat;

        $fields = [];
        if (preg_match_all('/>(\d{2})([^>]*)/', $body, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $code = $match[1];
                $value = trim($match[2]);
                if ($value === '') {
                    continue;
                }
                $fields[$code] = ($fields[$code] ?? '').$value;
            }
        }

        return self::interpretationFromSubfields($fields);
    }

    /**
     * Wspólne mapowanie podpól 00/20–24/30–38 → kontrakt wyjściowy.
     *
     * @param  array<string, string>  $fields
     * @return array{
     *     information: ?string,
     *     operation_label: ?string,
     *     counterparty_name: ?string,
     *     counterparty_iban: ?string,
     *     counterparty_account: ?string,
     *     counterparty_bic: ?string
     * }
     */
    private static function interpretationFromSubfields(array $fields): array
    {
        $typeLabel = self::cleanOperationLabel($fields['00'] ?? '');
        $purpose = '';
        foreach (['20', '21', '22', '23', '24', '25', '26', '27', '28'] as $code) {
            $part = trim($fields[$code] ?? '');
            if ($part === '' || self::isTechnicalSubfield($part)) {
                continue;
            }
            // Krótkie „ogony” numeryczne z mBank (~21=18) pomijamy przy istniejącym tytule.
            if ($purpose !== '' && preg_match('/^\d{1,2}$/', $part)) {
                continue;
            }
            if ($purpose !== '' && ! preg_match('/[\/\-\s]$/u', $purpose) && ! preg_match('/^[\/\-,.]/u', $part)) {
                $purpose .= ' ';
            }
            $purpose .= $part;
        }
        $purpose = trim($purpose);

        $name = self::cleanSepaPartyName(trim(($fields['32'] ?? '').($fields['33'] ?? '')));
        // Revolut / karty: merchant w 20, brak 32.
        if ($name === null && ! empty($fields['20'])) {
            $merchant = trim($fields['20']);
            if ($merchant !== '' && ! self::isTechnicalSubfield($merchant) && $typeLabel === null) {
                $name = mb_substr($merchant, 0, 255);
            }
        }

        $cardMeta = isset($fields['23']) && preg_match('/mastercard|visa|\bcard\b/i', $fields['23']);
        if ($cardMeta && ! empty($fields['20']) && ! self::isTechnicalSubfield($fields['20'])) {
            $information = trim($fields['20']);
        } else {
            $information = $purpose !== '' ? $purpose : $typeLabel;
        }
        if ($information !== null) {
            $information = trim(preg_replace('/\s+/', ' ', $information) ?? $information);
            $information = mb_substr($information, 0, 2000);
        }

        $iban = self::extractIbanCandidate($fields['38'] ?? $fields['31'] ?? '');
        $account = null;
        if ($iban === null && ! empty($fields['31'])) {
            $account = preg_replace('/\s+/', '', $fields['31']) ?: null;
        } elseif ($iban === null && ! empty($fields['29'])) {
            $account = preg_replace('/\s+/', '', $fields['29']) ?: null;
        }

        return [
            'information' => $information,
            'operation_label' => $typeLabel,
            'counterparty_name' => $name,
            'counterparty_iban' => $iban,
            'counterparty_account' => $account,
            'counterparty_bic' => null,
        ];
    }

    private static function cleanOperationLabel(string $raw): ?string
    {
        $raw = trim(preg_replace('/\s+/', ' ', $raw) ?? $raw);
        if ($raw === '') {
            return null;
        }
        // mBank: „B150PRZELEW ZEWNĘTRZNY…” / „BA61UZNANIE…”
        $raw = preg_replace('/^[A-Z]?\d{2,3}/', '', $raw) ?? $raw;
        $raw = preg_replace('/^[A-Z]{1,3}\d{2,3}/', '', $raw) ?? $raw;
        $raw = trim($raw);

        return $raw !== '' ? mb_substr($raw, 0, 120) : null;
    }

    private static function isTechnicalSubfield(string $value): bool
    {
        return (bool) preg_match('#^/(EXCH|CHGS|OCMT|RATE)/#i', trim($value));
    }

    private static function extractIbanCandidate(string $raw): ?string
    {
        $candidate = strtoupper(preg_replace('/\s+/', '', $raw) ?? '');
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $candidate)) {
            return $candidate;
        }
        if (preg_match('/\b([A-Z]{2}\d{2}[A-Z0-9]{10,30})\b/', $candidate, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * @return array{
     *     information: ?string,
     *     operation_label: ?string,
     *     counterparty_name: ?string,
     *     counterparty_iban: ?string,
     *     counterparty_account: ?string,
     *     counterparty_bic: ?string
     * }
     */
    private static function interpretFreeformInformation(string $info): array
    {
        $flat = preg_replace('/\s+/', ' ', $info) ?? $info;
        $iban = self::extractIbanCandidate($flat);
        $bic = null;
        $account = null;
        $name = null;

        if (preg_match('/\b([A-Z]{4}[A-Z]{2}[A-Z0-9]{2}(?:[A-Z0-9]{3})?)\b/', strtoupper($flat), $m)) {
            $candidate = $m[1];
            if (strlen($candidate) === 8 || strlen($candidate) === 11) {
                $bic = $candidate;
            }
        }

        if (preg_match('/(?:^|\s)(?:~32~|NAZWA[:\s]+)([^\n~]+)/iu', $info, $m)) {
            $name = trim($m[1]);
        }
        if (preg_match('/(?:^|\s)(?:~31~|RACHUNEK[:\s]+)([^\n~]+)/iu', $info, $m)) {
            $account = preg_replace('/\s+/', '', $m[1]) ?? $m[1];
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\n+/', $info) ?: [])));
        $usefulLines = array_values(array_filter($lines, fn (string $line) => ! self::isTechnicalSubfield($line)));
        $information = $usefulLines !== []
            ? mb_substr(implode("\n", $usefulLines), 0, 2000)
            : null;

        if ($name === null && count($usefulLines) >= 2) {
            foreach (array_slice($usefulLines, 1) as $line) {
                if ($iban && str_contains(strtoupper(preg_replace('/\s+/', '', $line) ?? ''), $iban)) {
                    continue;
                }
                if (preg_match('/^[A-Z0-9\/\-]{1,12}$/', $line)) {
                    continue;
                }
                if (self::isTechnicalSubfield($line) || str_starts_with($line, '/')) {
                    continue;
                }
                $name = mb_substr($line, 0, 255);
                break;
            }
        }

        return [
            'information' => $information,
            'operation_label' => null,
            'counterparty_name' => $name,
            'counterparty_iban' => $iban,
            'counterparty_account' => $account,
            'counterparty_bic' => $bic,
        ];
    }

    private static function cleanSepaPartyName(string $raw): ?string
    {
        $raw = trim(preg_replace('/\s+/', ' ', $raw) ?? $raw);
        if ($raw === '') {
            return null;
        }

        // SEPA: „1/IMIĘ NAZWISKO 2/ulica 3/kraj” — bierzemy segment po 1/.
        if (preg_match('/(?:^|\s)1\/(.+?)(?=\s+[23]\/|$)/u', $raw, $m)) {
            $raw = trim($m[1]);
        } else {
            $raw = preg_replace('/^\d+\//', '', $raw) ?? $raw;
        }

        $raw = trim($raw, " \t-/");

        return $raw !== '' ? mb_substr($raw, 0, 255) : null;
    }

    private function parseAmount(string $raw): string
    {
        $normalized = str_replace(',', '.', $raw);
        if (! is_numeric($normalized)) {
            throw new InvalidArgumentException("Niepoprawna kwota MT940: {$raw}");
        }

        return number_format((float) $normalized, 2, '.', '');
    }

    private function parseYyMmDd(string $yymmdd): CarbonImmutable
    {
        $year = (int) substr($yymmdd, 0, 2);
        $month = (int) substr($yymmdd, 2, 2);
        $day = (int) substr($yymmdd, 4, 2);
        $fullYear = $year >= 70 ? 1900 + $year : 2000 + $year;

        return CarbonImmutable::create($fullYear, $month, $day)?->startOfDay()
            ?? throw new InvalidArgumentException("Niepoprawna data MT940: {$yymmdd}");
    }

    private function parseEntryDate(string $mmdd, CarbonImmutable $valueDate): CarbonImmutable
    {
        $month = (int) substr($mmdd, 0, 2);
        $day = (int) substr($mmdd, 2, 2);
        $year = $valueDate->year;
        $date = CarbonImmutable::create($year, $month, $day)?->startOfDay();
        if ($date === null) {
            return $valueDate;
        }
        // Przejście roku: księgowanie w styczniu, waluta w grudniu.
        if ($valueDate->month === 12 && $month === 1) {
            $date = $date->addYear();
        } elseif ($valueDate->month === 1 && $month === 12) {
            $date = $date->subYear();
        }

        return $date;
    }

    private function normalizeReference(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || strtoupper($value) === 'NONREF') {
            return null;
        }

        return mb_substr($value, 0, 64);
    }
}
