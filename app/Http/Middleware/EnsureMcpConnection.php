<?php

namespace App\Http\Middleware;

use App\Mcp\McpContext;
use App\Models\McpConnection;
use App\Models\User;
use App\Support\McpAccess;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\Token;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the workspace an MCP request works on, from the connection of the
 * access token's OAuth client, and binds the McpContext.
 *
 * When there is no connection (the consent screen was skipped) or the user
 * lost access (deactivated, no longer admin, workspace in the trash), the
 * tokens are revoked so the next attempt asks for consent again.
 */
class EnsureMcpConnection
{
    public function __construct(private McpAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $clientId = $user instanceof User ? $user->token()?->oauth_client_id : null;

        $connection = $clientId === null ? null : McpConnection::query()
            ->with('workspace')
            ->where('user_id', $user->id)
            ->where('oauth_client_id', $clientId)
            ->first();

        if ($connection === null) {
            if ($clientId !== null) {
                Token::query()->where('user_id', $user->id)->where('client_id', $clientId)->update(['revoked' => true]);
            }

            return $this->deny('Esta conexión no tiene un espacio de trabajo asignado. Vuelve a conectar el cliente MCP.');
        }

        if ($connection->workspace === null || ! $this->access->canUse($user, $connection->workspace)) {
            $connection->revoke();

            return $this->deny('Tu perfil ya no tiene acceso al MCP en este espacio de trabajo.');
        }

        if ($connection->last_used_at === null || $connection->last_used_at->lt(now()->subMinute())) {
            $connection->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        app()->instance(McpContext::class, new McpContext($user, $connection->workspace, $connection));

        return $next($request);
    }

    private function deny(string $message): Response
    {
        return response()->json(['error' => 'access_denied', 'error_description' => $message], 403);
    }
}
