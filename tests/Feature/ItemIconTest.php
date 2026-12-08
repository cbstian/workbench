<?php

use App\Livewire\Clients\Index as ClientsIndex;
use App\Livewire\Projects\Index;
use App\Livewire\Wiki\Index as WikiIndex;
use App\Models\Client;
use App\Models\Project;
use App\Support\ItemIcon;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

it('saves a project with a technology logo or a technical icon', function (string $icon) {
    [$owner, $workspace] = superAdminWithWorkspace();

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->call('create')
        ->set('form.name', 'Infraestructura')
        ->set('form.icon', $icon)
        ->call('save')
        ->assertHasNoErrors();

    expect($workspace->projects()->sole()->icon)->toBe($icon);
})->with(['si:laravel', 'tabler:database', '🚀']);

it('rejects icons that do not exist', function (string $icon) {
    [$owner] = superAdminWithWorkspace();

    Livewire::actingAs($owner)
        ->test(Index::class)
        ->call('create')
        ->set('form.name', 'Infraestructura')
        ->set('form.icon', $icon)
        ->call('save')
        ->assertHasErrors('form.icon');
})->with(['si:no-existe', 'tabler:no-existe', 'otro:laravel', str_repeat('x', 65)]);

it('saves a wiki page with a technical icon', function () {
    [$owner, $workspace] = superAdminWithWorkspace();

    Livewire::actingAs($owner)
        ->test(WikiIndex::class)
        ->call('create')
        ->set('title', 'Servidores')
        ->set('icon', 'tabler:server')
        ->call('save')
        ->assertHasNoErrors();

    expect($workspace->pages()->sole()->icon)->toBe('tabler:server');
});

it('renders an SVG icon in the brand color on the project page', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $project = Project::factory()->for($workspace)->create(['icon' => 'si:laravel']);

    $this->actingAs($owner)
        ->get(route('projects.show', $project))
        ->assertOk()
        ->assertSee('style="color: #FF2D20"', false)
        ->assertDontSeeText('si:laravel');
});

it('keeps SVG icon values out of plain-text labels', function () {
    $icons = app(ItemIcon::class);

    expect($icons->emoji('si:laravel'))->toBeNull()
        ->and($icons->emoji('📁'))->toBe('📁')
        ->and($icons->brandColor('github'))->toBeNull();
});

it('searches icons for signed-in users only', function () {
    [$owner] = superAdminWithWorkspace();

    $this->getJson(route('item-icons.search', ['set' => 'si', 'q' => 'docker']))->assertUnauthorized();

    $this->actingAs($owner)
        ->getJson(route('item-icons.search', ['set' => 'si', 'q' => 'docker']))
        ->assertOk()
        ->assertJsonPath('icons.0.value', 'si:docker')
        ->assertJsonPath('icons.0.label', 'Docker');

    $this->actingAs($owner)
        ->getJson(route('item-icons.search', ['value' => 'tabler:database']))
        ->assertOk()
        ->assertJsonCount(1, 'icons');
});

it('saves an organization with an icon from the library', function () {
    [$owner, $workspace] = superAdminWithWorkspace();

    Livewire::actingAs($owner)
        ->test(ClientsIndex::class)
        ->call('create')
        ->set('form.name', 'Sistema Ventas')
        ->set('form.icon', 'tabler:server')
        ->call('save')
        ->assertHasNoErrors();

    expect($workspace->clients()->sole()->icon)->toBe('tabler:server');

    Livewire::actingAs($owner)
        ->test(ClientsIndex::class)
        ->call('create')
        ->set('form.name', 'Otra')
        ->set('form.icon', 'tabler:no-existe')
        ->call('save')
        ->assertHasErrors('form.icon');
});

it('shows the organization logo over its icon, and the icon over its initial', function () {
    [$owner, $workspace] = superAdminWithWorkspace();
    $withIcon = Client::factory()->for($workspace)->create(['name' => 'Sistema Ventas', 'icon' => 'si:laravel']);
    $withLogo = Client::factory()->for($workspace)->create(['name' => 'Río Azul', 'icon' => 'si:laravel', 'logo_path' => 'logos/rio.png']);

    expect(Blade::render('<x-app.client-logo :client="$client" />', ['client' => $withIcon]))
        ->toContain('style="color: #FF2D20"')
        ->not->toContain('>S<');
    expect(Blade::render('<x-app.client-logo :client="$client" />', ['client' => $withLogo]))
        ->toContain('Logo de Río Azul')
        ->not->toContain('#FF2D20');
});
