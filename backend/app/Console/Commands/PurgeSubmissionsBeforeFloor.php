<?php

namespace App\Console\Commands;

use App\Models\ObservationSubmission;
use App\Models\QuestionnaireSubmission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeSubmissionsBeforeFloor extends Command
{
    /**
     * Data aplikasi resmi dimulai September 2026 — perintah ini menghapus
     * seluruh submission Kuesioner & Observasi (beserta jawaban dan lampiran)
     * untuk periode sebelum itu. Dipakai sekali untuk membersihkan data
     * dummy/uji sebelum go-live, dijalankan manual lewat Railway console.
     */
    protected $signature = 'data:purge-before-floor {--force : Lewati konfirmasi interaktif}';

    protected $description = 'Hapus seluruh submission Kuesioner & Observasi untuk periode sebelum September 2026 (data dummy/uji pra go-live)';

    private const FLOOR_BULAN = 9;

    private const FLOOR_TAHUN = 2026;

    public function handle(): int
    {
        $floor = self::FLOOR_TAHUN * 12 + self::FLOOR_BULAN;

        $questionnaireSubmissions = QuestionnaireSubmission::query()
            ->whereRaw('(periode_tahun * 12 + periode_bulan) < ?', [$floor])
            ->get();

        $observationSubmissions = ObservationSubmission::query()
            ->whereRaw('(periode_tahun * 12 + periode_bulan) < ?', [$floor])
            ->get();

        $this->info(sprintf(
            'Ditemukan %d submission Kuesioner dan %d submission Observasi sebelum September 2026.',
            $questionnaireSubmissions->count(),
            $observationSubmissions->count(),
        ));

        if ($questionnaireSubmissions->isEmpty() && $observationSubmissions->isEmpty()) {
            $this->comment('Tidak ada data yang perlu dihapus.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Hapus permanen seluruh data di atas beserta jawaban dan lampirannya?')) {
            $this->comment('Dibatalkan.');

            return self::SUCCESS;
        }

        $deletedAttachments = 0;

        foreach ($questionnaireSubmissions as $submission) {
            foreach ($submission->attachments as $attachment) {
                Storage::disk('local')->delete($attachment->path);
                $deletedAttachments++;
            }
            $submission->delete();
        }

        foreach ($observationSubmissions as $submission) {
            foreach ($submission->attachments as $attachment) {
                Storage::disk('local')->delete($attachment->path);
                $deletedAttachments++;
            }
            $submission->delete();
        }

        $this->info(sprintf(
            'Selesai. %d submission Kuesioner, %d submission Observasi, dan %d berkas lampiran dihapus.',
            $questionnaireSubmissions->count(),
            $observationSubmissions->count(),
            $deletedAttachments,
        ));

        return self::SUCCESS;
    }
}
