<?php

namespace App\Http\Controllers;

use App\Models\OnboardingCacLookup;
use App\Services\AuditLogger;
use App\Services\BusinessPresetService;
use App\Services\BusinessProvisioner;
use App\Services\Cac\CacProviderManager;
use App\Services\Cac\CacWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OnboardingCacController extends Controller
{
    public function decision(
        Request $request,
        BusinessProvisioner $provisioner,
        BusinessPresetService $presets,
        CacWorkflowService $workflow,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['registered', 'unregistered', 'register_now'])],
            'entity_type' => ['required', Rule::in(['business_name', 'company'])],
        ]);
        if ($validated['decision'] === 'register_now' && $validated['entity_type'] !== 'business_name') {
            throw ValidationException::withMessages(['entity_type' => 'Sprint 7 supports CAC Business Name registration. Company registration is not enabled.']);
        }

        $request->session()->put('onboarding_cac_choice', $validated['decision']);
        $request->session()->put('onboarding_cac_entity_type', $validated['entity_type']);
        $request->session()->forget('onboarding_cac_lookup_reference');
        $auditLogger->log('onboarding.cac_decision_recorded', null, $request->user(), 'cac_onboarding', newValues: $validated);

        if ($validated['decision'] !== 'register_now') {
            return back()->with('success', $validated['decision'] === 'registered' ? 'Find and confirm your CAC record.' : 'You can register with CAC whenever you are ready.');
        }

        $user = $request->user();
        $business = $user->businesses()->whereNull('onboarding_completed_at')->first();
        if (! $business) {
            $business = $provisioner->create($user, [
                'name' => trim(($user->first_name ?: $user->name)."'s Business"),
                'business_type' => 'retail',
                'category' => 'General',
                'country' => strtoupper($user->country ?: 'NG'),
                'currency' => 'NGN',
                'email' => $user->email,
                'phone' => $user->phone ?: 'Not provided',
                'whatsapp' => $user->phone,
                'registration_status' => 'registration_pending',
                'unregistered_restrictions' => config('cac.unregistered_restrictions'),
            ]);
            $presets->apply($business, 'retail');
        }
        $business = $provisioner->ensureCommerceDefaults($business, $user);
        $business->update(['registration_status' => 'registration_pending', 'onboarding_step' => 'complete', 'onboarding_completed_at' => now()]);
        $application = $business->cacApplications()
            ->whereIn('status', ['draft', 'awaiting_payment', 'ready_to_submit', 'needs_correction'])
            ->where('application_type', 'business_name')
            ->latest()
            ->first() ?? $workflow->createApplication($business, $user);
        $applicationData = $application->application_data ?? [];
        $application->update(['application_data' => [...$applicationData, 'onboarding_flow' => true, 'entity_type' => 'business_name']]);
        $request->session()->forget(['onboarding_business_id', 'onboarding_cac_choice', 'onboarding_cac_entity_type', 'onboarding_creating_new']);

        return redirect()->route('cac.applications.show', $application->public_reference)
            ->with('success', 'Your Kobiza workspace is ready. Complete the CAC registration below; this same workspace will be upgraded after approval.');
    }

    public function lookup(Request $request, CacProviderManager $providers, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'entity_type' => ['required', Rule::in(['business_name', 'company'])],
            'registration_number' => ['required', 'string', 'min:3', 'max:80'],
            'consent' => ['accepted'],
        ]);
        abort_unless($providers->featureEnabled('verification'), 503, 'CAC verification is temporarily unavailable.');

        $provider = $providers->provider();
        $result = $provider->verifyByRegistrationNumber($validated['registration_number'], [
            'entity_type' => $validated['entity_type'],
            'priority' => (bool) config('cac.priority_service'),
        ]);
        $details = Arr::only((array) ($result['details'] ?? []), [
            'registered_name', 'registration_number', 'entity_type', 'registration_date',
            'registered_address', 'status', 'line_of_business', 'business_activity', 'city', 'state', 'tin',
        ]);
        $lookup = OnboardingCacLookup::create([
            'user_id' => $request->user()->getKey(),
            'public_reference' => Str::random(40),
            'entity_type' => $validated['entity_type'],
            'query_hash' => hash_hmac('sha256', Str::lower(trim($validated['registration_number'])), config('app.key')),
            'provider' => $provider->name(),
            'provider_mode' => $providers->mode(),
            'status' => ($result['status'] ?? null) === 'verified' ? 'verified' : 'not_found',
            'verified_details' => $details,
            'provider_message' => (string) ($result['message'] ?? ''),
            'consent_at' => now(),
            'expires_at' => now()->addMinutes(30),
        ]);
        $request->session()->put('onboarding_cac_lookup_reference', $lookup->public_reference);
        $auditLogger->log('onboarding.cac_lookup_completed', null, $request->user(), $lookup, newValues: ['status' => $lookup->status, 'provider_mode' => $lookup->provider_mode, 'entity_type' => $lookup->entity_type]);

        return back()->with($lookup->status === 'verified' ? 'success' : 'error', $lookup->provider_message ?: 'CAC lookup completed.');
    }

    public function confirm(
        Request $request,
        string $reference,
        BusinessProvisioner $provisioner,
        BusinessPresetService $presets,
        CacWorkflowService $workflow,
    ): RedirectResponse {
        $lookup = OnboardingCacLookup::where('user_id', $request->user()->getKey())->where('public_reference', $reference)->firstOrFail();
        if ($lookup->confirmed_business_id) {
            $request->user()->update(['current_business_id' => $lookup->confirmed_business_id]);

            return redirect()->route('onboarding.show');
        }
        abort_if($lookup->expires_at->isPast(), 410, 'This CAC result has expired. Run the search again.');
        abort_unless($lookup->status === 'verified' && filled(data_get($lookup->verified_details, 'registered_name')), 422, 'Confirm a valid CAC record.');

        $business = DB::transaction(function () use ($request, $lookup, $provisioner, $presets, $workflow) {
            $locked = OnboardingCacLookup::whereKey($lookup->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->confirmed_business_id) {
                return $locked->confirmedBusiness;
            }
            $details = $locked->verified_details;
            $user = $request->user();
            $business = $provisioner->create($user, [
                'name' => $details['registered_name'],
                'business_type' => 'retail',
                'category' => $details['line_of_business'] ?? $details['business_activity'] ?? 'General',
                'country' => 'NG',
                'currency' => 'NGN',
                'email' => $user->email,
                'phone' => $user->phone ?: 'Not provided',
                'whatsapp' => $user->phone,
                'registration_status' => $locked->provider_mode === 'live' ? 'registered' : 'sandbox',
            ]);
            $presets->apply($business, 'retail');
            $business = $provisioner->ensureCommerceDefaults($business, $user, $details);
            $workflow->confirmOnboardingVerification($business, $user, $locked);
            $business->update(['onboarding_step' => 'operations']);
            $locked->update(['confirmed_business_id' => $business->getKey(), 'confirmed_at' => now()]);

            return $business;
        });

        $request->session()->put('onboarding_business_id', $business->getKey());
        $request->session()->forget(['onboarding_cac_choice', 'onboarding_cac_entity_type', 'onboarding_cac_lookup_reference', 'onboarding_creating_new']);

        return redirect()->route('onboarding.show')->with('success', 'CAC record confirmed. Kobiza populated your business, store and location details.');
    }
}
