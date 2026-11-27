<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyBankController extends Controller
{
    /**
     * Stary URL /companies/{id}/bank → zarządzanie rachunkami jest na karcie spółki.
     */
    public function show(Company $company): RedirectResponse
    {
        return redirect()->route('companies.show', [
            'company' => $company,
            'tab' => 'bank',
        ]);
    }

    public function storeAccount(Request $request, Company $company): RedirectResponse
    {
        $validated = $this->validatedAccount($request, $company);

        $iban = BankAccount::normalizeAccountId($validated['iban']);
        $bankCode = $validated['bank_code'] ?: BankAccount::guessBankCodeFromIban($iban);

        $company->bankAccounts()->create([
            'name' => trim($validated['name']),
            'account_identification' => $iban,
            'iban' => $iban,
            'bic' => filled($validated['bic'] ?? null) ? strtoupper(trim($validated['bic'])) : null,
            'bank_code' => $bankCode,
            'currency' => strtoupper($validated['currency']),
            'is_active' => true,
            'notes' => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
        ]);

        return redirect()
            ->route('companies.show', [
                'company' => $company,
                'tab' => 'bank',
            ])
            ->with('success', 'Dodano rachunek bankowy.');
    }

    public function updateAccount(Request $request, Company $company, BankAccount $bankAccount): RedirectResponse
    {
        abort_unless($bankAccount->company_id === $company->id, 404);

        $validated = $this->validatedAccount($request, $company, $bankAccount);

        $iban = BankAccount::normalizeAccountId($validated['iban']);
        $bankCode = $validated['bank_code'] ?: BankAccount::guessBankCodeFromIban($iban);

        $bankAccount->update([
            'name' => trim($validated['name']),
            'account_identification' => $iban,
            'iban' => $iban,
            'bic' => filled($validated['bic'] ?? null) ? strtoupper(trim($validated['bic'])) : null,
            'bank_code' => $bankCode,
            'currency' => strtoupper($validated['currency']),
            'is_active' => (bool) ($validated['is_active'] ?? false),
            'notes' => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
        ]);

        return redirect()
            ->route('companies.show', [
                'company' => $company,
                'tab' => 'bank',
            ])
            ->with('success', 'Zapisano rachunek bankowy.');
    }

    /**
     * @return array{name: string, iban: string, currency: string, bank_code: ?string, bic: ?string, notes: ?string, is_active?: bool}
     */
    private function validatedAccount(Request $request, Company $company, ?BankAccount $existing = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'iban' => [
                'required',
                'string',
                'max:42',
                function (string $attribute, mixed $value, \Closure $fail) use ($company, $existing) {
                    $id = BankAccount::normalizeAccountId((string) $value);
                    if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $id)) {
                        $fail('Podaj prawidłowy IBAN.');

                        return;
                    }
                    $duplicate = BankAccount::query()
                        ->where('company_id', $company->id)
                        ->where('account_identification', $id)
                        ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->id))
                        ->exists();
                    if ($duplicate) {
                        $fail('Ten IBAN jest już przypisany do spółki.');
                    }
                },
            ],
            'currency' => ['required', 'string', 'size:3'],
            'bank_code' => ['nullable', 'string', 'max:32', Rule::in(array_keys(BankAccount::bankCodeOptions()))],
            'bic' => ['nullable', 'string', 'max:11'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
        ], [], [
            'name' => 'nazwa rachunku',
            'iban' => 'IBAN',
            'currency' => 'waluta',
            'bank_code' => 'bank',
            'bic' => 'BIC',
            'notes' => 'notatki',
        ]);
    }
}
