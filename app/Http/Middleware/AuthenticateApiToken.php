<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->extractToken($request);

        if ($token === null) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $accessToken = PersonalAccessToken::findByToken($token);

        if ($accessToken === null) {
            return response()->json([
                'message' => 'Invalid token.',
            ], 401);
        }

        if ($accessToken->isExpired()) {
            return response()->json([
                'message' => 'Token expired.',
            ], 401);
        }

        $accessToken->markAsUsed();

        $request->setUserResolver(fn () => $accessToken->user);
        $request->attributes->set('api_token', $accessToken);

        return $next($request);
    }

    protected function extractToken(Request $request): ?string
    {
        $header = $request->header('Authorization', '');

        if (str_starts_with($header, 'Bearer ')) {
            return substr($header, 7);
        }

        return null;
    }
}
