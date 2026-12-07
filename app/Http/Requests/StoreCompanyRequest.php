<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'nip' => ['required', 'string', 'digits:10', 'unique:companies,nip'],
            'regon' => ['nullable', 'string', 'regex:/^(\d{9}|\d{14})$/'],
            'krs' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'country' => [
                'nullable',
                'string',
                Rule::in(array_column(\App\Enums\EuropeanCountry::cases(), 'value')),
            ],
            'requires_ksef' => ['sometimes', 'boolean'],
            'founded_at' => ['nullable', 'date'],
            'active_from' => ['nullable', 'date'],
            'active_until' => ['nullable', 'date', 'after_or_equal:active_from'],
            'president_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nazwa spółki jest wymagana.',
            'nip.required' => 'NIP jest wymagany.',
            'nip.digits' => 'NIP musi składać się z 10 cyfr.',
            'nip.unique' => 'Spółka z tym NIP-em już istnieje.',
            'regon.regex' => 'REGON musi składać się z 9 lub 14 cyfr.',
            'email.email' => 'Podaj poprawny adres e-mail.',
            'active_until.after_or_equal' => 'Data końca aktywności nie może być wcześniejsza niż początek.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'requires_ksef' => $this->boolean('requires_ksef'),
        ];
        if (! $this->filled('active_from')) {
            $merge['active_from'] = $this->input('founded_at') ?: now()->toDateString();
        }
        $this->merge($merge);
    }
}
