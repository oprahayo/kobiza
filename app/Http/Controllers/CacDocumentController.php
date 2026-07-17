<?php

namespace App\Http\Controllers;

use App\Models\CacApplication;
use App\Services\AuditLogger;
use App\Services\Cac\CacDocumentService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CacDocumentController extends Controller
{
    public function store(Request $request, string $reference, CurrentBusiness $currentBusiness, CacDocumentService $documents): RedirectResponse
    {
        $business = $currentBusiness->get();
        $application = $this->application($currentBusiness, $reference);
        $validated = $request->validate(['document_type' => ['required', Rule::in(['passport', 'identification', 'signature', 'supporting_certificate'])], 'document' => ['required', 'file', 'max:8192']]);
        $documents->store($business, $application, $request->user(), $validated['document_type'], $request->file('document'));

        return back()->with('success', 'Document uploaded securely.');
    }

    public function signature(Request $request, string $reference, CurrentBusiness $currentBusiness, CacDocumentService $documents): RedirectResponse
    {
        $validated = $request->validate(['signature_data' => ['required', 'string', 'max:3000000']]);
        $documents->storeDrawnSignature($currentBusiness->get(), $this->application($currentBusiness, $reference), $request->user(), $validated['signature_data']);

        return back()->with('success', 'Signature saved securely.');
    }

    public function replace(Request $request, string $reference, string $document, CurrentBusiness $currentBusiness, CacDocumentService $documents): RedirectResponse
    {
        $business = $currentBusiness->get();
        $application = $this->application($currentBusiness, $reference);
        $old = $business->cacDocuments()->where('public_reference', $document)->firstOrFail();
        $request->validate(['document' => ['required', 'file', 'max:8192']]);
        $documents->replace($business, $application, $request->user(), $old, $request->file('document'));

        return back()->with('success', 'Document replaced.');
    }

    public function reuse(Request $request, string $reference, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $application = $this->application($currentBusiness, $reference);
        $validated = $request->validate(['document_reference' => ['required', 'string', 'size:40']]);
        $source = $business->cacDocuments()->where('public_reference', $validated['document_reference'])->firstOrFail();
        $copy = $source->replicate(['public_reference', 'cac_application_id', 'created_at', 'updated_at']);
        $copy->public_reference = Str::random(40);
        $copy->cac_application_id = $application->getKey();
        $copy->uploaded_by = $request->user()->getKey();
        $copy->save();
        $auditLogger->log('cac.document_reused', $business, $request->user(), $copy, newValues: ['source_reference' => $source->public_reference, 'type' => $copy->document_type]);

        return back()->with('success', 'Saved document reused.');
    }

    public function download(Request $request, string $document, CurrentBusiness $currentBusiness, AuditLogger $auditLogger, CacDocumentService $documents): StreamedResponse
    {
        $business = $currentBusiness->get();
        $item = $business->cacDocuments()->where('public_reference', $document)->firstOrFail();
        abort_unless(Storage::disk(config('cac.document_disk'))->exists($item->storage_path), 404);
        $auditLogger->log('cac.document_accessed', $business, $request->user(), $item, newValues: ['type' => $item->document_type]);

        $contents = $documents->contents($item);

        return response()->streamDownload(fn () => print ($contents), $item->original_name, ['Content-Type' => $item->mime_type, 'Cache-Control' => 'private, no-store']);
    }

    private function application(CurrentBusiness $currentBusiness, string $reference): CacApplication
    {
        return $currentBusiness->get()->cacApplications()->where('public_reference', $reference)->firstOrFail();
    }
}
