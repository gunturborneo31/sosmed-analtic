<?php

namespace App\Livewire\Admin;

use App\Models\InstagramVerification;
use App\Models\OrganizationalUnit;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Laporan tahap penghubungan akun Instagram per OPD: akun operator dibuat →
 * username dikirim → diverifikasi admin → undangan tester diterima →
 * terhubung. Kolom Keterangan menyimpan catatan tindak lanjut admin.
 */
#[Layout('components.layouts.app')]
#[Title('Progres Akun')]
class AccountProgress extends Component
{
    /** Tahap, berurutan dari yang paling awal. Kunci => label. */
    public const STAGES = [
        'no_account' => 'Belum ada akun operator',
        'not_submitted' => 'Belum kirim username',
        'pending' => 'Menunggu verifikasi',
        'rejected' => 'Username ditolak',
        'verified' => 'Terverifikasi, undangan belum diterima',
        'invite_accepted' => 'Undangan diterima, belum terhubung',
        'reconnect' => 'Perlu hubungkan ulang',
        'connected' => 'Terhubung',
    ];

    /** Lima langkah yang ditampilkan sebagai kolom centang. */
    public const STEPS = [
        'account' => 'Akun operator',
        'submitted' => 'Kirim username',
        'verified' => 'Terverifikasi',
        'invite' => 'Terima undangan',
        'connected' => 'Terhubung',
    ];

    #[Url(as: 'tahap')]
    public string $stage = '';

    #[Url(as: 'q')]
    public string $search = '';

    public ?string $editingNoteId = null;

    public string $noteDraft = '';

    /**
     * Satu baris per OPD aktif beserta tahapnya.
     *
     * @return Collection<int, array{unit: OrganizationalUnit, operator: ?User, verification: ?InstagramVerification, instagram: ?SocialAccount, stage: string, steps: array<string, bool>}>
     */
    #[Computed]
    public function rows(): Collection
    {
        $units = OrganizationalUnit::active()
            ->with('progressNoteAuthor')
            ->orderBy('name')
            ->get();

        $operators = User::role('operator-opd')
            ->whereNotNull('organizational_unit_id')
            ->orderBy('created_at')
            ->get()
            ->unique('organizational_unit_id')
            ->keyBy('organizational_unit_id');

        // Pengajuan terbaru per OPD — yang menentukan tahap saat ini.
        $verifications = InstagramVerification::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->unique('organizational_unit_id')
            ->keyBy('organizational_unit_id');

        // Akun Instagram per OPD; yang berstatus terhubung didahulukan.
        $instagram = SocialAccount::platform(SocialAccount::PLATFORM_INSTAGRAM)
            ->get()
            ->sortBy(fn (SocialAccount $a) => $a->status === SocialAccount::STATUS_CONNECTED ? 0 : 1)
            ->unique('organizational_unit_id')
            ->keyBy('organizational_unit_id');

        return $units->map(function (OrganizationalUnit $unit) use ($operators, $verifications, $instagram) {
            $operator = $operators->get($unit->id);
            $verification = $verifications->get($unit->id);
            $account = $instagram->get($unit->id);

            $stage = self::stageFor($operator, $verification, $account);
            $connected = $stage === 'connected';
            $pernahTerhubung = $account !== null;

            return [
                'unit' => $unit,
                'operator' => $operator,
                'verification' => $verification,
                'instagram' => $account,
                'stage' => $stage,
                'steps' => [
                    'account' => $operator !== null || $verification !== null || $pernahTerhubung,
                    'submitted' => $verification !== null || $pernahTerhubung,
                    'verified' => ($verification?->isVerified() ?? false) || $pernahTerhubung,
                    'invite' => ($verification?->isReadyToConnect() ?? false) || $pernahTerhubung,
                    'connected' => $connected,
                ],
            ];
        });
    }

    public static function stageFor(?User $operator, ?InstagramVerification $verification, ?SocialAccount $instagram): string
    {
        return match (true) {
            $instagram?->status === SocialAccount::STATUS_CONNECTED => 'connected',
            $instagram !== null => 'reconnect',
            $verification?->isReadyToConnect() ?? false => 'invite_accepted',
            $verification?->isVerified() ?? false => 'verified',
            $verification?->isRejected() ?? false => 'rejected',
            $verification?->isPending() ?? false => 'pending',
            $operator !== null => 'not_submitted',
            default => 'no_account',
        };
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function filteredRows(): Collection
    {
        $cari = mb_strtolower(trim($this->search));

        return $this->rows
            ->when($this->stage !== '', fn ($rows) => $rows->where('stage', $this->stage))
            ->when($cari !== '', fn ($rows) => $rows->filter(fn ($row) => str_contains(mb_strtolower($row['unit']->name), $cari)
                || str_contains(mb_strtolower((string) $row['verification']?->username), $cari)
                || str_contains(mb_strtolower((string) $row['operator']?->email), $cari)))
            ->values();
    }

    /** @return array{total: int, submitted: int, verified: int, connected: int} */
    #[Computed]
    public function tally(): array
    {
        $rows = $this->rows;

        return [
            'total' => $rows->count(),
            'submitted' => $rows->where('steps.submitted', true)->count(),
            'verified' => $rows->where('steps.verified', true)->count(),
            'connected' => $rows->where('steps.connected', true)->count(),
        ];
    }

    public function editNote(string $unitId): void
    {
        $this->authorizeNotes();

        $this->editingNoteId = $unitId;
        $this->noteDraft = (string) OrganizationalUnit::findOrFail($unitId)->progress_note;
        $this->resetErrorBag();
    }

    public function cancelNote(): void
    {
        $this->reset('editingNoteId', 'noteDraft');
        $this->resetErrorBag();
    }

    public function saveNote(): void
    {
        $this->authorizeNotes();

        $this->validate(
            ['noteDraft' => ['nullable', 'string', 'max:1000']],
            ['noteDraft.max' => 'Keterangan maksimal 1.000 karakter.'],
        );

        $unit = OrganizationalUnit::findOrFail($this->editingNoteId);
        $isi = trim($this->noteDraft);

        $unit->update([
            'progress_note' => $isi === '' ? null : $isi,
            'progress_note_updated_at' => now(),
            'progress_note_updated_by' => auth()->id(),
        ]);

        $this->reset('editingNoteId', 'noteDraft');
        unset($this->rows, $this->filteredRows);

        $this->dispatch('toast', type: 'success', message: "Keterangan {$unit->name} disimpan.");
    }

    private function authorizeNotes(): void
    {
        abort_unless(auth()->user()->can('manage-organizational-units'), 403);
    }

    public function render()
    {
        return view('livewire.admin.account-progress', [
            'stageOptions' => ['' => 'Semua tahap'] + self::STAGES,
        ]);
    }
}
