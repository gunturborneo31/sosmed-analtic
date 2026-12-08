<?php

use App\Livewire\Operator\ConnectionStatus;
use App\Models\InstagramVerification;
use App\Models\OrganizationalUnit;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'services.meta.instagram_app_id' => '456',
        'services.meta.instagram_app_secret' => 'rahasia-ig',
    ]);

    $this->unit = OrganizationalUnit::factory()->kecamatan('Sangatta Utara')->create();
    $this->operator = operatorUser($this->unit);
});

it('merapikan username yang ditempel sebagai URL atau dengan @', function () {
    expect(InstagramVerification::normalizeUsername(' @Kec.SangattaUtara '))->toBe('kec.sangattautara')
        ->and(InstagramVerification::normalizeUsername('https://www.instagram.com/kec.sangattautara/?hl=id'))->toBe('kec.sangattautara')
        ->and(InstagramVerification::isValidUsername('kec..sangatta'))->toBeFalse()
        ->and(InstagramVerification::isValidUsername('.kecamatan'))->toBeFalse()
        ->and(InstagramVerification::isValidUsername('kec_sangatta.utara'))->toBeTrue();
});

it('memeriksa URL profil sebelum pengajuan dikirim', function () {
    Http::fake(['www.instagram.com/*' => Http::response('<html></html>', 200)]);

    Livewire::actingAs($this->operator)
        ->test(ConnectionStatus::class)
        ->set('igUsername', '@Kec.SangattaUtara')
        ->call('checkInstagram')
        ->assertSet('igCheck', InstagramVerification::URL_FOUND)
        ->assertSet('igUsername', 'kec.sangattautara')
        ->assertSee('URL tersedia');

    // Cek URL saja belum membuat pengajuan.
    expect(InstagramVerification::count())->toBe(0);
});

it('menolak mengirim username yang profilnya tidak ditemukan', function () {
    Http::fake(['www.instagram.com/*' => Http::response('', 404)]);

    Livewire::actingAs($this->operator)
        ->test(ConnectionStatus::class)
        ->set('igUsername', 'akun_yang_tidak_ada')
        ->call('submitInstagram')
        ->assertHasErrors('igUsername');

    expect(InstagramVerification::count())->toBe(0);
});

it('menolak format username yang tidak valid tanpa menghubungi Instagram', function () {
    Http::fake();

    Livewire::actingAs($this->operator)
        ->test(ConnectionStatus::class)
        ->set('igUsername', 'nama dengan spasi!')
        ->call('checkInstagram')
        ->assertHasErrors('igUsername');

    Http::assertNothingSent();
});

it('menyimpan pengajuan dengan status menunggu verifikasi', function () {
    Http::fake(['www.instagram.com/*' => Http::response('<html></html>', 200)]);

    Livewire::actingAs($this->operator)
        ->test(ConnectionStatus::class)
        ->set('igUsername', 'kec.sangattautara')
        ->call('checkInstagram')
        ->call('submitInstagram')
        ->assertHasNoErrors()
        ->assertSee('Menunggu verifikasi');

    $v = InstagramVerification::sole();

    expect($v->username)->toBe('kec.sangattautara')
        ->and($v->status)->toBe(InstagramVerification::STATUS_PENDING)
        ->and($v->organizational_unit_id)->toBe($this->unit->id)
        ->and($v->requested_by)->toBe($this->operator->id)
        ->and($v->url_check)->toBe(InstagramVerification::URL_FOUND);
});

it('tetap menerima pengajuan bila Instagram tidak bisa diperiksa otomatis', function () {
    Http::fake(['www.instagram.com/*' => Http::response('', 429)]);

    Livewire::actingAs($this->operator)
        ->test(ConnectionStatus::class)
        ->set('igUsername', 'kec.sangattautara')
        ->call('checkInstagram')
        ->assertSee('belum bisa diperiksa otomatis')
        ->call('submitInstagram')
        ->assertHasNoErrors();

    expect(InstagramVerification::sole()->url_check)->toBe(InstagramVerification::URL_UNKNOWN);
});

it('mengganti isi pengajuan yang masih menunggu, bukan menumpuknya', function () {
    Http::fake(['www.instagram.com/*' => Http::response('<html></html>', 200)]);

    InstagramVerification::create([
        'organizational_unit_id' => $this->unit->id,
        'username' => 'salah.ketik',
        'status' => InstagramVerification::STATUS_PENDING,
    ]);

    Livewire::actingAs($this->operator)
        ->test(ConnectionStatus::class)
        ->call('editInstagram')
        ->set('igUsername', 'kec.sangattautara')
        ->call('checkInstagram')
        ->call('submitInstagram');

    expect(InstagramVerification::count())->toBe(1)
        ->and(InstagramVerification::sole()->username)->toBe('kec.sangattautara');
});

it('membuka tautan Instagram Login hanya setelah terverifikasi', function () {
    $pending = InstagramVerification::create([
        'organizational_unit_id' => $this->unit->id,
        'username' => 'kec.sangattautara',
        'status' => InstagramVerification::STATUS_PENDING,
    ]);

    $html = Livewire::actingAs($this->operator)->test(ConnectionStatus::class)->html();
    expect($html)->not->toContain(route('oauth.instagram.redirect'));

    $pending->update(['status' => InstagramVerification::STATUS_VERIFIED]);

    // Terverifikasi saja belum cukup: undangan tester harus diterima dulu.
    $html = Livewire::actingAs($this->operator)->test(ConnectionStatus::class)->html();
    expect($html)->not->toContain(route('oauth.instagram.redirect'))
        ->and($html)->toContain(InstagramVerification::TESTER_INVITES_URL)
        ->and($html)->toContain('Saya sudah menerima undangan');

    $pending->update(['invite_accepted_at' => now()]);

    $html = Livewire::actingAs($this->operator)->test(ConnectionStatus::class)->html();
    expect($html)->toContain(route('oauth.instagram.redirect'))
        ->and($html)->toContain('Terverifikasi');
});

it('membuka tombol Instagram setelah operator mengonfirmasi undangan tester', function () {
    $verifikasi = InstagramVerification::create([
        'organizational_unit_id' => $this->unit->id,
        'username' => 'kec.sangattautara',
        'status' => InstagramVerification::STATUS_VERIFIED,
    ]);

    Livewire::actingAs($this->operator)
        ->test(ConnectionStatus::class)
        ->call('confirmInviteAccepted')
        ->assertSee(route('oauth.instagram.redirect'), false);

    expect($verifikasi->fresh()->invite_accepted_at)->not->toBeNull();

    // Bila Meta masih menolak, operator bisa kembali ke langkah undangan.
    Livewire::actingAs($this->operator)
        ->test(ConnectionStatus::class)
        ->call('reopenInvite')
        ->assertDontSee(route('oauth.instagram.redirect'), false);

    expect($verifikasi->fresh()->invite_accepted_at)->toBeNull();
});

it('mengabaikan konfirmasi undangan selama username belum terverifikasi', function () {
    $pending = InstagramVerification::create([
        'organizational_unit_id' => $this->unit->id,
        'username' => 'kec.sangattautara',
        'status' => InstagramVerification::STATUS_PENDING,
    ]);

    Livewire::actingAs($this->operator)->test(ConnectionStatus::class)->call('confirmInviteAccepted');

    expect($pending->fresh()->invite_accepted_at)->toBeNull();
});

it('mencatat tahap 1 saat operator membuka undangan tester', function () {
    $verifikasi = InstagramVerification::create([
        'organizational_unit_id' => $this->unit->id,
        'username' => 'kec.sangattautara',
        'status' => InstagramVerification::STATUS_VERIFIED,
    ]);

    Livewire::actingAs($this->operator)->test(ConnectionStatus::class)->call('markInviteOpened');

    $dibuka = $verifikasi->fresh()->invite_opened_at;
    expect($dibuka)->not->toBeNull();

    // Membuka ulang tidak menggeser waktu pertama kali dibuka.
    $this->travel(1)->hours();
    Livewire::actingAs($this->operator)->test(ConnectionStatus::class)->call('markInviteOpened');

    expect($verifikasi->fresh()->invite_opened_at->equalTo($dibuka))->toBeTrue();
});

it('tidak mencatat tahap 1 selama username belum terverifikasi', function () {
    $pending = InstagramVerification::create([
        'organizational_unit_id' => $this->unit->id,
        'username' => 'kec.sangattautara',
        'status' => InstagramVerification::STATUS_PENDING,
    ]);

    Livewire::actingAs($this->operator)->test(ConnectionStatus::class)->call('markInviteOpened');

    expect($pending->fresh()->invite_opened_at)->toBeNull();
});
