<?php

namespace App\Http\Controllers\WEB\Pengguna;

use App\Http\Controllers\Controller;
use App\Models\Keranjang;
use App\Models\Peminjaman;
use App\Models\PeminjamanDetail;
use App\Models\Pengembalian;
use App\Models\PengembalianDetail;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class InformasiController extends Controller
{
    public function indexPeminjaman()
    {
        $currentUser = auth()->guard('mahasiswa')->user() ?? auth()->guard('dosen')->user();

        $notifikasiKeranjang = 0;
        $dataKeranjang = collect();
        $peminjaman = collect();
        $userType = null;
        $userID = null;

        if ($currentUser) {
            $userID = $currentUser->id;
            $userType = $currentUser->getMorphClass();

            $dataKeranjang = Keranjang::milik($currentUser)
                ->with('barang')
                ->get();

            // Hitung jumlah total item di keranjang
            $notifikasiKeranjang = $dataKeranjang->sum('barang_id');

            // Ambil data peminjaman terkait user yang login
            $peminjaman = Peminjaman::whereIn('persetujuan', ['Belum Diserahkan', 'Ditolak'])->with([
                'matkul',
                'ruangan',
                'peminjamanDetail.barang',
                'user',
                'dokumenSpo'
            ])
                ->milik($currentUser)
                ->orderBy('created_at', 'desc')
                ->get();
        }

        // Kirim data ke view
        return view('pages.pengguna.informasi.peminjaman', [
            'peminjaman' => $peminjaman,
            'dataKeranjang' => $dataKeranjang,
            'notifikasiKeranjang' => $notifikasiKeranjang,
            'userType' => $userType,
            'userID' => $userID
        ]);
    }



    public function indexPengembalian()
    {
       $currentUser = auth()->guard('mahasiswa')->user() ?? auth()->guard('dosen')->user();

       $notifikasiKeranjang = 0;
       $dataKeranjang = collect();
       $pengembalian = collect();
       $userType = null;
       $userID = null;

       if ($currentUser) {
           $userID = $currentUser->id;
           $userType = $currentUser->getMorphClass();

           $dataKeranjang = Keranjang::milik($currentUser)
               ->with('barang')
               ->get();

           // Hitung jumlah total item di keranjang
           $notifikasiKeranjang = $dataKeranjang->sum('barang_id');

           // Ambil data peminjaman terkait user yang login
           $pengembalian = Peminjaman::with([
               'matkul',
               'ruangan',
               'peminjamanDetail.barang',
               'user',
           ])->whereIn('persetujuan', ['Diserahkan', 'Menunggu Verifikasi'])->milik($currentUser)->orderBy('created_at', 'desc')->get();
       }

           // Kirim data ke view
           return view('pages.pengguna.informasi.pengembalian', [
               'pengembalian' => $pengembalian,
               'dataKeranjang' => $dataKeranjang,
               'notifikasiKeranjang' => $notifikasiKeranjang,
               'userType' => $userType,
               'userID' => $userID
           ]);
    }

    public function prosesPengembalian(Request $request, $peminjamanId)
    {
        $user = auth()->user();
        $peminjaman = Peminjaman::with('peminjamanDetail')->findOrFail($peminjamanId);

        if (!$peminjaman->dimilikiOleh($user)) {
            return redirect()->back()->with('error', 'Anda tidak memiliki izin untuk mengembalikan peminjaman ini.');
        }

        // barang yang ditolak tidak pernah diserahkan; peminjaman ruangan tidak punya barang
        $details = $peminjaman->peminjamanDetail->where('status', '!=', 'Ditolak');

        $rules = ['tindakan_spo_pengguna' => 'required|string'];
        foreach ($details as $detail) {
            $rules["jumlah_kembali.{$detail->id}"] = 'required|integer|min:0|max:' . $detail->jumlah_pinjam;
            $rules["kondisi.{$detail->id}"] = 'required|in:Dikembalikan,Hilang,Rusak,Habis';
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return redirect()->back()->withInput()
                ->with('error', 'Data pengembalian tidak lengkap, atau jumlah kembali di luar jumlah yang dipinjam.');
        }

        DB::beginTransaction();
        try {
            $status = Peminjaman::whereKey($peminjaman->id)->lockForUpdate()->value('persetujuan');
            $pengembalian = Pengembalian::where('peminjaman_id', $peminjaman->id)->first();

            if ($status !== 'Diserahkan' || $pengembalian?->persetujuan === 'Dikembalikan') {
                throw new Exception('Peminjaman ini tidak sedang menunggu pengembalian.');
            }

            $pengembalian = Pengembalian::updateOrCreate(
                ['peminjaman_id' => $peminjaman->id],
                [
                    'user_id' => $user->getKey(),
                    'user_type' => $user->getMorphClass(),
                    'persetujuan' => 'Menunggu Verifikasi',
                    'tindakan_spo_pengguna' => $request->tindakan_spo_pengguna,
                ]
            );

            foreach ($details as $detail) {
                PengembalianDetail::updateOrCreate(
                    [
                        'pengembalian_id' => $pengembalian->id,
                        'barang_id' => $detail->barang_id,
                    ],
                    [
                        'jumlah_pinjam' => $detail->jumlah_pinjam,
                        'jumlah_kembali' => $request->input('jumlah_kembali.' . $detail->id),
                        'kondisi' => $request->input('kondisi.' . $detail->id),
                    ]
                );
            }

            DB::commit();
            return redirect()->back()->with('success', 'Pengembalian berhasil diserahkan.');
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

}
