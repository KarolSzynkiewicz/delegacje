<?php

namespace App\Enums;

enum OfficeLeaveApproverRole: string
{
    case Manager = 'manager';
    case Upline = 'upline';
    case Ceo = 'ceo';
    case DepartmentHead = 'department_head';

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Bezpośredni przełożony',
            self::Upline => 'Kierownicy w górę hierarchii',
            self::Ceo => 'CEO',
            self::DepartmentHead => 'Kierownik działu',
        };
    }

    public function subtitle(): string
    {
        return match ($this) {
            self::Manager => 'z hierarchii działu',
            self::Upline => 'kolejni kierownicy',
            self::Ceo => 'stanowisko',
            self::DepartmentHead => 'wybrany dział',
        };
    }

    public function code(): string
    {
        return match ($this) {
            self::Manager => 'BP',
            self::Upline => 'KH',
            self::Ceo => 'CEO',
            self::DepartmentHead => 'KD',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Manager => 'violet',
            self::Upline => 'blue',
            self::Ceo => 'gold',
            self::DepartmentHead => 'blue',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Ceo => 'Stanowiska',
            default => 'Role względne',
        };
    }

    /**
     * Role dostępne w konfiguracji polityki. Upline zostaje w enumie
     * tylko po to, by stare karty zatwierdzenia nadal miały etykietę.
     *
     * @return list<self>
     */
    public static function selectable(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $case) => $case !== self::Upline
        ));
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::selectable() as $case) {
            $out[$case->value] = $case->label();
        }

        return $out;
    }

    /**
     * @return list<array{group: string, roles: list<self>}>
     */
    public static function grouped(): array
    {
        $order = ['Role względne', 'Stanowiska'];
        $groups = array_fill_keys($order, []);
        foreach (self::selectable() as $case) {
            $groups[$case->group()][] = $case;
        }

        $out = [];
        foreach ($order as $group) {
            if ($groups[$group] !== []) {
                $out[] = ['group' => $group, 'roles' => $groups[$group]];
            }
        }

        return $out;
    }
}
