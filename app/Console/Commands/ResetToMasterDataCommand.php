<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mengosongkan data operasional dan menyisakan data master:
 * perangkat daerah (OPD & kecamatan), daftar website (Web OPD & media partner),
 * topik pencarian, jadwal scraping, pengaturan, serta peran & izin.
 *
 * Akun admin (super-admin & admin-kominfo) selalu dipertahankan supaya masih
 * ada yang bisa login setelah reset.
 */
class ResetToMasterDataCommand extends Command
{
    protected $signature = 'app:reset-master
        {--pertahankan-operator : Jangan hapus akun login operator OPD}
        {--force : Jalankan tanpa pertanyaan konfirmasi}';

    protected $description = 'Hapus akun sosmed, insight, log, pengajuan IG, berita hasil scraping, dan akun operator; sisakan data master';

    /** Peran yang akunnya tidak pernah dihapus. */
    private const PERAN_ADMIN = ['super-admin', 'admin-kominfo'];

    /**
     * Tabel data operasional, urut dari anak ke induk agar aman terhadap foreign key.
     *
     * @var list<string>
     */
    private const TABEL_DIKOSONGKAN = [
        'audience_breakdowns',
        'insight_snapshots',
        'sync_logs',
        'social_accounts',
        'instagram_verifications',
        'scraped_article_topic',
        'scraped_articles',
        'scraping_runs',
        'media_metric_check_runs',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
    ];

    public function handle(): int
    {
        $tabel = array_values(array_filter(self::TABEL_DIKOSONGKAN, fn (string $t): bool => Schema::hasTable($t)));
        $operator = $this->operatorYangDihapus();

        $this->info('Database: '.DB::connection()->getDatabaseName());
        $this->newLine();

        $this->line('<options=bold>Akan DIHAPUS:</>');
        $this->table(['Data', 'Jumlah baris'], [
            ...array_map(fn (string $t): array => [$t, DB::table($t)->count()], $tabel),
            ['users non-admin (operator OPD)', $this->option('pertahankan-operator') ? '0 (dipertahankan)' : $operator->count()],
        ]);

        $this->line('<options=bold>DIPERTAHANKAN:</>');
        $this->table(['Data', 'Jumlah baris'], [
            ['organizational_units (OPD & kecamatan)', $this->hitung('organizational_units')],
            ['media_sources (Web OPD & media partner)', $this->hitung('media_sources')],
            ['search_topics', $this->hitung('search_topics')],
            ['scraping_schedules', $this->hitung('scraping_schedules')],
            ['settings', $this->hitung('settings')],
            ['users admin (super-admin & admin-kominfo)', User::role(self::PERAN_ADMIN)->count()],
        ]);

        if (! $this->option('force') && ! $this->confirm('Data di atas akan dihapus PERMANEN. Sudah membuat cadangan database dan yakin ingin lanjut?')) {
            $this->warn('Dibatalkan. Tidak ada data yang dihapus.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($tabel, $operator): void {
            foreach ($tabel as $t) {
                DB::table($t)->delete();
            }

            if (! $this->option('pertahankan-operator')) {
                $ids = $operator->pluck('id');

                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->whereIn('user_id', $ids)->delete();
                }

                // Lewat Eloquent supaya relasi peran (Spatie) ikut terlepas.
                $operator->each(fn (User $user) => $user->delete());
            }

            // Status hasil cek metrik website ikut dikosongkan karena riwayat ceknya dihapus.
            if (Schema::hasColumn('media_sources', 'metrics_checked_at')) {
                DB::table('media_sources')->update([
                    'metrics_checked_at' => null,
                    'metrics_check_message' => null,
                ]);
            }
        });

        $this->call('cache:clear');

        $this->newLine();
        $this->info('Selesai. Tersisa data master saja.');
        $this->line('Jalankan juga: php artisan horizon:clear (kalau memakai Horizon) dan php artisan optimize:clear');

        return self::SUCCESS;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, User> */
    private function operatorYangDihapus()
    {
        return User::query()
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', self::PERAN_ADMIN))
            ->get();
    }

    private function hitung(string $tabel): int|string
    {
        return Schema::hasTable($tabel) ? DB::table($tabel)->count() : '-';
    }
}
