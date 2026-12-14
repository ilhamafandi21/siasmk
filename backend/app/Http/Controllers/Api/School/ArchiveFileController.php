<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Controller;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ArchiveFileController extends Controller
{
    public function upload(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'document_type' => ['required', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:180'],
            'classification' => ['required', 'in:public,internal,confidential,restricted'],
            'retention_policy_id' => ['nullable', 'integer', 'exists:tenant.retention_policies,id'],
            'retention_until' => ['nullable', 'date'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg,txt'],
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $directory = 'tenants/'.$context->tenant()->slug.'/archive/'.now()->format('Y/m');
        $filename = (string) Str::uuid().'.'.$extension;
        $path = Storage::disk('local')->putFileAs($directory, $file, $filename);
        abort_if(!$path, 500, 'File storage failed.');

        $id = DB::connection('tenant')->table('archive_documents')->insertGetId([
            'document_type' => $data['document_type'],
            'title' => $data['title'],
            'storage_driver' => 'local',
            'object_key' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'file_size' => $file->getSize(),
            'sha256_checksum' => hash_file('sha256', $file->getRealPath()),
            'classification' => $data['classification'],
            'retention_policy_id' => $data['retention_policy_id'] ?? null,
            'retention_until' => $data['retention_until'] ?? null,
            'legal_hold' => false,
            'uploaded_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $audit->record('school.tu.archive_file_uploaded', $request->user()->id, $context->id(), 'archive_documents', (string) $id, [
            'document_type' => $data['document_type'], 'classification' => $data['classification'], 'file_size' => $file->getSize(),
        ], $request);

        return response()->json(['data' => DB::connection('tenant')->table('archive_documents')->where('id', $id)->first()], 201);
    }

    public function download(int $documentId): StreamedResponse
    {
        $document = DB::connection('tenant')->table('archive_documents')->where('id', $documentId)->first();
        abort_if(!$document, 404, 'Archive document not found.');
        abort_unless($document->storage_driver === 'local', 501, 'This storage driver is not available in the current runtime.');
        abort_unless(Storage::disk('local')->exists($document->object_key), 404, 'Stored file is missing.');

        return Storage::disk('local')->download($document->object_key, $document->original_filename, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
