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
        $options['other'] = 'Inny bank';
        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    public static function normalizeAccountId(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($value)) ?? '');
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
        $id = self::normalizeAccountId((string) $iban);
        if (! preg_match('/^PL\d{2}(\d{4})/', $id, $m)) {
            return null;
        }

        return self::bankDirectory()[$m[1]]['code'] ?? null;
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
