<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Faktury leżą na dysku private (poza public/). Stare pliki z dysku local
 * są jeszcze odczytywane, dopóki istnieją. Ścieżka z bazy nie może wyjść
 * poza dozwolony katalog ani mieć innego rozszerzenia niż PDF / obraz.
 */
final class StoredInvoice
{
    public const DISK = 'private';

    public const LEGACY_DISK = 'local';

    public const BANK_PREFIX = 'bank-invoices/';

    public const COST_PREFIX = 'cost-invoices/';

    /** @var array<string, string> */
    private const TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /**
     * @param  list<string>  $prefixes
     */
    public static function download(string $path, string $filename, array $prefixes): StreamedResponse
    {
        return self::send($path, $filename, $prefixes, true);
    }

    /**
     * @param  list<string>  $prefixes
     */
    public static function inline(string $path, string $filename, array $prefixes): StreamedResponse
    {
        return self::send($path, $filename, $prefixes, false);
    }

    public static function delete(?string $path): void
    {
        if (! self::isSafePath($path, [self::BANK_PREFIX, self::COST_PREFIX])) {
            return;
        }

        Storage::disk(self::DISK)->delete($path);
        Storage::disk(self::LEGACY_DISK)->delete($path);
    }

    /**
     * @param  list<string>  $prefixes
     */
    public static function isSafePath(?string $path, array $prefixes): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        $path = str_replace('\\', '/', $path);
        if (str_contains($path, "\0") || str_contains($path, '..') || str_starts_with($path, '/')) {
            return false;
        }

        $allowed = false;
        foreach ($prefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $allowed = true;
                break;
            }
        }
        if (! $allowed || ! preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]*$#', $path)) {
            return false;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return isset(self::TYPES[$extension]);
    }

    /**
     * @param  list<string>  $prefixes
     */
    private static function send(string $path, string $filename, array $prefixes, bool $attachment): StreamedResponse
    {
        abort_unless(self::isSafePath($path, $prefixes), 404);

        $disk = null;
        foreach ([self::DISK, self::LEGACY_DISK] as $name) {
            $candidate = Storage::disk($name);
            if ($candidate->exists($path)) {
                $disk = $candidate;
                break;
            }
        }
        abort_unless($disk !== null, 404);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $downloadName = self::safeFilename($filename, $extension);
        $response = $attachment
            ? $disk->download($path, $downloadName)
            : $disk->response($path, $downloadName);

        $response->headers->set('Content-Type', self::TYPES[$extension]);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'");
        $response->headers->set('Cache-Control', 'private');

        return $response;
    }

    private static function safeFilename(string $name, string $extension): string
    {
        $name = str_replace(["\0", "\r", "\n", '"', '/', '\\'], '', $name);
        $name = trim($name);
        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'faktura.'.$extension;
        }

        return mb_substr($name, 0, 180);
    }
}
