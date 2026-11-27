<?php

namespace Tests\Feature;

use App\Exports\LaporanExport;
use App\Models\{DokumenSpo, Peminjaman, Pengembalian, PengembalianDetail};
use Tests\TestCase;

class FiturTest extends TestCase
{
    public function test_pengembalian_diverifikasi_stok_kembali_dan_riwayat_terisi(): void
    {
        $staff = $this->admin('Staff');
        $m = $this->mahasiswa();
        $b = $this->barang(10);
        $p = $this->pinjam($m, [[$b, 4, 'Diterima']]);
        $this->serahkan($p, $staff);
        $this->assertSame(6, $this->stok($b));
        $this->logoutAll();
        $this->ajukanKembali($p, $m, 4);
        $this->logoutAll();
        $this->actingAs($staff, 'admin')->get(route('verifikasi-pengembalian.index'))->assertOk();
        $this->verifikasi($p, $staff)->assertSessionHas('success');
        $this->assertSame(10, $this->stok($b));
        $this->assertSame('Dikembalikan', $p->fresh()->persetujuan);

        $this->get(route('laporan-peminjaman.index'))->assertOk();
        $this->logoutAll();
        $this->actingAs($m, 'mahasiswa')->get(route('riwayat.index'))->assertOk()->assertSee($b->nama_barang);

        $this->logoutAll();
        $this->verifikasi($p, $staff)->assertSessionHas('error');
        $this->assertSame(10, $this->stok($b));
    }

    public function test_barang_rusak_tidak_masuk_stok_dan_catatan_wajib(): void
    {
        $staff = $this->admin('Staff');
        $m = $this->mahasiswa();
        $b = $this->barang(10);
        $p = $this->pinjam($m, [[$b, 4, 'Diterima']]);
        $this->serahkan($p, $staff);
        $this->logoutAll();
        $this->ajukanKembali($p, $m, 3, 'Rusak');
        $this->logoutAll();

        $this->verifikasi($p, $staff)->assertSessionHas('error');
        $this->assertSame(6, $this->stok($b));
        $d = PengembalianDetail::firstOrFail();
        $this->verifikasi($p, $staff, ['catatan' => [$d->id => 'gagang patah']])->assertSessionHas('success');
        $this->assertSame(6, $this->stok($b));
        $this->assertSame('gagang patah', $d->fresh()->catatan);
    }

    public function test_barang_hilang_sebagian_yang_kembali_masuk_stok(): void
    {
        $staff = $this->admin('Staff');
        $m = $this->mahasiswa();
        $b = $this->barang(10);
        $p = $this->pinjam($m, [[$b, 4, 'Diterima']]);
        $this->serahkan($p, $staff);
        $this->logoutAll();
        $this->ajukanKembali($p, $m, 3, 'Hilang');
        $this->logoutAll();
        $d = PengembalianDetail::firstOrFail();
        $this->verifikasi($p, $staff, ['catatan' => [$d->id => 'satu hilang']])->assertSessionHas('success');
        $this->assertSame(9, $this->stok($b));
    }

    public function test_penyerahan_dua_kali_hanya_memotong_stok_sekali(): void
    {
        $staff = $this->admin('Staff');
        $b = $this->barang(10);
        $p = $this->pinjam($this->mahasiswa(), [[$b, 4, 'Diterima']]);
        $this->serahkan($p, $staff);
        $this->serahkan($p, $staff)->assertSessionHas('error');
        $this->assertSame(6, $this->stok($b));

        $d = $p->peminjamanDetail->first();
        $this->put(route('verifikasi-peminjaman.update', $p->id), ['status' => [$d->id => 'Ditolak']]);
        $this->assertSame('Diterima', $d->fresh()->status);
    }

    public function test_penyerahan_ditolak_selama_ada_barang_diproses(): void
    {
        $staff = $this->admin('Staff');
        $p = $this->pinjam($this->mahasiswa(), [[$this->barang(10), 4, 'Diproses']]);
        $this->serahkan($p, $staff)->assertSessionHas('error');
        $this->assertSame('Belum Diserahkan', $p->fresh()->persetujuan);
    }

    public function test_stok_kurang_membatalkan_seluruh_penyerahan(): void
    {
        $staff = $this->admin('Staff');
        $a = $this->barang(10);
        $b = $this->barang(1);
        $p = $this->pinjam($this->mahasiswa(), [[$a, 4, 'Diterima'], [$b, 2, 'Diterima']]);
        $this->serahkan($p, $staff)->assertSessionHas('error');
        $this->assertSame(10, $this->stok($a));
        $this->assertSame('Belum Diserahkan', $p->fresh()->persetujuan);
    }

    public function test_barang_ditolak_tidak_ikut_dipotong_atau_dikembalikan(): void
    {
        $staff = $this->admin('Staff');
        $m = $this->mahasiswa();
        $a = $this->barang(10);
        $b = $this->barang(10);
        $p = $this->pinjam($m, [[$a, 2, 'Diterima'], [$b, 3, 'Diproses']]);
        [$da, $db] = $p->peminjamanDetail->all();
        $this->actingAs($staff, 'admin')->put(route('verifikasi-peminjaman.update', $p->id), ['status' => [$db->id => 'Ditolak']]);
        $this->assertSame(3, $db->fresh()->jumlah_pinjam);
        $this->serahkan($p, $staff);
        $this->logoutAll();
        $this->actingAs($m, 'mahasiswa')->get(route('informasi-pengembalian.index'))->assertOk()->assertDontSee("jumlah_kembali[{$db->id}]", false);
        $this->post(route('pengembalian.proses', $p->id), ['tindakan_spo_pengguna' => 'ok', 'jumlah_kembali' => [$da->id => 2], 'kondisi' => [$da->id => 'Dikembalikan']]);
        $this->logoutAll();
        $this->verifikasi($p, $staff);
        $this->assertSame(10, $this->stok($a));
        $this->assertSame(10, $this->stok($b));
    }

    public function test_pengembalian_hanya_untuk_pinjaman_diserahkan_dan_jumlah_valid(): void
    {
        $staff = $this->admin('Staff');
        $m = $this->mahasiswa();
        $p = $this->pinjam($m, [[$this->barang(10), 4, 'Diterima']]);
        $this->ajukanKembali($p, $m, 4);
        $this->assertDatabaseCount('pengembalians', 0);
        $this->logoutAll();
        $this->serahkan($p, $staff);
        $this->logoutAll();
        $this->ajukanKembali($p, $m, 5);
        $this->ajukanKembali($p, $m, -1);
        $this->assertDatabaseCount('pengembalian_details', 0);
        $this->assertSame('Belum Dikembalikan', Pengembalian::firstOrFail()->persetujuan);
    }

    private function dataRuangan(int $id): array
    {
        return ['ruangan_id' => $id, 'tanggal_waktu_peminjaman' => now()->addDay()->setTime(9, 0)->toDateTimeString(), 'waktu_pengembalian' => '16:00'];
    }

    public function test_dosen_meminjam_ruangan_sampai_selesai(): void
    {
        $staff = $this->admin('Staff');
        $d = $this->dosen();
        $r = $this->ruangan();
        $this->actingAs($d, 'dosen')->get(route('katalog-ruangan.index'))->assertOk()->assertSee('tanggal_waktu_peminjaman');
        $this->post(route('katalog-ruangan.store'), $this->dataRuangan($r->id))->assertSessionHas('success');
        $p = Peminjaman::firstOrFail();
        $this->assertSame([$d->id, $d->getMorphClass(), 'Ruangan'], [$p->user_id, $p->user_type, $p->jenis_peminjaman]);
        $this->get(route('informasi-peminjaman.index'))->assertOk()->assertSee('Lab A');
        $this->logoutAll();
        $this->actingAs($staff, 'admin')->get(route('verifikasi-peminjaman.index'))->assertOk()->assertSee('Lab A');
        $this->serahkan($p, $staff)->assertSessionHas('success');
        $this->get(route('verifikasi-pengembalian.index'))->assertOk();
        $this->logoutAll();
        $this->actingAs($d, 'dosen')->get(route('informasi-pengembalian.index'))->assertOk()->assertSee('Lab A');
        $this->post(route('pengembalian.proses', $p->id), ['tindakan_spo_pengguna' => 'rapi'])->assertSessionHas('success');
        $this->logoutAll();
        $this->actingAs($staff, 'admin')->get(route('verifikasi-pengembalian.index'))->assertOk()->assertSee('Simpan');
        $this->verifikasi($p, $staff)->assertSessionHas('success');
        $this->get(route('laporan-peminjaman.index'))->assertOk();
        $this->assertCount(1, (new LaporanExport)->collection());
        $this->logoutAll();
        $this->actingAs($d, 'dosen')->get(route('riwayat.index'))->assertOk()->assertSee('Lab A');
    }

    public function test_mahasiswa_tidak_bisa_pinjam_ruangan(): void
    {
        $r = $this->ruangan();
        $this->actingAs($this->mahasiswa(), 'mahasiswa')->post(route('katalog-ruangan.store'), $this->dataRuangan($r->id));
        $this->assertDatabaseCount('peminjamans', 0);
    }

    public function test_peminjaman_barang_mahasiswa_tanpa_matkul_tampil(): void
    {
        $m = $this->mahasiswa();
        $this->pinjam($m, [[$this->barang(), 1, 'Diproses']]);
        $this->actingAs($m, 'mahasiswa')->get(route('informasi-peminjaman.index'))->assertOk();
    }

    public function test_logout_semua_jenis_pengguna(): void
    {
        foreach (['admin' => $this->admin(), 'mahasiswa' => $this->mahasiswa(), 'dosen' => $this->dosen()] as $guard => $user) {
            $this->logoutAll();
            $this->actingAs($user, $guard)->get(route('logout.index'))->assertRedirect(route('login.index'));
            $this->assertGuest($guard);
        }
    }

    public function test_tambah_keranjang_tanpa_tindakan_spo(): void
    {
        $b = $this->barang();
        $this->actingAs($this->mahasiswa(), 'mahasiswa')->post(route('katalog.store'), ['barang_id' => $b->id, 'jumlah_pinjam' => 1, 'tindakan_spo' => ''])->assertRedirect(route('katalog.index'));
        $this->assertDatabaseCount('keranjangs', 1);
    }

    public function test_halaman_detail_saat_login(): void
    {
        $b = $this->barang();
        $this->actingAs($this->mahasiswa(), 'mahasiswa')->get('/detail/'.$b->id)->assertOk();
    }

    public function test_ubah_role_tersimpan_tanpa_isi_password(): void
    {
        $admin = $this->admin();
        $s = $this->admin('Staff');
        $this->actingAs($admin, 'admin')->put(route('admin-dan-staff.update', $s->id), ['nama' => 'x', 'nip' => '2', 'username' => 'staffbaru', 'password' => '', 'role_id' => $admin->role_id])->assertSessionHasNoErrors();
        $this->assertSame($admin->role_id, $s->fresh()->role_id);
        $this->assertSame($s->password, $s->fresh()->password);
    }

    public function test_data_master_yang_dipakai_tidak_bisa_dihapus(): void
    {
        $admin = $this->admin();
        $staff = $this->admin('Staff');
        $m = $this->mahasiswa();
        $mk = $this->matkul();
        $r = $this->ruangan();
        $b = $this->barang();
        $spo = DokumenSpo::create(['nama_dokumen' => 'SPO', 'file' => 'x.pdf']);
        $this->pinjam($m, [[$b, 1, 'Diterima']], ['matkul_id' => $mk->id, 'ruangan_id' => $r->id, 'dokumenspo_id' => $spo->id]);

        $this->actingAs($admin, 'admin');
        foreach ([route('data-kelas.destroy', $m->kelas_id), route('data-mata-kuliah.destroy', $mk->id), route('data-spo.destroy', $spo->id)] as $url) {
            $this->from('/dashboard')->delete($url)->assertRedirect('/dashboard')->assertSessionHas('error');
        }
        $this->logoutAll();
        $this->actingAs($staff, 'admin');
        foreach ([route('ruangan.destroy', $r->id), route('barang.destroy', $b->id)] as $url) {
            $this->from('/dashboard')->delete($url)->assertRedirect('/dashboard')->assertSessionHas('error');
        }
        $this->assertDatabaseCount('peminjamans', 1);
        $this->assertDatabaseCount('peminjaman_details', 1);
        $this->assertDatabaseCount('mahasiswas', 1);
    }

    public function test_data_master_yang_tidak_dipakai_tetap_bisa_dihapus(): void
    {
        $mk = $this->matkul();
        $this->actingAs($this->admin(), 'admin')->delete(route('data-mata-kuliah.destroy', $mk->id))->assertSessionHas('success');
        $this->assertDatabaseCount('mata_kuliahs', 0);
    }

    public function test_export_laporan_tanpa_matkul(): void
    {
        $m = $this->mahasiswa();
        $p = $this->pinjam($m, [[$this->barang(), 1, 'Diterima']]);
        Pengembalian::create(['peminjaman_id' => $p->id, 'user_id' => $m->id, 'user_type' => $m->getMorphClass()]);
        $this->assertCount(1, (new LaporanExport)->collection());
    }
}
