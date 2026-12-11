<?php

namespace App\Services\Bank;

use InvalidArgumentException;
use Smalot\PdfParser\Parser as SmalotParser;
use Symfony\Component\Process\Process;

/**
 * Wyciąga tekst z PDF wyciągu (smalot/pdfparser).
 * Zaszyfrowane PDF (np. Société Générale) odblokowuje Ghostscriptem, gdy jest dostępny.
 */
class PdfTextExtractor
{
    public function __construct(
        private readonly ?SmalotParser $parser = null,
    ) {}

    public function extract(string $binary): string
    {
        if ($binary === '' || ! str_starts_with(ltrim($binary), '%PDF')) {
            throw new InvalidArgumentException('Plik nie wygląda na PDF.');
        }

        try {
            return $this->extractFromBinary($binary);
        } catch (\Throwable $e) {
            if (! $this->looksEncrypted($binary, $e)) {
                throw $this->wrapParseError($e);
            }

            $unlocked = $this->unlockWithGhostscript($binary);
            if ($unlocked === null) {
                throw new InvalidArgumentException(
                    'Ten PDF jest zaszyfrowany. Zainstaluj Ghostscript (gs) na serwerze albo wgraj CSV / odblokowany PDF.'
                );
            }

            try {
                return $this->extractFromBinary($unlocked);
            } catch (\Throwable $inner) {
                throw $this->wrapParseError($inner);
            }
        }
    }

    public function isPdf(string $content): bool
    {
        return str_starts_with(ltrim($content), '%PDF');
    }

    private function extractFromBinary(string $binary): string
    {
        $pdf = ($this->parser ?? new SmalotParser)->parseContent($binary);
        $chunks = [];
        foreach ($pdf->getPages() as $page) {
            $chunks[] = $page->getText();
        }
        $text = $chunks !== [] ? implode("\n", $chunks) : $pdf->getText();
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = trim($text);
        if ($text === '') {
            throw new InvalidArgumentException('PDF nie zawiera tekstu do odczytu (możliwy skan — wtedy potrzebny OCR).');
        }

        return $text;
    }

    private function looksEncrypted(string $binary, \Throwable $e): bool
    {
        $msg = $e->getMessage();
        if (stripos($msg, 'secured') !== false || stripos($msg, 'encrypted') !== false) {
            return true;
        }

        return (bool) preg_match('/\/Encrypt\b/', $binary);
    }

    private function unlockWithGhostscript(string $binary): ?string
    {
        if (! $this->ghostscriptAvailable()) {
            return null;
        }

        $in = tempnam(sys_get_temp_dir(), 'pdfenc');
        $out = tempnam(sys_get_temp_dir(), 'pdfdec');
        if ($in === false || $out === false) {
            return null;
        }

        try {
            file_put_contents($in, $binary);
            @unlink($out);

            $process = new Process([
                'gs',
                '-q',
                '-dNOPAUSE',
                '-dBATCH',
                '-dSAFER',
                '-sDEVICE=pdfwrite',
                '-sOutputFile='.$out,
                $in,
            ]);
            $process->setTimeout(60);
            $process->run();

            if (! $process->isSuccessful() || ! is_readable($out) || filesize($out) < 100) {
                return null;
            }

            $unlocked = file_get_contents($out);

            return is_string($unlocked) && str_starts_with(ltrim($unlocked), '%PDF') ? $unlocked : null;
        } catch (\Throwable) {
            return null;
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    private function ghostscriptAvailable(): bool
    {
        static $available = null;
        if ($available !== null) {
            return $available;
        }

        $process = Process::fromShellCommandline('command -v gs');
        $process->run();
        $available = $process->isSuccessful() && trim($process->getOutput()) !== '';

        return $available;
    }

    private function wrapParseError(\Throwable $e): InvalidArgumentException
    {
        $msg = $e->getMessage();
        if (stripos($msg, 'secured') !== false || stripos($msg, 'encrypted') !== false) {
            return new InvalidArgumentException(
                'Ten PDF jest zaszyfrowany (np. Société Générale). Wgraj CSV z tego banku albo odblokowany PDF.',
                0,
                $e
            );
        }

        return new InvalidArgumentException('Nie udało się odczytać PDF: '.$msg, 0, $e);
    }
}
