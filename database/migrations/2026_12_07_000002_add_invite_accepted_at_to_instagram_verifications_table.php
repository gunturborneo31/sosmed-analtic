<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operator mengonfirmasi sudah menerima undangan Instagram Tester
 * (instagram.com/accounts/manage_access) sebelum tombol Instagram Login dibuka.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instagram_verifications', function (Blueprint $table) {
            $table->timestamp('invite_accepted_at')->nullable()->after('admin_note');
        });
    }

    public function down(): void
    {
        Schema::table('instagram_verifications', function (Blueprint $table) {
            $table->dropColumn('invite_accepted_at');
        });
    }
};
