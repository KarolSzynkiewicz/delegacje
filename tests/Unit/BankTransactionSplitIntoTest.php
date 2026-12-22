<?php

namespace Tests\Unit;

use App\Models\BankTransaction;
use Carbon\Carbon;
use Tests\TestCase;

class BankTransactionSplitIntoTest extends TestCase
{
    public function test_declared_parts_distribute_amount_and_consecutive_months(): void
    {
        $tx = new class extends BankTransaction
        {
            public array $captured = [];

            public function isSplit(): bool
            {
                return false;
            }

            public function replaceSplits(array $lines): void
            {
                $this->captured = $lines;
            }
        };

        $tx->forceFill([
            'amount' => '1200.00',
            'period_year' => 2026,
            'period_month' => 11,
            'value_date' => '2026-11-10',
            'category' => 'project.material',
            'concernable_type' => null,
            'concernable_id' => null,
        ]);
        $tx->splitInto(12);

        $this->assertCount(12, $tx->captured);
        $this->assertSame('100.00', $tx->captured[0]['amount']);
        $this->assertSame('100.00', $tx->captured[11]['amount']);
        $this->assertSame('project.material', $tx->captured[0]['category']);
        $this->assertArrayNotHasKey('category', $tx->captured[1]);
        $this->assertSame('2026-11', $tx->captured[0]['period']);
        $this->assertSame('2027-10', $tx->captured[11]['period']);
    }

    public function test_same_period_keeps_every_part_in_context_month(): void
    {
        $tx = new class extends BankTransaction
        {
            public array $captured = [];

            public function isSplit(): bool
            {
                return false;
            }

            public function replaceSplits(array $lines): void
            {
                $this->captured = $lines;
            }
        };

        $tx->forceFill([
            'amount' => '900.00',
            'period_year' => 2026,
            'period_month' => 11,
            'value_date' => '2026-11-10',
        ]);
        $tx->splitInto(3, spreadPeriods: false);

        $this->assertSame(['2026-11', '2026-11', '2026-11'], array_column($tx->captured, 'period'));
        $this->assertSame(['300.00', '300.00', '300.00'], array_column($tx->captured, 'amount'));
    }

    public function test_cascade_can_start_from_a_chosen_month(): void
    {
        $tx = new class extends BankTransaction
        {
            public array $captured = [];

            public function isSplit(): bool
            {
                return false;
            }

            public function replaceSplits(array $lines): void
            {
                $this->captured = $lines;
            }
        };

        $tx->forceFill([
            'amount' => '400.00',
            'period_year' => 2026,
            'period_month' => 11,
            'value_date' => '2026-11-10',
        ]);
        $tx->splitInto(4, spreadPeriods: true, startPeriod: '2027-01');

        $this->assertSame(['2027-01', '2027-02', '2027-03', '2027-04'], array_column($tx->captured, 'period'));
    }

    public function test_odd_cents_land_on_the_last_part(): void
    {
        $tx = new class extends BankTransaction
        {
            public array $captured = [];

            public function isSplit(): bool
            {
                return false;
            }

            public function replaceSplits(array $lines): void
            {
                $this->captured = $lines;
            }
        };

        $tx->forceFill([
            'amount' => '100.00',
            'period_year' => 2026,
            'period_month' => 1,
            'value_date' => Carbon::parse('2026-01-15'),
        ]);
        $tx->splitInto(3);

        $this->assertSame(['33.33', '33.33', '33.34'], array_column($tx->captured, 'amount'));
        $this->assertSame(['2026-01', '2026-02', '2026-03'], array_column($tx->captured, 'period'));
    }
}
