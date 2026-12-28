<?php

namespace App\Filament\Pages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

class ClaudeConnectionPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-link';

    protected static string $view = 'filament.pages.claude-connection';

    protected static ?string $navigationLabel = 'Koneksi Claude';

    protected static ?string $title = 'Koneksi Claude';

    protected static ?string $slug = 'koneksi-claude';

    protected static ?string $navigationGroup = 'Pengaturan Sistem';

    protected static ?int $navigationSort = 95;

    public static function canAccess(): bool
    {
        return class_exists(Passport::class) && (auth()->user()?->isSuperAdmin() ?? false);
    }

    /**
     * Sambungan yang masih bisa dipakai: token akses belum dicabut dan token pembaruannya belum kedaluwarsa.
     *
     * @return Collection<string, array{id: string, name: string, user: string, last_used: string}>
     */
    public function getConnections(): Collection
    {
        $tokens = Token::query()
            ->with('client')
            ->where('revoked', false)
            ->whereHas('refreshToken', fn ($query) => $query->where('revoked', false)->where('expires_at', '>', now()))
            ->latest()
            ->get();

        $emails = User::whereIn('id', $tokens->pluck('user_id')->unique())->pluck('email', 'id');

        return $tokens
            ->groupBy('client_id')
            ->map(fn (Collection $tokens): array => [
                'id' => $tokens->first()->client_id,
                'name' => $tokens->first()->client->name,
                'user' => $tokens->pluck('user_id')->unique()->map(fn (int $id): ?string => $emails->get($id))->filter()->implode(', '),
                'last_used' => $tokens->first()->created_at->translatedFormat('d M Y, H:i').' WIB',
            ]);
    }

    public function revokeAction(): Action
    {
        return Action::make('revoke')
            ->label('Cabut akses')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Cabut akses Claude?')
            ->modalDescription('Claude langsung tidak bisa mengelola event lewat sambungan ini. Anda bisa menghubungkannya lagi kapan saja.')
            ->modalSubmitActionLabel('Cabut akses')
            ->action(function (array $arguments): void {
                DB::transaction(function () use ($arguments): void {
                    $tokens = Token::where('client_id', $arguments['client'])->where('revoked', false);

                    RefreshToken::whereIn('access_token_id', $tokens->clone()->select('id'))->update(['revoked' => true]);
                    $tokens->update(['revoked' => true]);
                });

                Notification::make()->title('Akses dicabut')->success()->send();
            });
    }
}
