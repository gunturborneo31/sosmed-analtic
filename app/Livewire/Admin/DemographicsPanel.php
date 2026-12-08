<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\HasAnalyticsFilters;
use App\Models\OrganizationalUnit;
use App\Models\SocialAccount;
use App\Services\Analytics\AccountScope;
use App\Services\Analytics\AudienceAnalytics;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Demografi Audiens')]
class DemographicsPanel extends Component
{
    use HasAnalyticsFilters;

    /** OPD yang dilihat; kosong berarti akumulasi seluruh Kutai Timur. */
    #[Url(as: 'opd')]
    public string $unit = '';

    #[Computed]
    public function snapshotDate(): ?string
    {
        return AudienceAnalytics::make($this->period(), $this->scope())->latestDate();
    }

    /**
     * Cakupan: akumulasi seluruh Kutai Timur, atau satu OPD bila dipilih.
     * Saringan jenis OPD tetap tidak dipakai di sini — pemilih OPD sudah
     * cukup, dua saringan bersamaan membingungkan.
     */
    public function scope(): AccountScope
    {
        return AccountScope::make()
            ->platform($this->platform)
            ->units($this->unitIds());
    }

    /**
     * ID OPD terpilih yang sah. Nilai dari query string yang tidak dikenali
     * diperlakukan sebagai akumulasi, bukan halaman kosong.
     *
     * @return list<string>
     */
    public function unitIds(): array
    {
        return $this->selectedUnit ? [$this->selectedUnit->id] : [];
    }

    #[Computed]
    public function selectedUnit(): ?OrganizationalUnit
    {
        return $this->unit !== '' ? OrganizationalUnit::active()->find($this->unit) : null;
    }

    public function updatedUnit(): void
    {
        unset($this->selectedUnit, $this->snapshotDate, $this->platforms);
    }

    public function resetFilters(): void
    {
        $this->reset('period', 'from', 'until', 'unitType', 'platform', 'unit');
    }

    /**
     * Kanal yang benar-benar dipakai, urut Instagram lalu Facebook.
     *
     * Demografi Instagram dan Facebook bisa berbeda jauh — usia pengikut
     * Instagram condong lebih muda. Menggabungkannya sejak awal menutupi
     * perbedaan itu, jadi tiap kanal ditampilkan sendiri lebih dulu.
     *
     * @return list<string>
     */
    #[Computed]
    public function platforms(): array
    {
        // Saat pengguna sudah menyaring ke satu platform, tidak perlu dipecah lagi.
        if ($this->platform !== '') {
            return [];
        }

        $dimiliki = SocialAccount::whereIn('id', AccountScope::make()->units($this->unitIds())->accountIds())
            ->distinct()
            ->pluck('platform')
            ->all();

        $ada = array_values(array_filter(
            [SocialAccount::PLATFORM_INSTAGRAM, SocialAccount::PLATFORM_FACEBOOK],
            fn (string $p): bool => in_array($p, $dimiliki, true),
        ));

        // Satu kanal saja tidak perlu dipisah dari gabungannya — angkanya sama.
        return count($ada) > 1 ? $ada : [];
    }

    public function isWebsitePlatform(): bool
    {
        return in_array($this->platform, ['website-opd', 'website-media-partner'], true);
    }

    public function isWebsitePlatformFor(string $platform): bool
    {
        return in_array($platform, ['website-opd', 'website-media-partner'], true);
    }

    public function websitePlatformLabel(): string
    {
        return $this->platform === 'website-media-partner'
            ? 'Website Media Partner'
            : 'Website OPD';
    }

    public function websiteAgeRangeLabel(): string
    {
        return 'Rentang usia yang dipakai untuk demografi website adalah 16–64 tahun. Data website diambil dari total views hasil scrape di halaman web terkait.';
    }

    public function render()
    {
        return view('livewire.admin.demographics-panel', [
            'platforms' => $this->platformOptions(),
            'unitOptions' => ['' => 'Semua OPD (akumulasi)'] + $this->unitOptions(),
            'unitId' => $this->selectedUnit?->id ?? '',
        ]);
    }
}
