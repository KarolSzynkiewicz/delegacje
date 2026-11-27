<?php

namespace App\Http\Controllers;

use App\Models\KsefInvoice;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Faktury pobrane z KSeF — lista (Livewire), karta faktury i oryginalny XML.
 * Wszystko z lokalnej bazy: KSeF zakazuje odpytywania API na każde wyświetlenie.
 */
class KsefInvoiceController extends Controller
{
    public function index(): View
    {
        return view('ksef-invoices.index');
    }

    public function show(KsefInvoice $ksefInvoice): View
    {
        $ksefInvoice->load(['company', 'syncRun.triggeredBy', 'xml']);

        $correctedInvoice = $ksefInvoice->corrected_invoice_hash
            ? KsefInvoice::query()
                ->where('company_id', $ksefInvoice->company_id)
                ->where('environment', $ksefInvoice->environment)
                ->where('invoice_hash', $ksefInvoice->corrected_invoice_hash)
                ->first()
            : null;

        return view('ksef-invoices.show', [
            'invoice' => $ksefInvoice,
            'correctedInvoice' => $correctedInvoice,
            'xmlPreview' => $ksefInvoice->xml ? $this->prettyXml($ksefInvoice->xml->content) : null,
        ]);
    }

    public function xml(KsefInvoice $ksefInvoice): Response
    {
        $xml = $ksefInvoice->xml;
        abort_if($xml === null, 404, 'XML tej faktury nie został jeszcze pobrany z KSeF.');

        return response($xml->content, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$ksefInvoice->ksef_number.'.xml"',
        ]);
    }

    private function prettyXml(string $xml): string
    {
        $doc = new \DOMDocument;
        $doc->preserveWhiteSpace = false;
        $doc->formatOutput = true;

        return @$doc->loadXML($xml, LIBXML_NONET) ? (string) $doc->saveXML() : $xml;
    }
}
