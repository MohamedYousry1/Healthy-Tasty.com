<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\Customer;
use App\Shared\Http\BusinessException;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final class OptionalCustomer
{
    public function resolve(Request $request): ?Customer
    {
        $plain = $request->bearerToken();
        if ($plain === null || $plain === '') {
            return null;
        }
        $token = PersonalAccessToken::findToken($plain);
        $user = $token?->tokenable;
        if ($token === null || ! $token->can('customer') || ! $user instanceof Customer) {
            throw new BusinessException('unauthenticated', [
                'ar' => 'الرمز غير صالح',
                'en' => 'The token is invalid',
            ], 401);
        }

        return $user;
    }
}
