<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Oryginalny XML faktury z KSeF — osobna tabela, żeby listy faktur nie ciągnęły treści.
 */
class KsefInvoiceXml extends Model
{
    protected $primaryKey = 'ksef_invoice_id';

    public $incrementing = false;

    protected $fillable = ['ksef_invoice_id', 'content', 'sha256'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(KsefInvoice::class, 'ksef_invoice_id');
    }
}
