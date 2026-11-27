<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setiap session menyimpan sidik password saat login. Jika password berubah
 * (diganti, direset, atau diubah admin), session lain dikeluarkan.
 */
class KeluarSaatPasswordBerubah
{
    private const GUARD = ['admin', 'mahasiswa', 'dosen'];

    public static function catat(string $guard, $user): void
    {
        session()->put(self::kunci($guard, $user), self::sidik($user));
    }

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::GUARD as $guard) {
            $user = Auth::guard($guard)->user();

            if (!$user) {
                continue;
            }

            $tersimpan = $request->session()->get(self::kunci($guard, $user));

            if ($tersimpan === null) {
                self::catat($guard, $user);
            } elseif (!hash_equals($tersimpan, self::sidik($user))) {
                foreach (self::GUARD as $g) {
                    Auth::guard($g)->logout();
                }
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login.index')->with('error', 'Password akun berubah. Silakan login kembali.');
            }
        }

        return $next($request);
    }

    private static function kunci(string $guard, $user): string
    {
        return "sidik_sandi.{$guard}.{$user->getKey()}";
    }

    private static function sidik($user): string
    {
        return hash('sha256', $user->getAuthPassword());
    }
}
