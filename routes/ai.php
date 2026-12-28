<?php

use App\Http\Middleware\EnsureSuperAdmin;
use App\Mcp\Servers\LarivirtualServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Passport;

if (! class_exists(Passport::class)) {
    return;
}

// Penemuan & pendaftaran klien OAuth terbuka untuk publik sesuai spesifikasi MCP, jadi dibatasi lajunya
Route::middleware('throttle:30,1')->group(function (): void {
    Mcp::oauthRoutes();
});

Mcp::web('/mcp', LarivirtualServer::class)
    ->middleware(['auth:api', EnsureSuperAdmin::class, 'throttle:120,1'])
    ->name('mcp.larivirtual');
