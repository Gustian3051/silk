<?php

namespace App\Http\Controllers\WEB\Staff;

use App\Http\Controllers\Controller;
use App\Models\Peminjaman;
use App\Models\Pengembalian;
use App\Models\Stock;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VerifikasiPengembaliancontroller extends Controller
{
    public function index()
    {
        $pengembalian = Pengembalian::whereIn('persetujuan', ['Belum Dikembalikan', 'Menunggu Verifikasi'])->with([
            'user',
            'peminjaman.barang',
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

        return view('pages.staff.verifikasi-pengembalian.index', compact('pengembalian', 'notifikasi'));
    }

    public function update(Request $request, $pengembalianId)
    {
        $peminjamanId = Pengembalian::findOrFail($pengembalianId)->peminjaman_id;

        DB::beginTransaction();
        try {
            // urutan lock sama dengan sisi peminjam: peminjaman dulu, baru pengembalian
            $peminjaman = Peminjaman::with('peminjamanDetail')->lockForUpdate()->findOrFail($peminjamanId);
            $pengembalian = Pengembalian::with('pengembalianDetail')->lockForUpdate()->findOrFail($pengembalianId);

            // hanya pengembalian yang sudah diajukan peminjam, dan hanya sekali
            if ($pengembalian->persetujuan !== 'Menunggu Verifikasi' || $peminjaman->persetujuan !== 'Diserahkan') {
                throw new Exception('Pengembalian ini tidak sedang menunggu verifikasi.');
            }

            if ($request->input('versi') !== $pengembalian->versi()) {
                throw new Exception('Data pengembalian sudah diubah peminjam. Periksa ulang lalu simpan kembali.');
            }

            foreach ($pengembalian->pengembalianDetail as $detail) {
                if (in_array($detail->kondisi, ['Hilang', 'Rusak'])) {
                    $catatan = trim((string) $request->input('catatan.' . $detail->id));

                    if ($catatan === '') {
                        throw new Exception('Catatan wajib diisi untuk barang rusak atau hilang.');
                    }

                    $detail->update(['catatan' => $catatan]);
                }

                // barang rusak tidak masuk stok; stok hanya bertambah untuk barang yang dulu dipotong
                $pernahDipotong = $peminjaman->peminjamanDetail
                    ->where('barang_id', $detail->barang_id)
                    ->contains('status', 'Diterima');

                if ($detail->kondisi === 'Rusak' || $detail->jumlah_kembali <= 0 || !$pernahDipotong) {
                    continue;
                }

                $stok = Stock::where('barang_id', $detail->barang_id)->lockForUpdate()->first();

                if (!$stok) {
                    throw new Exception("Stok untuk barang dengan ID {$detail->barang_id} tidak ditemukan.");
                }

                $stok->update(['stock' => (int) $stok->stock + $detail->jumlah_kembali]);
            }

            $pengembalian->update(['persetujuan' => 'Dikembalikan']);
            $peminjaman->update(['persetujuan' => 'Dikembalikan']);

            DB::commit();

            return redirect()->route('verifikasi-pengembalian.index')->with('success', 'Pengembalian berhasil disetujui');
        } catch (Exception $e) {
            DB::rollback();
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
