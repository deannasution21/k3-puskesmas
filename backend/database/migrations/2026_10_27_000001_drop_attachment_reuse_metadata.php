<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['questionnaire_answer_attachments', 'observation_answer_attachments'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'reused_from_attachment_id')) {
                continue;
            }

            $userForeignKey = $tableName === 'questionnaire_answer_attachments'
                ? 'questionnaire_attachment_reuse_user_fk'
                : 'observation_attachment_reuse_user_fk';

            Schema::table($tableName, function (Blueprint $table) use ($userForeignKey) {
                $table->dropForeign($userForeignKey);
                $table->dropColumn([
                    'reused_from_attachment_id',
                    'reused_from_periode_bulan',
                    'reused_from_periode_tahun',
                    'reuse_confirmed_by',
                    'reuse_confirmed_at',
                ]);
            });
        }
    }

    public function down(): void
    {
        // Sengaja tidak dibalik - kolom reuse-lampiran memang tidak dipakai lagi.
    }
};
