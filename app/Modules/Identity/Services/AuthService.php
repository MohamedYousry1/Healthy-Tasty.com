<?php

namespace App\Modules\Identity\Services;

use App\Modules\Cart\Services\CartService;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\Customer;
use App\Shared\Http\BusinessException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final class AuthService
{
    public function __construct(private CartService $carts, private GoogleIdToken $google) {}

    public function register(array $input, ?string $cartToken): array
    {
        $email = $this->blank($input['email'] ?? null);
        $mobile = $this->blank($input['mobile'] ?? null);
        if ($email === null && $mobile === null) {
            throw new BusinessException('validation_error', [
                'ar' => 'البريد أو الموبايل مطلوب',
                'en' => 'Email or mobile is required',
            ], 422, 'email');
        }
        $this->assertGmail($email);
        $this->assertMobile($mobile);
        $customer = Customer::query()->create([
            'name' => $input['name'],
            'email' => $email,
            'mobile' => $mobile,
            'password' => $input['password'],
        ]);
        if ($email !== null) {
            $this->sendVerification($customer);
        }
        $this->carts->merge($customer, $cartToken);

        return $this->tokenPayload($customer);
    }

    public function login(array $input, ?string $cartToken): array
    {
        $email = $this->blank($input['email'] ?? null);
        $mobile = $this->blank($input['mobile'] ?? null);
        if ($email === null && $mobile === null) {
            throw new BusinessException('validation_error', [
                'ar' => 'البريد أو الموبايل مطلوب',
                'en' => 'Email or mobile is required',
            ], 422, 'email');
        }
        $this->assertGmail($email);
        $this->assertMobile($mobile);
        $customer = Customer::query()
            ->when($email, fn($q) => $q->where('email', $email))
            ->when($mobile, fn($q) => $q->where('mobile', $mobile))
            ->first();
        if ($customer === null || ! Hash::check((string) ($input['password'] ?? ''), (string) $customer->password)) {
            throw new BusinessException('unauthenticated', [
                'ar' => 'بيانات الدخول غير صحيحة',
                'en' => 'Credentials are invalid',
            ], 401);
        }
        $this->carts->merge($customer, $cartToken);

        return $this->tokenPayload($customer);
    }

    public function google(string $idToken, ?string $cartToken): array
    {
        $payload = $this->google->verify($idToken);
        $sub = (string) $payload['sub'];
        $email = $this->blank($payload['email'] ?? null);
        $customer = Customer::query()->where('google_sub', $sub)->first();
        if ($customer !== null) {
            $this->refreshGoogleAccount($customer, $email);
        } elseif ($email !== null) {
            $existingEmail = Customer::query()->where('email', $email)->first();
            if ($existingEmail !== null) {
                $customer = $this->linkGoogle($existingEmail, $sub, $email);
            }
        }
        if ($customer === null) {
            $customer = Customer::query()->create([
                'name' => $payload['name'] ?? 'Customer',
                'email' => $email,
                'mobile' => null,
                'google_sub' => $sub,
                'password' => Str::random(40),
                'email_verified_at' => $email !== null ? now() : null,
            ]);
        }
        $this->carts->merge($customer, $cartToken);

        return $this->tokenPayload($customer);
    }

    /**
     * Attach a Google identity to an account found by email.
     * The token already proved the caller controls this email.
     * An unverified account is claimed now: its password is replaced and its sessions are revoked.
     * A verified account keeps its password and sessions.
     */

    private function linkGoogle(Customer $customer, string $sub, string $expectedEmail): Customer
    {
        return DB::transaction(function () use (
            $customer,
            $sub,
            $expectedEmail
        ) {
            $customer = Customer::query()
                ->lockForUpdate()
                ->findOrFail($customer->id);

            if ($customer->email !== $expectedEmail) {
                throw new BusinessException('conflict', [
                    'ar' => 'بيانات الحساب تغيرت، يرجى تسجيل الدخول مره اخرى',
                    'en' => 'Account details changed, please try again',
                ], 409);
            }

            // Re-check after acquiring the lock.
            if ($customer->google_sub !== null) {
                if ($customer->google_sub === $sub) {
                    return $customer;
                }

                throw new BusinessException('conflict', [
                    'ar' => 'هذا البريد مرتبط بحساب جوجل آخر',
                    'en' => 'This email is linked to a different Google account',
                ], 409);
            }

            if ($customer->email_verified_at === null) {
                $customer->forceFill([
                    'google_sub' => $sub,
                    'email_verified_at' => now(),
                    'password' => Str::random(40),
                ])->save();

                $customer->tokens()->delete();

                return $customer;
            }

            $customer->update([
                'google_sub' => $sub,
            ]);

            return $customer;
        });
    }


    /**
     * A returning Google account keeps its stored email.
     * An empty email is filled from the token when no other account already uses it.
     * A missing verification timestamp is recorded because the token already proved the email.
     */
    private function refreshGoogleAccount(Customer $customer, ?string $email): void
    {
        $updates = [];
        $storedEmail = $this->blank($customer->email);

        if ($storedEmail === null && $email !== null) {
            $taken = Customer::query()
                ->where('email', $email)
                ->whereKeyNot($customer->id)
                ->exists();

            if (! $taken) {
                $updates['email'] = $email;
                $updates['email_verified_at'] = now();
            }
        } elseif (
            $storedEmail !== null &&
            $email !== null &&
            strcasecmp($storedEmail, $email) === 0 &&
            $customer->email_verified_at === null
        ) {
            $updates['email_verified_at'] = now();
        }

        if ($updates !== []) {
            $customer->update($updates);
        }
    }

    public function forgot(string $email): void
    {
        Password::broker('customers')->sendResetLink(['email' => $email]);
    }

    public function reset(string $email, string $token, string $password): void
    {
        $status = Password::broker('customers')->reset(
            ['email' => $email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password],
            function (Customer $customer, string $password) {
                $customer->forceFill([
                    'password' => $password,
                    'email_verified_at' => $customer->email_verified_at ?? now(),
                ])->save();
                $customer->tokens()->delete();
            }
        );
        if ($status !== Password::PASSWORD_RESET) {
            throw new BusinessException('validation_error', [
                'ar' => 'تعذر إعادة تعيين كلمة المرور',
                'en' => 'Password could not be reset',
            ], 422, 'token');
        }
    }

    public function verifyEmail(int $id, string $hash): array
    {
        $customer = Customer::query()->find($id);
        if ($customer === null || $customer->email === null || ! hash_equals(sha1($customer->email), $hash)) {
            throw new BusinessException('validation_error', [
                'ar' => 'رابط التوثيق غير صالح',
                'en' => 'Verification link is invalid',
            ], 422, 'hash');
        }
        if ($customer->hasVerifiedEmail()) {
            return ['status' => 'already_verified'];
        }
        $customer->markEmailAsVerified();

        return ['status' => 'verified'];
    }

    public function resendVerification(Customer $customer): void
    {
        if ($customer->email === null || $customer->hasVerifiedEmail()) {
            return;
        }
        $customer->sendEmailVerificationNotification();
    }
    public function sendVerification(Customer $customer): void
    {
        try {
            $customer->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function adminLogin(string $email, string $password): array
    {
        $admin = Admin::query()->where('email', $email)->first();
        if ($admin === null || ! Hash::check($password, (string) $admin->password)) {
            throw new BusinessException('unauthenticated', [
                'ar' => 'بيانات الدخول غير صحيحة',
                'en' => 'Credentials are invalid',
            ], 401);
        }
        $token = $admin->createToken('admin', ['admin'])->plainTextToken;

        return [
            'token' => $token,
            'admin' => ['id' => $admin->id, 'name' => $admin->name, 'email' => $admin->email],
        ];
    }

    public function tokenPayload(Customer $customer): array
    {
        return [
            'token' => $customer->createToken('customer', ['customer'])->plainTextToken,
            'customer' => $this->customerCard($customer),
        ];
    }

    public function customerCard(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'mobile' => $customer->mobile,
            'email_verified' => $customer->email_verified_at !== null,
        ];
    }

    private function blank(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    private function assertGmail(?string $email): void
    {
        if ($email !== null && ! preg_match('/^[^@\s]+@gmail\.com$/i', $email)) {
            throw new BusinessException('validation_error', [
                'ar' => 'البريد يجب أن يكون على Gmail',
                'en' => 'Email must be a Gmail address',
            ], 422, 'email');
        }
    }

    private function assertMobile(?string $mobile): void
    {
        if ($mobile !== null && ! preg_match('/^01\d{9}$/', $mobile)) {
            throw new BusinessException('validation_error', [
                'ar' => 'الموبايل يجب أن يكون 11 رقمًا ويبدأ بـ 01',
                'en' => 'Mobile must be 11 digits starting with 01',
            ], 422, 'mobile');
        }
    }
}
