<?php

namespace App\Http\Middleware;

use App\Models\WorkspaceApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-token auth for /api/v1. Tokens are stored as SHA-256 hashes and are
 * bound to a workspace, so every query must be scoped explicitly (the API is
 * stateless: there is no session workspace).
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $bearer = $request->bearerToken();

        if (! $bearer || ! preg_match('/^(inv_[A-Za-z0-9]{6})_(.+)$/', $bearer, $matches)) {
            return $this->unauthorized('Missing or malformed API token.');
        }

        $token = WorkspaceApiToken::query()
            ->where('prefix', $matches[1])
            ->where('token_hash', hash('sha256', $matches[2]))
            ->first();

        if (! $token) {
            return $this->unauthorized('Invalid API token.');
        }

        if ($token->expires_at && $token->expires_at->isPast()) {
            return $this->unauthorized('API token expired.');
        }

        $abilities = (array) ($token->abilities ?? ['*']);
        if ($ability && ! in_array('*', $abilities, true) && ! in_array($ability, $abilities, true)) {
            return response()->json(['message' => 'This token lacks the required ability.'], 403);
        }

        $workspace = $token->workspace;
        if (! $workspace) {
            return $this->unauthorized('Workspace not found for this token.');
        }

        if (! $workspace->activeSubscription()->feature('api_access', false)) {
            return response()->json(['message' => 'API access is not included in the current plan.'], 403);
        }

        $token->forceFill(['last_used_at' => now()])->saveQuietly();

        $request->attributes->set('api_token', $token);
        $request->attributes->set('api_workspace', $workspace);

        return $next($request);
    }

    private function unauthorized(string $message): Response
    {
        return response()->json(['message' => $message], 401);
    }
}
