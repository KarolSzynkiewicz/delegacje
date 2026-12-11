<?php

namespace Tests\Unit;

use App\Livewire\BankStatementImportPreview;
use App\Models\BankStatementImport;
use App\Services\Bank\Mt940Importer;
use ReflectionMethod;
use Tests\TestCase;

class BankImportPreviewTitleTest extends TestCase
{
    public function test_preview_lines_truncates_titles_over_255_characters(): void
    {
        $long = str_repeat('Ż', 300);
        $mt = <<<MT
{4:
:20:REF001
:25:PL61109010140000071219812874
:28C:1/1
:60F:C261101PLN500,00
:61:2611021102DR100,00NTRFABC//XYZ
:86:{$long}
:62F:C261102PLN400,00
-}
MT;

        $rows = app(Mt940Importer::class)->previewLines($mt);

        $this->assertCount(1, $rows);
        // Opis z wyciągu zostaje w suggested — pole title nie jest seedowane.
        $this->assertSame('', $rows[0]['title']);
        $this->assertSame('', $rows[0]['original']);
        $this->assertTrue($rows[0]['title_truncated']);
        $this->assertSame(300, mb_strlen($rows[0]['suggested']));
        $this->assertSame($long, $rows[0]['suggested']);
    }

    public function test_import_summary_ignores_created_count_from_skipped_duplicate_files(): void
    {
        $skipped = new BankStatementImport([
            'created_count' => 74,
            'duplicate_count' => 0,
        ]);
        $skipped->setAttribute('skipped_duplicate_file', true);
        $skipped->setAttribute('enriched_count', 0);

        $fresh = new BankStatementImport([
            'created_count' => 47,
            'duplicate_count' => 32,
        ]);
        $fresh->setAttribute('enriched_count', 2);

        $method = new ReflectionMethod(BankStatementImportPreview::class, 'summary');
        $method->setAccessible(true);
        [$level, $message] = $method->invoke(new BankStatementImportPreview, [$skipped, $fresh], 0, 0);

        $this->assertSame('success', $level);
        $this->assertStringContainsString('nowych 47', $message);
        $this->assertStringContainsString('wzbogaconych 2', $message);
        $this->assertStringContainsString('już było 32', $message);
        $this->assertStringNotContainsString('121', $message);
        $this->assertStringNotContainsString('nowych 74', $message);
    }
}
