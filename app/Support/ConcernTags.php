<?php

namespace App\Support;

use App\Models\Accommodation;
use App\Models\Advance;
use App\Models\CostEntry;
use App\Models\Employee;
use App\Models\LogisticsEvent;
use App\Models\Payroll;
use App\Models\Project;
use App\Models\Transport;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Etykiety, linki i lista obiektów dla tagów „Dotyczy”.
 */
class ConcernTags
{
    /**
     * @return array<string, string>
     */
    public static function typeOptions(): array
    {
        return CostEntry::concernableTypeOptions();
    }

    /**
     * @return class-string<Model>
     */
    public static function modelClass(string $type): string
    {
        return match ($type) {
            'project' => Project::class,
            'employee' => Employee::class,
            'vehicle' => Vehicle::class,
            'accommodation' => Accommodation::class,
            'logistics_event' => LogisticsEvent::class,
            'transport' => Transport::class,
            'payroll' => Payroll::class,
            'advance' => Advance::class,
            default => throw new \InvalidArgumentException('Unknown concernable type'),
        };
    }

    public static function label(?Model $target): ?string
    {
        if (! $target) {
            return null;
        }

        return match (true) {
            $target instanceof Project => $target->name,
            $target instanceof Vehicle => $target->registration_number,
            $target instanceof Employee => $target->full_name,
            $target instanceof Accommodation => $target->name ?? ('Mieszkanie #'.$target->id),
            $target instanceof LogisticsEvent => $target->concernableLabel(),
            $target instanceof Transport => $target->concernableLabel(),
            $target instanceof Payroll => 'Wypłata #'.$target->id,
            $target instanceof Advance => 'Zaliczka #'.$target->id,
            default => class_basename($target).' #'.$target->getKey(),
        };
    }

    public static function url(?Model $target): ?string
    {
        if (! $target) {
            return null;
        }

        return match (true) {
            $target instanceof Project => route('projects.show', $target),
            $target instanceof Vehicle => route('vehicles.show', $target),
            $target instanceof Employee => route('employees.show', $target),
            $target instanceof Accommodation => route('accommodations.show', $target),
            $target instanceof LogisticsEvent => $target->showUrl(),
            $target instanceof Transport => $target->logisticsEvent?->showUrl(),
            $target instanceof Payroll => route('payrolls.show', $target),
            $target instanceof Advance => route('advances.show', $target),
            default => null,
        };
    }

    /**
     * @return list<array{type: ?string, id: ?int, label: string, url: ?string}>
     */
    public static function itemsFor(Model $owner): array
    {
        $items = [];

        if (method_exists($owner, 'concerns') && $owner->relationLoaded('concerns') && $owner->concerns->isNotEmpty()) {
            foreach ($owner->concerns as $concern) {
                $label = self::label($concern->concernable);
                if ($label) {
                    $items[] = [
                        'type' => $concern->concernable_type,
                        'id' => (int) $concern->concernable_id,
                        'label' => $label,
                        'url' => self::url($concern->concernable),
                    ];
                }
            }

            return $items;
        }

        if (method_exists($owner, 'concerns')) {
            $concerns = $owner->concerns()->with('concernable')->get();
            if ($concerns->isNotEmpty()) {
                foreach ($concerns as $concern) {
                    $label = self::label($concern->concernable);
                    if ($label) {
                        $items[] = [
                            'type' => $concern->concernable_type,
                            'id' => (int) $concern->concernable_id,
                            'label' => $label,
                            'url' => self::url($concern->concernable),
                        ];
                    }
                }

                return $items;
            }
        }

        $target = $owner->concernable ?? null;
        $label = self::label($target);
        if ($label) {
            $items[] = [
                'type' => $owner->concernable_type ?? null,
                'id' => $owner->concernable_id ? (int) $owner->concernable_id : null,
                'label' => $label,
                'url' => self::url($target),
            ];
        }

        return $items;
    }

    /**
     * Sekcja UI: osoby / zdarzenia / reszta obiektów.
     */
    public static function section(?string $type): string
    {
        return match ($type) {
            'employee' => 'people',
            'logistics_event', 'transport' => 'events',
            default => 'other',
        };
    }

    public static function hashtag(?string $label): ?string
    {
        $label = trim((string) $label);
        if ($label === '') {
            return null;
        }

        return str_starts_with($label, '#') ? $label : '#'.$label;
    }

    /**
     * @return Collection<int, array{id: int, label: string}>
     */
    public static function options(string $type, string $term, int $limit): Collection
    {
        $term = trim($term);

        return match ($type) {
            'project' => Project::query()
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'label' => $p->name]),
            'employee' => Employee::query()
                ->when($term !== '', function ($q) use ($term) {
                    $q->where(function ($inner) use ($term) {
                        $inner->where('first_name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ['%'.$term.'%']);
                    });
                })
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->limit($limit)
                ->get(['id', 'first_name', 'last_name'])
                ->map(fn (Employee $e) => ['id' => $e->id, 'label' => $e->full_name]),
            'vehicle' => Vehicle::query()
                ->when($term !== '', fn ($q) => $q->where('registration_number', 'like', '%'.$term.'%'))
                ->orderBy('registration_number')
                ->limit($limit)
                ->get(['id', 'registration_number'])
                ->map(fn (Vehicle $v) => ['id' => $v->id, 'label' => $v->registration_number]),
            'accommodation' => Accommodation::query()
                ->when($term !== '', fn ($q) => $q->where('name', 'like', '%'.$term.'%'))
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name'])
                ->map(fn (Accommodation $a) => ['id' => $a->id, 'label' => $a->name ?: ('Mieszkanie #'.$a->id)]),
            'logistics_event' => LogisticsEvent::query()
                ->when($term !== '', function ($q) use ($term) {
                    if (ctype_digit($term)) {
                        $q->where('id', (int) $term);
                    } else {
                        $q->where('notes', 'like', '%'.$term.'%');
                    }
                })
                ->latest('event_date')
                ->limit($limit)
                ->get(['id', 'event_date', 'type'])
                ->map(fn (LogisticsEvent $e) => [
                    'id' => $e->id,
                    'label' => 'Wyjazd #'.$e->id
                        .($e->event_date ? ' · '.$e->event_date->format('Y-m-d') : ''),
                ]),
            'transport' => Transport::query()
                ->when($term !== '', function ($q) use ($term) {
                    if (ctype_digit($term)) {
                        $q->where('id', (int) $term)->orWhere('ticket_number', 'like', '%'.$term.'%');
                    } else {
                        $q->where('ticket_number', 'like', '%'.$term.'%');
                    }
                })
                ->latest('id')
                ->limit($limit)
                ->get()
                ->map(fn (Transport $t) => ['id' => $t->id, 'label' => $t->concernableLabel()]),
            'payroll' => Payroll::query()
                ->with('employee:id,first_name,last_name')
                ->when($term !== '', function ($q) use ($term) {
                    if (ctype_digit($term)) {
                        $q->where('id', (int) $term);
                    } else {
                        $q->whereHas('employee', function ($inner) use ($term) {
                            $inner->where('first_name', 'like', '%'.$term.'%')
                                ->orWhere('last_name', 'like', '%'.$term.'%')
                                ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ['%'.$term.'%']);
                        });
                    }
                })
                ->latest('id')
                ->limit($limit)
                ->get()
                ->map(fn (Payroll $p) => [
                    'id' => $p->id,
                    'label' => 'Wypłata #'.$p->id.($p->employee?->full_name ? ' · '.$p->employee->full_name : ''),
                ]),
            'advance' => Advance::query()
                ->with('employee:id,first_name,last_name')
                ->when($term !== '', function ($q) use ($term) {
                    if (ctype_digit($term)) {
                        $q->where('id', (int) $term);
                    } else {
                        $q->whereHas('employee', function ($inner) use ($term) {
                            $inner->where('first_name', 'like', '%'.$term.'%')
                                ->orWhere('last_name', 'like', '%'.$term.'%')
                                ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ['%'.$term.'%']);
                        });
                    }
                })
                ->latest('id')
                ->limit($limit)
                ->get()
                ->map(fn (Advance $a) => [
                    'id' => $a->id,
                    'label' => 'Zaliczka #'.$a->id.($a->employee?->full_name ? ' · '.$a->employee->full_name : ''),
                ]),
            default => collect(),
        };
    }
}
