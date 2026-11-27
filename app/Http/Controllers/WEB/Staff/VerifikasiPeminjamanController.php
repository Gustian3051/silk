<?php

namespace App\Http\Controllers\WEB\Staff;

use App\Http\Controllers\Controller;
use App\Models\Peminjaman;
use App\Models\PeminjamanDetail;
use App\Models\Pengembalian;
use App\Models\Stock;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VerifikasiPeminjamanController extends Controller
{
    public function index()
    {
        $peminjaman = Peminjaman::whereIn('persetujuan', ['Belum Diserahkan'])->with([
            'user',
            'peminjamanDetail.barang',
            'ruangan.peminjaman',
        ])
            ->orderBy('created_at', 'desc')
            ->get();

        // Ambil notifikasi terkait peminjaman yang belum diproses
        $peminjamanNotifications = Peminjaman::where('persetujuan', 'Belum Diserahkan')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        // Ambil notifikasi terkait pengembalian yang perlu verifikasi
        $pengembalianNotifications = Pengembalian::where('persetujuan', 'Menunggu Verifikasi')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        // Gabungkan notifikasi
        $notifikasi = $peminjamanNotifications->merge($pengembalianNotifications);
        return view('pages.staff.verifikasi-peminjaman.index', compact('peminjaman', 'notifikasi'));
    }

    public function updateStatusBarang(Request $request, string $id)
    {
        $request->validate([
            'status' => 'required|array',
            'status.*' => 'in:Diproses,Diterima,Ditolak',
            'alasan_penolakan' => 'nullable|array'
        ]);

        DB::beginTransaction();
        try {
            $peminjaman = Peminjaman::with('peminjamanDetail')->lockForUpdate()->findOrFail($id);

            if ($peminjaman->persetujuan !== 'Belum Diserahkan') {
                throw new Exception('Peminjaman sudah diserahkan, status barang tidak bisa diubah.');
            }

            $statuses = $request->input('status', []);
            $alasanPenolakan = $request->input('alasan_penolakan', []);

            foreach ($peminjaman->peminjamanDetail as $detail) {
                if (isset($statuses[$detail->id])) {
                    $detail->status = $statuses[$detail->id];

                    if ($detail->status == 'Ditolak') {
                        $detail->alasan_penolakan = $alasanPenolakan[$detail->id] ?? 'Tidak ada alasan spesifik';
                    } else {
                        $detail->alasan_penolakan = null;
                    }

                    $detail->save();
                }
            }

            DB::commit();

            return redirect()->back()->with('success', 'Status barang berhasil diperbarui');
        } catch (Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal memperbarui status: ' . $e->getMessage());
        }
    }

    public function updatePersetujuan(Request $request, $id)
    {
        $request->validate([
            'persetujuan' => 'required|in:Belum Diserahkan,Diserahkan,Ditolak',
        ]);

        DB::beginTransaction();
        try {
            $peminjaman = Peminjaman::with('peminjamanDetail')->lockForUpdate()->findOrFail($id);

            // hanya satu perpindahan status yang sah: Belum Diserahkan -> Diserahkan
            if ($peminjaman->persetujuan !== 'Belum Diserahkan') {
                throw new Exception('Peminjaman ini sudah diproses.');
            }

            // booking ruangan ditolak langsung; barang ditolak satu per satu di detail
            if ($request->persetujuan === 'Ditolak') {
                if ($peminjaman->jenis_peminjaman !== 'Ruangan') {
                    throw new Exception('Tolak barang melalui detail peminjaman.');
                }

                $peminjaman->update(['persetujuan' => 'Ditolak']);
                DB::commit();

                return redirect()->back()->with('success', 'Peminjaman ruangan ditolak.');
            }

            $details = $peminjaman->peminjamanDetail;

            if ($request->persetujuan === 'Diserahkan' && $peminjaman->jenis_peminjaman === 'Barang'
                && $details->isNotEmpty() && $details->every(fn ($d) => $d->status === 'Ditolak')) {
                $peminjaman->update(['persetujuan' => 'Ditolak']);
                DB::commit();

                return redirect()->back()->with('success', 'Semua barang ditolak, peminjaman ditutup.');
            }

            if ($request->persetujuan === 'Diserahkan') {
                $this->potongStok($peminjaman);

                $peminjaman->update(['persetujuan' => 'Diserahkan']);

                Pengembalian::firstOrCreate(
                    ['peminjaman_id' => $peminjaman->id],
                    [
                        'user_id' => $peminjaman->user_id,
                        'user_type' => $peminjaman->user_type,
                        'persetujuan' => 'Belum Dikembalikan',
                    ]
                );
            }

            DB::commit();
            return redirect()->back()->with('success', 'Persetujuan peminjaman berhasil diperbarui.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Terjadi kesalahan : ' . $e->getMessage());
        }
    }

    private function potongStok(Peminjaman $peminjaman): void
    {
        if ($peminjaman->jenis_peminjaman !== 'Barang') {
            return;
        }

        $details = $peminjaman->peminjamanDetail;

        if ($details->contains('status', 'Diproses')) {
            throw new Exception('Terima atau tolak semua barang terlebih dahulu.');
        }

        $diterima = $details->where('status', 'Diterima');

        if ($diterima->isEmpty()) {
            throw new Exception('Tidak ada barang yang diterima untuk diserahkan.');
        }

        foreach ($diterima as $detail) {
            $stok = Stock::where('barang_id', $detail->barang_id)->lockForUpdate()->first();

            if (!$stok || (int) $stok->stock < $detail->jumlah_pinjam) {
                throw new Exception('Stok alat bahan tidak cukup.');
            }

            $stok->update(['stock' => (int) $stok->stock - $detail->jumlah_pinjam]);
        }
    }
}
