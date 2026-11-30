<?php

use App\Enums\WorkspaceRole;
use App\Mcp\McpContext;
use App\Models\McpConnection;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

const MCP_REDIRECT_URI = 'https://claude.ai/api/mcp/auth_callback';

function mcpClient(): Client
{
    return app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', [MCP_REDIRECT_URI], confidential: false);
}

/**
 * Query string of an OAuth authorization request with PKCE, as MCP clients send it.
 */
function authorizeQuery(Client $client): string
{
    return http_build_query([
        'client_id' => $client->getKey(),
        'redirect_uri' => MCP_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'xyz',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('a', 64), true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ]);
}

function initializeMcp(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => new stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1.0']],
    ];
}

it('asks the admin to pick one of their workspaces on the consent screen', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $admin = User::factory()->memberOf($workspace, WorkspaceRole::Admin)->create();
    $memberOnly = Workspace::factory()->create(['name' => 'Solo miembro']);
    $memberOnly->members()->attach($admin, ['role' => WorkspaceRole::Member]);

    $this->actingAs($admin)
        ->get('/oauth/authorize?'.authorizeQuery(mcpClient()))
        ->assertOk()
        ->assertSeeText('Espacio de trabajo')
        ->assertSee($workspace->name)
        ->assertDontSee('Solo miembro')
        ->assertSee('Autorizar');
});

it('shows members and client users that they cannot connect', function (WorkspaceRole $role) {
    [, $workspace] = superAdminWithWorkspace();
    $user = User::factory()->memberOf($workspace, $role)->create();

    $this->actingAs($user)
        ->get('/oauth/authorize?'.authorizeQuery(mcpClient()))
        ->assertOk()
        ->assertSee('Tu perfil no tiene acceso al MCP')
        ->assertDontSee('Autorizar');
})->with([WorkspaceRole::Member, WorkspaceRole::Client]);

it('pins the connection to the chosen workspace and issues the code', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $client = mcpClient();

    $this->actingAs($owner)->get('/oauth/authorize?'.authorizeQuery($client))->assertOk();

    $this->post(route('mcp.authorize.approve'), [
        'auth_token' => session('authToken'),
        'workspace' => $workspace->uuid,
    ])->assertRedirectContains(MCP_REDIRECT_URI.'?code=');

    expect(McpConnection::query()->sole())
        ->user_id->toBe($owner->id)
        ->oauth_client_id->toBe($client->getKey())
        ->workspace_id->toBe($workspace->id);
});

it('rejects a workspace the user cannot connect', function () {
    [$owner] = superAdminWithWorkspace();
    $foreign = Workspace::factory()->create();

    $this->actingAs($owner)->get('/oauth/authorize?'.authorizeQuery(mcpClient()))->assertOk();

    $this->post(route('mcp.authorize.approve'), [
        'auth_token' => session('authToken'),
        'workspace' => $foreign->uuid,
    ])->assertSessionHasErrors('workspace');

    expect(McpConnection::query()->count())->toBe(0);
});

it('serves the MCP server on the workspace of the connection', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $connection = McpConnection::factory()->for($owner)->for($workspace)->create();

    Passport::actingAs($owner, ['mcp:use'], 'api', $connection->client);

    $this->postJson('/mcp', initializeMcp())->assertOk();

    expect(app(McpContext::class)->workspace->id)->toBe($workspace->id)
        ->and($connection->fresh()->last_used_at)->not->toBeNull();
});

it('refuses a token without connection and revokes it', function () {
    [$owner] = superAdminWithWorkspace();
    $client = mcpClient();
    $token = Token::query()->forceCreate(['id' => 'token-1', 'user_id' => $owner->id, 'client_id' => $client->getKey(), 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addDay()]);

    Passport::actingAs($owner, ['mcp:use'], 'api', $client);

    $this->postJson('/mcp', initializeMcp())->assertForbidden();

    expect($token->fresh()->revoked)->toBeTrue();
});

it('revokes the connection of an admin who lost the role', function () {
    [, $workspace] = superAdminWithWorkspace();
    $admin = User::factory()->memberOf($workspace, WorkspaceRole::Admin)->create();
    $connection = McpConnection::factory()->for($admin)->for($workspace)->create();
    $workspace->members()->updateExistingPivot($admin->id, ['role' => WorkspaceRole::Member]);

    Passport::actingAs($admin->fresh(), ['mcp:use'], 'api', $connection->client);

    $this->postJson('/mcp', initializeMcp())->assertForbidden();

    expect(McpConnection::query()->count())->toBe(0);
});

it('rejects requests without a token', function () {
    $this->postJson('/mcp', initializeMcp())->assertUnauthorized();
});
