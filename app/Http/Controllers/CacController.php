<?php

namespace App\Http\Controllers;

use App\Models\CacService;
use App\Services\Cac\CacWorkflowService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CacController extends Controller
{
    public function index(CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Cac/Index', [
            'badge' => $business->cac_verified_at ? ['wording' => 'CAC record verified', 'registered_name' => $business->registered_name, 'registration_number' => $business->cac_number, 'entity_type' => $business->cac_entity_type, 'verified_at' => $business->cac_verified_at] : null,
            'counts' => ['applications' => $business->cacApplications()->count(), 'verifications' => $business->cacVerifications()->count(), 'documents' => $business->cacDocuments()->count(), 'needs_correction' => $business->cacApplications()->where('status', 'needs_correction')->count()],
            'recentApplications' => $business->cacApplications()->latest()->limit(5)->get()->map(fn ($item) => $this->applicationSummary($item)),
            'recentVerifications' => $business->cacVerifications()->latest()->limit(5)->get(['public_reference', 'subject_type', 'registered_name', 'registration_number', 'entity_type', 'status', 'verified_at']),
            'liveIntegration' => (bool) config('cac.live'),
        ]);
    }

    public function verify(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Cac/Verify', [
            'customers' => $business->customers()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'company_name']),
            'suppliers' => $business->suppliers()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'services' => CacService::where('service_type', 'verification')->where('enabled', true)->get(['code', 'name', 'customer_price']),
            'currency' => $business->currency,
            'defaults' => ['subject_type' => $request->input('subject_type', 'merchant'), 'subject_id' => $request->input('subject_id', '')],
        ]);
    }

    public function storeVerification(Request $request, CurrentBusiness $currentBusiness, CacWorkflowService $workflow): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'search_type' => ['required', Rule::in(['registration_number', 'business_name', 'tin'])], 'query' => ['required', 'string', 'min:2', 'max:180'],
            'subject_type' => ['required', Rule::in(['merchant', 'customer', 'supplier', 'ad_hoc'])], 'subject_id' => ['nullable', 'integer'],
            'premium' => ['sometimes', 'boolean'], 'consent' => ['accepted'],
        ]);
        if ($validated['subject_type'] === 'customer') {
            $business->customers()->findOrFail($validated['subject_id']);
        }
        if ($validated['subject_type'] === 'supplier') {
            $business->suppliers()->findOrFail($validated['subject_id']);
        }
        $verification = $workflow->verify($business, $request->user(), $validated);

        return redirect()->route('cac.verifications.show', $verification->public_reference)->with('success', $verification->status === 'verified' ? 'CAC record verified.' : 'No matching CAC record was found.');
    }

    public function verifications(CurrentBusiness $currentBusiness): Response
    {
        return Inertia::render('Cac/Verifications', ['verifications' => $currentBusiness->get()->cacVerifications()->with('service:id,name')->latest()->paginate(30)]);
    }

    public function showVerification(string $reference, CurrentBusiness $currentBusiness): Response
    {
        $item = $currentBusiness->get()->cacVerifications()->with('service:id,name')->where('public_reference', $reference)->firstOrFail();

        return Inertia::render('Cac/VerificationShow', ['verification' => $item, 'badgeWording' => 'CAC record verified']);
    }

    public function transactions(CurrentBusiness $currentBusiness): Response
    {
        return Inertia::render('Cac/Transactions', ['transactions' => $currentBusiness->get()->cacTransactions()->with('service:id,name')->latest()->paginate(30), 'currency' => $currentBusiness->get()->currency]);
    }

    public function documents(CurrentBusiness $currentBusiness): Response
    {
        return Inertia::render('Cac/Documents', ['documents' => $currentBusiness->get()->cacDocuments()->with('application:id,public_reference,proposed_name')->latest()->paginate(30)]);
    }

    public function help(): Response
    {
        return Inertia::render('Cac/Help');
    }

    private function applicationSummary($item): array
    {
        return ['public_reference' => $item->public_reference, 'proposed_name' => $item->proposed_name, 'status' => $item->status, 'current_step' => $item->current_step, 'updated_at' => $item->updated_at];
    }
}
