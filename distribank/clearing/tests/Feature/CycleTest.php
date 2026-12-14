<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Position;
use App\Models\SettlementCycle;
use App\Services\CycleClosingService;
use App\Services\CycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** RF-06.7: el cierre deja posiciones netas en 0.00 y las órdenes posteriores van a un ciclo abierto. */
class CycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_close_cycle_zero_sum_and_next_orders_use_an_open_cycle(): void
    {
        foreach (['0001', '0002'] as $c) {
            Participant::query()->create(['code' => $c, 'name' => "B$c", 'base_url' => 'http://x.test', 'secret' => str_repeat('s', 40), 'status' => Participant::ACTIVO]);
        }
        $cycles = app(CycleService::class);
        $first = $cycles->current();
        $ids = Participant::query()->orderBy('id')->pluck('id');
        Position::query()->where('cycle_id', $first->id)->where('participant_id', $ids[0])->update(['total_debits' => '200.00']);
        Position::query()->where('cycle_id', $first->id)->where('participant_id', $ids[1])->update(['total_credits' => '200.00']);

        $result = app(CycleClosingService::class)->close();

        $this->assertTrue($result['closed']);
        $this->assertSame('0.00', $result['sum']);
        $this->assertSame(SettlementCycle::CERRADO, $first->fresh()->status);
        $this->assertNotSame($first->id, $cycles->current()->id);
        $this->assertSame(SettlementCycle::ABIERTO, $cycles->current()->status);
    }
}
