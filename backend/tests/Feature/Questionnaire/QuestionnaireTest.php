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

    public function test_only_previous_month_is_editable(): void
    {
        Carbon::setTestNow('2026-05-15');
        $this->actingAsPuskesmas();

        // Bulan lalu (April) boleh diisi.
        $this->postJson('/api/questionnaire/submissions', [
            'periode_bulan' => 4,
            'periode_tahun' => 2026,
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertOk();

        // Bulan berjalan (Mei) tidak boleh diisi.
        $this->postJson('/api/questionnaire/submissions', [
            'periode_bulan' => 5,
            'periode_tahun' => 2026,
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertStatus(422);
    }

    public function test_default_target_is_previous_month(): void
    {
        Carbon::setTestNow('2026-11-10');
        $this->actingAsPuskesmas();

        // Tanpa periode eksplisit -> tersimpan ke bulan lalu (Oktober).
        $this->postJson('/api/questionnaire/submissions', [
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertOk();

        $this->getJson('/api/questionnaire/submissions/current')
            ->assertOk()
            ->assertJsonPath('periode_bulan', 10)
            ->assertJsonPath('periode_tahun', 2026)
            ->assertJsonCount(1, 'submission.answers');
    }

    public function test_rejects_period_older_than_previous_month(): void
    {
        Carbon::setTestNow('2026-11-05');
        $this->actingAsPuskesmas();

        // Agustus lebih lama dari bulan lalu (Oktober) -> ditolak.
        $this->postJson('/api/questionnaire/submissions', [
            'periode_bulan' => 8,
            'periode_tahun' => 2026,
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertStatus(422);
    }

    public function test_editable_periods_is_single_previous_month(): void
    {
        Carbon::setTestNow('2026-11-01');
        $this->actingAsPuskesmas();

        $this->getJson('/api/questionnaire/submissions/current')
            ->assertOk()
            ->assertJsonCount(1, 'editable_periods')
            ->assertJsonPath('editable_periods.0.bulan', 10)
            ->assertJsonPath('editable_periods.0.tahun', 2026);
    }

    public function test_january_rolls_over_to_december_previous_year(): void
    {
        Carbon::setTestNow('2027-01-05');
        $this->actingAsPuskesmas();

        $this->getJson('/api/questionnaire/submissions/current')
            ->assertOk()
            ->assertJsonPath('periode_bulan', 12)
            ->assertJsonPath('periode_tahun', 2026);
    }

    public function test_reusable_attachments_suggests_most_recent_prior_period(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        Carbon::setTestNow('2026-10-15');
        $this->actingAsPuskesmas();

        $this->postJson('/api/questionnaire/submissions', [
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertOk();
        $this->post('/api/questionnaire/items/1/attachments', [
            'files' => [\Illuminate\Http\UploadedFile::fake()->create('pernyataan.pdf', 50, 'application/pdf')],
        ])->assertOk();

        Carbon::setTestNow('2026-11-10');

        $response = $this->getJson('/api/questionnaire/attachments/reusable')->assertOk();
        $data = $response->json();

        $this->assertArrayHasKey('1', $data);
        $this->assertSame(9, $data['1']['periode_bulan']);
        $this->assertCount(1, $data['1']['attachments']);
    }

    public function test_reuse_attachment_copies_file_into_target_period(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        Carbon::setTestNow('2026-10-15');
        $this->actingAsPuskesmas();

        $this->postJson('/api/questionnaire/submissions', [
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertOk();
        $uploadResponse = $this->post('/api/questionnaire/items/1/attachments', [
            'files' => [\Illuminate\Http\UploadedFile::fake()->create('pernyataan.pdf', 50, 'application/pdf')],
        ])->assertOk();
        $sourceId = $uploadResponse->json('0.id');

        Carbon::setTestNow('2026-11-10');

        $this->postJson('/api/questionnaire/items/1/attachments/reuse', [
            'attachment_id' => $sourceId,
        ])->assertOk()->assertJsonPath('original_name', 'pernyataan.pdf');

        $this->getJson('/api/questionnaire/submissions/current')
            ->assertOk()
            ->assertJsonCount(1, 'submission.attachments');
    }

    public function test_cannot_reuse_another_puskesmas_attachment(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        Carbon::setTestNow('2026-10-15');
        $puskesmasA = Puskesmas::factory()->create();
        $this->actingAsPuskesmas($puskesmasA);
        $this->postJson('/api/questionnaire/submissions', [
            'answers' => [['item_id' => 1, 'jawaban' => 'ya']],
        ])->assertOk();
        $uploadResponse = $this->post('/api/questionnaire/items/1/attachments', [
            'files' => [\Illuminate\Http\UploadedFile::fake()->create('pernyataan.pdf', 50, 'application/pdf')],
        ])->assertOk();
        $sourceId = $uploadResponse->json('0.id');

        Carbon::setTestNow('2026-11-10');
        $this->actingAsPuskesmas();

        $this->postJson('/api/questionnaire/items/1/attachments/reuse', [
            'attachment_id' => $sourceId,
        ])->assertStatus(403);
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
