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

final class OfficeLibraryController extends Controller
{
    public function correspondence(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('correspondence_records')->orderByDesc('document_date');
        if ($request->filled('direction')) $query->where('direction', $request->string('direction')->toString());
        if ($request->filled('search')) $query->where('subject', 'ilike', '%'.$request->string('search')->toString().'%');
        return response()->json($query->paginate(50));
    }

    public function createCorrespondence(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:incoming,outgoing'],
            'document_number' => ['required', 'string', 'max:80'],
            'document_date' => ['required', 'date'],
            'subject' => ['required', 'string', 'max:255'],
            'sender' => ['nullable', 'string', 'max:180'],
            'recipient' => ['nullable', 'string', 'max:180'],
            'classification' => ['sometimes', 'in:public,internal,confidential,restricted'],
            'summary' => ['nullable', 'string', 'max:5000'],
        ]);
        try {
            $id = DB::connection('tenant')->table('correspondence_records')->insertGetId($data + [
                'classification' => $data['classification'] ?? 'internal',
                'status' => 'registered', 'created_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23505') throw ValidationException::withMessages(['document_number' => ['Document number already exists.']]);
            throw $exception;
        }
        $audit->record('school.tu.correspondence_created', $request->user()->id, $context->id(), 'correspondence_records', (string) $id, ['direction' => $data['direction']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('correspondence_records')->where('id', $id)->first()], 201);
    }

    public function retentionPolicies(): JsonResponse
    {
        return response()->json(DB::connection('tenant')->table('retention_policies')->where('is_active', true)->orderBy('document_type')->get());
    }

    public function createRetentionPolicy(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'document_type' => ['required', 'string', 'max:60'],
            'retention_months' => ['required', 'integer', 'min:1', 'max:1200'],
            'disposition_action' => ['required', 'in:review,archive,delete'],
        ]);
        $id = DB::connection('tenant')->table('retention_policies')->insertGetId($data + ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.tu.retention_policy_created', $request->user()->id, $context->id(), 'retention_policies', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('retention_policies')->where('id', $id)->first()], 201);
    }

    public function archiveDocuments(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('archive_documents')->orderByDesc('id');
        if ($request->filled('document_type')) $query->where('document_type', $request->string('document_type')->toString());
        return response()->json($query->paginate(50));
    }

    public function registerArchiveDocument(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'document_type' => ['required', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:180'],
            'storage_driver' => ['required', 'in:local,s3'],
            'object_key' => ['required', 'string', 'max:500', 'not_regex:/\\.\\./'],
            'original_filename' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', 'max:120'],
            'file_size' => ['required', 'integer', 'min:1'],
            'sha256_checksum' => ['required', 'string', 'size:64', 'regex:/^[a-fA-F0-9]{64}$/'],
            'classification' => ['required', 'in:public,internal,confidential,restricted'],
            'retention_policy_id' => ['nullable', 'integer', 'exists:tenant.retention_policies,id'],
            'retention_until' => ['nullable', 'date'],
        ]);
        $id = DB::connection('tenant')->table('archive_documents')->insertGetId($data + [
            'legal_hold' => false, 'uploaded_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.tu.archive_metadata_registered', $request->user()->id, $context->id(), 'archive_documents', (string) $id, ['document_type' => $data['document_type'], 'classification' => $data['classification']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('archive_documents')->where('id', $id)->first()], 201);
    }

    public function placeLegalHold(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'subject_type' => ['required', 'in:archive_document,correspondence'],
            'subject_id' => ['required', 'string', 'max:80'],
            'reason' => ['required', 'string', 'min:10', 'max:3000'],
        ]);
        $table = $data['subject_type'] === 'archive_document' ? 'archive_documents' : 'correspondence_records';
        abort_unless(DB::connection('tenant')->table($table)->where('id', $data['subject_id'])->exists(), 404, 'Legal hold subject not found.');
        $id = DB::connection('tenant')->table('legal_holds')->insertGetId([
            'subject_type' => $data['subject_type'], 'subject_id' => $data['subject_id'],
            'reason' => $data['reason'], 'placed_by' => $request->user()->id, 'placed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($data['subject_type'] === 'archive_document') {
            DB::connection('tenant')->table('archive_documents')->where('id', $data['subject_id'])->update(['legal_hold' => true, 'updated_at' => now()]);
        }
        $audit->record('school.tu.legal_hold_placed', $request->user()->id, $context->id(), 'legal_holds', (string) $id, ['subject_type' => $data['subject_type'], 'subject_id' => $data['subject_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('legal_holds')->where('id', $id)->first()], 201);
    }

    public function releaseLegalHold(Request $request, int $holdId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['release_note' => ['required', 'string', 'min:5', 'max:2000']]);
        $hold = DB::connection('tenant')->table('legal_holds')->where('id', $holdId)->whereNull('released_at')->first();
        abort_if(!$hold, 404, 'Active legal hold not found.');
        DB::connection('tenant')->table('legal_holds')->where('id', $holdId)->update([
            'released_by' => $request->user()->id, 'released_at' => now(),
            'release_note' => $data['release_note'], 'updated_at' => now(),
        ]);
        if ($hold->subject_type === 'archive_document') {
            $anotherActive = DB::connection('tenant')->table('legal_holds')->where('subject_type', $hold->subject_type)->where('subject_id', $hold->subject_id)->whereNull('released_at')->where('id', '<>', $holdId)->exists();
            if (!$anotherActive) DB::connection('tenant')->table('archive_documents')->where('id', $hold->subject_id)->update(['legal_hold' => false, 'updated_at' => now()]);
        }
        $audit->record('school.tu.legal_hold_released', $request->user()->id, $context->id(), 'legal_holds', (string) $holdId, [], $request);
        return response()->json(['message' => 'Legal hold released.']);
    }

    public function books(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('library_books')->orderBy('title');
        if ($request->filled('search')) $query->where('title', 'ilike', '%'.$request->string('search')->toString().'%');
        return response()->json($query->paginate(50));
    }

    public function createBook(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'isbn' => ['nullable', 'string', 'max:20'],
            'title' => ['required', 'string', 'max:255'],
            'authors' => ['nullable', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:180'],
            'publication_year' => ['nullable', 'integer', 'min:1000', 'max:2200'],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        $id = DB::connection('tenant')->table('library_books')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        $audit->record('school.library.book_created', $request->user()->id, $context->id(), 'library_books', (string) $id, [], $request);
        return response()->json(['data' => DB::connection('tenant')->table('library_books')->where('id', $id)->first()], 201);
    }

    public function createCopy(Request $request, int $bookId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['barcode' => ['required', 'string', 'max:80'], 'condition_status' => ['sometimes', 'in:new,good,fair,damaged']]);
        abort_unless(DB::connection('tenant')->table('library_books')->where('id', $bookId)->exists(), 404, 'Book not found.');
        $id = DB::connection('tenant')->table('library_copies')->insertGetId($data + [
            'book_id' => $bookId, 'condition_status' => $data['condition_status'] ?? 'good',
            'status' => 'available', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record('school.library.copy_created', $request->user()->id, $context->id(), 'library_copies', (string) $id, ['book_id' => $bookId], $request);
        return response()->json(['data' => DB::connection('tenant')->table('library_copies')->where('id', $id)->first()], 201);
    }

    public function loans(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('library_loans')
            ->join('library_copies', 'library_copies.id', '=', 'library_loans.copy_id')
            ->join('library_books', 'library_books.id', '=', 'library_copies.book_id')
            ->join('students', 'students.id', '=', 'library_loans.student_id')
            ->select('library_loans.*', 'library_copies.barcode', 'library_books.title', 'students.student_number', 'students.full_name')
            ->orderByDesc('library_loans.id');
        if ($request->filled('status')) $query->where('library_loans.status', $request->string('status')->toString());
        return response()->json($query->paginate(50));
    }

    public function createLoan(Request $request, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'copy_id' => ['required', 'integer', 'exists:tenant.library_copies,id'],
            'student_id' => ['required', 'integer', 'exists:tenant.students,id'],
            'checked_out_on' => ['required', 'date'],
            'due_on' => ['required', 'date', 'after_or_equal:checked_out_on'],
        ]);
        $id = DB::connection('tenant')->transaction(function () use ($data, $request): int {
            $copy = DB::connection('tenant')->table('library_copies')->where('id', $data['copy_id'])->lockForUpdate()->first();
            abort_if(!$copy || $copy->status !== 'available', 409, 'Library copy is not available.');
            abort_unless(DB::connection('tenant')->table('students')->where('id', $data['student_id'])->whereNull('deleted_at')->exists(), 404, 'Student not found.');
            $loanId = DB::connection('tenant')->table('library_loans')->insertGetId($data + [
                'status' => 'borrowed', 'fine_amount' => 0, 'loaned_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::connection('tenant')->table('library_copies')->where('id', $copy->id)->update(['status' => 'borrowed', 'updated_at' => now()]);
            return $loanId;
        });
        $audit->record('school.library.loan_created', $request->user()->id, $context->id(), 'library_loans', (string) $id, ['student_id' => $data['student_id'], 'copy_id' => $data['copy_id']], $request);
        return response()->json(['data' => DB::connection('tenant')->table('library_loans')->where('id', $id)->first()], 201);
    }

    public function returnLoan(Request $request, int $loanId, PlatformAuditEventWriter $audit, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['returned_on' => ['required', 'date'], 'fine_amount' => ['sometimes', 'numeric', 'min:0']]);
        $loan = DB::connection('tenant')->table('library_loans')->where('id', $loanId)->where('status', 'borrowed')->first();
        abort_if(!$loan, 404, 'Active library loan not found.');
        DB::connection('tenant')->transaction(function () use ($loan, $data, $request): void {
            DB::connection('tenant')->table('library_loans')->where('id', $loan->id)->update([
                'status' => 'returned', 'returned_on' => $data['returned_on'], 'fine_amount' => $data['fine_amount'] ?? 0,
                'returned_by' => $request->user()->id, 'updated_at' => now(),
            ]);
            DB::connection('tenant')->table('library_copies')->where('id', $loan->copy_id)->update(['status' => 'available', 'updated_at' => now()]);
        });
        $audit->record('school.library.loan_returned', $request->user()->id, $context->id(), 'library_loans', (string) $loanId, ['fine_amount' => $data['fine_amount'] ?? 0], $request);
        return response()->json(['message' => 'Library item returned.']);
    }
}
