<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mahasiswa/dosen yang login dengan password awal hanya boleh membuka halaman
 * ganti password sampai password-nya diganti.
 */
class WajibGantiPassword
{
    public const SESI = 'wajib_ganti_password';

    public function handle(Request $request, Closure $next): Response
    {
        $wajib = $request->session()->get(self::SESI)
            && (Auth::guard('mahasiswa')->check() || Auth::guard('dosen')->check());

        if ($wajib && !$request->routeIs('edit-password.*', 'logout.*', 'login.*', 'forgot-password.*', 'reset-password.*')) {
            return redirect()->route('edit-password.index')
                ->with('error', 'Anda masih memakai password awal. Silakan ganti terlebih dahulu.');
        }

        return $next($request);
    }
}
