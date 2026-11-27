<?php

namespace Tests\Feature;

use App\Models\{Dosen, Peminjaman};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LanjutanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2030-01-07 08:00:00');
    }

    private function booking(Dosen $d, int $ruangan, string $mulai, string $selesai)
    {
        return $this->actingAs($d, 'dosen')->post(route('katalog-ruangan.store'), [
            'ruangan_id' => $ruangan, 'tanggal_waktu_peminjaman' => $mulai, 'waktu_pengembalian' => $selesai,
        ]);
    }

    public function test_booking_ruangan_tidak_boleh_bentrok(): void
    {
        $a = $this->dosen('a');
        $b = $this->dosen('b');
        $r = $this->ruangan()->id;
        $r2 = $this->ruangan()->id;

        $this->booking($a, $r, '2030-01-08T09:00', '11:00')->assertSessionHas('success');
        foreach ([['09:00', '11:00'], ['08:00', '09:30'], ['10:59', '12:00'], ['09:30', '10:00'], ['08:00', '12:00']] as [$m, $s]) {
            $this->booking($b, $r, "2030-01-08T$m", $s)->assertSessionHas('error');
        }
        $this->assertDatabaseCount('peminjamans', 1);

        // bersambung, ruangan lain, dan hari lain diperbolehkan
        $this->booking($b, $r, '2030-01-08T11:00', '12:00')->assertSessionHas('success');
        $this->booking($b, $r, '2030-01-08T07:00', '09:00')->assertSessionHas('success');
        $this->booking($b, $r2, '2030-01-08T09:00', '11:00')->assertSessionHas('success');
        $this->booking($b, $r, '2030-01-09T09:00', '11:00')->assertSessionHas('success');
    }

    public function test_peminjaman_barang_tidak_memblokir_ruangan(): void
    {
        $r = $this->ruangan()->id;
        $this->pinjam($this->mahasiswa(), [], ['ruangan_id' => $r, 'tanggal_waktu_peminjaman' => '2030-01-08 09:00', 'waktu_pengembalian' => '11:00']);
        $this->booking($this->dosen(), $r, '2030-01-08T09:00', '11:00')->assertSessionHas('success');
    }

    public function test_jam_booking_harus_masuk_akal(): void
    {
        $d = $this->dosen();
        $r = $this->ruangan()->id;
        $this->booking($d, $r, '2030-01-08T09:00', '09:00')->assertSessionHas('error');
        $this->booking($d, $r, '2030-01-08T09:00', '08:00')->assertSessionHas('error');
        $this->booking($d, $r, '2030-01-07T07:00', '09:00')->assertSessionHas('error');
        $this->assertDatabaseCount('peminjamans', 0);
    }

    public function test_staff_bisa_menolak_booking_dan_slotnya_bebas_lagi(): void
    {
        $staff = $this->admin('Staff');
        $d = $this->dosen('a');
        $r = $this->ruangan()->id;
        $this->booking($d, $r, '2030-01-08T09:00', '11:00');
        $p = Peminjaman::firstOrFail();

        $this->logoutAll();
        $this->actingAs($staff, 'admin')->get(route('verifikasi-peminjaman.index'))->assertSee('value="Ditolak"', false);
        $this->put(route('updatePersetujuanBarang', $p->id), ['persetujuan' => 'Ditolak'])->assertSessionHas('success');
        $this->assertSame('Ditolak', $p->fresh()->persetujuan);
        $this->assertDatabaseCount('pengembalians', 0);
        $this->serahkan($p, $staff)->assertSessionHas('error');

        $this->logoutAll();
        $this->actingAs($d, 'dosen')->get(route('informasi-peminjaman.index'))->assertOk()->assertSee('Ditolak');
        $this->booking($this->dosen('b'), $r, '2030-01-08T09:00', '11:00')->assertSessionHas('success');
    }

    public function test_peminjaman_barang_tidak_bisa_ditolak_lewat_tombol_ruangan(): void
    {
        $staff = $this->admin('Staff');
        $p = $this->pinjam($this->mahasiswa(), [[$this->barang(), 1, 'Diterima']]);
        $this->actingAs($staff, 'admin')->put(route('updatePersetujuanBarang', $p->id), ['persetujuan' => 'Ditolak'])->assertSessionHas('error');
        $this->assertSame('Belum Diserahkan', $p->fresh()->persetujuan);
    }

    public function test_link_reset_memakai_app_url_bukan_header_host(): void
    {
        config(['app.url' => 'https://silk.example.test']);
        $m = $this->mahasiswa();
        $this->post('http://evil.example/forgot-password', ['email' => $m->email]);
        $isi = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('https://silk.example.test/reset-password/', $isi);
        $this->assertStringNotContainsString('evil.example', $isi);
    }

    private function loginWeb(string $id, string $pass): void
    {
        $this->get(route('login.index'));
        $this->post(route('login.store'), ['identifier' => $id, 'password' => $pass, 'captcha' => session('captcha')]);
    }

    public function test_session_lain_keluar_setelah_password_berubah(): void
    {
        $m = $this->mahasiswa();
        $this->loginWeb($m->nim, 'rahasia123');
        $this->get(route('riwayat.index'))->assertOk();
        $this->assertAuthenticated('mahasiswa');

        // password diganti dari perangkat lain
        $m->forceFill(['password' => Hash::make('dariperangkatlain1')])->save();
        $this->app['auth']->forgetGuards();

        $this->get(route('katalog-ruangan.index'))->assertRedirect(route('login.index'));
        $this->app['auth']->forgetGuards();
        $this->assertGuest('mahasiswa');
    }

    public function test_session_yang_mengganti_password_tetap_login(): void
    {
        $m = $this->mahasiswa();
        $this->loginWeb($m->nim, 'rahasia123');
        $this->put(route('edit-password.update', $m->id), ['password_lama' => 'rahasia123', 'password' => 'barubaru123', 'konfirmasi_password' => 'barubaru123']);
        $this->app['auth']->forgetGuards();
        $this->get(route('katalog-ruangan.index'))->assertOk();
    }

    public function test_session_admin_lain_keluar_setelah_password_diubah(): void
    {
        $s = $this->admin('Staff');
        $this->loginWeb($s->username, 'rahasia123');
        $this->get(route('verifikasi-peminjaman.index'))->assertOk();
        $s->forceFill(['password' => Hash::make('diubahadmin1')])->save();
        $this->app['auth']->forgetGuards();
        $this->get(route('verifikasi-peminjaman.index'))->assertRedirect(route('login.index'));
    }

    public function test_route_api_informasi_dan_detail(): void
    {
        $m = $this->mahasiswa();
        $b = $this->barang();
        $this->pinjam($m, [[$b, 1, 'Diproses']]);
        $token = $m->createToken('t')->plainTextToken;
        $h = ['Authorization' => "Bearer $token"];

        $this->getJson('/api/informasi-peminjaman', $h)->assertOk()->assertJsonCount(1, 'peminjaman');
        $this->getJson('/api/beranda', $h)->assertOk();
        $this->getJson('/api/'.$b->nama_barang, $h)->assertOk()->assertJsonPath('data.id', $b->id);
        $this->postJson('/api/beranda', [], $h)->assertStatus(405);
    }

    public function test_file_sisa_dan_debug(): void
    {
        $this->assertFileDoesNotExist(base_path('fix_foto.php'));
        $this->assertFileDoesNotExist(base_path('test.php'));
        $this->assertMatchesRegularExpression('/^APP_DEBUG=false\r?$/m', file_get_contents(base_path('.env.example')));
    }
}
