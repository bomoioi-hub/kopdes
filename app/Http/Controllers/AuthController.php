<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Batas per akun: pembatasan per alamat IP saja bisa dilewati dengan banyak alamat. Setelah 10 kegagalan
        // dalam 15 menit, akun itu ditahan sementara walaupun kata sandi yang dicoba benar.
        $kunciAkun = 'akun:'.Str::lower($data['email']);

        if (RateLimiter::tooManyAttempts($kunciAkun, 10)) {
            return back()
                ->withErrors(['email' => 'Terlalu banyak percobaan untuk akun ini. Coba lagi dalam beberapa menit.'])
                ->onlyInput('email');
        }

        if (! Auth::attempt($data)) {
            RateLimiter::hit($kunciAkun, 15 * 60);

            return back()
                ->withErrors(['email' => 'Email atau kata sandi tidak sesuai.'])
                ->onlyInput('email');
        }

        RateLimiter::clear($kunciAkun);

        // Kata sandi benar, tetapi akun nonaktif atau diblokir tidak boleh masuk.
        if (Auth::user()->status !== 'aktif') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors(['email' => 'Akun ini tidak aktif. Hubungi admin koperasi atau admin nasional.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
