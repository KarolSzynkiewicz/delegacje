<?php

namespace Tests\Unit;

use App\Services\Bank\Mt940Importer;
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
        $this->assertTrue($rows[0]['title_truncated']);
        $this->assertSame(255, mb_strlen($rows[0]['title']));
        $this->assertSame(300, mb_strlen($rows[0]['suggested']));
        $this->assertSame(mb_substr($long, 0, 255), $rows[0]['title']);
        $this->assertSame($long, $rows[0]['suggested']);
    }
}
