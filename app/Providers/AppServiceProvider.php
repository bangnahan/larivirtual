<?php

namespace App\Providers;

use Carbon\CarbonInterval;
use Illuminate\Contracts\View\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (class_exists(Passport::class)) {
            Passport::$deviceCodeGrantEnabled = false;
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Paket Passport baru tersedia setelah `composer install`; situs harus tetap jalan sebelum itu.
        if (class_exists(Passport::class)) {
            $this->configureClaudeConnector();
        }
    }

    /**
     * Atur login OAuth untuk konektor Claude (MCP), khusus superadmin.
     */
    private function configureClaudeConnector(): void
    {
        Passport::tokensExpireIn(CarbonInterval::hours(8));
        Passport::refreshTokensExpireIn(CarbonInterval::days(90));

        Passport::authorizationView(function (array $parameters): View {
            $user = $parameters['user'];

            abort_unless($user->is_active && $user->isSuperAdmin(), 403, 'Hanya superadmin yang dapat menghubungkan Claude.');

            return view('mcp.authorize', $parameters);
        });
    }
}
