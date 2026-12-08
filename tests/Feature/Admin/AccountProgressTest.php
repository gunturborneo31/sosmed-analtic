<?php

use App\Livewire\Admin\AccountProgress;
use App\Models\InstagramVerification;
use App\Models\OrganizationalUnit;
use App\Models\SocialAccount;
use Livewire\Livewire;

beforeEach(function () {
    $this->kominfo = OrganizationalUnit::factory()->create(['name' => 'Dinas Kominfo']);
    $this->admin = adminUser($this->kominfo);
});

function pengajuan(OrganizationalUnit $unit, string $status, bool $undanganDiterima = false): InstagramVerification
{
    return InstagramVerification::create([
        'organizational_unit_id' => $unit->id,
        'username' => 'ig.'.$unit->slug,
        'status' => $status,
        'url_check' => InstagramVerification::URL_FOUND,
        'invite_accepted_at' => $undanganDiterima ? now() : null,
    ]);
}

function tahapDari(OrganizationalUnit $unit): string
{
    return Livewire::actingAs(test()->admin)
        ->test(AccountProgress::class)
        ->instance()
        ->rows
        ->firstWhere('unit.id', $unit->id)['stage'];
}

it('menampilkan halaman progres akun kepada admin Diskominfo', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.account-progress'))
        ->assertOk()
        ->assertSee('Progres Akun')
        ->assertSee('Dinas Kominfo');
});

it('menolak operator OPD membuka laporan', function () {
    $this->actingAs(operatorUser())
        ->get(route('admin.account-progress'))
        ->assertForbidden();
});

it('menentukan tahap tiap OPD dari akun operator sampai terhubung', function () {
    $tanpaAkun = OrganizationalUnit::factory()->create();

    $belumKirim = OrganizationalUnit::factory()->create();
    operatorUser($belumKirim);

    $menunggu = OrganizationalUnit::factory()->create();
    pengajuan($menunggu, InstagramVerification::STATUS_PENDING);

    $ditolak = OrganizationalUnit::factory()->create();
    pengajuan($ditolak, InstagramVerification::STATUS_REJECTED);

    $terverifikasi = OrganizationalUnit::factory()->create();
    pengajuan($terverifikasi, InstagramVerification::STATUS_VERIFIED);

    $undangan = OrganizationalUnit::factory()->create();
    pengajuan($undangan, InstagramVerification::STATUS_VERIFIED, undanganDiterima: true);

    $terhubung = OrganizationalUnit::factory()->create();
    SocialAccount::factory()->create(['organizational_unit_id' => $terhubung->id]);

    $kedaluwarsa = OrganizationalUnit::factory()->create();
    SocialAccount::factory()->create(['organizational_unit_id' => $kedaluwarsa->id, 'status' => SocialAccount::STATUS_EXPIRED]);

    expect(tahapDari($tanpaAkun))->toBe('no_account')
        ->and(tahapDari($belumKirim))->toBe('not_submitted')
        ->and(tahapDari($menunggu))->toBe('pending')
        ->and(tahapDari($ditolak))->toBe('rejected')
        ->and(tahapDari($terverifikasi))->toBe('verified')
        ->and(tahapDari($undangan))->toBe('invite_accepted')
        ->and(tahapDari($terhubung))->toBe('connected')
        ->and(tahapDari($kedaluwarsa))->toBe('reconnect');
});

it('menghitung ringkasan kirim, verifikasi, dan terhubung', function () {
    pengajuan(OrganizationalUnit::factory()->create(), InstagramVerification::STATUS_PENDING);
    pengajuan(OrganizationalUnit::factory()->create(), InstagramVerification::STATUS_VERIFIED);
    SocialAccount::factory()->create();

    $tally = Livewire::actingAs($this->admin)->test(AccountProgress::class)->instance()->tally;

    // Dinas Kominfo + 3 OPD di atas.
    expect($tally)->toBe(['total' => 4, 'submitted' => 3, 'verified' => 2, 'connected' => 1]);
});

it('menyaring daftar berdasarkan tahap', function () {
    $menunggu = OrganizationalUnit::factory()->create(['name' => 'Dinas Menunggu']);
    pengajuan($menunggu, InstagramVerification::STATUS_PENDING);

    Livewire::actingAs($this->admin)
        ->test(AccountProgress::class)
        ->set('stage', 'pending')
        ->assertSee('Dinas Menunggu')
        ->assertDontSee('Dinas Kominfo');
});

it('menyimpan keterangan beserta penulis dan waktunya', function () {
    Livewire::actingAs($this->admin)
        ->test(AccountProgress::class)
        ->call('editNote', $this->kominfo->id)
        ->set('noteDraft', '  Sudah ditelepon, menunggu akun Profesional  ')
        ->call('saveNote')
        ->assertHasNoErrors()
        ->assertSee('Sudah ditelepon, menunggu akun Profesional');

    $unit = $this->kominfo->fresh();

    expect($unit->progress_note)->toBe('Sudah ditelepon, menunggu akun Profesional')
        ->and($unit->progress_note_updated_by)->toBe($this->admin->id)
        ->and($unit->progress_note_updated_at)->not->toBeNull();
});

it('mengosongkan keterangan bila isinya dihapus', function () {
    $this->kominfo->update(['progress_note' => 'lama']);

    Livewire::actingAs($this->admin)
        ->test(AccountProgress::class)
        ->call('editNote', $this->kominfo->id)
        ->set('noteDraft', '')
        ->call('saveNote');

    expect($this->kominfo->fresh()->progress_note)->toBeNull();
});
