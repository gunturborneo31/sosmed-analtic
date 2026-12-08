<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 1 menerima undangan tester: operator membuka halaman undangan di
 * Instagram. Sebelumnya hanya diingat browser, sehingga admin tidak bisa
 * melihat apakah operator sudah sampai di langkah ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instagram_verifications', function (Blueprint $table) {
            $table->timestamp('invite_opened_at')->nullable()->after('admin_note');
        });
    }

    public function down(): void
    {
        Schema::table('instagram_verifications', function (Blueprint $table) {
            $table->dropColumn('invite_opened_at');
        });
    }
};
