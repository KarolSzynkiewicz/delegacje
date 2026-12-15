<?php

namespace Tests\Unit;

use App\Enums\LogisticsEventType;
use App\Models\CostEntry;
use App\Models\LogisticsEvent;
use Tests\TestCase;

class LogisticsEventConcernableTest extends TestCase
{
    public function test_departure_has_show_url_and_label_like_other_concernables(): void
    {
        $event = (new LogisticsEvent)->forceFill([
            'id' => 467,
            'type' => LogisticsEventType::DEPARTURE,
            'event_date' => '2026-11-21',
        ]);

        $this->assertSame('Wyjazd #467 · 2026-11-21', $event->concernableLabel());
        $this->assertSame(route('departures.show', $event), $event->showUrl());

        $entry = new CostEntry;
        $entry->setRelation('concernable', $event);

        $this->assertSame($event->concernableLabel(), $entry->concernableLabel());
        $this->assertSame($event->showUrl(), $entry->concernableUrl());
    }

    public function test_return_and_transfer_point_to_their_show_pages(): void
    {
        $return = (new LogisticsEvent)->forceFill([
            'id' => 10,
            'type' => LogisticsEventType::RETURN,
            'event_date' => '2026-11-22',
        ]);
        $this->assertSame('Zjazd #10 · 2026-11-22', $return->concernableLabel());
        $this->assertSame(route('return-trips.show', $return), $return->showUrl());

        $transfer = (new LogisticsEvent)->forceFill([
            'id' => 11,
            'type' => LogisticsEventType::TRANSFER,
            'event_date' => '2026-11-23',
        ]);
        $this->assertSame('Transfer #11 · 2026-11-23', $transfer->concernableLabel());
        $this->assertSame(route('transfers.show', $transfer), $transfer->showUrl());
    }
}
