<?php

namespace App\Services\Bank;

use InvalidArgumentException;
use Smalot\PdfParser\Parser as SmalotParser;

/**
 * Wyciąga tekst z PDF wyciągu (smalot/pdfparser).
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
            $pdf = ($this->parser ?? new SmalotParser)->parseContent($binary);
            // Strona po stronie — pełniejszy tekst niż pojedyncze getText() przy wielostronicowych wyciągach.
            $chunks = [];
            foreach ($pdf->getPages() as $page) {
                $chunks[] = $page->getText();
            }
            $text = $chunks !== [] ? implode("\n", $chunks) : $pdf->getText();
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'secured') !== false || stripos($msg, 'encrypted') !== false) {
                throw new InvalidArgumentException(
                    'Ten PDF jest zaszyfrowany (np. Société Générale). Wgraj CSV z tego banku albo odblokowany PDF.'
                );
            }
            throw new InvalidArgumentException('Nie udało się odczytać PDF: '.$msg, 0, $e);
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = trim($text);
        if ($text === '') {
            throw new InvalidArgumentException('PDF nie zawiera tekstu do odczytu (możliwy skan — wtedy potrzebny OCR).');
        }

        return $text;
    }

    public function isPdf(string $content): bool
    {
        return str_starts_with(ltrim($content), '%PDF');
    }
}
