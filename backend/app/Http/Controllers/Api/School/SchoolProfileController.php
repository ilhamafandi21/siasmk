<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SchoolProfileController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => DB::connection('tenant')->table('school_profiles')->first()]);
    }

    public function update(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'npsn' => ['nullable', 'string', 'max:20'],
            'legal_name' => ['required', 'string', 'max:180'],
            'display_name' => ['nullable', 'string', 'max:180'],
            'school_level' => ['sometimes', 'in:SMK,MAK'],
            'status' => ['sometimes', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'village' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'city_regency' => ['nullable', 'string', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:12'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'website' => ['nullable', 'url', 'max:190'],
            'timezone' => ['sometimes', 'timezone'],
            'settings' => ['sometimes', 'array'],
        ]);

        $existing = DB::connection('tenant')->table('school_profiles')->first();
        if (isset($data['settings'])) $data['settings'] = json_encode($data['settings'], JSON_THROW_ON_ERROR);

        try {
            if ($existing) {
                $data['updated_at'] = now();
                DB::connection('tenant')->table('school_profiles')->where('id', $existing->id)->update($data);
                $id = $existing->id;
            } else {
                $id = DB::connection('tenant')->table('school_profiles')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
            }
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') {
                throw ValidationException::withMessages(['npsn' => ['NPSN sudah digunakan.']]);
            }
            throw $exception;
        }

        $audit->record('school.profile.updated', $request->user()->id, $context->id(), 'school_profiles', (string) $id, ['fields' => array_keys($data)], $request);
        return response()->json(['data' => DB::connection('tenant')->table('school_profiles')->where('id', $id)->first()]);
    }
}
