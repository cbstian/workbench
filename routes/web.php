<?php

use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\Mcp\ApproveMcpAuthorization;
use App\Http\Controllers\OpenNotificationController;
use App\Http\Controllers\PageFileController;
use App\Http\Controllers\SearchItemIconsController;
use App\Http\Controllers\TaskAttachmentController;
use App\Http\Middleware\EnsureCurrentWorkspace;
use App\Http\Middleware\EnsureUserIsActive;
use App\Livewire\Board;
use App\Livewire\Clients;
use App\Livewire\Dashboard;
use App\Livewire\Notifications;
use App\Livewire\Portal;
use App\Livewire\Projects;
use App\Livewire\Roles;
use App\Livewire\Settings;
use App\Livewire\Tasks;
use App\Livewire\Trash;
use App\Livewire\Users;
use App\Livewire\Wiki;
use App\Livewire\Workspaces;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes
|--------------------------------------------------------------------------
|
| Authentication routes (login, logout, password reset) are registered by
| Laravel Fortify; see config/fortify.php and FortifyServiceProvider.
|
| Pages inside a workspace use the current workspace (App\Support\CurrentWorkspace)
| and the EnsureCurrentWorkspace middleware.
|
*/

Route::view('/', 'landing')->name('home');

Route::middleware(['auth', EnsureUserIsActive::class])->group(function (): void {
    Route::livewire('/dashboard', Dashboard::class)->name('dashboard');

    Route::post('/oauth/authorize/workspace', ApproveMcpAuthorization::class)->name('mcp.authorize.approve');
    Route::livewire('/settings', Settings\Profile::class)->name('settings.profile');
    Route::livewire('/bandeja', Notifications\Index::class)->name('notifications.index');
    Route::get('/bandeja/{notification}', OpenNotificationController::class)->whereUuid('notification')->name('notifications.open');

    Route::livewire('/workspaces', Workspaces\Index::class)->name('workspaces.index');
    Route::get('/iconos', SearchItemIconsController::class)->name('item-icons.search');

    Route::post('/impersonation/{user:uuid}', [ImpersonationController::class, 'store'])->name('impersonation.start');
    Route::delete('/impersonation', [ImpersonationController::class, 'destroy'])->name('impersonation.stop');
    Route::livewire('/roles', Roles\Index::class)->name('roles.index');

    Route::middleware(EnsureCurrentWorkspace::class)->group(function (): void {
        Route::livewire('/pizarra', Board\Index::class)->name('board.index');
        Route::livewire('/tareas', Tasks\Index::class)->name('tasks.index');
        Route::livewire('/projects', Projects\Index::class)->name('projects.index');
        Route::livewire('/projects/{project}', Projects\Show::class)->name('projects.show');
        Route::livewire('/projects/{project}/settings', Projects\Settings::class)->name('projects.settings');
        Route::livewire('/tasks/{task}', Tasks\Show::class)->name('tasks.show');
        Route::get('/attachments/{attachment}', [TaskAttachmentController::class, 'show'])->name('attachments.show');
        Route::livewire('/wiki', Wiki\Index::class)->name('wiki.index');
        Route::livewire('/projects/{project}/wiki', Wiki\Index::class)->name('projects.wiki');
        Route::livewire('/pages/{page}', Wiki\PageShow::class)->name('pages.show');
        Route::get('/page-files/{file}', [PageFileController::class, 'show'])->name('page-files.show');
        Route::livewire('/organizaciones', Clients\Index::class)->name('clients.index');
        Route::livewire('/organizaciones/{client}', Clients\Show::class)->name('clients.show');
        Route::livewire('/organizaciones/{client}/wiki', Wiki\Index::class)->name('clients.wiki');
        Route::redirect('/clients', '/organizaciones');
        Route::livewire('/users', Users\Index::class)->name('users.index');
        Route::livewire('/trash', Trash\Index::class)->name('trash.index');

        Route::prefix('portal')->name('portal.')->group(function (): void {
            Route::livewire('/', Portal\Home::class)->name('index');
            Route::livewire('/proyectos/{project}', Portal\ProjectShow::class)->name('projects.show');
            Route::livewire('/paginas/{page}', Portal\PageShow::class)->name('pages.show');
        });
    });
});
