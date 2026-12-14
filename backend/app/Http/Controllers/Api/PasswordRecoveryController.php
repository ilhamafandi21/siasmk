<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Throwable;

final class PasswordRecoveryController extends Controller
{
    public function requestReset(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);
        $email = mb_strtolower(trim($validated['email']));

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('status', 'active')
            ->first();

        // Always return the same response so account existence is not disclosed.
        if (!$user) {
            return response()->json(['message' => 'Jika email terdaftar, instruksi pemulihan akan dikirim.']);
        }

        $token = Str::random(64);
        DB::connection('pgsql')->table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            ['token' => Hash::make($token), 'created_at' => now()]
        );

        try {
            Mail::raw(
                "Kami menerima permintaan pemulihan password SIASMK.\n\nKode pemulihan Anda:\n{$token}\n\nKode berlaku selama 60 menit dan hanya dapat digunakan satu kali. Jika Anda tidak meminta pemulihan, abaikan email ini.\n\nJangan bagikan kode ini kepada siapa pun.",
                function ($message) use ($email): void {
                    $message->to($email)->subject('Pemulihan Password SIASMK');
                }
            );
        } catch (Throwable $exception) {
            report($exception);
            DB::connection('pgsql')->table('password_reset_tokens')->where('email', $email)->delete();
            return response()->json(['message' => 'Layanan email pemulihan sedang tidak tersedia. Silakan coba kembali nanti.'], 503);
        }

        return response()->json(['message' => 'Jika email terdaftar, instruksi pemulihan akan dikirim.']);
    }

    public function reset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        $email = mb_strtolower(trim($validated['email']));

        $result = DB::connection('pgsql')->transaction(function () use ($validated, $email): string {
            $record = DB::connection('pgsql')->table('password_reset_tokens')
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if (!$record || !$record->created_at || now()->subHour()->greaterThan($record->created_at)
                || !Hash::check($validated['token'], $record->token)) {
                return 'invalid';
            }

            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->where('status', 'active')->first();
            if (!$user) {
                DB::connection('pgsql')->table('password_reset_tokens')->where('email', $email)->delete();
                return 'invalid';
            }

            $user->password = $validated['password'];
            $user->save();
            $user->tokens()->delete();
            DB::connection('pgsql')->table('password_reset_tokens')->where('email', $email)->delete();

            return 'success';
        });

        if ($result !== 'success') {
            return response()->json(['message' => 'Token pemulihan tidak valid atau sudah kedaluwarsa.'], 422);
        }

        return response()->json(['message' => 'Password berhasil diperbarui. Silakan masuk kembali.']);
    }
}
