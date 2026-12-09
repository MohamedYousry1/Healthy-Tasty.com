<?php

namespace App\Modules\Identity\Services;

use App\Shared\Http\BusinessException;
use Google\Auth\AccessToken;

final class GoogleIdToken
{
    public function verify(string $idToken): array
    {
        try {
            $payload = (new AccessToken())->verify($idToken, [
                'audience' => config('services.google.client_id'),
                'throwException' => true,
            ]);
        } catch (\Throwable $exception) {
            throw new BusinessException('unauthenticated', [
                'ar' => 'رمز جوجل غير صالح',
                'en' => 'Google token is invalid',
            ], 401);
        }
        if (! is_array($payload) || empty($payload['sub'])) {
            throw new BusinessException('unauthenticated', [
                'ar' => 'رمز جوجل غير صالح',
                'en' => 'Google token is invalid',
            ], 401);
        }

        if (($payload['email_verified'] ?? false) !== true) {
            throw new BusinessException('unauthenticated', [
                'ar' => 'البريد الإلكتروني غير موثق من جوجل',
                'en' => 'Google email is not verified',
            ], 401);
        }

        return $payload;
    }
}
