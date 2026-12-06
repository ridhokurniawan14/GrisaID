<?php

namespace App\Http\Middleware;

use App\Support\Rbac;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Menolak (403) halaman panel yang hak aksesnya tidak dimiliki pengguna. */
class PanelPermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! Rbac::allowsPath($user, $request->path())) {
            abort(403, 'Anda tidak memiliki hak akses untuk halaman ini.');
        }

        return $next($request);
    }
}
