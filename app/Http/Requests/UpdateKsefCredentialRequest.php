<?php

namespace App\Http\Requests;

use App\Models\KsefCredential;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Certyfikat do KSeF: plik .p12/.pfx z hasłem albo para PEM (certyfikat + klucz).
 * Bez nowych plików można zmienić samo środowisko i sposób identyfikacji.
 */
class UpdateKsefCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'environment' => ['required', 'string', Rule::in(array_keys(KsefCredential::selectableEnvironmentOptions()))],
            'subject_identifier_type' => ['required', 'string', Rule::in(array_keys(KsefCredential::subjectIdentifierOptions()))],
            'certificate_format' => ['required', 'string', Rule::in(['p12', 'pem'])],
            'p12_file' => ['nullable', 'file', 'max:64'],
            'p12_password' => ['nullable', 'string', 'max:255'],
            'certificate_file' => ['nullable', 'file', 'max:64', 'required_with:private_key_file'],
            'private_key_file' => ['nullable', 'file', 'max:64', 'required_with:certificate_file'],
            'private_key_password' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'environment' => 'środowisko',
            'subject_identifier_type' => 'identyfikacja podmiotu',
            'p12_file' => 'plik .p12/.pfx',
            'p12_password' => 'hasło do pliku',
            'certificate_file' => 'plik certyfikatu',
            'private_key_file' => 'plik klucza prywatnego',
            'private_key_password' => 'hasło do klucza',
        ];
    }

    public function hasNewCertificate(): bool
    {
        return $this->input('certificate_format') === 'p12'
            ? $this->hasFile('p12_file')
            : $this->hasFile('certificate_file');
    }
}
