<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan username Instagram sebelum Instagram Business Login dibuka.
 *
 * Selama aplikasi Meta masih dalam mode Development, hanya akun yang
 * didaftarkan sebagai Instagram Tester yang boleh login. Operator mengajukan
 * username-nya di sini, admin mendaftarkannya di dashboard Meta, lalu menandai
 * pengajuan sebagai terverifikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_verifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organizational_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('username', 30);
            $table->string('status')->default('pending'); // pending | verified | rejected
            $table->string('url_check')->nullable();      // found | not_found | unknown
            $table->timestamp('url_checked_at')->nullable();
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamps();

            $table->index(['organizational_unit_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_verifications');
    }
};
