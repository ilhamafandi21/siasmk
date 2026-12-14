<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\Password;

final class AuthController extends Controller
{
    public function login(Request $request, TotpService $totp): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:256'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'mfa_code' => ['nullable', 'string', 'max:32'],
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

        if ($user->mfa_enabled_at && !$this->consumeMfaCode($user, $validated['mfa_code'] ?? '', $totp)) {
            throw ValidationException::withMessages(['mfa_code' => ['A valid authenticator or unused recovery code is required.']]);
        }

        $token = $user->createToken($validated['device_name'] ?? 'web-client');

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token->plainTextToken,
            'user' => $this->userPayload($user),
        ]);
    }


    public function mfaSetup(Request $request, TotpService $totp): JsonResponse
    {
        $user = $request->user();
        if ($user->mfa_enabled_at) {
            return response()->json(['message' => 'MFA is already enabled.'], 409);
        }

        $secret = $totp->generateSecret();
        $user->mfa_pending_secret = Crypt::encryptString($secret);
        $user->mfa_pending_expires_at = now()->addMinutes(10);
        $user->save();

        $issuer = rawurlencode((string) config('app.name', 'SIASMK'));
        $label = rawurlencode($issuer.':'.$user->email);
        return response()->json([
            'secret' => $secret,
            'otpauth_uri' => "otpauth://totp/{$label}?secret={$secret}&issuer={$issuer}&algorithm=SHA1&digits=6&period=30",
            'expires_at' => $user->mfa_pending_expires_at,
        ]);
    }

    public function mfaConfirm(Request $request, TotpService $totp): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        if ($user->mfa_enabled_at || !$user->mfa_pending_secret || !$user->mfa_pending_expires_at || $user->mfa_pending_expires_at->isPast()) {
            return response()->json(['message' => 'MFA setup is missing or expired. Start again.'], 422);
        }
        try {
            $secret = Crypt::decryptString($user->mfa_pending_secret);
        } catch (Throwable) {
            return response()->json(['message' => 'MFA setup could not be verified.'], 422);
        }
        if (!$totp->verify($secret, $validated['code'])) {
            throw ValidationException::withMessages(['code' => ['Invalid authenticator code.']]);
        }

        $codes = collect(range(1, 10))->map(fn () => strtoupper(Str::random(5)).'-'.strtoupper(Str::random(5)))->all();
        $user->mfa_secret = Crypt::encryptString($secret);
        $user->mfa_enabled_at = now();
        $user->mfa_recovery_codes = array_map(fn ($code) => Hash::make($code), $codes);
        $user->mfa_pending_secret = null;
        $user->mfa_pending_expires_at = null;
        $user->save();

        return response()->json(['message' => 'MFA enabled.', 'recovery_codes' => $codes, 'warning' => 'Save these codes securely; they are shown once.']);
    }

    public function mfaDisable(Request $request, TotpService $totp): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:256'],
            'code' => ['required', 'string', 'max:32'],
        ]);
        $user = $request->user();
        if (!$user->mfa_enabled_at || !Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['Credentials could not be verified.']]);
        }
        if (!$this->consumeMfaCode($user, $data['code'], $totp)) {
            throw ValidationException::withMessages(['code' => ['Invalid authenticator or recovery code.']]);
        }
        $user->mfa_secret = null;
        $user->mfa_enabled_at = null;
        $user->mfa_recovery_codes = null;
        $user->mfa_pending_secret = null;
        $user->mfa_pending_expires_at = null;
        $user->save();
        return response()->json(['message' => 'MFA disabled.']);
    }

    private function consumeMfaCode(User $user, string $code, TotpService $totp): bool
    {
        if ($user->mfa_secret) {
            try {
                if ($totp->verify(Crypt::decryptString($user->mfa_secret), $code)) {
                    return true;
                }
            } catch (Throwable) {
                // Fail closed if the encrypted secret cannot be read.
            }
        }
        $codes = $user->mfa_recovery_codes ?? [];
        foreach ($codes as $index => $hash) {
            if (Hash::check($code, $hash)) {
                unset($codes[$index]);
                $user->mfa_recovery_codes = array_values($codes);
                $user->save();
                return true;
            }
        }
        return false;
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->userPayload($request->user()));
    }

    public function sessions(Request $request): JsonResponse
    {
        $sessions = $request->user()->tokens()
            ->orderByDesc('last_used_at')
            ->get(['id', 'name', 'last_used_at', 'created_at', 'expires_at'])
            ->map(fn ($token) => [
                'id' => $token->id,
                'device_name' => $token->name,
                'last_used_at' => $token->last_used_at,
                'created_at' => $token->created_at,
                'expires_at' => $token->expires_at,
                'is_current' => (int) $request->user()->currentAccessToken()?->getKey() === (int) $token->id,
            ]);

        return response()->json(['data' => $sessions]);
    }

    public function revokeSession(Request $request, int $tokenId): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($tokenId)->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'Session not found.'], 404);
        }

        return response()->json(['message' => 'Session revoked successfully.']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:256'],
            'new_password' => ['required', 'string', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);

        $user = $request->user();

        if (!Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->password = $validated['new_password'];
        $user->save();

        $currentTokenId = $user->currentAccessToken()?->getKey();
        if ($currentTokenId) {
            $user->tokens()->where('id', '!=', $currentTokenId)->delete();
        }

        return response()->json([
            'message' => 'Password changed successfully. Other active sessions have been revoked.',
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'mfa_enabled' => (bool) $user->mfa_enabled_at,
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
        ];
    }
}
