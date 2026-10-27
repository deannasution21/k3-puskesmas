<?php

namespace Tests\Feature\Observation;

use App\Models\ObservationItem;
use Carbon\Carbon;
use Database\Seeders\ObservationItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ObservationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ObservationItemSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_puskesmas_can_list_117_items(): void
    {
        $this->actingAsPuskesmas();

        $this->getJson('/api/observation/items')->assertOk()->assertJsonCount(117);
    }

    public function test_kondisi_matching_item_scale_is_accepted(): void
    {
        $this->actingAsPuskesmas();

        $item = ObservationItem::where('skala_kondisi', 'baik_buruk')->firstOrFail();

        $this->postJson('/api/observation/submissions', [
            'tanggal_observasi' => '2026-09-15',
            'answers' => [
                ['item_id' => $item->id, 'ada' => 'ada', 'kondisi' => 'buruk', 'keterangan' => 'Perlu perbaikan'],
            ],
        ])->assertOk();
    }

    public function test_kondisi_not_matching_item_scale_is_rejected(): void
    {
        $this->actingAsPuskesmas();

        $item = ObservationItem::where('skala_kondisi', 'baik_buruk')->firstOrFail();

        $this->postJson('/api/observation/submissions', [
            'answers' => [
                ['item_id' => $item->id, 'ada' => 'ada', 'kondisi' => 'rusak_ringan'],
            ],
        ])->assertStatus(422);
    }

    public function test_three_level_scale_item_accepts_rusak_berat(): void
    {
        $this->actingAsPuskesmas();

        $item = ObservationItem::where('skala_kondisi', 'baik_rusak_ringan_rusak_berat')->firstOrFail();

        $this->postJson('/api/observation/submissions', [
            'answers' => [
                ['item_id' => $item->id, 'ada' => 'ada', 'kondisi' => 'rusak_berat'],
            ],
        ])->assertOk();
    }

    public function test_tidak_ada_without_kondisi_is_accepted(): void
    {
        $this->actingAsPuskesmas();

        $item = ObservationItem::first();

        $this->postJson('/api/observation/submissions', [
            'answers' => [
                ['item_id' => $item->id, 'ada' => 'tidak_ada'],
            ],
        ])->assertOk();
    }

    public function test_outside_emergency_window_only_current_month_is_editable(): void
    {
        Carbon::setTestNow('2026-05-15');
        $this->actingAsPuskesmas();
        $item = ObservationItem::first();

        $this->postJson('/api/observation/submissions', [
            'periode_bulan' => 4,
            'periode_tahun' => 2026,
            'answers' => [['item_id' => $item->id, 'ada' => 'ada', 'kondisi' => 'baik']],
        ])->assertStatus(422);
    }

    public function test_emergency_window_allows_filling_back_to_september(): void
    {
        Carbon::setTestNow('2026-10-20');
        $this->actingAsPuskesmas();
        $item = ObservationItem::first();

        $this->postJson('/api/observation/submissions', [
            'periode_bulan' => 9,
            'periode_tahun' => 2026,
            'answers' => [['item_id' => $item->id, 'ada' => 'ada', 'kondisi' => 'baik']],
        ])->assertOk();

        $this->getJson('/api/observation/submissions/current?periode=2026-09')
            ->assertOk()
            ->assertJsonPath('periode_bulan', 9)
            ->assertJsonCount(1, 'submission.answers');
    }

    public function test_emergency_window_rejects_periode_before_floor(): void
    {
        Carbon::setTestNow('2026-11-05');
        $this->actingAsPuskesmas();
        $item = ObservationItem::first();

        $this->postJson('/api/observation/submissions', [
            'periode_bulan' => 8,
            'periode_tahun' => 2026,
            'answers' => [['item_id' => $item->id, 'ada' => 'ada', 'kondisi' => 'baik']],
        ])->assertStatus(422);
    }
}
