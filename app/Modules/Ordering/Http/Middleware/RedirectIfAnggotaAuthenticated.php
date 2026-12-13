<?php

namespace App\Modules\Ordering\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectIfAnggotaAuthenticated
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::guard('anggota')->check() || Auth::guard('customer')->check()) {
            return redirect()->route('customer.landing');
        }

        return $next($request);
    }
}
