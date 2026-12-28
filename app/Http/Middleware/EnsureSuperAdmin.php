<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    /**
     * Tolak permintaan dari akun nonaktif atau yang bukan superadmin.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user?->is_active && $user->isSuperAdmin(), 403, 'Hanya superadmin aktif yang dapat memakai konektor ini.');

        return $next($request);
    }
}
