<?php

namespace App\Modules\Identity\Services;

use App\Modules\Cart\Services\CartService;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\Customer;
use App\Shared\Http\BusinessException;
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
        if ($customer === null && $email !== null) {
            $existingEmail = Customer::query()->where('email', $email)->first();
            if ($existingEmail !== null) {
                $customer = $this->linkGoogle($existingEmail, $sub);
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
     * Decide whether a Google identity may attach to an account found by email.
     * Google has already proven the caller controls this email, so the only question
     * is whether the existing account can be trusted to belong to that same person.
     */

    private function linkGoogle(Customer $customer, string $sub): Customer
    {
        if ($customer->google_sub !== null) {
            throw new BusinessException('conflict', [
                'ar' => 'هذا البريد مرتبط بحساب جوجل آخر',
                'en' => 'This email is linked to a different Google account',
            ], 409);
        }
        // reset() marks the email verified and revokes tokens, and the next Google sign-in links.
        if ($customer->email_verified_at === null) {
            Password::broker('customers')->sendResetLink(['email' => $customer->email]);
            throw new BusinessException('account_recovery_required', [
                'ar' => 'يوجد حساب غير موثق بهذا البريد. أرسلنا رسالة لإعادة تعيين كلمة المرور إلى بريدك. أعد تعيينها ثم سجّل الدخول بجوجل مرة أخرى',
                'en' => 'An unverified account already uses this email. We sent a password reset email to it. Reset your password, then sign in with Google again.',
            ], 409);
        }
        $customer->update(['google_sub' => $sub]);

        return $customer;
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
