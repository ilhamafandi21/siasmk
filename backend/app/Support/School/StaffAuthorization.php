<?php

namespace App\Support\School;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class StaffAuthorization
{
    public function profileId(Request $request): ?int
    {
        $account = DB::connection('tenant')->table('staff_user_accounts')
            ->where('platform_user_id', $request->user()->id)
            ->where('status', 'active')
            ->whereNotNull('verified_at')
            ->first();

        return $account ? (int) $account->staff_profile_id : null;
    }

    public function assertCanTeach(Request $request, int $classId, ?int $subjectId = null): int
    {
        $profileId = $this->profileId($request);
        abort_unless($profileId, 403, 'A verified staff portal account is required.');

        $query = DB::connection('tenant')->table('staff_class_assignments')
            ->where('staff_profile_id', $profileId)
            ->where('academic_class_id', $classId)
            ->where('status', 'active');

        if ($subjectId !== null) {
            $query->where(function ($builder) use ($subjectId): void {
                $builder->where('subject_id', $subjectId)
                    ->orWhere(function ($homeroom): void {
                        $homeroom->whereNull('subject_id')->where('assignment_type', 'homeroom');
                    });
            });
        }

        abort_unless($query->exists(), 403, 'No active teaching assignment exists for this class or subject.');
        return $profileId;
    }

    public function isSchoolAdministrator(Request $request, int $tenantId): bool
    {
        return $request->user()->tenantMemberships()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->whereIn('role_key', ['school_administrator', 'principal', 'vice_principal_curriculum'])
            ->exists();
    }
}
