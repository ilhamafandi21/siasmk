<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Str;
use Illuminate\Validation\ValidationException;

final class PortalAccessController extends Controller
{
    public function invite(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'account_type' => ['required', 'in:student,guardian,staff'],
            'target_id' => ['required', 'integer', 'min:1'],
            'expires_in_hours' => ['sometimes', 'integer', 'min:1', 'max:168'],
        ]);

        $type = $data['account_type'];
        $targetId = (int) $data['target_id'];

        if ($type === 'student') {
            abort_unless(DB::connection('tenant')->table('students')->whereNull('deleted_at')->where('id', $targetId)->exists(), 404, 'Student not found.');
            abort_if(DB::connection('tenant')->table('student_user_accounts')->where('student_id', $targetId)->exists(), 409, 'Student already has a portal account.');
        } elseif ($type === 'guardian') {
            $hasEnabledLink = DB::connection('tenant')->table('student_guardians')->where('guardian_id', $targetId)->where('portal_access_enabled', true)->exists();
            abort_unless($hasEnabledLink, 403, 'Guardian portal access has not been approved by the school.');
            abort_if(DB::connection('tenant')->table('guardian_user_accounts')->where('guardian_id', $targetId)->exists(), 409, 'Guardian already has a portal account.');
        } else {
            abort_unless(DB::connection('tenant')->table('staff_profiles')->where('id', $targetId)->where('employment_status', 'active')->exists(), 404, 'Active staff profile not found.');
            abort_if(DB::connection('tenant')->table('staff_user_accounts')->where('staff_profile_id', $targetId)->exists(), 409, 'Staff profile already has a portal account.');
        }

        $token = Str::random(64);
        $id = DB::connection('tenant')->table('portal_invitations')->insertGetId([
            'account_type' => $type,
            'target_id' => $targetId,
            'token_hash' => hash('sha256', $token),
            'status' => 'pending',
            'expires_at' => now()->addHours($data['expires_in_hours'] ?? 48),
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $audit->record('school.portal.invitation_created', $request->user()->id, $context->id(), 'portal_invitations', (string) $id, ['account_type' => $type, 'target_id' => $targetId], $request);

        return response()->json([
            'invitation_id' => $id,
            'token' => $token,
            'expires_at' => now()->addHours($data['expires_in_hours'] ?? 48)->toIso8601String(),
            'instruction' => 'Berikan token melalui kanal terverifikasi. Token hanya ditampilkan satu kali.',
        ], 201);
    }

    public function claim(Request $request, TenantContext $context, PlatformAuditEventWriter $audit): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64']]);
        $userId = (int) $request->user()->id;
        $tenantId = $context->id();
        $hash = hash('sha256', $data['token']);

        $invitation = DB::connection('tenant')->table('portal_invitations')
            ->where('token_hash', $hash)
            ->where('status', 'pending')
            ->first();
        abort_if(!$invitation || now()->greaterThan($invitation->expires_at), 410, 'Invitation is invalid or expired.');

        DB::connection('tenant')->transaction(function () use ($invitation, $userId): void {
            if ($invitation->account_type === 'student') {
                DB::connection('tenant')->table('student_user_accounts')->insert([
                    'student_id' => $invitation->target_id,
                    'platform_user_id' => $userId,
                    'status' => 'active',
                    'verified_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif ($invitation->account_type === 'guardian') {
                $enabled = DB::connection('tenant')->table('student_guardians')
                    ->where('guardian_id', $invitation->target_id)
                    ->where('portal_access_enabled', true)
                    ->exists();
                abort_unless($enabled, 403, 'Guardian access is no longer enabled.');
                DB::connection('tenant')->table('guardian_user_accounts')->insert([
                    'guardian_id' => $invitation->target_id,
                    'platform_user_id' => $userId,
                    'status' => 'active',
                    'verified_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::connection('tenant')->table('staff_user_accounts')->insert([
                    'staff_profile_id' => $invitation->target_id,
                    'platform_user_id' => $userId,
                    'status' => 'active',
                    'verified_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::connection('tenant')->table('portal_invitations')->where('id', $invitation->id)->update([
                'status' => 'claimed',
                'claimed_by' => $userId,
                'claimed_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $role = match ($invitation->account_type) {
            'student' => 'student',
            'guardian' => 'parent_guardian',
            default => DB::connection('tenant')->table('staff_profiles')->where('id', $invitation->target_id)->value('staff_type') === 'teacher' ? 'teacher' : 'school_tu',
        };
        DB::connection('pgsql')->table('tenant_memberships')->updateOrInsert(
            ['tenant_id' => $tenantId, 'user_id' => $userId, 'role_key' => $role],
            ['status' => 'active', 'updated_at' => now(), 'created_at' => now()],
        );

        $audit->record('school.portal.invitation_claimed', $userId, $tenantId, 'portal_invitations', (string) $invitation->id, ['account_type' => $invitation->account_type], $request);

        return response()->json(['message' => 'Portal account linked successfully.', 'role' => $role]);
    }
}
