<?php

use App\Livewire\Admin\AgeSpectrum;
use App\Livewire\Admin\DemographicsPanel;
use App\Livewire\Admin\RegionDistribution;
use App\Livewire\Operator\OwnInsight;
use App\Models\AudienceBreakdown;
use App\Models\OrganizationalUnit;
use App\Models\SocialAccount;
use Livewire\Livewire;

/** OPD dengan satu akun Instagram berisi demografi usia dan kota. */
function opdBerdemografi(string $nama, int $usia2534, array $kota): OrganizationalUnit
{
    $unit = OrganizationalUnit::factory()->create(['name' => $nama]);
    $akun = SocialAccount::factory()->create(['organizational_unit_id' => $unit->id]);
    $tanggal = now()->subDay()->toDateString();

    AudienceBreakdown::factory()->create([
        'social_account_id' => $akun->id,
        'snapshot_date' => $tanggal,
        'dimension' => AudienceBreakdown::DIMENSION_AGE,
        'data' => ['25-34' => $usia2534],
    ]);

    AudienceBreakdown::factory()->create([
        'social_account_id' => $akun->id,
        'snapshot_date' => $tanggal,
        'dimension' => AudienceBreakdown::DIMENSION_CITY,
        'data' => $kota,
    ]);

    return $unit;
}

beforeEach(function () {
    $this->dinkes = opdBerdemografi('Dinas Kesehatan', 300, ['Sangatta, East Kalimantan' => 200]);
    $this->dishub = opdBerdemografi('Dinas Perhubungan', 100, ['Bontang, East Kalimantan' => 50]);
});

it('menampilkan pilihan OPD dengan akumulasi sebagai bawaan', function () {
    Livewire::actingAs(adminUser())
        ->test(DemographicsPanel::class)
        ->assertSee('Semua OPD (akumulasi)')
        ->assertSee('Dinas Kesehatan')
        ->assertSee('Akumulasi seluruh perangkat daerah');
});

it('menjumlahkan demografi seluruh OPD saat tidak ada OPD dipilih', function () {
    $usia = Livewire::actingAs(adminUser())
        ->test(AgeSpectrum::class, ['platform' => 'instagram'])
        ->get('highlight');

    expect($usia['total'])->toBe(400);
});

it('membatasi demografi ke satu OPD saat OPD dipilih', function () {
    $usia = Livewire::actingAs(adminUser())
        ->test(AgeSpectrum::class, ['platform' => 'instagram', 'unitId' => $this->dinkes->id])
        ->get('highlight');

    $kota = Livewire::actingAs(adminUser())
        ->test(RegionDistribution::class, ['unitId' => $this->dinkes->id])
        ->get('cities');

    expect($usia['total'])->toBe(300)
        ->and($kota->keys()->all())->toBe(['Sangatta, East Kalimantan']);
});

it('menyebut OPD terpilih di halaman dan meneruskannya ke grafik', function () {
    Livewire::actingAs(adminUser())
        ->test(DemographicsPanel::class)
        ->set('unit', $this->dishub->id)
        ->assertSee('Audiens Dinas Perhubungan')
        ->assertSet('selectedUnit.id', $this->dishub->id);
});

it('mengabaikan OPD tak dikenal di query string dan kembali ke akumulasi', function () {
    $c = Livewire::actingAs(adminUser())
        ->test(DemographicsPanel::class)
        ->set('unit', 'bukan-id');

    expect($c->instance()->unitIds())->toBe([]);
});

it('menampilkan sebaran wilayah di Insight operator, hanya untuk OPD-nya sendiri', function () {
    Livewire::actingAs(operatorUser($this->dinkes))
        ->test(OwnInsight::class)
        ->assertSee('Sebaran Wilayah')
        ->assertSee('Sangatta, East Kalimantan')
        ->assertDontSee('Bontang, East Kalimantan')
        ->assertSee('Usia Pengikut')
        ->assertSee('Gender Pengikut');
});
