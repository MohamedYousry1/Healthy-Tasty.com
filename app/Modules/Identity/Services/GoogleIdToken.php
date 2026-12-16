<?php

namespace App\Modules\Identity\Services;

use App\Shared\Http\BusinessException;
use Google\Auth\AccessToken;

class GoogleIdToken
{
    public function verify(string $idToken): array
    {
        try {
            $payload = (new AccessToken())->verify($idToken, [
                'audience' => $this->audience(),
                'throwException' => true,
            ]);
        } catch (BusinessException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new BusinessException('unauthenticated', [
                'ar' => 'رمز جوجل غير صالح',
                'en' => 'Google token is invalid',
            ], 401);
        }

        return $this->validatedPayload(is_array($payload) ? $payload : []);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function validatedPayload(array $payload): array
    {
        if (
            ! is_string($payload['sub'] ?? null) ||
            trim($payload['sub']) === '' ||
            strlen($payload['sub']) > 255
        ) {
            throw new BusinessException('unauthenticated', [
                'ar' => 'رمز جوجل غير صالح',
                'en' => 'Google token is invalid',
            ], 401);
        }

        $verified = $payload['email_verified'] ?? null;
        if ($verified !== true) {
            throw new BusinessException('unauthenticated', [
                'ar' => 'البريد الإلكتروني غير موثق من جوجل',
                'en' => 'Google email is not verified',
            ], 401);
        }

        $email = is_string($payload['email'] ?? null) ? trim($payload['email']) : '';
        if ($email === '') {
            throw new BusinessException('unauthenticated', [
                'ar' => 'لم يتم استلام البريد الإلكتروني من جوجل',
                'en' => 'Google email is missing',
            ], 401);
        }
        $payload['email'] = $email;

        return $payload;
    }

    private function audience(): string
    {
        $audience = config('services.google.client_id');
        if (! is_string($audience) || trim($audience) === '') {
            throw new BusinessException('unauthenticated', [
                'ar' => 'إعداد جوجل غير مكتمل',
                'en' => 'Google client id is not configured',
            ], 401);
        }

        return trim($audience);
    }
}
