<?php

namespace App\Http\Controllers\WEB\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\WajibGantiPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class LoginController extends Controller
{
    public function index()
    {
        $captcha = $this->generateCaptcha(6);
        Session::put('captcha', $captcha);
        return view("pages.auth.login.index", ['captcha' => $captcha]);
    }

    private function generateCaptcha($length)
    {
        // tanpa karakter yang mirip (I, L, O, 0, 1)
        $characters = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $captcha = '';

        // Menghasilkan CAPTCHA
        for ($i = 0; $i < $length; $i++) {
            $captcha .= $characters[random_int(0, strlen($characters) - 1)];
        }

        return $captcha;
    }

    public function store(Request $request)
    {
        $request->validate([
            'identifier' => 'required',
            'password' => 'required|min:6',
            'captcha' => 'required|string',
        ], [
            'identifier.required' => 'Username/NIM harus diisi',
            'password.required' => 'Kata sandi harus diisi',
            'captcha.required' => 'CAPTCHA harus diisi',
        ]);

        // captcha sekali pakai: dibuang setiap kali dicoba
        $captcha = Session::pull('captcha');
        if (!$captcha || !hash_equals($captcha, strtoupper(trim($request->captcha)))) {
            return redirect()->back()->with('error', 'CAPTCHA yang dimasukkan salah')->withInput();
        }

        $credentials = $request->only('identifier', 'password');
        Session::forget(WajibGantiPassword::SESI);

        if (Auth::guard('admin')->attempt(['username' => $credentials['identifier'], 'password' => $request->password])) {
            $role = Auth::guard('admin')->user()->role_id;
            if ($role == 1 || $role == 2) {
                return redirect()->route('dashboard.index');
            } else {
                return redirect()->back()->with('error', 'Anda tidak memiliki akses ke dashboard')->withInput();
            }
        }

        if (Auth::guard('mahasiswa')->attempt(['nim' => $credentials['identifier'], 'password' => $request->password])) {
            return $this->masukPengguna(Auth::guard('mahasiswa')->user(), $request->password);
        }

        if (Auth::guard('dosen')->attempt(['username' => $credentials['identifier'], 'password' => $request->password])) {
            return $this->masukPengguna(Auth::guard('dosen')->user(), $request->password);
        }

        return redirect()->back()->with('error', 'Username/NIM atau kata sandi salah')->withInput();
    }

    private function masukPengguna($user, string $password)
    {
        if ($user->isPasswordAwal($password)) {
            Session::put(WajibGantiPassword::SESI, true);

            return redirect()->route('edit-password.index')
                ->with('error', 'Anda masih memakai password awal. Silakan ganti terlebih dahulu.');
        }

        return redirect()->route('beranda.index');
    }
}
