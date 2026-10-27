<?php

namespace Tests\Feature\Questionnaire;

use App\Models\Puskesmas;
use Carbon\Carbon;
use Database\Seeders\QuestionnaireItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionnaireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(QuestionnaireItemSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_puskesmas_can_list_56_active_items(): void
    {
        $this->actingAsPuskesmas();

        $this->getJson('/api/questionnaire/items')->assertOk()->assertJsonCount(56);
    }

    public function test_nonaktif_item_is_excluded_from_active_list(): void
    {
        $this->actingAsPuskesmas();

        $nonaktif = \App\Models\QuestionnaireItem::where('aktif', false)->firstOrFail();

        $response = $this->getJson('/api/questionnaire/items')->assertOk();
        $ids = collect($response->json())->pluck('id');

        $this->assertFalse($ids->contains($nonaktif->id));
    }

    public function test_current_submission_is_null_when_not_yet_filled(): void
    {
        $this->actingAsPuskesmas();

        $this->getJson('/api/questionnaire/submissions/current')
            ->assertOk()
            ->assertJsonPath('submission', null);
    }

    public function test_puskesmas_can_submit_and_read_back_answers(): void
    {
        $this->actingAsPuskesmas();

        $this->postJson('/api/questionnaire/submissions', [
            'answers' => [
                ['item_id' => 1, 'jawaban' => 'ya'],
                ['item_id' => 2, 'jawaban' => 'tidak'],
            ],
        ])->assertOk();

        $response = $this->getJson('/api/questionnaire/submissions/current')->assertOk();
        $answers = $response->json('submission.answers');

        $this->assertCount(2, $answers);
    }

    public function test_submission_is_scoped_to_own_puskesmas(): void
    {
        $puskesmasA = Puskesmas::factory()->create();
        $puskesmasB = Puskesmas::factory()->create();

        $this->actingAsPuskesmas($puskesmasA);
        $this->postJson('/api/questionnaire/submissions', [
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertOk();

        $this->actingAsPuskesmas($puskesmasB);
        $this->getJson('/api/questionnaire/submissions/current')
            ->assertOk()
            ->assertJsonPath('submission', null);
    }

    public function test_invalid_jawaban_value_is_rejected(): void
    {
        $this->actingAsPuskesmas();

        $this->postJson('/api/questionnaire/submissions', [
            'answers' => [['item_id' => 1, 'jawaban' => 'mungkin']],
        ])->assertStatus(422);
    }

    public function test_outside_emergency_window_only_current_month_is_editable(): void
    {
        Carbon::setTestNow('2026-05-15');
        $this->actingAsPuskesmas();

        $this->postJson('/api/questionnaire/submissions', [
            'periode_bulan' => 4,
            'periode_tahun' => 2026,
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertStatus(422);

        $this->postJson('/api/questionnaire/submissions', [
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertOk();
    }

    public function test_emergency_window_allows_filling_back_to_september(): void
    {
        Carbon::setTestNow('2026-11-10');
        $this->actingAsPuskesmas();

        $this->postJson('/api/questionnaire/submissions', [
            'periode_bulan' => 9,
            'periode_tahun' => 2026,
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertOk();

        $this->getJson('/api/questionnaire/submissions/current?periode=2026-09')
            ->assertOk()
            ->assertJsonPath('periode_bulan', 9)
            ->assertJsonCount(1, 'submission.answers');
    }

    public function test_emergency_window_rejects_periode_before_floor(): void
    {
        Carbon::setTestNow('2026-10-05');
        $this->actingAsPuskesmas();

        $this->postJson('/api/questionnaire/submissions', [
            'periode_bulan' => 8,
            'periode_tahun' => 2026,
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertStatus(422);
    }

    public function test_editable_periods_payload_reflects_emergency_window(): void
    {
        Carbon::setTestNow('2026-11-01');
        $this->actingAsPuskesmas();

        $this->getJson('/api/questionnaire/submissions/current')
            ->assertOk()
            ->assertJsonCount(3, 'editable_periods');
    }

    public function test_dinas_cannot_access_puskesmas_questionnaire_endpoints(): void
    {
        $this->actingAsDinas();

        $this->getJson('/api/questionnaire/items')->assertStatus(403);
    }

    public function test_guest_cannot_access_questionnaire_endpoints(): void
    {
        $this->getJson('/api/questionnaire/items')->assertStatus(401);
    }
}
