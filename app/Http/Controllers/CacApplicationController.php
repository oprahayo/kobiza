<?php

namespace App\Http\Controllers;

use App\Models\CacApplication;
use App\Services\Cac\CacWorkflowService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CacApplicationController extends Controller
{
    public function index(CurrentBusiness $currentBusiness): Response
    {
        return Inertia::render('Cac/Applications', ['applications' => $currentBusiness->get()->cacApplications()->latest()->paginate(30)]);
    }

    public function create(Request $request, CurrentBusiness $currentBusiness, CacWorkflowService $workflow): RedirectResponse
    {
        $application = $workflow->createApplication($currentBusiness->get(), $request->user());

        return redirect()->route('cac.applications.show', $application->public_reference)->with('success', 'Business-name application started.');
    }

    public function show(string $reference, CurrentBusiness $currentBusiness, CacWorkflowService $workflow): Response
    {
        $application = $this->application($currentBusiness, $reference)->load(['parties', 'documents', 'transactions.payment', 'statusHistory']);

        return Inertia::render('Cac/ApplicationShow', [
            'application' => $application, 'statusLabel' => $workflow->label($application->status),
            'defaults' => ['location' => $currentBusiness->get()->locations()->where('status', 'active')->orderByDesc('is_default_pos')->first(), 'user' => auth()->user()->only(['name', 'email', 'phone', 'nationality']), 'business' => $currentBusiness->get()->only(['name', 'email', 'phone', 'category'])],
            'savedDocuments' => $currentBusiness->get()->cacDocuments()->whereIn('document_type', ['passport', 'identification', 'signature', 'supporting_certificate'])->latest()->get(['public_reference', 'document_type', 'original_name', 'quality_warning']),
            'liveIntegration' => (bool) config('cac.live'),
        ]);
    }

    public function section(Request $request, string $reference, CurrentBusiness $currentBusiness, CacWorkflowService $workflow): RedirectResponse
    {
        $validated = $request->validate([
            'section' => ['required', 'integer', 'between:1,5'], 'proposed_name' => ['nullable', 'string', 'min:3', 'max:180'], 'alternative_name' => ['nullable', 'string', 'max:180'], 'business_activity' => ['nullable', 'string', 'max:2000'],
            'address' => ['nullable', 'string', 'max:500'], 'state' => ['nullable', 'string', 'max:100'], 'city' => ['nullable', 'string', 'max:100'], 'country' => ['nullable', 'string', 'size:2'], 'consent' => ['nullable', 'boolean'],
            'parties' => ['nullable', 'array', 'max:10'], 'parties.*.party_type' => ['nullable', Rule::in(['owner', 'partner'])], 'parties.*.name' => ['required_with:parties', 'string', 'max:180'], 'parties.*.email' => ['nullable', 'email'], 'parties.*.phone' => ['nullable', 'string', 'max:30'], 'parties.*.nationality' => ['nullable', 'string', 'max:80'], 'parties.*.date_of_birth' => ['nullable', 'date', 'before:today'], 'parties.*.residential_address' => ['nullable', 'string', 'max:500'], 'parties.*.identification_type' => ['nullable', 'string', 'max:80'], 'parties.*.identification_number' => ['nullable', 'string', 'max:120'],
        ]);
        $workflow->updateSection($currentBusiness->get(), $this->application($currentBusiness, $reference), $request->user(), $validated);

        return back()->with('success', 'Application details saved.');
    }

    public function compliance(Request $request, string $reference, CurrentBusiness $currentBusiness, CacWorkflowService $workflow): RedirectResponse
    {
        $workflow->compliance($currentBusiness->get(), $this->application($currentBusiness, $reference), $request->user());

        return back()->with('success', 'Business-name check completed.');
    }

    public function payment(Request $request, string $reference, CurrentBusiness $currentBusiness, CacWorkflowService $workflow): RedirectResponse
    {
        $validated = $request->validate(['method' => ['required', Rule::in(['cash', 'bank_transfer', 'external_pos', 'paystack'])], 'status' => ['required', Rule::in(['confirmed', 'pending'])], 'gateway_reference' => ['nullable', 'string', 'max:180']]);
        if ($validated['method'] === 'paystack') {
            $validated['status'] = 'pending';
        }
        $workflow->recordPayment($currentBusiness->get(), $this->application($currentBusiness, $reference), $request->user(), $validated);

        return back()->with('success', $validated['status'] === 'confirmed' ? 'Payment confirmed. The application is ready to submit.' : 'Payment recorded and awaiting confirmation.');
    }

    public function submit(Request $request, string $reference, CurrentBusiness $currentBusiness, CacWorkflowService $workflow): RedirectResponse
    {
        $workflow->submit($currentBusiness->get(), $this->application($currentBusiness, $reference), $request->user());

        return back()->with('success', 'Application submitted for CAC review.');
    }

    public function correct(Request $request, string $reference, CurrentBusiness $currentBusiness, CacWorkflowService $workflow): RedirectResponse
    {
        $validated = $request->validate(['changes' => ['required', 'array', 'min:1'], 'changes.*' => ['nullable', 'string', 'max:2000']]);
        $workflow->correct($currentBusiness->get(), $this->application($currentBusiness, $reference), $request->user(), $validated['changes']);

        return back()->with('success', 'Corrections submitted for review.');
    }

    private function application(CurrentBusiness $currentBusiness, string $reference): CacApplication
    {
        return $currentBusiness->get()->cacApplications()->where('public_reference', $reference)->firstOrFail();
    }
}
