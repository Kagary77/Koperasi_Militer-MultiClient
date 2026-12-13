<?php

namespace App\Modules\Ordering\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAnggotaAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('anggota')->check()
            ? Auth::guard('anggota')
            : (Auth::guard('customer')->check() ? Auth::guard('customer') : null);

        if (! $guard) {
            return redirect()->route('customer.login');
        }

        $user = $guard->user();

        if ($user && isset($user->role) && $user->role !== 'anggota') {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('customer.login')
                ->withErrors(['email' => 'Akun ini bukan akun pelanggan/anggota.']);
        }

        return $next($request);
    }
}
