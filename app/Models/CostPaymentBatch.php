<?php

namespace App\Models;

use App\Support\PaymentReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Paczka kosztów do jednego przelewu. Tytuł bankowy: ZX{id}. Dzieci zostają przy ZZ.
 */
class CostPaymentBatch extends Model
{
    protected $fillable = [
        'payment_code',
        'currency',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::created(function (self $batch) {
            $batch->ensurePaymentCode();
        });
    }

    public function entries(): HasMany
    {
        return $this->hasMany(CostEntry::class, 'payment_batch_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function ensurePaymentCode(): string
    {
        $expected = PaymentReference::codeForBatch((int) $this->id);
        if ($this->payment_code === $expected) {
            return $expected;
        }

        $this->forceFill(['payment_code' => $expected])->saveQuietly();

        return $expected;
    }

    public function paymentCode(): string
    {
        if (filled($this->payment_code)) {
            return (string) $this->payment_code;
        }

        return $this->id ? PaymentReference::codeForBatch((int) $this->id) : '';
    }

    public function totalAmount(): float
    {
        return round((float) $this->entries->sum(fn (CostEntry $entry) => (float) ($entry->amount() ?? 0)), 2);
    }

    /**
     * @param  Collection<int, CostEntry>  $entries
     */
    public static function assembleFrom(Collection $entries, ?User $actor = null): self
    {
        if ($entries->count() < 2) {
            throw new InvalidArgumentException('Do przelewu zbiorczego zaznacz co najmniej dwie pozycje.');
        }

        if ($entries->contains(fn (CostEntry $entry) => $entry->payment_batch_id)) {
            throw new InvalidArgumentException('Jedna z pozycji jest już w paczce ZX. Najpierw ją rozłącz.');
        }

        $currencies = $entries
            ->map(fn (CostEntry $entry) => strtoupper((string) ($entry->currency() ?: 'PLN')))
            ->unique()
            ->values();
        if ($currencies->count() > 1) {
            throw new InvalidArgumentException('Pozycje w jednym przelewie muszą być w tej samej walucie.');
        }

        return DB::transaction(function () use ($entries, $actor, $currencies) {
            $batch = self::create([
                'currency' => $currencies->first(),
                'created_by' => $actor?->id,
            ]);
            CostEntry::query()
                ->whereIn('id', $entries->pluck('id')->all())
                ->update(['payment_batch_id' => $batch->id]);

            return $batch->fresh(['entries']);
        });
    }

    public function dissolve(): void
    {
        DB::transaction(function () {
            $this->entries()->update(['payment_batch_id' => null]);
            $this->delete();
        });
    }
}
