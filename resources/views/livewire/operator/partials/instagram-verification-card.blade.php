{{--
    Kartu Instagram di modal "Hubungkan akun media sosial".

    Instagram Login baru terbuka setelah (1) username instansi diverifikasi admin
    (didaftarkan sebagai Instagram Tester di dashboard Meta) dan (2) operator
    menerima undangan tester di instagram.com/accounts/manage_access. Sebelum itu
    kartu ini berisi formulir pengajuan atau langkah menerima undangan.
--}}
@php
    use App\Models\InstagramVerification;
    use App\Support\SocialPlatform;

    $verifikasi = $this->instagramVerification;
    $siapLogin = $this->instagramLoginReady && $this->instagramVerified && ! $this->editingInstagram;
    $tampilkanForm = $this->instagramLoginReady
        && ($this->editingInstagram || $verifikasi === null || $verifikasi->isRejected());
    $usernameDicek = $this->igCheckedUsername;
    $hasilCek = $usernameDicek === InstagramVerification::normalizeUsername($this->igUsername) ? $this->igCheck : null;
@endphp

@if ($siapLogin && ! $verifikasi->isReadyToConnect())
    {{-- Langkah antara: undangan Instagram Tester harus diterima dulu, kalau
         tidak Meta menolak dengan "Peran developer tidak memadai". --}}
    <div class="rounded-2xl border border-hairline p-4" x-data="{ dibuka: @js($verifikasi->invite_opened_at !== null) }">
        <div class="flex items-start gap-4">
            <x-platform-badge platform="instagram" size="size-11" />

            <div class="min-w-0 flex-1">
                <p class="font-display text-sm font-semibold {{ SocialPlatform::textClass('instagram') }}">Instagram</p>
                <p class="mt-2 flex flex-wrap items-center gap-2">
                    <x-badge tone="success">Terverifikasi</x-badge>
                    <span class="font-mono text-[11px] {{ SocialPlatform::textClass('instagram') }}">{{ '@'.$verifikasi->username }}</span>
                </p>
                <p class="mt-2 text-xs text-ink">
                    Satu langkah lagi: terima undangan <span class="font-medium">Instagram Tester</span> dari aplikasi ini.
                </p>
            </div>
        </div>

        <ol class="mt-4 space-y-3">
            <li class="rounded-xl border border-hairline bg-surface-sunken px-3.5 py-3">
                <p class="text-xs font-semibold text-ink">1. Terima undangan di Instagram</p>
                <p class="mt-1 text-[11px] leading-relaxed text-ink-muted">
                    Pastikan browser ini login Instagram sebagai <span class="font-mono">{{ '@'.$verifikasi->username }}</span>.
                    Di halaman yang terbuka, pilih tab <span class="font-medium">Tester Invites</span> lalu klik <span class="font-medium">Accept</span>.
                </p>
                <x-button
                    size="sm"
                    :href="InstagramVerification::TESTER_INVITES_URL"
                    target="_blank"
                    rel="noopener"
                    x-on:click="dibuka = true; $wire.markInviteOpened()"
                    class="mt-2.5"
                >
                    Buka undangan tester di Instagram
                </x-button>
                <p class="mt-2 text-[11px] leading-relaxed text-ink-muted">
                    Undangan belum ada? Hubungi admin Diskominfo — kemungkinan username belum didaftarkan di Meta.
                </p>
            </li>

            <li class="rounded-xl border border-hairline px-3.5 py-3">
                <p class="text-xs font-semibold text-ink">2. Konfirmasi</p>
                <p class="mt-1 text-[11px] leading-relaxed text-ink-muted">
                    Setelah klik Accept di Instagram, kembali ke sini. Tombol Hubungkan Instagram akan muncul.
                </p>
                <x-button
                    variant="secondary"
                    size="sm"
                    wire:click="confirmInviteAccepted"
                    wire:loading.attr="disabled"
                    wire:target="confirmInviteAccepted"
                    x-bind:disabled="! dibuka"
                    class="mt-2.5"
                >
                    Saya sudah menerima undangan
                </x-button>
                <p x-show="! dibuka" class="mt-1.5 text-[11px] text-ink-muted">Aktif setelah kamu membuka undangan di langkah 1.</p>
            </li>
        </ol>
    </div>

    <button
        type="button"
        wire:click="editInstagram"
        class="-mt-1 block w-full text-right text-[11px] font-medium text-ink-muted transition hover:text-brand-700"
    >
        Ganti username Instagram
    </button>
@elseif ($siapLogin)
    <a
        href="{{ route('oauth.instagram.redirect') }}"
        class="group/pilih flex items-start gap-4 rounded-2xl border border-hairline p-4 transition hover:border-brand-300 hover:bg-surface-sunken"
    >
        <x-platform-badge platform="instagram" size="size-11" />

        <div class="min-w-0 flex-1">
            <p class="font-display text-sm font-semibold {{ SocialPlatform::textClass('instagram') }}">Instagram</p>
            <p class="mt-0.5 text-xs text-ink">Masuk dengan akun Instagram instansi.</p>

            <p class="mt-2 flex flex-wrap items-center gap-2">
                <x-badge tone="success">Terverifikasi</x-badge>
                <span class="font-mono text-[11px] {{ SocialPlatform::textClass('instagram') }}">{{ '@'.$verifikasi->username }}</span>
            </p>

            <ul class="mt-2 space-y-1">
                <li class="flex gap-1.5 text-[11px] leading-relaxed text-ink-muted">
                    <span aria-hidden="true">&bull;</span>
                    <span>Browser ini harus sedang login Instagram sebagai <span class="font-mono">{{ '@'.$verifikasi->username }}</span>, bukan akun pribadi.</span>
                </li>
                <li class="flex gap-1.5 text-[11px] leading-relaxed text-ink-muted">
                    <span aria-hidden="true">&bull;</span>
                    <span>Undangan Instagram Tester sudah diterima.</span>
                </li>
            </ul>
        </div>

        <x-icon
            name="panah-kiri"
            class="mt-1 size-4 rotate-180 shrink-0 text-ink-muted transition group-hover/pilih:text-brand-700"
        />
    </a>

    <div class="-mt-1 flex flex-wrap items-center justify-between gap-2 text-[11px] font-medium">
        <button type="button" wire:click="reopenInvite" class="text-ink-muted transition hover:text-brand-700">
            Muncul "Peran developer tidak memadai"? Terima ulang undangan
        </button>
        <button type="button" wire:click="editInstagram" class="text-ink-muted transition hover:text-brand-700">
            Ganti username Instagram
        </button>
    </div>
@else
    <div @class([
        'rounded-2xl border p-4',
        'border-hairline' => $this->instagramLoginReady,
        'border-hairline opacity-55' => ! $this->instagramLoginReady,
    ])>
        <div class="flex items-start gap-4">
            <x-platform-badge platform="instagram" size="size-11" />

            <div class="min-w-0 flex-1">
                <p class="font-display text-sm font-semibold {{ SocialPlatform::textClass('instagram') }}">Instagram</p>
                <p class="mt-0.5 text-xs text-ink">
                    Isi username Instagram instansi dulu. Setelah diverifikasi admin Diskominfo,
                    kamu bisa langsung menghubungkannya.
                </p>

                <ul class="mt-2 space-y-1">
                    <li class="flex gap-1.5 text-[11px] leading-relaxed text-ink-muted">
                        <span aria-hidden="true">&bull;</span>
                        <span>Akun bertipe Business atau Creator — akun personal tidak punya data insight sama sekali.</span>
                    </li>
                    <li class="flex gap-1.5 text-[11px] leading-relaxed text-ink-muted">
                        <span aria-hidden="true">&bull;</span>
                        <span>Tidak perlu Facebook Page.</span>
                    </li>
                </ul>

                @unless ($this->instagramLoginReady)
                    <p class="mt-2 text-[11px] font-medium text-warning">Kredensial untuk jalur ini belum diisi di .env.</p>
                @endunless
            </div>
        </div>

        {{-- Status pengajuan yang sedang berjalan --}}
        @if ($verifikasi?->isPending() && ! $this->editingInstagram)
            <div class="mt-4 rounded-xl border border-warning/25 bg-warning/10 px-3.5 py-3">
                <p class="flex flex-wrap items-center gap-2 text-xs font-medium text-warning">
                    <x-badge tone="warning">Menunggu verifikasi</x-badge>
                    <span class="font-mono">{{ '@'.$verifikasi->username }}</span>
                </p>
                <p class="mt-1.5 text-[11px] leading-relaxed text-ink">
                    Admin Diskominfo akan mendaftarkan username ini di Meta. Setelah statusnya
                    <span class="font-medium">Terverifikasi</span>, tombol Instagram di sini akan aktif.
                </p>
                <button
                    type="button"
                    wire:click="editInstagram"
                    class="mt-2 text-[11px] font-medium text-brand-700 hover:underline"
                >
                    Salah ketik? Ganti username
                </button>
            </div>
        @endif

        @if ($verifikasi?->isRejected() && ! $this->editingInstagram)
            <div class="mt-4 rounded-xl border border-danger/20 bg-danger/10 px-3.5 py-3">
                <p class="flex flex-wrap items-center gap-2 text-xs font-medium text-danger">
                    <x-badge tone="danger">Ditolak</x-badge>
                    <span class="font-mono">{{ '@'.$verifikasi->username }}</span>
                </p>
                @if ($verifikasi->admin_note)
                    <p class="mt-1.5 text-[11px] leading-relaxed text-ink">Catatan admin: {{ $verifikasi->admin_note }}</p>
                @endif
                <p class="mt-1.5 text-[11px] leading-relaxed text-ink">Perbaiki username di bawah, lalu kirim ulang.</p>
            </div>
        @endif

        {{-- Formulir pengajuan --}}
        @if ($tampilkanForm)
            <div class="mt-4 space-y-3">
                <div class="flex items-end gap-2">
                    <div class="min-w-0 flex-1">
                        <x-input
                            label="Username Instagram instansi"
                            name="igUsername"
                            wire:model.live.debounce.400ms="igUsername"
                            wire:keydown.enter.prevent="checkInstagram"
                            placeholder="contoh: diskominfokutim"
                            autocomplete="off"
                            autocapitalize="off"
                            spellcheck="false"
                        />
                    </div>
                    <x-button
                        variant="secondary"
                        wire:click="checkInstagram"
                        wire:loading.attr="disabled"
                        wire:target="checkInstagram"
                        class="shrink-0"
                    >
                        <span wire:loading.remove wire:target="checkInstagram">Cek URL</span>
                        <span wire:loading wire:target="checkInstagram">Memeriksa…</span>
                    </x-button>
                </div>

                @if ($hasilCek === InstagramVerification::URL_FOUND)
                    <p class="rounded-xl border border-success/20 bg-success/10 px-3.5 py-2.5 text-[11px] leading-relaxed text-success">
                        URL tersedia:
                        <a href="{{ InstagramVerification::profileUrlFor($usernameDicek) }}" target="_blank" rel="noopener" class="font-mono font-medium underline">instagram.com/{{ $usernameDicek }}</a>
                        — buka tautannya untuk memastikan ini akun instansimu.
                    </p>
                @elseif ($hasilCek === InstagramVerification::URL_NOT_FOUND)
                    <p class="rounded-xl border border-danger/20 bg-danger/10 px-3.5 py-2.5 text-[11px] leading-relaxed text-danger">
                        Profil <span class="font-mono font-medium">instagram.com/{{ $usernameDicek }}</span> tidak ditemukan.
                        Periksa lagi ejaan username-nya.
                    </p>
                @elseif ($hasilCek === InstagramVerification::URL_UNKNOWN)
                    <p class="rounded-xl border border-warning/25 bg-warning/10 px-3.5 py-2.5 text-[11px] leading-relaxed text-warning">
                        Instagram belum bisa diperiksa otomatis saat ini. Buka
                        <a href="{{ InstagramVerification::profileUrlFor($usernameDicek) }}" target="_blank" rel="noopener" class="font-mono font-medium underline">instagram.com/{{ $usernameDicek }}</a>
                        untuk memastikan sendiri. Kamu tetap bisa mengirimnya; admin akan memeriksa ulang.
                    </p>
                @endif

                <div class="flex items-center justify-end gap-2">
                    @if ($this->editingInstagram)
                        <x-button variant="ghost" size="sm" wire:click="cancelEditInstagram">Batal</x-button>
                    @endif
                    <x-button
                        size="sm"
                        wire:click="submitInstagram"
                        wire:loading.attr="disabled"
                        wire:target="submitInstagram"
                        :disabled="$hasilCek === null || $hasilCek === InstagramVerification::URL_NOT_FOUND"
                    >
                        Kirim untuk verifikasi
                    </x-button>
                </div>

                @if ($hasilCek === null)
                    <p class="text-right text-[11px] text-ink-muted">Klik <span class="font-medium">Cek URL</span> dulu sebelum mengirim.</p>
                @endif
            </div>
        @endif
    </div>
@endif
