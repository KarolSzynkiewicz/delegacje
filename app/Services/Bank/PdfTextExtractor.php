<?php

namespace App\Services\Bank;

use InvalidArgumentException;
use Smalot\PdfParser\Parser as SmalotParser;
use Symfony\Component\Process\Process;

/**
 * Wyciąga tekst z PDF wyciągu.
 * Smalot najpierw; przy błędach (np. uszkodzone xref / szyfrowanie) — Ghostscript.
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

        $lastError = null;

        try {
            $text = $this->extractWithSmalot($binary);
            if ($text !== '') {
                return $text;
            }
        } catch (\Throwable $e) {
            $lastError = $e;
        }

        if ($this->ghostscriptAvailable()) {
            // rewrite+smalot: zaszyfrowane SG; txtwrite: uszkodzone xref / zła kodowanie (BNP).
            $rewrittenText = null;
            $rewritten = $this->rewriteWithGhostscript($binary);
            if ($rewritten !== null) {
                try {
                    $text = $this->extractWithSmalot($rewritten);
                    if ($text !== '') {
                        $rewrittenText = $this->fixEncoding($text);
                        if (! $this->looksCorrupted($rewrittenText)) {
                            return $rewrittenText;
                        }
                    }
                } catch (\Throwable $e) {
                    $lastError = $e;
                }
            }

            $fromGs = $this->extractWithGhostscriptTxt($binary);
            if ($fromGs !== null && trim($fromGs) !== '') {
                return $this->normalizeWhitespace($fromGs);
            }

            if ($rewrittenText !== null && $rewrittenText !== '') {
                return $rewrittenText;
            }
        }

        if ($lastError !== null) {
            throw $this->wrapParseError($lastError);
        }

        throw new InvalidArgumentException('PDF nie zawiera tekstu do odczytu (możliwy skan — wtedy potrzebny OCR).');
    }

    public function isPdf(string $content): bool
    {
        return str_starts_with(ltrim($content), '%PDF');
    }

    private function extractWithSmalot(string $binary): string
    {
        $pdf = ($this->parser ?? new SmalotParser)->parseContent($binary);
        $chunks = [];
        foreach ($pdf->getPages() as $page) {
            $chunks[] = $page->getText();
        }
        $text = $chunks !== [] ? implode("\n", $chunks) : $pdf->getText();

        return $this->normalizeWhitespace($text);
    }

    private function rewriteWithGhostscript(string $binary): ?string
    {
        $in = tempnam(sys_get_temp_dir(), 'pdfin');
        $out = tempnam(sys_get_temp_dir(), 'pdfout');
        if ($in === false || $out === false) {
            return null;
        }

        try {
            file_put_contents($in, $binary);
            @unlink($out);

            $process = new Process([
                'gs', '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER',
                '-sDEVICE=pdfwrite',
                '-sOutputFile='.$out,
                $in,
            ]);
            $process->setTimeout(90);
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

    private function extractWithGhostscriptTxt(string $binary): ?string
    {
        $in = tempnam(sys_get_temp_dir(), 'pdfin');
        $out = tempnam(sys_get_temp_dir(), 'pdftxt');
        if ($in === false || $out === false) {
            return null;
        }

        try {
            file_put_contents($in, $binary);
            @unlink($out);

            $process = new Process([
                'gs', '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER',
                '-sDEVICE=txtwrite',
                '-sOutputFile='.$out,
                $in,
            ]);
            $process->setTimeout(90);
            $process->run();

            // txtwrite potrafi zwrócić kod != 0 przy ostrzeżeniu, a plik i tak jest OK.
            if (! is_readable($out) || filesize($out) < 20) {
                return null;
            }

            $text = file_get_contents($out);

            return is_string($text) ? $text : null;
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

    private function normalizeWhitespace(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace("\u{00A0}", ' ', $text);

        return trim($text);
    }

    private function fixEncoding(string $text): string
    {
        if (mb_check_encoding($text, 'UTF-8') && preg_match('/[ąćęłńóśźżĄĆĘŁŃÓŚŹŻ]/u', $text)) {
            return $text;
        }

        foreach (['Windows-1250', 'CP1250', 'ISO-8859-2', 'Windows-1252'] as $from) {
            $converted = @iconv($from, 'UTF-8//IGNORE', $text);
            if (is_string($converted) && $converted !== '' && preg_match('/[ąćęłńóśźżĄĆĘŁŃÓŚŹŻ]/u', $converted)) {
                return $converted;
            }
        }

        return $text;
    }

    /**
     * Heurystyka: CP1250 odczytany jako Latin-1 (Wyciąg → Wyci¹g) albo sklejone słowa z txtwrite.
     */
    private function looksCorrupted(string $text): bool
    {
        if (preg_match('/Wyci¹g|ksiêgowe|zamkniêcia|Obci¹¿enia|Szczegó³y/u', $text)) {
            return true;
        }

        if (preg_match('/RELEVÉDECOMPTE|SOLDEPRÉCÉDENT|Naturedel/u', $text)) {
            return true;
        }

        return false;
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
