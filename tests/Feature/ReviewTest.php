<?php

namespace Tests\Feature;

use App\Models\{Mahasiswa, Pengembalian};
use Illuminate\Support\Facades\{DB, Mail};
use Tests\TestCase;

class ReviewTest extends TestCase
{
    public function test_ganti_dan_reset_password_mencabut_token_api(): void
    {
        Mail::fake();
        $m = $this->mahasiswa();
        $m->createToken('a');
        $this->actingAs($m, 'mahasiswa')->put(route('edit-password.update', $m->id), ['password_lama' => 'rahasia123', 'password' => 'barubaru123', 'konfirmasi_password' => 'barubaru123']);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $m->createToken('b');
        $this->logoutAll();
        $token = str_repeat('b', 64);
        DB::table('password_reset_tokens')->insert(['email' => $m->email, 'token' => hash('sha256', $token), 'created_at' => now()]);
        $this->post(route('reset-password.store', $token), ['email' => $m->email, 'password' => 'lainlagi123', 'password_confirmation' => 'lainlagi123']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_password_awal_tetap_terdeteksi_setelah_nim_diubah(): void
    {
        $m = Mahasiswa::create(['nama' => 'B', 'nim' => '111', 'kelas_id' => $this->kelas()->id, 'password' => 'x']);
        $m->update(['nim' => '222']);
        $this->postJson('/api/login', ['identifier' => '222', 'password' => '@Poli111'])->assertForbidden();
    }

    public function test_data_pengembalian_yang_berubah_tidak_bisa_disetujui_dari_halaman_lama(): void
    {
        $staff = $this->admin('Staff');
        $m = $this->mahasiswa();
        $p = $this->pinjam($m, [[$this->barang(10), 4, 'Diterima']]);
        $this->serahkan($p, $staff);
        $this->logoutAll();
        $this->ajukanKembali($p, $m, 4);
        $lama = Pengembalian::firstOrFail()->versi();
        $this->ajukanKembali($p, $m, 0, 'Habis');
        $this->logoutAll();
        $this->actingAs($staff, 'admin')->get(route('verifikasi-pengembalian.index'))->assertSee(Pengembalian::firstOrFail()->versi());
        $this->verifikasi($p, $staff, ['versi' => $lama])->assertSessionHas('error');
        $this->assertSame('Diserahkan', $p->fresh()->persetujuan);
        $this->verifikasi($p, $staff)->assertSessionHas('success');
    }

    public function test_semua_barang_ditolak_menutup_pinjaman(): void
    {
        $staff = $this->admin('Staff');
        $b = $this->barang(10);
        $p = $this->pinjam($this->mahasiswa(), [[$b, 4, 'Ditolak']]);
        $this->serahkan($p, $staff)->assertSessionHas('success');
        $this->assertSame('Ditolak', $p->fresh()->persetujuan);
        $this->assertSame(10, $this->stok($b));
        $this->assertDatabaseCount('pengembalians', 0);
    }

    public function test_pengguna_yang_punya_pinjaman_tidak_bisa_dihapus(): void
    {
        $m = $this->mahasiswa();
        $d = $this->dosen();
        $this->pinjam($m);
        $this->pinjam($d);
        $this->actingAs($this->admin(), 'admin');
        foreach ([route('data-mahasiswa.destroy', $m->id), route('data-dosen.destroy', $d->id)] as $url) {
            $this->from('/dashboard')->delete($url)->assertSessionHas('error');
        }
        $this->assertDatabaseCount('mahasiswas', 1);
        $this->assertDatabaseCount('dosens', 1);
    }

    public function test_url_edit_password_yang_tidak_ada_ditolak(): void
    {
        $this->actingAs($this->mahasiswa(), 'mahasiswa')->get('/edit-password/create')->assertStatus(405);
    }

    public function test_batas_lupa_password_per_email_bukan_hanya_per_ip(): void
    {
        Mail::fake();
        for ($i = 1; $i <= 6; $i++) {
            $m = $this->mahasiswa('330000' . $i);
            $this->post(route('forgot-password.store'), ['email' => $m->email])->assertStatus(302);
        }
    }
}
