<?php

namespace Tests\Feature;

use App\Filament\Pages\ClaudeConnectionPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClaudeConnectorAccessTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    private const VERIFIER = 'pengenal-rahasia-untuk-uji-pkce-yang-cukup-panjang-123456';

    protected function setUp(): void
    {
        parent::setUp();

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        config(['passport.private_key' => $privateKey, 'passport.public_key' => openssl_pkey_get_details($key)['key']]);
    }

    public function test_unauthenticated_client_is_pointed_to_the_oauth_metadata(): void
    {
        $response = $this->listTools(null);

        $response->assertUnauthorized();
        $this->assertStringContainsString('/.well-known/oauth-protected-resource/mcp', $response->headers->get('WWW-Authenticate'));
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', url('/mcp'));
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonPath('registration_endpoint', url('/oauth/register'));
    }

    public function test_client_registration_accepts_only_claude_and_local_addresses(): void
    {
        $this->postJson('/oauth/register', ['client_name' => 'Claude Code', 'redirect_uris' => ['http://localhost:54321/callback']])->assertCreated();
        $this->postJson('/oauth/register', ['client_name' => 'Penipu', 'redirect_uris' => ['https://claude.ai.penipu.test/callback']])->assertBadRequest();
    }

    public function test_guest_must_sign_in_through_the_admin_panel(): void
    {
        $this->get($this->authorizeUrl($this->registerClient()))->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_superadmin_connects_uses_and_revokes_the_connector(): void
    {
        $superadmin = $this->createUser('superadmin');
        $clientId = $this->registerClient();

        $tokens = $this->connect($superadmin, $clientId);

        $this->listTools($tokens['access_token'])->assertOk()->assertJsonCount(14, 'result.tools');

        Livewire::actingAs($superadmin)->test(ClaudeConnectionPage::class)
            ->assertSee('Claude Uji')
            ->callAction('revoke', arguments: ['client' => $clientId])
            ->assertSee('Belum ada sambungan');

        $this->app['auth']->forgetGuards();
        $this->listTools($tokens['access_token'])->assertUnauthorized();
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])->assertBadRequest();
    }

    public function test_connector_stops_working_when_the_account_loses_superadmin_access(): void
    {
        $superadmin = $this->createUser('superadmin');
        $token = $this->connect($superadmin, $this->registerClient())['access_token'];

        $superadmin->update(['role' => 'admin']);
        $this->app['auth']->forgetGuards();

        $this->listTools($token)->assertForbidden();
    }

    #[DataProvider('accountsWithoutAccess')]
    public function test_other_accounts_cannot_connect_or_use_the_connector(string $role, bool $isActive): void
    {
        $user = $this->createUser($role, $isActive);

        $this->actingAs($user)->get($this->authorizeUrl($this->registerClient()))->assertForbidden();

        Passport::actingAs($user, ['mcp:use']);
        $this->listTools(null)->assertForbidden();
    }

    public static function accountsWithoutAccess(): array
    {
        return [
            'admin' => ['admin', true],
            'penyelenggara' => ['organizer_owner', true],
            'superadmin nonaktif' => ['superadmin', false],
        ];
    }

    public function test_connection_page_is_only_for_superadmin(): void
    {
        $this->actingAs($this->createUser('admin'))->get(ClaudeConnectionPage::getUrl(panel: 'admin'))->assertForbidden();
        $this->actingAs($this->createUser('superadmin'))->get(ClaudeConnectionPage::getUrl(panel: 'admin'))->assertOk()->assertSee(url('/mcp'));
    }

    private function createUser(string $role, bool $isActive = true): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => $isActive]);
    }

    private function registerClient(): string
    {
        return $this->postJson('/oauth/register', ['client_name' => 'Claude Uji', 'redirect_uris' => [self::CALLBACK]])->assertCreated()->json('client_id');
    }

    private function authorizeUrl(string $clientId): string
    {
        return '/oauth/authorize?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => self::CALLBACK,
            'response_type' => 'code',
            'scope' => 'mcp:use',
            'state' => 'status-uji',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * @return array{access_token: string, refresh_token: string}
     */
    private function connect(User $user, string $clientId): array
    {
        $this->actingAs($user)->get($this->authorizeUrl($clientId))->assertOk()->assertSee('claude.ai')->assertSee($user->email);

        $callback = $this->post('/oauth/authorize', ['state' => 'status-uji', 'client_id' => $clientId, 'auth_token' => session('authToken')])
            ->assertRedirect()
            ->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK, $callback);
        parse_str(Str::after($callback, '?'), $query);

        $tokens = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::CALLBACK,
            'code_verifier' => self::VERIFIER,
            'code' => $query['code'],
        ])->assertOk()->json();

        $this->app['auth']->forgetGuards();

        return $tokens;
    }

    private function listTools(?string $token): TestResponse
    {
        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], array_filter([
            'Authorization' => $token === null ? null : "Bearer {$token}",
            'MCP-Protocol-Version' => '2025-06-18',
        ]));
    }
}
