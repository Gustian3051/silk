<?php

namespace App\Http\Controllers\API\Pengguna;

use App\Http\Controllers\Controller;
use App\Models\Keranjang;
use App\Models\Peminjaman;

class InformasiController extends Controller
{
    public function indexPeminjaman()
    {
        // Ambil user yang sedang login
        $userID = auth()->id();
        $userType = auth()->user()->getMorphClass();


        if (auth()->check()) {
            $dataKeranjang = Keranjang::milik(auth()->user())
                ->with('barang')
                ->get();

            // Hitung jumlah total item di keranjang
            $notifikasiKeranjang = $dataKeranjang->sum('barang_id');
        }

        // Ambil data peminjaman terkait user yang login
        $peminjaman = Peminjaman::whereIn('persetujuan', ['Belum Diserahkan', 'Ditolak'])->with([
            'matkul',
            'ruangan',
            'peminjamanDetail.barang',
            'user',
            'dokumenSpo'
        ])
            ->milik(auth()->user())
            ->orderBy('created_at', 'desc')
            ->get();

        // Kirim data ke view
        return response()->json([
            'peminjaman' => $peminjaman,
            'dataKeranjang' => $dataKeranjang,
            'notifikasiKeranjang' => $notifikasiKeranjang,
            'userType' => $userType,
            'userID' => $userID
        ]);
    }
}
