<?php

namespace App\Http\Controllers\WEB\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetSuccess;
use App\Models\Mahasiswa;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class ResetPasswordController extends Controller
{
    private const BERLAKU_MENIT = 60;

    public function index($token)
    {
        return view('pages.auth.reset.reset-password', ['token' => $token]);
    }

    public function store(Request $request, string $token)
    {
        $request->validate(
            [
                'email' => 'required|email',
                'password' => 'required|string|min:8|confirmed',
            ],
            [
                'email.required' => 'Email harus diisi',
                'email.email' => 'Email harus valid',
                'password.required' => 'Kata sandi baru harus diisi',
                'password.min' => 'Kata sandi minimal 8 karakter',
                'password.confirmed' => 'Konfirmasi kata sandi tidak cocok',
            ]
        );

        $reset = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->where('token', hash('sha256', $token))
            ->first();

        if (!$reset || Carbon::parse($reset->created_at)->addMinutes(self::BERLAKU_MENIT)->isPast()) {
            return back()->withInput($request->only('email'))->with('error', 'Link reset tidak valid atau sudah kedaluwarsa.');
        }

        $mahasiswa = Mahasiswa::where('email', $request->email)->firstOrFail();

        if ($mahasiswa->isPasswordAwal($request->password)) {
            return back()->withInput($request->only('email'))->with('error', 'Kata sandi baru tidak boleh sama dengan password awal.');
        }

        $mahasiswa->update(['password' => Hash::make($request->password)]);
        $mahasiswa->cabutToken();

        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        Mail::to($mahasiswa->email)->send(new PasswordResetSuccess($mahasiswa));

        return redirect()->route('login.index')->with('success', 'Password berhasil direset. Silakan login dengan password baru.');
    }
}
