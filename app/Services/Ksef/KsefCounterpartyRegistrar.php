<?php

namespace App\Services\Ksef;

use App\Enums\ClientType;
use App\Enums\EuropeanCountry;
use App\Models\Client;
use App\Models\KsefInvoice;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Uzupełnia kartotekę kontrahentów (Client) na podstawie metadanych KSeF.
 *
 * Klucz to NIP (10 cyfr). Istniejącego kontrahenta nie nadpisujemy —
 * sync tylko dokłada brakujące rekordy.
 */
class KsefCounterpartyRegistrar
{
    /**
     * @param  array<int, array<string, mixed>>  $metadataRows
     */
    public function ensureFromMetadata(string $subjectRole, array $metadataRows): void
    {
        /** @var array<string, array{name: string, type: ClientType}> $pending */
        $pending = [];

        foreach ($metadataRows as $metadata) {
            [$nip, $name, $type] = $this->extract($subjectRole, $metadata);
            if ($nip === null || isset($pending[$nip])) {
                continue;
            }
            $pending[$nip] = ['name' => $name, 'type' => $type];
        }

        if ($pending === []) {
            return;
        }

        $existing = Client::query()
            ->whereIn('nip', array_keys($pending))
            ->pluck('nip')
            ->flip();

        foreach ($pending as $nip => $data) {
            if ($existing->has($nip)) {
                continue;
            }

            $this->create($nip, $data['name'], $data['type']);
        }
    }

    public function ensureFromInvoice(KsefInvoice $invoice): ?Client
    {
        $nip = $this->normalizeNip($invoice->counterpartyNip());
        if ($nip === null) {
            return null;
        }

        $existing = Client::query()->where('nip', $nip)->first();
        if ($existing) {
            return $existing;
        }

        $type = $invoice->subject_role === KsefInvoice::ROLE_BUYER
            ? ClientType::ServiceProvider
            : ClientType::Client;

        $name = trim((string) ($invoice->counterpartyName() ?: "Kontrahent {$nip}"));

        return $this->create($nip, $name, $type);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{0: ?string, 1: string, 2: ClientType}
     */
    private function extract(string $subjectRole, array $metadata): array
    {
        if ($subjectRole === KsefInvoice::ROLE_BUYER) {
            $nip = $this->normalizeNip($metadata['seller']['nip'] ?? null);
            $name = trim((string) ($metadata['seller']['name'] ?? ''));
            $type = ClientType::ServiceProvider;
        } else {
            $buyerType = $metadata['buyer']['identifier']['type'] ?? null;
            if ($buyerType !== null && strcasecmp((string) $buyerType, 'Nip') !== 0) {
                return [null, '', ClientType::Client];
            }
            $nip = $this->normalizeNip($metadata['buyer']['identifier']['value'] ?? null);
            $name = trim((string) ($metadata['buyer']['name'] ?? ''));
            $type = ClientType::Client;
        }

        if ($nip === null) {
            return [null, '', $type];
        }

        if ($name === '') {
            $name = "Kontrahent {$nip}";
        }

        return [$nip, $name, $type];
    }

    private function create(string $nip, string $name, ClientType $type): ?Client
    {
        try {
            return Client::create([
                'name' => mb_substr($name, 0, 255),
                'nip' => $nip,
                'type' => $type,
                'country' => EuropeanCountry::POLAND,
                'is_active' => true,
                'notes' => 'Dodany automatycznie z KSeF.',
            ]);
        } catch (UniqueConstraintViolationException) {
            return Client::query()->where('nip', $nip)->first();
        }
    }

    private function normalizeNip(mixed $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return strlen($digits) === 10 ? $digits : null;
    }
}
