<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Models\BankStatementImport;
use Tests\TestCase;

class BankSourceMarkTest extends TestCase
{
    public function test_mt940_keeps_its_kind_and_takes_the_bank_from_the_account(): void
    {
        $import = new BankStatementImport([
            'format' => BankStatementImport::FORMAT_MT940,
            'original_filename' => 'wyciag.sta',
        ]);

        $this->assertSame('MT940', $import->fileKindLabel());
        $this->assertNull($import->sourceBankCode());

        $html = view('livewire.partials.bank-source-cell', [
            'transaction' => (object) [
                'import' => $import,
                'bankAccount' => new BankAccount(['bank_code' => 'mbank']),
            ],
        ])->render();

        $this->assertStringContainsString("data-tip=\"mBank · MT940\nwyciag.sta\"", $html);
        $this->assertStringContainsString('/images/banks/mbank.png', $html);
        $this->assertStringNotContainsString(' title=', $html);
    }

    public function test_every_named_bank_has_a_local_icon_and_an_accessible_name(): void
    {
        foreach (BankAccount::bankCodeOptions() as $code => $label) {
            if ($code === 'other') {
                continue;
            }

            $path = "images/banks/{$code}.png";
            $this->assertFileExists(public_path($path));
            $html = view('components.bank-mark', compact('code'))->render();
            $this->assertStringContainsString('src="'.asset($path).'"', $html);
            $this->assertStringContainsString('alt="'.e($label).'"', $html);
        }
    }

    public function test_unknown_bank_codes_use_a_generic_bank_icon(): void
    {
        foreach (['other', 'unknown', null] as $code) {
            $html = view('components.bank-mark', compact('code'))->render();
            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringContainsString('bi-bank', $html);
            $this->assertStringContainsString('bank-mark--other', $html);
            $this->assertStringNotContainsString('Inny bank</span>', $html);
        }

        $cell = view('livewire.partials.bank-source-cell', [
            'transaction' => (object) [
                'import' => new BankStatementImport(['format' => BankStatementImport::FORMAT_MT940]),
                'bankAccount' => new BankAccount(['bank_code' => 'other']),
            ],
        ])->render();
        $this->assertStringContainsString('bi-bank', $cell);
        $this->assertStringNotContainsString('Inny bank</span>', $cell);
    }

    public function test_polish_iban_with_mt940_slash_resolves_to_the_bank(): void
    {
        $this->assertSame('mbank', BankAccount::guessBankCodeFromIban('/PL63114010100000123456789012'));
        $this->assertSame('mbank', BankAccount::guessBankCodeFromIban('63114010100000123456789012'));

        $account = new BankAccount([
            'iban' => null,
            'account_identification' => '/PL63114010100000123456789012',
            'bank_code' => null,
        ]);

        $this->assertSame('mbank', $account->resolvedBankCode());
        $this->assertSame('mBank', $account->resolvedBankLabel());
    }

    public function test_pdf_format_carries_the_bank_code(): void
    {
        $import = new BankStatementImport(['format' => BankStatementImport::FORMAT_MBANK_PDF]);

        $this->assertSame('PDF', $import->fileKindLabel());
        $this->assertSame('mbank', $import->sourceBankCode());
        $this->assertSame('mBank', $import->sourceBankName());
    }
}
