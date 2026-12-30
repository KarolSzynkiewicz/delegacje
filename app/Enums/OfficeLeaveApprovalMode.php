<?php

namespace App\Enums;

enum OfficeLeaveApprovalMode: string
{
    case Manager = 'manager';
    case Ceo = 'ceo';
    case Sequential = 'sequential';
    case DepartmentHead = 'department_head';

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Tylko przełożony (kierownik działu)',
            self::Ceo => 'Tylko CEO',
            self::Sequential => 'Najpierw przełożony, potem w górę hierarchii do CEO',
            self::DepartmentHead => 'Kierownik wybranego działu',
        };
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
