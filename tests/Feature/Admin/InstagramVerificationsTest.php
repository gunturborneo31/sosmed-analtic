<?php

use App\Livewire\Admin\InstagramVerifications;
use App\Models\InstagramVerification;
use App\Models\OrganizationalUnit;
use Livewire\Livewire;

beforeEach(function () {
    $this->kominfo = OrganizationalUnit::factory()->create(['name' => 'Dinas Kominfo']);
    $this->kecamatan = OrganizationalUnit::factory()->kecamatan('Sangatta Utara')->create();

    $this->pengajuan = InstagramVerification::create([
        'organizational_unit_id' => $this->kecamatan->id,
        'username' => 'kec.sangattautara',
        'status' => InstagramVerification::STATUS_PENDING,
        'url_check' => InstagramVerification::URL_FOUND,
    ]);
});

it('menampilkan antrean pengajuan kepada admin Diskominfo', function () {
    $admin = userWithRole('admin-kominfo', $this->kominfo);

    $this->actingAs($admin)
        ->get(route('admin.instagram-verifications'))
        ->assertOk()
        ->assertSee('@kec.sangattautara')
        ->assertSee('Kecamatan Sangatta Utara')
        ->assertSee('Instagram Tester');
});

it('menutup halaman verifikasi dari operator OPD', function () {
    $operator = userWithRole('operator-opd', $this->kecamatan);

    $this->actingAs($operator)
        ->get(route('admin.instagram-verifications'))
        ->assertForbidden();
});

it('menandai pengajuan terverifikasi beserta siapa yang memverifikasi', function () {
    $admin = userWithRole('admin-kominfo', $this->kominfo);

    Livewire::actingAs($admin)
        ->test(InstagramVerifications::class)
        ->call('verify', $this->pengajuan->id);

    $this->pengajuan->refresh();

    expect($this->pengajuan->status)->toBe(InstagramVerification::STATUS_VERIFIED)
        ->and($this->pengajuan->reviewed_by)->toBe($admin->id)
        ->and($this->pengajuan->reviewed_at)->not->toBeNull();
});

it('mewajibkan alasan saat menolak pengajuan', function () {
    $admin = userWithRole('admin-kominfo', $this->kominfo);

    Livewire::actingAs($admin)
        ->test(InstagramVerifications::class)
        ->call('startReject', $this->pengajuan->id)
        ->call('reject')
        ->assertHasErrors('rejectNote')
        ->set('rejectNote', 'Bukan akun resmi kecamatan')
        ->call('reject')
        ->assertHasNoErrors();

    $this->pengajuan->refresh();

    expect($this->pengajuan->status)->toBe(InstagramVerification::STATUS_REJECTED)
        ->and($this->pengajuan->admin_note)->toBe('Bukan akun resmi kecamatan');
});

it('melarang operator memanggil aksi verifikasi langsung', function () {
    $operator = userWithRole('operator-opd', $this->kecamatan);

    Livewire::actingAs($operator)
        ->test(InstagramVerifications::class)
        ->call('verify', $this->pengajuan->id)
        ->assertForbidden();

    expect($this->pengajuan->refresh()->status)->toBe(InstagramVerification::STATUS_PENDING);
});

it('mengosongkan konfirmasi undangan saat pengajuan dikembalikan ke antrean', function () {
    $admin = userWithRole('admin-kominfo', $this->kominfo);
    $this->pengajuan->update([
        'status' => InstagramVerification::STATUS_VERIFIED,
        'invite_accepted_at' => now(),
    ]);

    Livewire::actingAs($admin)
        ->test(InstagramVerifications::class)
        ->call('revertToPending', $this->pengajuan->id);

    expect($this->pengajuan->fresh())
        ->status->toBe(InstagramVerification::STATUS_PENDING)
        ->invite_accepted_at->toBeNull();
});
