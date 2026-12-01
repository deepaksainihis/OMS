<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiResponse;
use App\Http\Resources\Api\V1\SessionResource;
use App\Models\User;
use App\Services\Auth\ApiAuthService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController
{
    public function __construct(private readonly ApiAuthService $auth) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'business_code' => ['required', 'string', 'max:30'],
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        return $this->session($this->auth->login($data['business_code'], $data['login'], $data['password'], $data['device_name']), 'Signed in');
    }

    public function guestLogin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'business_code' => ['required', 'string', 'max:30'],
            'pin' => ['required', 'string', 'regex:/^\d{4,6}$/'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        return $this->session($this->auth->guestLogin($data['business_code'], $data['pin'], $data['device_name']), 'Signed in as guest');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::ok(new SessionResource($user, TenantContext::tenant()));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::ok(null, 'Signed out');
    }

    private function session(array $result, string $message): JsonResponse
    {
        return ApiResponse::ok([
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'expires_at' => $result['expires_at']->format(DATE_ATOM),
            ...(new SessionResource($result['user'], $result['tenant']))->resolve(request()),
        ], $message);
    }
}
