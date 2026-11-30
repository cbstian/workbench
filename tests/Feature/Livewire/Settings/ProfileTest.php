<?php

use App\Enums\ColorPalette;
use App\Livewire\Settings\Profile;
use App\Models\McpConnection;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Token;
use Livewire\Livewire;

it('redirects guests to the login screen', function () {
    $this->get(route('settings.profile'))->assertRedirect(route('login'));
});

it('renders the settings page with the current profile', function () {
    $this->actingAs(User::factory()->create(['name' => 'Ada Lovelace']))
        ->get(route('settings.profile'))
        ->assertOk()
        ->assertSeeLivewire(Profile::class)
        ->assertSee('Ada Lovelace');
});

it('updates the name and email', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('profile.name', 'Grace Hopper')
        ->set('profile.email', 'grace@example.com')
        ->call('saveProfile')
        ->assertHasNoErrors();

    expect($user->fresh())
        ->name->toBe('Grace Hopper')
        ->email->toBe('grace@example.com')
        ->email_verified_at->toBeNull();
});

it('rejects an email that belongs to another user', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('profile.email', 'taken@example.com')
        ->call('saveProfile')
        ->assertHasErrors(['profile.email' => 'unique']);
});

it('changes the password when the current one is correct', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('passwordForm.current_password', 'old-password')
        ->set('passwordForm.password', 'new-secret-password')
        ->set('passwordForm.password_confirmation', 'new-secret-password')
        ->call('savePassword')
        ->assertHasNoErrors()
        ->assertSet('passwordForm.current_password', '');

    expect(Hash::check('new-secret-password', $user->fresh()->password))->toBeTrue();
});

it('keeps the password when the current one is wrong', function () {
    $user = User::factory()->create(['password' => 'old-password']);

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('passwordForm.current_password', 'not-my-password')
        ->set('passwordForm.password', 'new-secret-password')
        ->set('passwordForm.password_confirmation', 'new-secret-password')
        ->call('savePassword')
        ->assertHasErrors(['passwordForm.current_password' => 'current_password']);

    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});

it('saves the chosen palette and applies it without reloading', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->assertSet('palette', 'roble')
        ->set('palette', 'oceano')
        ->assertHasNoErrors()
        ->assertDispatched('palette-changed', palette: 'oceano');

    expect($user->fresh()->palette)->toBe(ColorPalette::Oceano);
});

it('rejects a palette that does not exist', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(Profile::class)
        ->set('palette', 'neon')
        ->assertHasErrors(['palette'])
        ->assertNotDispatched('palette-changed');

    expect($user->fresh()->palette)->toBe(ColorPalette::Roble);
});

it('renders the user palette on the html element', function () {
    $this->actingAs(User::factory()->create(['palette' => ColorPalette::Bosque]))
        ->get(route('settings.profile'))
        ->assertOk()
        ->assertSee('data-palette="bosque"', escape: false);
});

it('shows the MCP connections only to users who may connect', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    McpConnection::factory()->for($owner)->for($workspace)->create();

    $this->actingAs($owner)->get(route('settings.profile'))
        ->assertOk()
        ->assertSee('Conexiones MCP')
        ->assertSee(url('/mcp'))
        ->assertSee('Claude');

    $this->actingAs(User::factory()->create())->get(route('settings.profile'))
        ->assertOk()
        ->assertDontSee('Conexiones MCP');
});

it('revokes an MCP connection and its tokens', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $connection = McpConnection::factory()->for($owner)->for($workspace)->create();
    $token = Token::query()->forceCreate(['id' => 'token-1', 'user_id' => $owner->id, 'client_id' => $connection->oauth_client_id, 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addDay()]);

    Livewire::actingAs($owner)
        ->test(Profile::class)
        ->call('revokeMcpConnection', $connection->id);

    expect(McpConnection::query()->count())->toBe(0)
        ->and($token->fresh()->revoked)->toBeTrue();
});

it('does not revoke the MCP connection of another user', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $connection = McpConnection::factory()->for($owner)->for($workspace)->create();

    Livewire::actingAs(User::factory()->create())
        ->test(Profile::class)
        ->call('revokeMcpConnection', $connection->id)
        ->assertNotFound();

    expect($connection->fresh())->not->toBeNull();
});
