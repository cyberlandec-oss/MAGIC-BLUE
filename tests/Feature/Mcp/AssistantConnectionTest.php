<?php

use App\Enums\McpAccess;
use App\Models\McpGrantWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Passport;

beforeEach(function (): void {
    if (! file_exists(storage_path('oauth-private.key'))) {
        Artisan::call('passport:keys', ['--no-interaction' => true]);
    }

    $this->workspace = Workspace::factory()->create(['name' => 'My shop']);
    $this->user = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    WorkspaceMembership::factory()->owner()->create(['user_id' => $this->user->id, 'workspace_id' => $this->workspace->id]);
});

/**
 * Connect the way Claude or ChatGPT does: register, consent, exchange the code.
 *
 * @return array{client_id: string, access_token: string, refresh_token: string}
 */
function connectOverOAuth(?string $access, ?string $clientId = null): array
{
    $callback = 'https://assistant.example/callback';
    $clientId ??= test()->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$callback]])
        ->assertSuccessful()->json('client_id');
    $verifier = Str::random(64);

    test()->actingAs(test()->user)->get('/oauth/authorize?'.http_build_query([
        'client_id' => $clientId, 'redirect_uri' => $callback, 'response_type' => 'code', 'scope' => 'mcp:use',
        'state' => 'xyz', 'code_challenge_method' => 'S256',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
    ]))->assertOk()->assertSee(['My shop', 'assistant.example']);

    $location = test()->post('/oauth/authorize', array_filter([
        'auth_token' => session('authToken'), 'client_id' => $clientId,
        'workspace_id' => test()->workspace->id, 'access' => $access,
    ]))->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
    auth()->logout();

    $tokens = test()->post('/oauth/token', [
        'grant_type' => 'authorization_code', 'client_id' => $clientId, 'redirect_uri' => $callback,
        'code' => $query['code'], 'code_verifier' => $verifier,
    ])->assertOk()->json();

    return ['client_id' => $clientId, ...$tokens];
}

function callTool(string $token, string $method, array $params = []): array
{
    app('auth')->forgetGuards();

    return test()->withToken($token)->postJson('/mcp', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params,
    ], ['Accept' => 'application/json, text/event-stream'])->assertOk()->json('result');
}

test('an assistant connects, works, and keeps its workspace and access after renewing', function (): void {
    $tokens = connectOverOAuth('read');

    expect(array_column(callTool($tokens['access_token'], 'tools/list')['tools'], 'name'))
        ->toContain('get_analytics')->not->toContain('create_post');

    $renewed = $this->post('/oauth/token', [
        'grant_type' => 'refresh_token', 'client_id' => $tokens['client_id'], 'refresh_token' => $tokens['refresh_token'],
    ])->assertOk()->json();

    expect(callTool($renewed['access_token'], 'tools/call', ['name' => 'list_workspaces', 'arguments' => (object) []]))
        ->isError->toBeFalse()
        ->content->{0}->text->toContain($this->workspace->id)
        ->and(McpGrantWorkspace::sole()->access)->toBe(McpAccess::Read);
});

test('without a choice the assistant may only prepare drafts', function (): void {
    connectOverOAuth(null);

    expect(McpGrantWorkspace::sole()->access)->toBe(McpAccess::Draft);
});

test('connecting again asks for the workspace and access again', function (): void {
    $first = connectOverOAuth('full');
    $second = connectOverOAuth('read', $first['client_id']);

    expect(array_column(callTool($second['access_token'], 'tools/list')['tools'], 'name'))
        ->toContain('list_posts')->not->toContain('publish_post');
});

test('a person sees, limits and disconnects their own assistants', function (): void {
    $tokens = connectOverOAuth('full');
    $grant = McpGrantWorkspace::sole();

    $this->actingAs($this->user)->get(route('ai-assistants.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/ai-assistants')
            ->has('accessLevels', 3)
            ->has('assistants', 1)
            ->where('assistants.0.name', 'Claude')
            ->where('assistants.0.workspace', 'My shop')
            ->where('assistants.0.access', 'full'));

    $this->patch(route('ai-assistants.update', $grant), ['access' => 'read'])->assertRedirect();
    expect($grant->fresh()->access)->toBe(McpAccess::Read);

    $this->delete(route('ai-assistants.destroy', $grant))->assertRedirect();
    expect(McpGrantWorkspace::count())->toBe(0)
        ->and(Passport::token()->newQuery()->where('revoked', false)->count())->toBe(0);

    app('auth')->forgetGuards();
    $this->withToken($tokens['access_token'])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized();
    $this->post('/oauth/token', [
        'grant_type' => 'refresh_token', 'client_id' => $tokens['client_id'], 'refresh_token' => $tokens['refresh_token'],
    ])->assertStatus(400);
});

test('nobody can touch the assistants of another person', function (): void {
    connectOverOAuth('full');
    $grant = McpGrantWorkspace::sole();

    $this->actingAs(User::factory()->create());
    $this->patch(route('ai-assistants.update', $grant), ['access' => 'read'])->assertNotFound();
    $this->delete(route('ai-assistants.destroy', $grant))->assertNotFound();
    $this->get(route('ai-assistants.index'))->assertInertia(fn (Assert $page) => $page->has('assistants', 0));

    expect($grant->fresh()->access)->toBe(McpAccess::Full);
});
