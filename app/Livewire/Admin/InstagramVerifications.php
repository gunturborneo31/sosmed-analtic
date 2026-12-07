<?php

namespace App\Livewire\Admin;

use App\Models\InstagramVerification;
use App\Services\Meta\InstagramProfileChecker;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Antrean username Instagram yang diajukan operator OPD.
 *
 * Admin mendaftarkan tiap username sebagai Instagram Tester di dashboard Meta,
 * lalu menandainya terverifikasi di sini. Setelah itu operator OPD tersebut
 * bisa memakai Instagram Business Login.
 */
#[Layout('components.layouts.app')]
#[Title('Verifikasi Instagram')]
class InstagramVerifications extends Component
{
    use WithPagination;

    #[Url(as: 'status')]
    public string $status = InstagramVerification::STATUS_PENDING;

    /** Pengajuan yang sedang ditolak, beserta catatan untuk operator. */
    public ?string $rejectingId = null;

    public string $rejectNote = '';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /** @return LengthAwarePaginator<int, InstagramVerification> */
    #[Computed]
    public function verifications(): LengthAwarePaginator
    {
        return InstagramVerification::query()
            ->with(['organizationalUnit', 'requester', 'reviewer'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest('created_at')
            ->paginate(25);
    }

    /** @return array<string, int> */
    #[Computed]
    public function tally(): array
    {
        return InstagramVerification::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();
    }

    public function verify(string $id): void
    {
        $this->authorizeManage();

        $verifikasi = InstagramVerification::with('organizationalUnit')->findOrFail($id);

        $verifikasi->update([
            'status' => InstagramVerification::STATUS_VERIFIED,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'admin_note' => null,
            'invite_accepted_at' => null,
        ]);

        unset($this->verifications, $this->tally);

        $this->dispatch('toast', type: 'success', message: "@{$verifikasi->username} ({$verifikasi->organizationalUnit?->name}) terverifikasi. Operator sekarang bisa menghubungkan Instagram.");
    }

    public function startReject(string $id): void
    {
        $this->authorizeManage();

        $this->rejectingId = $id;
        $this->rejectNote = '';
        $this->resetErrorBag();
    }

    public function cancelReject(): void
    {
        $this->reset('rejectingId', 'rejectNote');
    }

    public function reject(): void
    {
        $this->authorizeManage();

        $this->validate(
            ['rejectNote' => ['required', 'string', 'max:500']],
            ['rejectNote.required' => 'Tulis alasan penolakan supaya operator tahu apa yang harus diperbaiki.'],
        );

        $verifikasi = InstagramVerification::findOrFail($this->rejectingId);

        $verifikasi->update([
            'status' => InstagramVerification::STATUS_REJECTED,
            'invite_accepted_at' => null,
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'admin_note' => trim($this->rejectNote),
        ]);

        $this->reset('rejectingId', 'rejectNote');
        unset($this->verifications, $this->tally);

        $this->dispatch('toast', type: 'success', message: "Pengajuan @{$verifikasi->username} ditolak.");
    }

    /** Kembalikan ke antrean, mis. bila salah menandai terverifikasi. */
    public function revertToPending(string $id): void
    {
        $this->authorizeManage();

        InstagramVerification::findOrFail($id)->update([
            'status' => InstagramVerification::STATUS_PENDING,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'admin_note' => null,
            'invite_accepted_at' => null,
        ]);

        unset($this->verifications, $this->tally);

        $this->dispatch('toast', type: 'success', message: 'Pengajuan dikembalikan ke status menunggu verifikasi.');
    }

    public function recheck(string $id, InstagramProfileChecker $checker): void
    {
        $this->authorizeManage();

        $verifikasi = InstagramVerification::findOrFail($id);

        $verifikasi->update([
            'url_check' => $checker->check($verifikasi->username),
            'url_checked_at' => now(),
        ]);

        unset($this->verifications);
    }

    /**
     * Route sudah dijaga middleware, tapi aksi Livewire bisa dipanggil langsung
     * tanpa melewatinya — penjagaan diulang di sini sebagai lapis kedua.
     */
    private function authorizeManage(): void
    {
        abort_unless(auth()->user()->can('manage-organizational-units'), 403);
    }

    public function render()
    {
        return view('livewire.admin.instagram-verifications', [
            'statuses' => [
                InstagramVerification::STATUS_PENDING => 'Menunggu verifikasi',
                InstagramVerification::STATUS_VERIFIED => 'Terverifikasi',
                InstagramVerification::STATUS_REJECTED => 'Ditolak',
                '' => 'Semua status',
            ],
        ]);
    }
}
