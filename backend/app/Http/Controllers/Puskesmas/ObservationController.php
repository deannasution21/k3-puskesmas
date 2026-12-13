<?php

namespace App\Http\Controllers\Puskesmas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Observation\StoreAttachmentRequest;
use App\Http\Requests\Observation\StoreSubmissionRequest;
use App\Models\ObservationAnswerAttachment;
use App\Models\ObservationItem;
use App\Models\ObservationSubmission;
use App\Support\Periode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ObservationController extends Controller
{
    private const SKALA_OPTIONS = [
        'baik_buruk' => ['baik', 'buruk'],
        'baik_rusak_ringan_rusak_berat' => ['baik', 'rusak_ringan', 'rusak_berat'],
    ];

    public function items()
    {
        return ObservationItem::where('aktif', true)->orderBy('kategori_kode')->orderBy('nomor')->get();
    }

    public function current(Request $request)
    {
        $puskesmasId = $request->user()->puskesmas_id;

        [$bulan, $tahun] = $this->resolveRequestedPeriode($request->query('periode'));

        $submission = ObservationSubmission::with(['answers', 'attachments'])
            ->where('puskesmas_id', $puskesmasId)
            ->where('periode_bulan', $bulan)
            ->where('periode_tahun', $tahun)
            ->first();

        return response()->json([
            'periode_bulan' => $bulan,
            'periode_tahun' => $tahun,
            'submission' => $submission,
            'editable_periods' => $this->editablePeriodsPayload(),
        ]);
    }

    public function store(StoreSubmissionRequest $request)
    {
        $user = $request->user();
        $answers = $request->validated('answers');

        $items = ObservationItem::whereIn('id', collect($answers)->pluck('item_id'))
            ->get()->keyBy('id');

        foreach ($answers as $answer) {
            $item = $items->get($answer['item_id']);
            $kondisi = $answer['kondisi'] ?? null;

            if ($kondisi !== null && ! in_array($kondisi, self::SKALA_OPTIONS[$item->skala_kondisi], true)) {
                throw ValidationException::withMessages([
                    'answers' => "Nilai kondisi '{$kondisi}' tidak sesuai skala item \"{$item->item_teks}\".",
                ]);
            }
        }

        [$bulan, $tahun] = $this->resolveTargetPeriode(
            $request->validated('periode_bulan'),
            $request->validated('periode_tahun'),
        );

        $submission = ObservationSubmission::firstOrCreate(
            [
                'puskesmas_id' => $user->puskesmas_id,
                'periode_bulan' => $bulan,
                'periode_tahun' => $tahun,
            ],
            ['user_id' => $user->id],
        );

        $submission->update([
            'user_id' => $user->id,
            'tanggal_observasi' => $request->validated('tanggal_observasi') ?? $submission->tanggal_observasi,
        ]);

        foreach ($answers as $answer) {
            $submission->answers()->updateOrCreate(
                ['item_id' => $answer['item_id']],
                [
                    'ada' => $answer['ada'],
                    'kondisi' => $answer['kondisi'] ?? null,
                    'keterangan' => $answer['keterangan'] ?? null,
                ],
            );
        }

        return response()->json($submission->load('answers'));
    }

    public function history(Request $request)
    {
        return ObservationSubmission::where('puskesmas_id', $request->user()->puskesmas_id)
            ->orderByDesc('periode_tahun')
            ->orderByDesc('periode_bulan')
            ->withCount('answers')
            ->get();
    }

    public function show(Request $request, string $periode)
    {
        [$bulan, $tahun] = Periode::parse($periode);

        $submission = ObservationSubmission::with(['answers.item', 'attachments'])
            ->where('puskesmas_id', $request->user()->puskesmas_id)
            ->where('periode_bulan', $bulan)
            ->where('periode_tahun', $tahun)
            ->firstOrFail();

        return response()->json($submission);
    }

    public function uploadAttachment(StoreAttachmentRequest $request, ObservationItem $item)
    {
        $user = $request->user();

        [$bulan, $tahun] = $this->resolveTargetPeriode(
            $request->validated('periode_bulan'),
            $request->validated('periode_tahun'),
        );

        $submission = ObservationSubmission::firstOrCreate(
            [
                'puskesmas_id' => $user->puskesmas_id,
                'periode_bulan' => $bulan,
                'periode_tahun' => $tahun,
            ],
            ['user_id' => $user->id],
        );

        $attachments = collect($request->file('files'))->map(function ($file) use ($submission, $item, $user) {
            $path = $file->store("observation-attachments/{$submission->puskesmas_id}/{$submission->id}/{$item->id}", 'local');

            return $submission->attachments()->create([
                'item_id' => $item->id,
                'uploaded_by' => $user->id,
                'original_name' => $file->getClientOriginalName(),
                'path' => $path,
                'mime_type' => $file->getClientMimeType(),
                'size' => $file->getSize(),
            ]);
        });

        return response()->json($attachments->values());
    }

    /**
     * Daftar lampiran dari periode sebelumnya (per item) yang bisa dipakai
     * lagi tanpa upload ulang, untuk periode target saat ini.
     */
    public function reusableAttachments(Request $request)
    {
        $puskesmasId = $request->user()->puskesmas_id;

        [$bulan, $tahun] = $this->resolveRequestedPeriode($request->query('periode'));
        $targetValue = $tahun * 12 + $bulan;

        $priorSubmissions = ObservationSubmission::where('puskesmas_id', $puskesmasId)
            ->whereRaw('(periode_tahun * 12 + periode_bulan) < ?', [$targetValue])
            ->whereHas('attachments')
            ->with('attachments')
            ->orderByDesc('periode_tahun')
            ->orderByDesc('periode_bulan')
            ->get();

        $byItem = [];
        foreach ($priorSubmissions as $submission) {
            foreach ($submission->attachments as $attachment) {
                if (isset($byItem[$attachment->item_id])) {
                    continue;
                }

                $byItem[$attachment->item_id]['periode_bulan'] = $submission->periode_bulan;
                $byItem[$attachment->item_id]['periode_tahun'] = $submission->periode_tahun;
                $byItem[$attachment->item_id]['attachments'][] = [
                    'id' => $attachment->id,
                    'original_name' => $attachment->original_name,
                    'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size,
                ];
            }
        }

        return response()->json($byItem);
    }

    /**
     * Pakai lagi lampiran dari periode sebelumnya untuk periode target saat
     * ini — berkas disalin (bukan dipindah/direferensikan) supaya aman
     * dihapus/dikelola secara independen per periode.
     */
    public function reuseAttachment(Request $request, ObservationItem $item)
    {
        $user = $request->user();

        $data = $request->validate([
            'attachment_id' => ['required', 'integer', 'exists:observation_answer_attachments,id'],
            'periode_bulan' => ['nullable', 'integer', 'between:1,12'],
            'periode_tahun' => ['nullable', 'integer', 'min:2020'],
        ]);

        [$bulan, $tahun] = $this->resolveTargetPeriode($data['periode_bulan'] ?? null, $data['periode_tahun'] ?? null);

        $source = ObservationAnswerAttachment::with('submission')->findOrFail($data['attachment_id']);
        abort_unless($source->submission->puskesmas_id === $user->puskesmas_id, 403);
        abort_unless($source->item_id === $item->id, 422, 'Lampiran tidak sesuai item.');

        $submission = ObservationSubmission::firstOrCreate(
            ['puskesmas_id' => $user->puskesmas_id, 'periode_bulan' => $bulan, 'periode_tahun' => $tahun],
            ['user_id' => $user->id],
        );

        $extension = pathinfo($source->path, PATHINFO_EXTENSION);
        $newPath = "observation-attachments/{$submission->puskesmas_id}/{$submission->id}/{$item->id}/"
            .Str::random(40).($extension ? ".{$extension}" : '');

        Storage::disk('local')->copy($source->path, $newPath);

        $attachment = $submission->attachments()->create([
            'item_id' => $item->id,
            'uploaded_by' => $user->id,
            'original_name' => $source->original_name,
            'path' => $newPath,
            'mime_type' => $source->mime_type,
            'size' => $source->size,
        ]);

        return response()->json($attachment);
    }

    public function destroyAttachment(Request $request, ObservationAnswerAttachment $attachment)
    {
        $user = $request->user();

        abort_unless($attachment->submission->puskesmas_id === $user->puskesmas_id, 403);
        abort_unless(
            Periode::isEditable($attachment->submission->periode_bulan, $attachment->submission->periode_tahun),
            403,
            'Lampiran periode lalu tidak dapat dihapus.',
        );

        Storage::disk('local')->delete($attachment->path);
        $attachment->delete();

        return response()->json(['message' => 'Lampiran dihapus.']);
    }

    public function downloadAttachment(Request $request, ObservationAnswerAttachment $attachment)
    {
        $user = $request->user();

        if ($user->isPuskesmas() && $attachment->submission->puskesmas_id !== $user->puskesmas_id) {
            abort(403);
        }

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
        ]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveRequestedPeriode(?string $periodeQuery): array
    {
        if (! $periodeQuery) {
            return [Periode::bulanPengisian(), Periode::tahunPengisian()];
        }

        [$bulan, $tahun] = Periode::parse($periodeQuery);
        abort_unless(Periode::isEditable($bulan, $tahun), 422, 'Periode ini tidak tersedia untuk diisi.');

        return [$bulan, $tahun];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveTargetPeriode(?int $bulan, ?int $tahun): array
    {
        if ($bulan === null && $tahun === null) {
            return [Periode::bulanPengisian(), Periode::tahunPengisian()];
        }

        abort_unless($bulan !== null && $tahun !== null, 422, 'Periode tidak lengkap.');
        abort_unless(Periode::isEditable($bulan, $tahun), 422, 'Periode ini tidak dapat diisi/diubah.');

        return [$bulan, $tahun];
    }

    /**
     * @return list<array{bulan: int, tahun: int, label: string}>
     */
    private function editablePeriodsPayload(): array
    {
        return array_map(
            fn (array $p) => ['bulan' => $p['bulan'], 'tahun' => $p['tahun'], 'label' => Periode::format($p['bulan'], $p['tahun'])],
            Periode::editablePeriods(),
        );
    }
}
