<?php

use App\Http\Middleware\EnsureMcpConnection;
use App\Mcp\Servers\WorkbenchServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| MCP servers
|--------------------------------------------------------------------------
|
| MCP clients authenticate with OAuth (Passport). Dynamic client
| registration is public by spec, so it is rate limited. Each connection is
| pinned to one workspace on the consent screen (EnsureMcpConnection).
|
*/

Route::middleware('throttle:10,1')->group(fn () => Mcp::oauthRoutes());

Mcp::web('/mcp', WorkbenchServer::class)
    ->middleware(['auth:api', EnsureMcpConnection::class, 'throttle:120,1']);
