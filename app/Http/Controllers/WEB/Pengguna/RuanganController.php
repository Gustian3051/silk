<?php

namespace App\Http\Controllers\WEB\Pengguna;

use App\Http\Controllers\Controller;
use App\Models\Keranjang;
use App\Models\Peminjaman;
use App\Models\PeminjamanRuangan;
use App\Models\Ruangan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RuanganController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        $ruangans = Ruangan::paginate(6);

        if (auth()->check()) {
            $dataKeranjang = Keranjang::milik(auth()->user())
                ->with('barang')
                ->get();

            // Hitung jumlah total item di keranjang
            $notifikasiKeranjang = $dataKeranjang->sum('barang_id');
        }

        $ruanganKosong = $ruangans->isEmpty();

        return view('pages.pengguna.ruangan.index', [
            'user' => $user,
            'ruangans' => $ruangans,
            'ruanganKosong' => $ruanganKosong,
            'dataKeranjang' => $dataKeranjang,
        ]);
    }

    public function store(Request $request)
    {
        $dosen = Auth::guard('dosen')->user();

        if (!$dosen) {
            return back()->with('error', 'Anda harus login sebagai dosen untuk melakukan peminjaman ruangan.');
        }

        $validator = Validator::make($request->all(), [
            'ruangan_id' => 'required|exists:ruangans,id',
            'tanggal_waktu_peminjaman' => 'required|date|after_or_equal:today',
            'waktu_pengembalian' => 'required|date_format:H:i',
        ]);

        if ($validator->fails()) {
            return back()->withInput()->with('error', 'Isi tanggal peminjaman (tidak boleh lampau) dan waktu pengembalian.');
        }

        $mulai = Carbon::parse($request->tanggal_waktu_peminjaman);
        $selesai = $request->waktu_pengembalian;

        if ($mulai->lt(Carbon::now()->startOfMinute())) {
            return back()->withInput()->with('error', 'Waktu peminjaman sudah lewat.');
        }

        // booking dimulai dan selesai pada hari yang sama
        if ($selesai <= $mulai->format('H:i')) {
            return back()->withInput()->with('error', 'Waktu pengembalian harus setelah waktu peminjaman.');
        }

        $berhasil = DB::transaction(function () use ($request, $dosen, $mulai, $selesai) {
            // kunci baris ruangan agar dua pengajuan bersamaan tidak sama-sama lolos
            Ruangan::whereKey($request->ruangan_id)->lockForUpdate()->first();

            if ($this->bentrok((int) $request->ruangan_id, $mulai, $selesai)) {
                return false;
            }

            Peminjaman::create([
                'user_id' => $dosen->id,
                'user_type' => $dosen->getMorphClass(),
                'ruangan_id' => $request->ruangan_id,
                'tanggal_waktu_peminjaman' => $mulai,
                'waktu_pengembalian' => $selesai,
                'persetujuan' => 'Belum Diserahkan',
                'jenis_peminjaman' => 'Ruangan',
            ]);

            return true;
        });

        if (!$berhasil) {
            return back()->withInput()->with('error', 'Ruangan sudah dibooking pada jam tersebut.');
        }

        return redirect()->route('katalog-ruangan.index')->with('success', 'Peminjaman ruangan berhasil diajukan.');
    }

    /**
     * Hanya booking ruangan aktif yang dihitung. Jadwal yang bersambung
     * (selesai 11:00, mulai 11:00) tidak dianggap bentrok.
     */
    private function bentrok(int $ruanganId, Carbon $mulai, string $selesai): bool
    {
        return Peminjaman::where('ruangan_id', $ruanganId)
            ->where('jenis_peminjaman', 'Ruangan')
            ->whereIn('persetujuan', ['Belum Diserahkan', 'Diserahkan'])
            ->whereDate('tanggal_waktu_peminjaman', $mulai->toDateString())
            ->whereTime('tanggal_waktu_peminjaman', '<', $selesai . ':00')
            ->where(function ($query) use ($mulai) {
                $query->whereNull('waktu_pengembalian')
                    ->orWhere('waktu_pengembalian', '>', $mulai->format('H:i:s'));
            })
            ->lockForUpdate()
            ->exists();
    }
}
