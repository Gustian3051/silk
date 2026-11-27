<?php

namespace Tests\Feature;

use App\Models\{Dosen, Keranjang, Mahasiswa};
use Illuminate\Support\Facades\{DB, Hash, Mail};
use Tests\TestCase;

class KeamananTest extends TestCase
{
    public function test_env_example_tanpa_kredensial_email(): void
    {
        $env = file_get_contents(base_path('.env.example'));
        $this->assertMatchesRegularExpression('/^MAIL_USERNAME=(null)?\r?$/m', $env);
        $this->assertMatchesRegularExpression('/^MAIL_PASSWORD=(null)?\r?$/m', $env);
        $this->assertStringNotContainsString('@gmail.com', $env);
    }

    public function test_ganti_password_butuh_password_lama_dan_konfirmasi_cocok(): void
    {
        $m = $this->mahasiswa();
        $kirim = fn (array $d) => $this->actingAs($m, 'mahasiswa')->put(route('edit-password.update', $m->id), $d);

        $kirim(['password_lama' => 'salah', 'password' => 'barubaru123', 'konfirmasi_password' => 'barubaru123'])->assertSessionHasErrors('password_lama');
        $kirim(['password_lama' => 'rahasia123', 'password' => 'barubaru123', 'konfirmasi_password' => 'beda12345'])->assertSessionHasErrors('konfirmasi_password');
        $kirim(['password_lama' => 'rahasia123', 'password' => '@Poli2200001', 'konfirmasi_password' => '@Poli2200001'])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('rahasia123', $m->fresh()->password));

        $kirim(['password_lama' => 'rahasia123', 'password' => 'barubaru123', 'konfirmasi_password' => 'barubaru123'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('barubaru123', $m->fresh()->password));
    }

    public function test_halaman_ganti_password_tampil_saat_keranjang_berisi(): void
    {
        $m = $this->mahasiswa();
        Keranjang::create(['user_id' => $m->id, 'user_type' => $m->getMorphClass(), 'barang_id' => $this->barang()->id, 'jumlah_pinjam' => 1, 'tindakan_spo' => 'a']);
        $this->actingAs($m, 'mahasiswa')->get(route('edit-password.index'))->assertOk()->assertSee('password_lama');
    }

    public function test_reset_password_dipilih_pengguna_dan_token_kedaluwarsa(): void
    {
        Mail::fake();
        $m = $this->mahasiswa();
        $this->post(route('forgot-password.store'), ['email' => $m->email]);
        $this->assertDatabaseCount('password_reset_tokens', 1);

        $token = str_repeat('a', 64);
        DB::table('password_reset_tokens')->update(['token' => hash('sha256', $token), 'created_at' => now()->subMinutes(61)]);
        $data = ['email' => $m->email, 'password' => 'pilihanku99', 'password_confirmation' => 'pilihanku99'];
        $this->post(route('reset-password.store', $token), $data)->assertSessionHas('error');
        $this->assertTrue(Hash::check('rahasia123', $m->fresh()->password));

        DB::table('password_reset_tokens')->update(['created_at' => now()]);
        $this->get(route('reset-password.index', $token))->assertOk()->assertSee('password_confirmation');
        $this->post(route('reset-password.store', $token), $data)->assertRedirect(route('login.index'));
        $this->assertTrue(Hash::check('pilihanku99', $m->fresh()->password));
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    private function login(string $id, string $pass)
    {
        $this->get(route('login.index'));

        return $this->post(route('login.store'), ['identifier' => $id, 'password' => $pass, 'captcha' => session('captcha')]);
    }

    public function test_password_awal_wajib_diganti(): void
    {
        $m = Mahasiswa::create(['nama' => 'Baru', 'nim' => '2299999', 'kelas_id' => $this->kelas()->id, 'password' => 'x']);
        $this->login('2299999', '@Poli2299999');
        $this->get(route('katalog-ruangan.index'))->assertRedirect(route('edit-password.index'));
        $this->get(route('beranda.index'))->assertRedirect(route('edit-password.index'));
        $this->get(route('edit-password.index'))->assertOk();
        $this->put(route('edit-password.update', $m->id), ['password_lama' => '@Poli2299999', 'password' => 'barubaru123', 'konfirmasi_password' => 'barubaru123'])->assertSessionHasNoErrors();
        $this->get(route('katalog-ruangan.index'))->assertOk();
    }

    public function test_password_awal_dosen_juga_wajib_diganti(): void
    {
        Dosen::create(['nama' => 'D', 'nip' => '9', 'username' => 'baru', 'password' => Hash::make('polindra')]);
        $this->login('baru', 'polindra');
        $this->get(route('katalog-ruangan.index'))->assertRedirect(route('edit-password.index'));
    }

    public function test_login_biasa_tidak_dipaksa_ganti(): void
    {
        $this->mahasiswa();
        $this->login('2200001', 'rahasia123')->assertRedirect(route('beranda.index'));
        $this->get(route('beranda.index'))->assertOk();
    }

    public function test_api_menolak_password_awal(): void
    {
        Mahasiswa::create(['nama' => 'Baru', 'nim' => '2299999', 'kelas_id' => $this->kelas()->id, 'password' => 'x']);
        $this->postJson('/api/login', ['identifier' => '2299999', 'password' => '@Poli2299999'])->assertForbidden()->assertJsonMissingPath('token');
    }

    public function test_captcha_hanya_sekali_pakai(): void
    {
        $this->mahasiswa();
        $this->get(route('login.index'));
        $c = session('captcha');
        $this->post(route('login.store'), ['identifier' => '2200001', 'password' => 'salahsalah', 'captcha' => $c]);
        $this->post(route('login.store'), ['identifier' => '2200001', 'password' => 'rahasia123', 'captcha' => $c]);
        $this->assertGuest('mahasiswa');
    }

    public function test_captcha_tidak_membedakan_huruf_besar_kecil(): void
    {
        $this->mahasiswa();
        $this->get(route('login.index'));
        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{6}$/', session('captcha'));
        $this->post(route('login.store'), ['identifier' => '2200001', 'password' => 'rahasia123', 'captcha' => strtolower(session('captcha'))]);
        $this->assertAuthenticated('mahasiswa');
    }

    public function test_login_web_dibatasi(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->login('korban', 'salahsalah');
        }
        $this->login('korban', 'salahsalah')->assertStatus(429);
    }

    public function test_mahasiswa_dan_dosen_ber_id_sama_tidak_berbagi_data(): void
    {
        $m = $this->mahasiswa();
        $d = $this->dosen();
        $d->forceFill(['id' => $m->id])->save();
        $b = $this->barang();
        $k = Keranjang::create(['user_id' => $m->id, 'user_type' => $m->getMorphClass(), 'barang_id' => $b->id, 'jumlah_pinjam' => 2, 'tindakan_spo' => 'a']);

        $this->actingAs($d, 'dosen')->delete(route('keranjang.destroy', $k->id));
        $this->assertDatabaseHas('keranjangs', ['id' => $k->id]);

        $this->post(route('katalog.store'), ['barang_id' => $b->id, 'jumlah_pinjam' => 1, 'tindakan_spo' => 'b']);
        $this->assertSame(2, $k->fresh()->jumlah_pinjam);
        $this->assertDatabaseCount('keranjangs', 2);

        $p = $this->pinjam($m, [[$b, 2, 'Diterima']], ['persetujuan' => 'Diserahkan']);
        $this->ajukanKembali($p, $d, 2);
        $this->assertDatabaseCount('pengembalians', 0);

        $this->get(route('informasi-pengembalian.index'))->assertOk()->assertViewHas('pengembalian', fn ($x) => $x->isEmpty());
    }
}
