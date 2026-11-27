<?php

namespace Tests;

use App\Models\{Admin, Barang, Dosen, Kategori, Kelas, Mahasiswa, MataKuliah, Peminjaman, PeminjamanDetail, Pengembalian, Role, Ruangan, Satuan, Stock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as Base;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends Base
{
    use CreatesApplication, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function admin(string $role = 'Admin'): Admin
    {
        $r = Role::firstOrCreate(['nama_role' => $role]);

        return Admin::create(['nama' => $role, 'nip' => '1', 'username' => strtolower($role).uniqid(), 'password' => Hash::make('rahasia123'), 'role_id' => $r->id]);
    }

    protected function kelas(): Kelas
    {
        return Kelas::firstOrCreate(['nama_kelas' => 'TI-1']);
    }

    /** Mahasiswa yang password awalnya sudah diganti. */
    protected function mahasiswa(string $nim = '2200001'): \App\Models\Mahasiswa
    {
        $m = \App\Models\Mahasiswa::create(['nama' => "Mhs $nim", 'nim' => $nim, 'email' => "m$nim@example.test", 'kelas_id' => $this->kelas()->id, 'password' => 'x']);
        $m->forceFill(['password' => Hash::make('rahasia123')])->save();

        return $m->fresh();
    }

    protected function dosen(string $u = 'dsn'): Dosen
    {
        return Dosen::create(['nama' => "Dosen $u", 'nip' => "N$u", 'username' => $u, 'password' => Hash::make('rahasia123')]);
    }

    protected function barang(int $stok = 10): Barang
    {
        $k = Kategori::firstOrCreate(['kategori' => 'Alat']);
        $s = Satuan::firstOrCreate(['satuan' => 'pcs']);
        $b = Barang::create(['nama_barang' => 'Obeng'.uniqid(), 'kategori_id' => $k->id, 'satuan_id' => $s->id]);
        Stock::create(['barang_id' => $b->id, 'stock' => $stok]);

        return $b;
    }

    protected function stok(Barang $b): int
    {
        return (int) Stock::where('barang_id', $b->id)->value('stock');
    }

    protected function matkul(): MataKuliah
    {
        return MataKuliah::create(['kode_mata_kuliah' => 'MK1', 'mata_kuliah' => 'Jaringan']);
    }

    protected function ruangan(): Ruangan
    {
        return Ruangan::create(['nama_ruangan' => 'Lab A']);
    }

    protected function pinjam($user, array $barang = [], array $extra = []): Peminjaman
    {
        $p = Peminjaman::create($extra + ['user_id' => $user->id, 'user_type' => $user->getMorphClass(), 'tanggal_waktu_peminjaman' => now(), 'waktu_pengembalian' => '15:00', 'jenis_peminjaman' => 'Barang', 'persetujuan' => 'Belum Diserahkan']);
        foreach ($barang as [$b, $jumlah, $status]) {
            PeminjamanDetail::create(['peminjaman_id' => $p->id, 'barang_id' => $b->id, 'jumlah_pinjam' => $jumlah, 'status' => $status]);
        }

        return $p->fresh();
    }

    protected function serahkan(Peminjaman $p, Admin $staff)
    {
        return $this->actingAs($staff, 'admin')->put(route('updatePersetujuanBarang', $p->id), ['persetujuan' => 'Diserahkan']);
    }

    protected function ajukanKembali(Peminjaman $p, $user, int $jumlah, string $kondisi = 'Dikembalikan')
    {
        $data = ['tindakan_spo_pengguna' => 'sudah dibersihkan'];
        foreach ($p->peminjamanDetail as $d) {
            $data['jumlah_kembali'][$d->id] = $jumlah;
            $data['kondisi'][$d->id] = $kondisi;
        }

        return $this->actingAs($user, $user instanceof Dosen ? 'dosen' : 'mahasiswa')->post(route('pengembalian.proses', $p->id), $data);
    }

    protected function verifikasi(Peminjaman $p, Admin $staff, array $data = [])
    {
        $g = Pengembalian::where('peminjaman_id', $p->id)->first();
        if ($g && method_exists($g, 'versi')) {
            $data += ['versi' => $g->versi()];
        }

        return $this->actingAs($staff, 'admin')->put(route('verifikasi-pengembalian.update', $g->id ?? 0), $data);
    }

    protected function logoutAll(): void
    {
        foreach (['admin', 'mahasiswa', 'dosen'] as $g) {
            auth()->guard($g)->logout();
        }
        $this->app['auth']->shouldUse('web');
    }
}
