@php use App\Models\InstagramVerification; @endphp

<div class="space-y-6">
    <x-page-header
        title="Verifikasi Instagram"
        description="Username Instagram yang diajukan OPD sebelum boleh login lewat Instagram."
    />

    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-tile :index="0" label="Menunggu verifikasi" :value="number_format($this->tally['pending'] ?? 0, 0, ',', '.')" />
        <x-stat-tile :index="1" label="Terverifikasi" :value="number_format($this->tally['verified'] ?? 0, 0, ',', '.')" />
        <x-stat-tile :index="2" label="Ditolak" :value="number_format($this->tally['rejected'] ?? 0, 0, ',', '.')" />
    </div>

    <x-card title="Cara memverifikasi">
        <ol class="list-decimal space-y-1.5 pl-5 text-sm text-ink">
            <li>Buka profil Instagram yang diajukan dan pastikan itu akun resmi OPD tersebut.</li>
            <li>
                Di <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener" class="font-medium text-brand-700 hover:underline">developers.facebook.com</a>,
                buka aplikasinya → <span class="font-medium">App roles → Roles → Add People</span> → pilih
                <span class="font-medium">Instagram Tester</span> → isi username-nya.
            </li>
            <li>Klik <span class="font-medium">Tandai terverifikasi</span> di sini.</li>
            <li>
                Operator menerima undangan di <span class="font-mono text-xs">instagram.com/accounts/manage_access</span>
                (tab Tester Invites), lalu menghubungkan Instagram dari halaman Akun.
            </li>
        </ol>
    </x-card>

    <div class="flex flex-wrap items-end gap-3 rounded-2xl border border-hairline bg-surface p-4 shadow-card">
        <x-select label="Status" wire:model.live="status" :options="$statuses" class="min-w-56" />
    </div>

    <x-card :padded="false">
        <div class="overflow-x-auto">
            <table class="w-full min-w-3xl text-sm">
                <thead>
                    <tr class="border-b border-hairline text-left text-[11px] uppercase tracking-[0.06em] text-ink-muted">
                        <th class="px-5 py-3 font-medium">Perangkat Daerah</th>
                        <th class="px-5 py-3 font-medium">Username</th>
                        <th class="px-5 py-3 font-medium">Cek URL</th>
                        <th class="px-5 py-3 font-medium">Diajukan</th>
                        <th class="px-5 py-3 font-medium">Status</th>
                        <th class="px-5 py-3 font-medium">Tahapan operator</th>
                        <th class="px-5 py-3 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-hairline">
                    @forelse ($this->verifications as $v)
                        <tr wire:key="igv-{{ $v->id }}" class="align-top transition hover:bg-surface-sunken">
                            <td class="px-5 py-3">
                                <span class="block text-ink-strong">{{ $v->organizationalUnit?->name ?? '—' }}</span>
                                <span class="block text-[11px] text-ink-muted">{{ $v->requester?->name ?? '—' }}</span>
                            </td>
                            <td class="px-5 py-3">
                                <a href="{{ $v->profileUrl() }}" target="_blank" rel="noopener"
                                   class="font-mono text-xs font-medium text-brand-700 hover:underline">{{ '@'.$v->username }}</a>
                                <span class="block text-[11px] text-ink-muted">instagram.com/{{ $v->username }}</span>
                            </td>
                            <td class="px-5 py-3">
                                <x-badge :tone="match ($v->url_check) {
                                    InstagramVerification::URL_FOUND => 'success',
                                    InstagramVerification::URL_NOT_FOUND => 'danger',
                                    default => 'warning',
                                }">{{ match ($v->url_check) {
                                    InstagramVerification::URL_FOUND => 'URL tersedia',
                                    InstagramVerification::URL_NOT_FOUND => 'Tidak ditemukan',
                                    default => 'Belum pasti',
                                } }}</x-badge>
                                <button type="button" wire:click="recheck('{{ $v->id }}')" wire:loading.attr="disabled"
                                        class="mt-1 block text-[11px] text-ink-muted hover:text-brand-700">Cek ulang</button>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono text-xs text-ink-muted">
                                {{ $v->created_at->translatedFormat('j M, H:i') }}
                            </td>
                            <td class="px-5 py-3">
                                <x-badge :tone="match ($v->status) {
                                    InstagramVerification::STATUS_VERIFIED => 'success',
                                    InstagramVerification::STATUS_REJECTED => 'danger',
                                    default => 'warning',
                                }">{{ match ($v->status) {
                                    InstagramVerification::STATUS_VERIFIED => 'Terverifikasi',
                                    InstagramVerification::STATUS_REJECTED => 'Ditolak',
                                    default => 'Menunggu verifikasi',
                                } }}</x-badge>
                                @if ($v->reviewer && $v->reviewed_at)
                                    <span class="mt-1 block text-[11px] text-ink-muted">
                                        {{ $v->reviewer->name }} · {{ $v->reviewed_at->translatedFormat('j M') }}
                                    </span>
                                @endif
                                @if ($v->admin_note)
                                    <span class="mt-1 block max-w-56 text-[11px] text-ink-muted">{{ $v->admin_note }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                @php
                                    $ig = $this->instagramByUnit->get($v->organizational_unit_id);
                                    $akun = $ig['account'] ?? null;
                                    $log = $ig['lastLog'] ?? null;
                                    $terhubung = $akun?->status === \App\Models\SocialAccount::STATUS_CONNECTED;
                                    $tahapan = [
                                        [
                                            'label' => '1. Buka undangan tester',
                                            'done' => $v->invite_opened_at !== null || $v->invite_accepted_at !== null || $akun !== null,
                                            'detail' => $v->invite_opened_at?->translatedFormat('j M, H:i'),
                                        ],
                                        [
                                            'label' => '2. Konfirmasi undangan diterima',
                                            'done' => $v->invite_accepted_at !== null || $akun !== null,
                                            'detail' => $v->invite_accepted_at?->translatedFormat('j M, H:i'),
                                        ],
                                        [
                                            'label' => 'Terhubung',
                                            'done' => $terhubung,
                                            'detail' => $akun ? ($terhubung ? '@'.$akun->username : 'perlu hubungkan ulang') : null,
                                        ],
                                        [
                                            'label' => 'Sinkron data',
                                            'done' => $akun?->last_synced_at !== null,
                                            'detail' => $akun?->last_synced_at
                                                ? 'terakhir '.$akun->last_synced_at->translatedFormat('j M, H:i')
                                                : ($log?->status === \App\Models\SyncLog::STATUS_FAILED ? 'gagal' : null),
                                        ],
                                    ];
                                @endphp
                                @if ($v->isVerified() || $akun)
                                    <ul class="space-y-1">
                                        @foreach ($tahapan as $t)
                                            <li class="flex items-start gap-2 text-[11px]">
                                                <span class="mt-0.5 inline-flex size-4 shrink-0 items-center justify-center rounded-full {{ $t['done'] ? 'bg-success/10 text-success' : 'border border-hairline text-ink-muted' }}">{{ $t['done'] ? '✓' : '–' }}</span>
                                                <span class="{{ $t['done'] ? 'text-ink' : 'text-ink-muted' }}">
                                                    {{ $t['label'] }}: <span class="font-medium">{{ $t['done'] ? 'sudah' : 'belum' }}</span>
                                                    @if ($t['detail'])
                                                        <span class="text-ink-muted">· {{ $t['detail'] }}</span>
                                                    @endif
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if ($log?->status === \App\Models\SyncLog::STATUS_FAILED)
                                        <span class="mt-1 block max-w-56 text-[11px] text-danger">Sinkron terakhir gagal{{ $log->message ? ': '.\Illuminate\Support\Str::limit($log->message, 80) : '' }}</span>
                                    @endif
                                @else
                                    <span class="text-[11px] text-ink-muted">Menunggu verifikasi admin</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-right">
                                @if ($rejectingId === $v->id)
                                    <div class="ml-auto max-w-72 space-y-2 text-left">
                                        <x-input
                                            label="Alasan penolakan"
                                            name="rejectNote"
                                            wire:model="rejectNote"
                                            placeholder="mis. bukan akun resmi OPD"
                                        />
                                        <div class="flex justify-end gap-1">
                                            <x-button variant="ghost" size="sm" wire:click="cancelReject">Batal</x-button>
                                            <x-button variant="danger" size="sm" wire:click="reject">Tolak</x-button>
                                        </div>
                                    </div>
                                @else
                                    <div class="flex flex-wrap justify-end gap-1">
                                        @if (! $v->isVerified())
                                            <x-button size="sm" wire:click="verify('{{ $v->id }}')"
                                                      wire:confirm="Sudah mendaftarkan {{ '@'.$v->username }} sebagai Instagram Tester di dashboard Meta?">
                                                Tandai terverifikasi
                                            </x-button>
                                        @endif
                                        @if (! $v->isRejected())
                                            <x-button variant="ghost-danger" size="sm" wire:click="startReject('{{ $v->id }}')">Tolak</x-button>
                                        @endif
                                        @if (! $v->isPending())
                                            <x-button variant="ghost" size="sm" wire:click="revertToPending('{{ $v->id }}')">Kembalikan ke antrean</x-button>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-empty-state
                                    title="Tidak ada pengajuan"
                                    description="Pengajuan username Instagram dari OPD akan muncul di sini."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->verifications->hasPages())
            <div class="border-t border-hairline px-5 py-3">{{ $this->verifications->links() }}</div>
        @endif
    </x-card>
</div>
