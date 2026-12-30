<?php

namespace App\Enums;

enum OfficeLeaveType: string
{
    case Annual = 'annual';
    case OnDemand = 'on_demand';
    case Unpaid = 'unpaid';

    public function label(): string
    {
        return match ($this) {
            self::Annual => 'Wypoczynkowy',
            self::OnDemand => 'Na żądanie',
            self::Unpaid => 'Bezpłatny',
        };
    }

    public function consumesBalance(): bool
    {
        return $this !== self::Unpaid;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }
}
