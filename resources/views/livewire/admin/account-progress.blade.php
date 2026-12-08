@php
    use App\Livewire\Admin\AccountProgress;

    $nadaTahap = [
        'no_account' => 'neutral',
        'not_submitted' => 'neutral',
        'pending' => 'warning',
        'rejected' => 'danger',
        'verified' => 'brand',
        'invite_accepted' => 'brand',
        'reconnect' => 'danger',
        'connected' => 'success',
    ];
    $bolehCatat = auth()->user()->can('manage-organizational-units');
@endphp

<div class="space-y-6">
    <x-page-header
        title="Progres Akun"
        description="Sampai tahap mana setiap OPD menghubungkan Instagram, dari akun operator sampai terhubung."
    />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-tile :index="0" label="Perangkat daerah aktif" :value="number_format($this->tally['total'], 0, ',', '.')" />
        <x-stat-tile :index="1" label="Sudah kirim username" :value="number_format($this->tally['submitted'], 0, ',', '.')" />
        <x-stat-tile :index="2" label="Sudah terverifikasi" :value="number_format($this->tally['verified'], 0, ',', '.')" />
        <x-stat-tile :index="3" label="Terhubung lengkap" :value="number_format($this->tally['connected'], 0, ',', '.')" />
    </div>

    <div class="flex flex-wrap items-end gap-3 rounded-2xl border border-hairline bg-surface p-4 shadow-card">
        <x-select label="Tahap" wire:model.live="stage" :options="$stageOptions" class="min-w-64" />
        <div class="min-w-64 flex-1">
            <x-input label="Cari" name="search" wire:model.live.debounce.300ms="search"
                placeholder="Nama OPD, username Instagram, atau surel operator" />
        </div>
    </div>

    <x-card :padded="false">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1100px] text-sm">
                <thead>
                    <tr class="border-b border-hairline text-left text-[11px] uppercase tracking-[0.06em] text-ink-muted">
                        <th class="px-5 py-3 font-medium">Perangkat Daerah</th>
                        @foreach (AccountProgress::STEPS as $label)
                            <th class="w-24 px-2 py-3 text-center font-medium">{{ $label }}</th>
                        @endforeach
                        <th class="px-5 py-3 font-medium">Tahap saat ini</th>
                        <th class="w-80 px-5 py-3 font-medium">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-hairline">
                    @forelse ($this->filteredRows as $row)
                        @php $unit = $row['unit']; @endphp
                        <tr wire:key="progres-{{ $unit->id }}" class="align-top transition hover:bg-surface-sunken">
                            <td class="px-5 py-3">
                                <span class="block font-medium text-ink-strong">{{ $unit->name }}</span>
                                <span class="block font-mono text-[11px] text-ink-muted">{{ $row['operator']?->email ?? 'Belum ada akun operator' }}</span>
                                @if ($row['instagram'] || $row['verification'])
                                    <span class="block font-mono text-[11px] text-ink-muted">
                                        {{ '@'.($row['instagram']?->username ?? $row['verification']->username) }}
                                    </span>
                                @endif
                            </td>

                            @foreach (AccountProgress::STEPS as $kunci => $label)
                                <td class="px-2 py-3 text-center">
                                    @if ($row['steps'][$kunci])
                                        <span class="inline-flex size-6 items-center justify-center rounded-full bg-success/15 text-xs font-semibold text-success"
                                              title="{{ $label }}: sudah">✓<span class="sr-only">{{ $label }}: sudah</span></span>
                                    @else
                                        <span class="inline-flex size-6 items-center justify-center rounded-full border border-hairline text-xs text-ink-muted"
                                              title="{{ $label }}: belum">–<span class="sr-only">{{ $label }}: belum</span></span>
                                    @endif
                                </td>
                            @endforeach

                            <td class="px-5 py-3">
                                <x-badge :tone="$nadaTahap[$row['stage']]">{{ AccountProgress::STAGES[$row['stage']] }}</x-badge>
                                @if ($row['stage'] === 'rejected' && $row['verification']?->admin_note)
                                    <span class="mt-1 block max-w-56 text-[11px] text-ink-muted">Alasan: {{ $row['verification']->admin_note }}</span>
                                @endif
                                @if ($row['stage'] === 'connected' && $row['instagram']?->last_synced_at)
                                    <span class="mt-1 block text-[11px] text-ink-muted">Sinkron terakhir {{ $row['instagram']->last_synced_at->translatedFormat('j M, H:i') }}</span>
                                @elseif ($row['verification'] && ! $row['steps']['connected'])
                                    <span class="mt-1 block text-[11px] text-ink-muted">Dikirim {{ $row['verification']->created_at->translatedFormat('j M') }}</span>
                                @endif
                            </td>

                            <td class="px-5 py-3">
                                @if ($editingNoteId === $unit->id)
                                    <div class="space-y-2">
                                        <textarea wire:model="noteDraft" rows="3" maxlength="1000"
                                            aria-label="Keterangan {{ $unit->name }}"
                                            placeholder="mis. sudah ditelepon, menunggu akun diubah ke Profesional"
                                            class="block w-full rounded-xl border border-hairline bg-surface px-3 py-2 text-sm text-ink-strong focus:border-brand-500 focus:outline-none focus:ring-4 focus:ring-brand-500/12"></textarea>
                                        @error('noteDraft') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                                        <div class="flex justify-end gap-1">
                                            <x-button variant="ghost" size="sm" wire:click="cancelNote">Batal</x-button>
                                            <x-button size="sm" wire:click="saveNote">Simpan</x-button>
                                        </div>
                                    </div>
                                @else
                                    @if ($unit->progress_note)
                                        <p class="whitespace-pre-line text-sm text-ink">{{ $unit->progress_note }}</p>
                                        <span class="mt-1 block text-[11px] text-ink-muted">
                                            {{ $unit->progressNoteAuthor?->name ?? '—' }} · {{ $unit->progress_note_updated_at?->translatedFormat('j M, H:i') }}
                                        </span>
                                    @else
                                        <span class="text-sm text-ink-muted">—</span>
                                    @endif
                                    @if ($bolehCatat)
                                        <button type="button" wire:click="editNote('{{ $unit->id }}')"
                                            class="mt-1 block text-xs font-medium text-brand-700 hover:underline">
                                            {{ $unit->progress_note ? 'Ubah keterangan' : 'Tambah keterangan' }}
                                        </button>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count(AccountProgress::STEPS) + 3 }}">
                                <x-empty-state title="Tidak ada OPD" description="Tidak ada perangkat daerah yang cocok dengan filter ini." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</div>
