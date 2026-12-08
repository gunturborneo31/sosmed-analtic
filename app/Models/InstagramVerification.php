<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan username Instagram oleh operator OPD.
 *
 * Alurnya: operator mengisi username → aplikasi memeriksa URL profilnya →
 * status "pending" → admin mendaftarkan username itu sebagai Instagram Tester
 * di dashboard Meta → admin menandai "verified" → tombol Instagram Login
 * terbuka untuk OPD tersebut.
 */
#[Fillable([
    'organizational_unit_id', 'requested_by', 'username', 'status', 'url_check',
    'url_checked_at', 'reviewed_by', 'reviewed_at', 'admin_note', 'invite_opened_at', 'invite_accepted_at',
])]
class InstagramVerification extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    public const URL_FOUND = 'found';

    public const URL_NOT_FOUND = 'not_found';

    public const URL_UNKNOWN = 'unknown';

    /**
     * Aturan username Instagram: 1–30 karakter, huruf, angka, titik, dan
     * garis bawah; tidak diawali/diakhiri titik dan tidak ada dua titik berurutan.
     */
    public const USERNAME_PATTERN = '/^(?!\.)(?!.*\.\.)(?!.*\.$)[a-z0-9._]{1,30}$/';

    protected function casts(): array
    {
        return [
            'url_checked_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'invite_opened_at' => 'datetime',
            'invite_accepted_at' => 'datetime',
        ];
    }

    /**
     * Rapikan isian operator: buang spasi, "@" di depan, atau URL profil
     * lengkap yang ditempel, lalu jadikan huruf kecil.
     */
    public static function normalizeUsername(string $input): string
    {
        $value = trim($input);
        $value = preg_replace('#^(https?://)?(www\.)?instagram\.com/#i', '', $value) ?? $value;
        $value = strtok($value, '/?#') ?: '';

        return strtolower(ltrim(trim($value), '@'));
    }

    public static function isValidUsername(string $username): bool
    {
        return (bool) preg_match(self::USERNAME_PATTERN, $username);
    }

    public static function profileUrlFor(string $username): string
    {
        return 'https://www.instagram.com/'.$username.'/';
    }

    public function profileUrl(): string
    {
        return self::profileUrlFor($this->username);
    }

    public function isVerified(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }

    /** Halaman tempat pemilik akun menerima undangan Instagram Tester. */
    public const TESTER_INVITES_URL = 'https://www.instagram.com/accounts/manage_access/';

    /**
     * Terverifikasi admin dan operator sudah mengonfirmasi menerima undangan
     * tester — baru setelah itu Instagram Login dibuka.
     */
    public function isReadyToConnect(): bool
    {
        return $this->isVerified() && $this->invite_accepted_at !== null;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    /** Pengajuan terbaru sebuah OPD — yang menentukan boleh tidaknya login. */
    public static function latestFor(?string $unitId): ?self
    {
        if ($unitId === null) {
            return null;
        }

        return self::where('organizational_unit_id', $unitId)->latest('created_at')->latest('id')->first();
    }

    /** @return BelongsTo<OrganizationalUnit, $this> */
    public function organizationalUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @param Builder<$this> $query */
    public function scopePending(Builder $query): void
    {
        $query->where('status', self::STATUS_PENDING);
    }
}
