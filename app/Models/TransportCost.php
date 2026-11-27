<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportCost extends Model
{
    use HasFactory;

    protected $fillable = [
        'logistics_event_id',
        'vehicle_id',
        'transport_id',
        'employee_id',
        'segment_index',
        'cost_type',
        'amount',
        'currency',
        'cost_date',
        'description',
        'file_path',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'cost_date' => 'date',
        'segment_index' => 'integer',
    ];

    /**
     * Etykiety typów kosztu transportu (jedno miejsce — rejestr kosztów i karty zdarzeń).
     *
     * @return array<string, string>
     */
    public static function costTypeLabels(): array
    {
        return [
            'ticket' => 'Bilet',
            'fuel' => 'Paliwo',
            'parking' => 'Parking',
            'toll' => 'Opłata drogowa',
            'other' => 'Inne',
        ];
    }

    /**
     * Get the logistics event for this cost.
     */
    public function logisticsEvent(): BelongsTo
    {
        return $this->belongsTo(LogisticsEvent::class);
    }

    /**
     * Get the vehicle for this cost (if company vehicle).
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * Get the transport for this cost (if public transport).
     */
    public function transport(): BelongsTo
    {
        return $this->belongsTo(Transport::class);
    }

    /**
     * Pracownik, którego dotyczy bilet (gdy cost_type = ticket).
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Get the user who created this cost.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withDefault([
            'name' => '—',
        ]);
    }
}
