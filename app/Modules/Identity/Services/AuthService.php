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
            ->when($email, fn ($q) => $q->where('email', $email))
            ->when($mobile, fn ($q) => $q->where('mobile', $mobile))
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
            $customer = Customer::query()->where('email', $email)->first();
        }
        if ($customer === null) {
            $customer = Customer::query()->create([
                'name' => $payload['name'] ?? 'Customer',
                'email' => $email,
                'mobile' => null,
                'google_sub' => $sub,
                'password' => Str::random(40),
            ]);
        } elseif ($customer->google_sub === null) {
            $customer->update(['google_sub' => $sub]);
        }
        $this->carts->merge($customer, $cartToken);

        return $this->tokenPayload($customer);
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
                $customer->forceFill(['password' => $password])->save();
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
