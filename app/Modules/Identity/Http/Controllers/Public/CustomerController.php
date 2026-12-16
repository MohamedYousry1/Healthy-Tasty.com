<?php

namespace App\Modules\Identity\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\CustomerAddress;
use App\Modules\Identity\Services\AuthService;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\BusinessException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerController extends Controller
{
    public function show(Request $request, AuthService $auth): JsonResponse
    {
        return ApiResponse::ok($auth->customerCard($request->user()));
    }

    public function update(Request $request, AuthService $auth): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email', 'unique:customers,email,'.$request->user()?->id],
            'mobile' => ['sometimes', 'nullable', 'string', 'unique:customers,mobile,'.$request->user()?->id],
            'password' => ['sometimes', 'string', 'min:8'],
        ]);
        $customer = $request->user();
        $customer->fill($data);
        if (($customer->email === null || $customer->email === '') && ($customer->mobile === null || $customer->mobile === '')) {
            throw new BusinessException('validation_error', [
                'ar' => 'البريد أو الموبايل مطلوب',
                'en' => 'Email or mobile is required',
            ], 422, 'email');
        }
        $emailChanged = $customer->isDirty('email');
        if ($emailChanged && array_key_exists('password', $data)) {
            throw new BusinessException('validation_error', [
                'ar' => 'غيّر البريد أو كلمة المرور في طلب منفصل',
                'en' => 'Email and password must be changed in separate requests',
            ], 422, 'password');
        }
        if ($emailChanged) {
            $customer->email_verified_at = null;
            $customer->google_sub = null;
            $customer->password = Str::random(40);
        }
        DB::transaction(function () use ($customer, $emailChanged) {
            $customer->save();
            if ($emailChanged) {
                $customer->tokens()->delete();
            }
        });
        if ($emailChanged && $customer->email !== null) {
            $auth->sendVerification($customer);
        }

        return ApiResponse::ok($auth->customerCard($customer));
    }

    public function addresses(Request $request): JsonResponse
    {
        return ApiResponse::ok($request->user()->addresses()->get()->map(fn (CustomerAddress $address) => $this->card($address))->all());
    }

    public function storeAddress(Request $request): JsonResponse
    {
        $data = $this->validateAddress($request);
        $address = DB::transaction(function () use ($request, $data) {
            $customer = $request->user();
            $makeDefault = (bool) ($data['is_default'] ?? false) || $customer->addresses()->where('is_default', true)->doesntExist();
            if ($makeDefault) {
                $customer->addresses()->update(['is_default' => false]);
            }
            $data['is_default'] = $makeDefault;

            return $customer->addresses()->create($data);
        });

        return ApiResponse::ok($this->card($address), status: 201);
    }

    public function updateAddress(Request $request, int $id): JsonResponse
    {
        $address = $this->owned($request, $id);
        $data = $this->validateAddress($request);
        DB::transaction(function () use ($request, $address, $data) {
            if (! empty($data['is_default'])) {
                $request->user()->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
            }
            $address->update($data);
        });

        return ApiResponse::ok($this->card($address->fresh()));
    }

    public function deleteAddress(Request $request, int $id): JsonResponse
    {
        $this->owned($request, $id)->delete();

        return ApiResponse::ok(null);
    }

    private function validateAddress(Request $request): array
    {
        return $request->validate([
            'label' => ['nullable', 'string'],
            'governorate_id' => ['required', 'integer', 'exists:governorates,id'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'line' => ['required', 'string'],
            'building' => ['nullable', 'string'],
            'floor' => ['nullable', 'string'],
            'apartment' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
    }

    private function owned(Request $request, int $id): CustomerAddress
    {
        $address = $request->user()->addresses()->find($id);
        if ($address === null) {
            throw new BusinessException('not_found', ['ar' => 'العنوان غير موجود', 'en' => 'Address was not found'], 404);
        }

        return $address;
    }

    private function card(CustomerAddress $address): array
    {
        return [
            'id' => $address->id,
            'label' => $address->label,
            'governorate_id' => $address->governorate_id,
            'area_id' => $address->area_id,
            'line' => $address->line,
            'building' => $address->building,
            'floor' => $address->floor,
            'apartment' => $address->apartment,
            'notes' => $address->notes,
            'is_default' => (bool) $address->is_default,
        ];
    }
}
