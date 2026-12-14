<?php

namespace Tests\Unit;

use App\Support\StoredInvoice;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class StoredInvoiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Storage::fake('local');
    }

    public function test_download_reads_private_disk_and_strips_header_characters(): void
    {
        Storage::disk('private')->put('bank-invoices/4/fv.pdf', 'pdf');

        $response = StoredInvoice::download(
            'bank-invoices/4/fv.pdf',
            "fv.pdf\r\nX-Evil: 1",
            [StoredInvoice::BANK_PREFIX],
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringNotContainsString("\r", $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
    }

    public function test_download_falls_back_to_legacy_local_disk(): void
    {
        Storage::disk('local')->put('bank-invoices/4/old.pdf', 'pdf');

        $response = StoredInvoice::download(
            'bank-invoices/4/old.pdf',
            'old.pdf',
            [StoredInvoice::BANK_PREFIX],
        );

        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_cost_prefix_is_not_served_as_a_bank_only_file(): void
    {
        Storage::disk('private')->put('cost-invoices/fv.pdf', 'pdf');

        $this->expectException(NotFoundHttpException::class);

        StoredInvoice::download('cost-invoices/fv.pdf', 'fv.pdf', [StoredInvoice::BANK_PREFIX]);
    }

    public function test_path_escape_and_foreign_extension_are_rejected(): void
    {
        Storage::disk('private')->put('bank-invoices/1/note.html', '<html>');

        foreach (['../.env', '/etc/passwd', 'bank-invoices/1/../../.env', 'bank-invoices/1/note.html', 'invoices/fv.pdf'] as $path) {
            try {
                StoredInvoice::download($path, 'x.pdf', [StoredInvoice::BANK_PREFIX, StoredInvoice::COST_PREFIX]);
                $this->fail('Expected 404 for '.$path);
            } catch (NotFoundHttpException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_delete_removes_the_file_from_private_and_legacy_disks(): void
    {
        Storage::disk('private')->put('bank-invoices/2/a.pdf', 'pdf');
        Storage::disk('local')->put('bank-invoices/2/a.pdf', 'pdf');

        StoredInvoice::delete('bank-invoices/2/a.pdf');
        StoredInvoice::delete('../.env');

        Storage::disk('private')->assertMissing('bank-invoices/2/a.pdf');
        Storage::disk('local')->assertMissing('bank-invoices/2/a.pdf');
    }
}
