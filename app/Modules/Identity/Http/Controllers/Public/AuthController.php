<?php

namespace App\Modules\Identity\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\AuthService;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function register(Request $request, AuthService $auth): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'unique:customers,email'],
            'mobile' => ['nullable', 'string', 'unique:customers,mobile'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        return ApiResponse::ok($auth->register($data, $request->header('X-Cart-Token')), status: 201);
    }

    public function login(Request $request, AuthService $auth): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email'],
            'mobile' => ['nullable', 'string'],
            'password' => ['required', 'string'],
        ]);

        return ApiResponse::ok($auth->login($data, $request->header('X-Cart-Token')));
    }

    public function google(Request $request, AuthService $auth): JsonResponse
    {
        $data = $request->validate(['id_token' => ['required', 'string']]);

        return ApiResponse::ok($auth->google($data['id_token'], $request->header('X-Cart-Token')));
    }

    public function forgot(Request $request, AuthService $auth): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $auth->forgot($data['email']);

        return ApiResponse::ok(['status' => 'ok']);
    }

    public function reset(Request $request, AuthService $auth): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ]);
        $auth->reset($data['email'], $data['token'], $data['password']);

        return ApiResponse::ok(['status' => 'ok']);
    }

    public function verifyEmail(AuthService $auth, int $id, string $hash): JsonResponse
    {
        return ApiResponse::ok($auth->verifyEmail($id, $hash));
    }

    public function resendVerification(Request $request, AuthService $auth): JsonResponse
    {
        $auth->resendVerification($request->user());

        return ApiResponse::ok(['status' => 'ok']);
    }
    
    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return ApiResponse::ok(['status' => 'ok']);
    }
}
