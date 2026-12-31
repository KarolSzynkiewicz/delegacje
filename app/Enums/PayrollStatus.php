<?php

namespace App\Enums;

enum PayrollStatus: string
{
    case DRAFT = 'draft';
    case ISSUED = 'issued';
    case APPROVED = 'approved';
    case PAID = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Szkic',
            self::ISSUED => 'Wystawiony',
            self::APPROVED => 'Zatwierdzony',
            self::PAID => 'Wypłacony',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::DRAFT => 'bi-pencil',
            self::ISSUED => 'bi-file-earmark-text',
            self::APPROVED => 'bi-check-circle',
            self::PAID => 'bi-cash-coin',
        };
    }

    public function iconClass(): string
    {
        return match ($this) {
            self::DRAFT => 'text-accent',
            self::ISSUED => 'text-warning',
            self::APPROVED => 'text-info',
            self::PAID => 'text-success',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
