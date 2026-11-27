<?php

namespace App\Http\Controllers\WEB\Pengguna;

use App\Http\Controllers\Controller;
use App\Http\Middleware\KeluarSaatPasswordBerubah;
use App\Http\Middleware\WajibGantiPassword;
use App\Models\Keranjang;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class EditPasswordController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $dataKeranjang = Keranjang::milik(Auth::user())->with('barang')->get();

        return view('pages.pengguna.profile.edit-password-pengguna', [
            'dataKeranjang' => $dataKeranjang,
            'notifikasiKeranjang' => $dataKeranjang->sum('barang_id')
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        // selalu akun yang sedang login, bukan id dari URL
        $guard = Auth::guard('dosen')->check() ? 'dosen' : 'mahasiswa';
        $user = Auth::guard($guard)->user();

        $request->validate([
            'password_lama' => 'required|current_password:' . $guard,
            'password' => ['required', 'string', 'min:8', 'different:password_lama', function ($attribute, $value, $fail) use ($user) {
                if ($user->isPasswordAwal($value)) {
                    $fail('Kata sandi baru tidak boleh sama dengan password awal.');
                }
            }],
            'konfirmasi_password' => 'required|same:password',
        ], [
            'password_lama.required' => 'Kata sandi lama harus diisi',
            'password_lama.current_password' => 'Kata sandi lama salah',
            'password.required' => 'Kata sandi baru harus diisi',
            'password.min' => 'Kata sandi minimal 8 karakter',
            'password.different' => 'Kata sandi baru harus berbeda dari yang lama',
            'konfirmasi_password.required' => 'Konfirmasi kata sandi harus diisi',
            'konfirmasi_password.same' => 'Konfirmasi kata sandi tidak cocok',
        ]);

        $user->password = Hash::make($request->password);
        $user->save();
        $user->cabutToken();

        // session ini tetap login; session lain akan dikeluarkan
        $request->session()->regenerate();
        KeluarSaatPasswordBerubah::catat($guard, $user);

        $request->session()->forget(WajibGantiPassword::SESI);

        return redirect()->route('edit-password.index')->with('success', 'Kata sandi berhasil diperbarui!');
    }
}
