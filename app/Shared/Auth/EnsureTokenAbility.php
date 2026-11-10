<?php

namespace App\Shared\Auth;

use App\Shared\Http\ApiResponse;
use Closure;
use Illuminate\Http\Request;

final class EnsureTokenAbility
{
    public function handle(Request $request, Closure $next, string $ability): mixed
    {
        $token = $request->user()?->currentAccessToken();
        if ($token === null || ! $token->can($ability)) {
            return ApiResponse::error('forbidden', [
                'ar' => 'الرمز لا يملك هذه القدرة',
                'en' => 'Token is missing the required ability',
            ], 403);
        }

        return $next($request);
    }
}
