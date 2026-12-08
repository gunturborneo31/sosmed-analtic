<?php

namespace App\Livewire\Operator;

use App\Jobs\SyncSocialAccountInsights;
use App\Models\InstagramVerification;
use App\Models\SocialAccount;
use App\Models\SyncLog;
use App\Services\Meta\InstagramLoginService;
use App\Services\Meta\InstagramProfileChecker;
use App\Services\Meta\MetaOAuthService;
use App\Support\SyncProgress;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Halaman utama operator OPD: tombol hubungkan, indikator status, ringkasan singkat (§1).
 */
#[Layout('components.layouts.app')]
#[Title('Akun Media Sosial')]
class ConnectionStatus extends Component
{
    /** Modal pemilih platform sebelum diarahkan ke halaman izin Meta. */
    public bool $showConnect = false;

    /** Isian username Instagram sebelum diajukan ke admin. */
    public string $igUsername = '';

    /**
     * Hasil cek URL profil untuk username yang tertulis di $igCheckedUsername.
     * Kalau isian diubah setelah dicek, hasil ini tidak berlaku lagi.
     */
    public ?string $igCheck = null;

    public ?string $igCheckedUsername = null;

    /** Tampilkan formulir pengajuan lagi meski sudah ada pengajuan sebelumnya. */
    public bool $editingInstagram = false;

    /**
     * Pengajuan username Instagram terbaru untuk OPD operator. Instagram Login
     * hanya terbuka bila statusnya sudah terverifikasi.
     */
    #[Computed]
    public function instagramVerification(): ?InstagramVerification
    {
        return InstagramVerification::latestFor(auth()->user()->organizational_unit_id);
    }

    #[Computed]
    public function instagramVerified(): bool
    {
        return (bool) $this->instagramVerification()?->isVerified();
    }

    #[Computed]
    public function instagramReadyToConnect(): bool
    {
        return (bool) $this->instagramVerification()?->isReadyToConnect();
    }

    /**
     * Operator menyatakan sudah menerima undangan Instagram Tester di
     * instagram.com/accounts/manage_access. Meta tidak menyediakan cara untuk
     * memeriksanya, jadi ini konfirmasi operator sendiri.
     */
    public function confirmInviteAccepted(): void
    {
        abort_unless(auth()->user()->can('connect-social-account'), 403);

        $verifikasi = $this->instagramVerification();

        if (! $verifikasi?->isVerified()) {
            return;
        }

        $verifikasi->update([
            'invite_opened_at' => $verifikasi->invite_opened_at ?? now(),
            'invite_accepted_at' => now(),
        ]);
        unset($this->instagramVerification, $this->instagramVerified, $this->instagramReadyToConnect);

        $this->dispatch('toast', type: 'success', message: 'Sip. Sekarang klik Hubungkan Instagram.');
    }

    /**
     * Tahap 1: operator membuka halaman undangan tester di Instagram.
     * Dicatat di server agar admin bisa melihat sampai mana operator berjalan.
     */
    public function markInviteOpened(): void
    {
        abort_unless(auth()->user()->can('connect-social-account'), 403);

        $verifikasi = $this->instagramVerification();

        if (! $verifikasi?->isVerified() || $verifikasi->invite_opened_at !== null) {
            return;
        }

        $verifikasi->update(['invite_opened_at' => now()]);
        unset($this->instagramVerification);
    }

    /** Kembali ke langkah menerima undangan, mis. bila login masih ditolak Meta. */
    public function reopenInvite(): void
    {
        abort_unless(auth()->user()->can('connect-social-account'), 403);

        $verifikasi = $this->instagramVerification();

        if (! $verifikasi?->isVerified()) {
            return;
        }

        $verifikasi->update(['invite_accepted_at' => null]);
        unset($this->instagramVerification, $this->instagramVerified, $this->instagramReadyToConnect);
    }

    public function updatedIgUsername(): void
    {
        // Hasil cek hanya berlaku untuk username yang dicek.
        if (InstagramVerification::normalizeUsername($this->igUsername) !== $this->igCheckedUsername) {
            $this->igCheck = null;
        }

        $this->resetErrorBag('igUsername');
    }

    /** Langkah 1: periksa format username dan apakah URL profilnya bisa dibuka. */
    public function checkInstagram(InstagramProfileChecker $checker): void
    {
        abort_unless(auth()->user()->can('connect-social-account'), 403);

        $username = $this->validatedInstagramUsername();

        if ($username === null) {
            return;
        }

        $this->igUsername = $username;
        $this->igCheckedUsername = $username;
        $this->igCheck = $checker->check($username);
    }

    /** Langkah 2: kirim pengajuan; statusnya menunggu verifikasi admin. */
    public function submitInstagram(InstagramProfileChecker $checker): void
    {
        $user = auth()->user();

        abort_unless($user->can('connect-social-account'), 403);

        if ($user->organizational_unit_id === null) {
            $this->addError('igUsername', 'Akunmu belum ditautkan ke perangkat daerah. Hubungi admin Diskominfo.');

            return;
        }

        $username = $this->validatedInstagramUsername();

        if ($username === null) {
            return;
        }

        // Cek ulang bila belum dicek atau isiannya berubah sejak dicek.
        if ($this->igCheckedUsername !== $username || $this->igCheck === null) {
            $this->igCheckedUsername = $username;
            $this->igCheck = $checker->check($username);
        }

        if ($this->igCheck === InstagramVerification::URL_NOT_FOUND) {
            $this->addError('igUsername', 'Profil instagram.com/'.$username.' tidak ditemukan. Periksa lagi ejaan username-nya.');

            return;
        }

        $terakhir = $this->instagramVerification();

        // Pengajuan yang masih menunggu cukup diganti isinya; yang sudah
        // diputuskan (terverifikasi/ditolak) disimpan sebagai riwayat.
        $data = [
            'requested_by' => $user->id,
            'username' => $username,
            'status' => InstagramVerification::STATUS_PENDING,
            'url_check' => $this->igCheck,
            'url_checked_at' => now(),
            'reviewed_by' => null,
            'reviewed_at' => null,
            'admin_note' => null,
        ];

        if ($terakhir?->isPending()) {
            $terakhir->update($data);
        } else {
            InstagramVerification::create($data + ['organizational_unit_id' => $user->organizational_unit_id]);
        }

        $this->reset('igUsername', 'igCheck', 'igCheckedUsername', 'editingInstagram');
        unset($this->instagramVerification, $this->instagramVerified, $this->instagramReadyToConnect);

        $this->dispatch('toast', type: 'success', message: "Username @{$username} dikirim. Tunggu admin Diskominfo memverifikasinya.");
    }

    /** Buka lagi formulir untuk mengganti username yang diajukan. */
    public function editInstagram(): void
    {
        abort_unless(auth()->user()->can('connect-social-account'), 403);

        $this->igUsername = $this->instagramVerification()?->username ?? '';
        $this->igCheck = null;
        $this->igCheckedUsername = null;
        $this->editingInstagram = true;
    }

    public function cancelEditInstagram(): void
    {
        $this->reset('igUsername', 'igCheck', 'igCheckedUsername', 'editingInstagram');
        $this->resetErrorBag('igUsername');
    }

    private function validatedInstagramUsername(): ?string
    {
        $username = InstagramVerification::normalizeUsername($this->igUsername);

        if ($username === '') {
            $this->addError('igUsername', 'Isi username Instagram instansimu dulu.');

            return null;
        }

        if (! InstagramVerification::isValidUsername($username)) {
            $this->addError('igUsername', 'Username Instagram hanya boleh berisi huruf, angka, titik, dan garis bawah (maksimal 30 karakter).');

            return null;
        }

        return $username;
    }

    /** @return Collection<int, SocialAccount> */
    #[Computed]
    public function accounts(): Collection
    {
        return auth()->user()
            ->visibleSocialAccounts()
            ->with('organizationalUnit')
            ->withCount('insightSnapshots')
            ->orderBy('platform')
            ->get();
    }

    #[Computed]
    public function metaConfigured(): bool
    {
        return app(MetaOAuthService::class)->isConfigured();
    }

    /** Jalur Instagram Login punya kredensial sendiri, terpisah dari Facebook. */
    #[Computed]
    public function instagramLoginReady(): bool
    {
        return app(InstagramLoginService::class)->isConfigured();
    }

    /** @return Collection<int, SyncLog> */
    #[Computed]
    public function recentLogs(): Collection
    {
        return SyncLog::whereIn('social_account_id', $this->accounts()->pluck('id'))
            ->latest('created_at')
            ->limit(5)
            ->get();
    }

    /**
     * Kemajuan sinkronisasi tiap akun, dibaca ulang tiap kali komponen digambar.
     *
     * @return array<string, array<string, mixed>>
     */
    #[Computed]
    public function progress(): array
    {
        return $this->accounts()
            ->mapWithKeys(fn (SocialAccount $akun): array => [$akun->id => SyncProgress::ambil($akun->id)])
            ->filter()
            ->all();
    }

    /**
     * Perlu terus memantau selama masih ada yang berjalan. Begitu semuanya
     * rampung polling berhenti sendiri — halaman yang menganggur tidak perlu
     * memanggil server tiap dua detik.
     */
    #[Computed]
    public function sedangBerjalan(): bool
    {
        return collect($this->progress())
            ->contains(fn (array $p): bool => $p['status'] !== SyncProgress::STATUS_SELESAI);
    }

    public function syncNow(string $accountId): void
    {
        $account = auth()->user()->visibleSocialAccounts()->findOrFail($accountId);

        // Ditandai sebelum dikirim ke antrean supaya bilah kemajuannya langsung
        // muncul, tidak menunggu worker sempat mengambilnya.
        SyncProgress::antre($account->id);

        SyncSocialAccountInsights::dispatch($account, SyncLog::TRIGGER_MANUAL);

        unset($this->progress, $this->sedangBerjalan);
    }

    /** Menutup kartu hasil setelah dibaca. */
    public function dismissProgress(string $accountId): void
    {
        SyncProgress::bersihkan($accountId);

        unset($this->progress, $this->sedangBerjalan, $this->accounts, $this->recentLogs);
    }

    public function render()
    {
        return view('livewire.operator.connection-status');
    }
}
