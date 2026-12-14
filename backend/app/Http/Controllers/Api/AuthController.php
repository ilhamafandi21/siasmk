<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:256'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::query()
            ->where(function ($query) use ($validated): void {
                $query->where('email', $validated['identifier'])
                    ->orWhere('username', $validated['identifier']);
            })
            ->where('status', 'active')
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'identifier' => ['The provided credentials are incorrect.'],
            ]);
        }

        $token = $user->createToken($validated['device_name'] ?? 'web-client');

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'platform_roles' => $user->platformRoles()->where('status', 'active')->pluck('role_key')->values(),
                'memberships' => $user->tenantMemberships()
                    ->where('status', 'active')
                    ->whereHas('tenant', fn ($query) => $query->where('status', 'active'))
                    ->with('tenant:id,name,slug,status')
                    ->get()
                    ->map(fn ($membership) => [
                        'tenant_id' => $membership->tenant_id,
                        'school' => $membership->tenant?->name,
                        'slug' => $membership->tenant?->slug,
                        'role' => $membership->role_key,
                    ]),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'platform_roles' => $user->platformRoles()->where('status', 'active')->pluck('role_key')->values(),
            'memberships' => $user->tenantMemberships()
                ->where('status', 'active')
                ->whereHas('tenant', fn ($query) => $query->where('status', 'active'))
                ->with('tenant:id,name,slug,status')
                ->get()
                ->map(fn ($membership) => [
                    'tenant_id' => $membership->tenant_id,
                    'school' => $membership->tenant?->name,
                    'slug' => $membership->tenant?->slug,
                    'role' => $membership->role_key,
                ]),
        ]);
    }
}
