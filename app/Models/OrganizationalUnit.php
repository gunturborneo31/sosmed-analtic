<?php

namespace App\Models;

use Database\Factories\OrganizationalUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'name', 'slug', 'abbreviation', 'type', 'district',
    'contact_person', 'contact_phone', 'is_active',
    'progress_note', 'progress_note_updated_at', 'progress_note_updated_by',
])]
class OrganizationalUnit extends Model
{
    /** @use HasFactory<OrganizationalUnitFactory> */
    use HasFactory, HasUuids;

    public const TYPES = ['dinas', 'badan', 'kecamatan', 'sekretariat'];

    /**
     * Singkatan baku perangkat daerah Kutai Timur, per slug. Dipakai sebagai
     * bagian depan surel akun operator (mis. diskominfo@kutimkab.go.id).
     * Admin tetap bisa mengubahnya di menu Perangkat Daerah.
     *
     * @var array<string, string>
     */
    public const DEFAULT_ABBREVIATIONS = [
        'sekretariat-daerah' => 'setda',
        'sekretariat-dprd' => 'setwan',
        'dinas-pendidikan-dan-kebudayaan' => 'disdikbud',
        'dinas-kesehatan' => 'dinkes',
        'dinas-pekerjaan-umum-dan-penataan-ruang' => 'dpupr',
        'dinas-perumahan-dan-kawasan-permukiman' => 'disperkim',
        'dinas-sosial' => 'dinsos',
        'dinas-tenaga-kerja-dan-transmigrasi' => 'disnakertrans',
        'dinas-pemberdayaan-perempuan-dan-perlindungan-anak' => 'dp3a',
        'dinas-ketahanan-pangan' => 'dkp',
        'dinas-lingkungan-hidup' => 'dlh',
        'dinas-kependudukan-dan-pencatatan-sipil' => 'disdukcapil',
        'dinas-pemberdayaan-masyarakat-dan-desa' => 'dpmd',
        'dinas-pengendalian-penduduk-dan-keluarga-berencana' => 'dppkb',
        'dinas-perhubungan' => 'dishub',
        'dinas-komunikasi-dan-informatika' => 'diskominfo',
        'dinas-koperasi-usaha-kecil-dan-menengah' => 'diskopukm',
        'dinas-penanaman-modal-dan-pelayanan-terpadu-satu-pintu' => 'dpmptsp',
        'dinas-kepemudaan-dan-olahraga' => 'dispora',
        'dinas-perpustakaan-dan-kearsipan' => 'dispusip',
        'dinas-perikanan' => 'diskan',
        'dinas-pariwisata' => 'dispar',
        'dinas-pertanian' => 'distan',
        'dinas-perkebunan' => 'disbun',
        'dinas-peternakan-dan-kesehatan-hewan' => 'disnakkeswan',
        'dinas-perindustrian-dan-perdagangan' => 'disperindag',
        'dinas-pemadam-kebakaran-dan-penyelamatan' => 'damkar',
        'badan-perencanaan-pembangunan-daerah' => 'bappeda',
        'badan-pengelola-keuangan-dan-aset-daerah' => 'bpkad',
        'badan-pendapatan-daerah' => 'bapenda',
        'badan-kepegawaian-dan-pengembangan-sumber-daya-manusia' => 'bkpsdm',
        'badan-penanggulangan-bencana-daerah' => 'bpbd',
        'badan-kesatuan-bangsa-dan-politik' => 'kesbangpol',
        'badan-riset-dan-inovasi-daerah' => 'brida',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'progress_note_updated_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Usulan singkatan untuk OPD: dari daftar baku bila ada, kecamatan
     * menjadi "kec-<nama>", selain itu dibiarkan kosong (surel memakai slug).
     */
    public static function suggestAbbreviation(string $slug, string $type, ?string $district = null): ?string
    {
        if (isset(self::DEFAULT_ABBREVIATIONS[$slug])) {
            return self::DEFAULT_ABBREVIATIONS[$slug];
        }

        if ($type === 'kecamatan' && $district) {
            return 'kec-'.Str::slug($district, '');
        }

        return null;
    }

    /** Bagian surel sebelum @ untuk akun operator OPD ini. */
    public function emailLocalPart(): string
    {
        return $this->abbreviation ?: $this->slug;
    }

    /** @return BelongsTo<User, $this> */
    public function progressNoteAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'progress_note_updated_by');
    }

    /** @return HasMany<SocialAccount, $this> */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<InstagramVerification, $this> */
    public function instagramVerifications(): HasMany
    {
        return $this->hasMany(InstagramVerification::class);
    }

    /** @param Builder<$this> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<$this> $query */
    public function scopeOfType(Builder $query, string $type): void
    {
        $query->where('type', $type);
    }

    /**
     * OPD yang belum punya satu pun akun medsos terhubung.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeUnconnected(Builder $query): void
    {
        $query->whereDoesntHave('socialAccounts', function (Builder $account) {
            $account->where('status', SocialAccount::STATUS_CONNECTED);
        });
    }
}
