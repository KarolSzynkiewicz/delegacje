<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends Model
{
    protected $fillable = [
        'company_id',
        'name',
        'account_identification',
        'iban',
        'bic',
        'bank_code',
        'currency',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Katalog banków PL (4 cyfry sort code w IBAN) → kod wewnętrzny + nazwa.
     *
     * @return array<string, array{code: string, name: string}>
     */
    public static function bankDirectory(): array
    {
        return [
            '1020' => ['code' => 'pko', 'name' => 'PKO BP'],
            '1030' => ['code' => 'citi', 'name' => 'Citi Handlowy'],
            '1050' => ['code' => 'ing', 'name' => 'ING'],
            '1090' => ['code' => 'santander', 'name' => 'Santander'],
            '1130' => ['code' => 'bgk', 'name' => 'BGK'],
            '1140' => ['code' => 'mbank', 'name' => 'mBank'],
            '1160' => ['code' => 'millennium', 'name' => 'Millennium'],
            '1240' => ['code' => 'pekao', 'name' => 'Pekao'],
            '1320' => ['code' => 'pocztowy', 'name' => 'Bank Pocztowy'],
            '1540' => ['code' => 'bos', 'name' => 'BOŚ'],
            '1600' => ['code' => 'paribas', 'name' => 'BNP Paribas'],
            '1610' => ['code' => 'sgb', 'name' => 'SGB'],
            '1870' => ['code' => 'nest', 'name' => 'Nest Bank'],
            '1930' => ['code' => 'bps', 'name' => 'BPS'],
            '1940' => ['code' => 'ca', 'name' => 'Crédit Agricole'],
            '2030' => ['code' => 'velo', 'name' => 'VeloBank'],
            '2120' => ['code' => 'santander_consumer', 'name' => 'Santander Consumer'],
            '2490' => ['code' => 'alior', 'name' => 'Alior'],
        ];
    }

    /**
     * @return array<string, string> code => label
     */
    public static function bankCodeOptions(): array
    {
        $options = [];
        foreach (self::bankDirectory() as $entry) {
            $options[$entry['code']] = $entry['name'];
        }
        $options['qonto'] = 'Qonto';
        $options['sg'] = 'Société Générale';
        $options['bpn'] = 'Banque Populaire';
        $options['ca'] = 'Credit Agricole';
        $options['wise'] = 'Wise';
        $options['revolut'] = 'Revolut';
        $options['other'] = 'Inny bank';
        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    public static function normalizeAccountId(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($value)) ?? '');
    }

    /**
     * Długości IBAN (ISO 13616) — kraje spotykane w wyciągach ChronoLogic.
     *
     * @var array<string, int>
     */
    private const IBAN_LENGTHS = [
        'AT' => 20, 'BE' => 16, 'BG' => 22, 'CH' => 21, 'CY' => 28, 'CZ' => 24,
        'DE' => 22, 'DK' => 18, 'EE' => 20, 'ES' => 24, 'FI' => 18, 'FR' => 27,
        'GB' => 22, 'GR' => 27, 'HR' => 21, 'HU' => 28, 'IE' => 22, 'IT' => 27,
        'LT' => 20, 'LU' => 20, 'LV' => 21, 'MT' => 31, 'NL' => 18, 'NO' => 15,
        'PL' => 28, 'PT' => 25, 'RO' => 24, 'SE' => 24, 'SI' => 19, 'SK' => 24,
    ];

    public static function isValidIban(string $iban): bool
    {
        $iban = self::normalizeAccountId($iban);
        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]+$/', $iban)) {
            return false;
        }

        $country = substr($iban, 0, 2);
        $expected = self::IBAN_LENGTHS[$country] ?? null;
        if ($expected === null || strlen($iban) !== $expected) {
            return false;
        }

        $rearranged = substr($iban, 4).substr($iban, 0, 4);
        $expanded = '';
        for ($i = 0, $n = strlen($rearranged); $i < $n; $i++) {
            $ch = $rearranged[$i];
            $expanded .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }

        $mod = 0;
        for ($i = 0, $n = strlen($expanded); $i < $n; $i++) {
            $mod = ($mod * 10 + (int) $expanded[$i]) % 97;
        }

        return $mod === 1;
    }

    /**
     * Francuski RIB (23 cyfry: banque+agence+compte+clé) → IBAN FR….
     */
    public static function frenchIbanFromRib(string $rib): ?string
    {
        $digits = preg_replace('/\D+/', '', $rib) ?? '';
        if (strlen($digits) !== 23) {
            return null;
        }

        // FR00 → 15 27 00; checksum = 98 − (BBAN+FR00 mod 97)
        $checkString = $digits.'152700';
        $mod = 0;
        for ($i = 0, $n = strlen($checkString); $i < $n; $i++) {
            $mod = (10 * $mod + (int) $checkString[$i]) % 97;
        }

        return sprintf('FR%02d%s', 98 - $mod, $digits);
    }

    public static function guessBankCodeFromIban(?string $iban): ?string
    {
        $id = ltrim(self::normalizeAccountId((string) $iban), '/');
        if (preg_match('/PL\d{2}(\d{4})/', $id, $m)) {
            $code = self::bankDirectory()[$m[1]]['code'] ?? null;
            if ($code !== null) {
                return $code;
            }
        }

        $digits = preg_replace('/\D/', '', $id) ?? '';
        if (strlen($digits) >= 26 && preg_match('/^\d{2}(\d{4})/', $digits, $m)) {
            return self::bankDirectory()[$m[1]]['code'] ?? null;
        }

        return null;
    }

    public static function bankNameForCode(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        if ($code === 'other') {
            return 'Inny bank';
        }
        foreach (self::bankDirectory() as $entry) {
            if ($entry['code'] === $code) {
                return $entry['name'];
            }
        }

        return $code;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(BankStatementImport::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }

    public function bankLabel(): ?string
    {
        return self::bankNameForCode($this->bank_code);
    }

    /**
     * Kod z rachunku, a gdy pusty — z polskiego IBAN-u (także z ukośnikiem z MT940, np. /PL63…).
     */
    public function resolvedBankCode(): ?string
    {
        if (filled($this->bank_code) && $this->bank_code !== 'other') {
            return $this->bank_code;
        }

        return self::guessBankCodeFromIban($this->iban ?: $this->account_identification);
    }

    public function resolvedBankLabel(): ?string
    {
        return self::bankNameForCode($this->resolvedBankCode()) ?: $this->bankLabel();
    }

    public function ibanLast4(): ?string
    {
        $iban = self::normalizeAccountId((string) ($this->iban ?: $this->account_identification));
        if ($iban === '' || mb_strlen($iban) < 4) {
            return null;
        }

        return mb_substr($iban, -4);
    }

    /**
     * Skrót rachunku: „Paribas EUR …2874”.
     */
    public function shortLabel(): string
    {
        $parts = array_filter([
            $this->bankLabel(),
            $this->currency ?: null,
            $this->ibanLast4() ? ('…'.$this->ibanLast4()) : null,
        ]);

        if ($parts === []) {
            return $this->name ?: ('Konto #'.$this->id);
        }

        return implode(' ', $parts);
    }

    /**
     * Etykieta w selectach / filtrach.
     */
    public function filterLabel(): string
    {
        $base = $this->name ?: $this->shortLabel();
        $iban = $this->iban ?: $this->account_identification;
        if ($iban && ! str_contains($base, (string) $iban) && ! str_contains($base, '…')) {
            return $base.' · …'.($this->ibanLast4() ?? '');
        }

        return $base;
    }

    public function ensureBankCodeFromIban(): void
    {
        if (filled($this->bank_code)) {
            return;
        }
        $guessed = self::guessBankCodeFromIban($this->iban ?: $this->account_identification);
        if ($guessed !== null) {
            $this->bank_code = $guessed;
        }
    }
}
