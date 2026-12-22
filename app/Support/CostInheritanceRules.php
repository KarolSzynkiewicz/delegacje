<?php

namespace App\Support;

use App\Enums\ServiceActionType;
use App\Models\CostEntry;
use App\Models\FixedCostTemplate;
use App\Models\ProjectVariableCost;
use App\Models\TransportCost;

/**
 * Silnik zależności: z jakiego źródła kosztu wynika jaka kategoria i czego koszt dotyczy.
 * Reguły liczone tymi samymi funkcjami CostTaxonomy, którymi zapisuje się CostEntry.
 */
final class CostInheritanceRules
{
    /**
     * @return list<array{source: string, source_label: string, icon: string, concernable: ?string, rules: list<array{when: string, leaf: string}>}>
     */
    public static function all(): array
    {
        return [
            [
                'source' => CostEntry::SOURCE_PAYROLL,
                'source_label' => 'Lista płac',
                'icon' => 'bi-person-badge',
                'concernable' => 'Pracownik, wypłata, jeden projekt z okresu',
                'rules' => [['when' => 'Każda wypłata', 'leaf' => 'labor.payroll']],
            ],
            [
                'source' => CostEntry::SOURCE_ADVANCE,
                'source_label' => 'Zaliczka',
                'icon' => 'bi-cash-coin',
                'concernable' => 'Pracownik, zaliczka, wypłata',
                'rules' => [['when' => 'Każda zaliczka', 'leaf' => 'labor.advance']],
            ],
            [
                'source' => CostEntry::SOURCE_TRANSPORT,
                'source_label' => 'Koszt transportu',
                'icon' => 'bi-fuel-pump',
                'concernable' => 'Uczestnicy, pojazd, wyjazd/zjazd, bilet',
                'rules' => collect(TransportCost::costTypeLabels())
                    ->map(fn (string $label, string $type) => ['when' => $label, 'leaf' => CostTaxonomy::fromTransportCostType($type)])
                    ->values()->all(),
            ],
            [
                'source' => CostEntry::SOURCE_REPAIR,
                'source_label' => 'Serwis pojazdu',
                'icon' => 'bi-wrench-adjustable',
                'concernable' => 'Pojazd i projekt',
                'rules' => collect(ServiceActionType::cases())
                    ->map(fn (ServiceActionType $type) => ['when' => $type->label(), 'leaf' => CostTaxonomy::fromRepairAction($type)])
                    ->values()->all(),
            ],
            [
                'source' => CostEntry::SOURCE_PROJECT,
                'source_label' => 'Koszt projektowy',
                'icon' => 'bi-kanban',
                'concernable' => 'Projekt',
                'rules' => collect(ProjectVariableCost::categoryOptions())
                    ->map(fn (string $label, string $category) => ['when' => $label, 'leaf' => CostTaxonomy::fromProjectCategory($category)])
                    ->values()->all(),
            ],
            [
                'source' => CostEntry::SOURCE_FIXED,
                'source_label' => 'Koszt stały firmy',
                'icon' => 'bi-building',
                'concernable' => 'Cała firma',
                'rules' => collect(FixedCostTemplate::categoryOptions())
                    ->map(fn (string $label, string $category) => ['when' => $label, 'leaf' => CostTaxonomy::fromFixedCategory($category)])
                    ->values()->all(),
            ],
            [
                'source' => CostEntry::SOURCE_LEASE,
                'source_label' => 'Najem mieszkania',
                'icon' => 'bi-house',
                'concernable' => 'Mieszkanie',
                'rules' => [['when' => 'Najem z czynszem', 'leaf' => 'rent.housing']],
            ],
            [
                'source' => '',
                'source_label' => 'Koszt dodany ręcznie',
                'icon' => 'bi-pencil-square',
                'concernable' => 'Wskazane na koszcie',
                'rules' => [['when' => 'Kategoria wpisana na koszcie', 'leaf' => '']],
            ],
        ];
    }

    /**
     * Reguła, która dała kosztowi jego kategorię.
     *
     * @return array{source_label: string, icon: string, when: string}
     */
    public static function ruleFor(CostEntry $entry): array
    {
        foreach (self::all() as $group) {
            if ($group['source'] !== (string) $entry->source_type) {
                continue;
            }
            $rule = collect($group['rules'])->firstWhere('leaf', $entry->category) ?? $group['rules'][0];

            return ['source_label' => $group['source_label'], 'icon' => $group['icon'], 'when' => $rule['when']];
        }

        return ['source_label' => 'Koszt dodany ręcznie', 'icon' => 'bi-pencil-square', 'when' => 'Kategoria wpisana na koszcie'];
    }
}
