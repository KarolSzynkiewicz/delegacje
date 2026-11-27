<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LogisticsEvent;
use App\Models\TransportCost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TransportCostTicketService
{
    /**
     * Idempotent upsert biletu: jeden wiersz na (event, employee, segment).
     *
     * @param  array{
     *     amount: float|int|string,
     *     currency?: string,
     *     cost_date: string|\DateTimeInterface,
     *     description: string,
     *     file_path?: string|null,
     *     notes?: string|null,
     *     segment_index?: int|null,
     *     created_by?: int|null,
     * }  $payload
     */
    public function upsertTicket(LogisticsEvent $event, int $employeeId, array $payload): TransportCost
    {
        $employeeId = (int) $employeeId;
        if ($employeeId <= 0) {
            throw new \InvalidArgumentException('employee_id jest wymagane dla biletu.');
        }

        $segmentIndex = (int) ($payload['segment_index'] ?? 0);
        if ($segmentIndex < 0) {
            $segmentIndex = 0;
        }

        $amount = (float) ($payload['amount'] ?? 0);
        $currency = strtoupper(trim((string) ($payload['currency'] ?? 'PLN')));
        $costDate = $payload['cost_date'] instanceof \DateTimeInterface
            ? $payload['cost_date']->format('Y-m-d')
            : (string) $payload['cost_date'];
        $description = (string) $payload['description'];
        $filePath = $payload['file_path'] ?? null;
        $notes = $payload['notes'] ?? null;
        $createdBy = $payload['created_by'] ?? auth()->id() ?? 1;

        $hasEmployeeColumn = Schema::hasColumn('transport_costs', 'employee_id');
        $hasSegmentColumn = Schema::hasColumn('transport_costs', 'segment_index');

        return DB::transaction(function () use (
            $event,
            $employeeId,
            $segmentIndex,
            $amount,
            $currency,
            $costDate,
            $description,
            $filePath,
            $notes,
            $createdBy,
            $hasEmployeeColumn,
            $hasSegmentColumn,
        ) {
            $ticket = null;

            if ($hasEmployeeColumn) {
                $ticket = TransportCost::query()
                    ->where('logistics_event_id', $event->id)
                    ->where('cost_type', 'ticket')
                    ->where('employee_id', $employeeId)
                    ->when(
                        $hasSegmentColumn,
                        fn ($q) => $q->where(function ($q2) use ($segmentIndex) {
                            $q2->where('segment_index', $segmentIndex);
                            if ($segmentIndex === 0) {
                                $q2->orWhereNull('segment_index');
                            }
                        }),
                    )
                    ->lockForUpdate()
                    ->orderBy('id')
                    ->first();
            }

            if (! $ticket) {
                $employee = Employee::query()->find($employeeId);
                $name = $employee?->full_name;
                if ($name) {
                    $ticket = TransportCost::query()
                        ->where('logistics_event_id', $event->id)
                        ->where('cost_type', 'ticket')
                        ->when(
                            $hasEmployeeColumn,
                            fn ($q) => $q->where(function ($q2) use ($employeeId) {
                                $q2->whereNull('employee_id')->orWhere('employee_id', $employeeId);
                            }),
                        )
                        ->where(function ($q) use ($name) {
                            $q->where('description', 'like', '%'.$name.'%')
                                ->orWhere('notes', 'like', '%'.$name.'%');
                        })
                        ->when(
                            $segmentIndex > 0,
                            fn ($q) => $q->where('description', 'like', '%odcinek '.($segmentIndex + 1).'%'),
                        )
                        ->lockForUpdate()
                        ->orderBy('id')
                        ->first();
                }
            }

            $attributes = [
                'amount' => $amount,
                'currency' => $currency,
                'cost_date' => $costDate,
                'description' => $description,
                'file_path' => $filePath,
                'notes' => $notes,
            ];

            if ($hasEmployeeColumn) {
                $attributes['employee_id'] = $employeeId;
            }
            if ($hasSegmentColumn) {
                $attributes['segment_index'] = $segmentIndex;
            }

            if ($ticket) {
                $ticket->update($attributes);

                return $ticket->fresh();
            }

            return TransportCost::create(array_merge($attributes, [
                'logistics_event_id' => $event->id,
                'vehicle_id' => null,
                'transport_id' => null,
                'cost_type' => 'ticket',
                'created_by' => $createdBy,
            ]));
        });
    }
}
