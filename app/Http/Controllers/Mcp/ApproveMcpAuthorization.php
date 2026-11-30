<?php

namespace App\Http\Controllers\Mcp;

use App\Models\McpConnection;
use App\Models\User;
use App\Support\McpAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Bridge\Client as BridgeClient;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Bridge\User as BridgeUser;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Approves an MCP client's authorization request, pinning the connection to
 * the workspace chosen on the consent screen, then lets Passport issue the
 * authorization code.
 */
class ApproveMcpAuthorization
{
    public function __invoke(Request $request, McpAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        $eligible = $access->eligibleWorkspaces($user);

        $validated = $request->validate([
            'auth_token' => ['required', 'string'],
            'workspace' => ['required', 'string', Rule::in($eligible->pluck('uuid')->all())],
        ], [
            'workspace.in' => 'No puedes conectar el MCP a ese espacio de trabajo.',
        ], [
            'workspace' => 'espacio de trabajo',
        ]);

        $authRequest = $this->pendingAuthorization($request, $validated['auth_token']);

        McpConnection::query()->updateOrCreate(
            ['user_id' => $user->id, 'oauth_client_id' => $authRequest->getClient()->getIdentifier()],
            ['workspace_id' => $eligible->firstWhere('uuid', $validated['workspace'])->id],
        );

        return app()->call([app(ApproveAuthorizationController::class), 'approve']);
    }

    /**
     * The request Passport keeps in the session while the consent screen is
     * shown. It is read without consuming it; Passport's approval does that.
     */
    private function pendingAuthorization(Request $request, string $authToken): AuthorizationRequestInterface
    {
        $serialized = $request->session()->get('authRequest');

        if ($request->session()->get('authToken') !== $authToken || ! is_string($serialized)) {
            throw ValidationException::withMessages([
                'workspace' => 'La solicitud de autorización expiró. Vuelve a conectar desde tu cliente MCP.',
            ]);
        }

        return unserialize($serialized, ['allowed_classes' => [
            AuthorizationRequest::class,
            BridgeClient::class,
            Scope::class,
            BridgeUser::class,
        ]]);
    }
}
