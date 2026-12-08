<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keterangan admin pada laporan Progres Akun — catatan tindak lanjut per OPD
 * (mis. "sudah ditelepon, menunggu ganti akun ke Profesional").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizational_units', function (Blueprint $table) {
            $table->text('progress_note')->nullable();
            $table->timestamp('progress_note_updated_at')->nullable();
            $table->foreignUuid('progress_note_updated_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('organizational_units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('progress_note_updated_by');
            $table->dropColumn(['progress_note', 'progress_note_updated_at']);
        });
    }
};
