<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rapikan snapshot_date yang terlanjur tersimpan dengan jam
 * ("2026-12-07 00:00:00") menjadi tanggal saja ("2026-12-07").
 *
 * Hanya berpengaruh di SQLite; MySQL/PostgreSQL sudah menyimpan DATE tanpa jam.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $this->normalize('insight_snapshots', ['social_account_id']);
        $this->normalize('audience_breakdowns', ['social_account_id', 'dimension']);
    }

    /** @param list<string> $kunci kolom unik selain snapshot_date */
    private function normalize(string $tabel, array $kunci): void
    {
        DB::transaction(function () use ($tabel, $kunci): void {
            $syarat = implode(' AND ', array_map(fn (string $k): string => "pendek.$k = $tabel.$k", $kunci));

            // Kalau versi tanpa jam sudah ada untuk kunci yang sama, buang yang berjam.
            DB::statement("DELETE FROM $tabel WHERE length(snapshot_date) > 10 AND EXISTS (
                SELECT 1 FROM $tabel AS pendek
                WHERE $syarat AND pendek.snapshot_date = substr($tabel.snapshot_date, 1, 10)
            )");

            DB::statement("UPDATE $tabel SET snapshot_date = substr(snapshot_date, 1, 10) WHERE length(snapshot_date) > 10");
        });
    }

    public function down(): void
    {
        // Tidak perlu dikembalikan.
    }
};
