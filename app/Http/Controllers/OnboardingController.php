<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\OnboardingCacLookup;
use App\Services\AuditLogger;
use App\Services\BusinessPresetService;
use App\Services\BusinessProvisioner;
use App\Services\Cac\CacProviderManager;
use App\Support\BusinessPresets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->boolean('new')) {
            $request->session()->forget(['onboarding_business_id', 'onboarding_cac_choice', 'onboarding_cac_entity_type', 'onboarding_cac_lookup_reference']);
            $request->session()->put('onboarding_creating_new', true);

            return redirect()->route('onboarding.show');
        }

        $business = $this->onboardingBusiness($request, required: false);

        if (! $business) {
            $business = $request->user()->businesses()
                ->whereNull('onboarding_completed_at')
                ->first();
        }

        if (! $business && ! (bool) $request->session()->get('onboarding_creating_new') && $request->user()->currentBusiness?->onboarding_completed_at) {
            return redirect()->route('dashboard');
        }

        if ($business) {
            $request->session()->put('onboarding_business_id', $business->getKey());
        }

        return Inertia::render('Onboarding/Index', $this->pageData($business));
    }

    public function business(
        Request $request,
        BusinessProvisioner $provisioner,
        BusinessPresetService $presets,
        AuditLogger $auditLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'business_type' => ['required', Rule::in(array_keys(BusinessPresets::all()))],
            'category' => ['required', 'string', 'max:80'],
            'country' => ['required', 'string', 'size:2'],
            'currency' => ['required', 'string', 'size:3'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
        ]);

        $validated['country'] = strtoupper($validated['country']);
        $validated['currency'] = strtoupper($validated['currency']);
        $business = $this->onboardingBusiness($request, required: false);
        if (! $business && ! $request->session()->has('onboarding_cac_choice')) {
            throw ValidationException::withMessages(['business' => 'Choose your CAC registration status first.']);
        }

        if ($business) {
            abort_unless($business->owner_user_id === $request->user()->getKey(), 403);
            $old = $business->only(array_keys($validated));
            $business->update([...$validated, 'onboarding_step' => 'location']);
            $auditLogger->log('business.onboarding.profile_updated', $business, $request->user(), $business, $old, $validated);
        } else {
            $business = $provisioner->create($request->user(), [
                ...$validated,
                'registration_status' => 'unregistered',
                'unregistered_restrictions' => config('cac.unregistered_restrictions'),
            ]);
        }

        $presets->apply($business, $validated['business_type']);
        $provisioner->ensureCommerceDefaults($business, $request->user());

        $request->session()->put('onboarding_business_id', $business->getKey());

        return back()->with('success', 'Business profile saved.');
    }

    public function location(Request $request, AuditLogger $auditLogger, BusinessPresetService $presets): RedirectResponse
    {
        $business = $this->onboardingBusiness($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(['shop', 'office', 'warehouse', 'home', 'online'])],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country' => ['required', 'string', 'size:2'],
            'phone' => ['nullable', 'string', 'max:30'],
            'allows_pickup' => ['boolean'],
            'is_shipping_origin' => ['boolean'],
            'is_default_pos' => ['boolean'],
        ]);
        $validated['country'] = strtoupper($validated['country']);

        $location = DB::transaction(function () use ($business, $validated, $request) {
            $location = $business->locations()->first();

            if ($location) {
                $location->update($validated);
            } else {
                $location = $business->locations()->create($validated);
            }

            $business->update(['onboarding_step' => 'operations']);
            DB::table('business_user')
                ->where('business_id', $business->getKey())
                ->where('user_id', $request->user()->getKey())
                ->update(['location_id' => $location->getKey(), 'updated_at' => now()]);

            return $location;
        });

        $auditLogger->log('business.onboarding.location_saved', $business, $request->user(), $location, newValues: $validated);
        $presets->applyLocationDefaults($business->fresh('hospitalityProfile'), $location);

        return back()->with('success', 'Primary location saved.');
    }

    public function operations(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $this->onboardingBusiness($request);
        $validated = $request->validate([
            'weekly_order_volume' => ['required', Rule::in(['0-10', '11-50', '51-200', '201+'])],
            'staff_count' => ['required', 'integer', 'min:1', 'max:10000'],
            'location_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'sells_online' => ['boolean'],
            'existing_system' => ['nullable', 'string', 'max:100'],
        ]);

        $old = $business->only(array_keys($validated));
        $business->update([...$validated, 'onboarding_step' => 'store']);
        $auditLogger->log('business.onboarding.operations_saved', $business, $request->user(), $business, $old, $validated);

        return back()->with('success', 'Business operations saved.');
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $this->onboardingBusiness($request);
        $validated = $request->validate([
            'store_slug' => [
                'required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(['www', 'admin', 'api', 'app', 'support', 'help', 'status']),
                Rule::unique('businesses', 'store_slug')->ignore($business->getKey()),
            ],
            'description' => ['nullable', 'string', 'max:600'],
            'brand_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'cover' => ['nullable', 'image', 'max:4096'],
        ]);

        $payload = collect($validated)->except(['logo', 'cover'])->all();

        if ($request->hasFile('logo')) {
            $payload['logo_path'] = $request->file('logo')->store('business-logos', 'public');
        }

        if ($request->hasFile('cover')) {
            $payload['cover_path'] = $request->file('cover')->store('business-covers', 'public');
        }

        $business->update([
            ...$payload,
            'onboarding_step' => 'complete',
            'onboarding_completed_at' => now(),
        ]);
        $request->session()->forget(['onboarding_business_id', 'onboarding_creating_new']);
        $auditLogger->log('business.onboarding.completed', $business, $request->user(), $business, newValues: $payload);

        return redirect()->route('dashboard')->with('success', 'Your Kobiza workspace is ready.');
    }

    private function onboardingBusiness(Request $request, bool $required = true): ?Business
    {
        $businessId = $request->session()->get('onboarding_business_id');

        if (! $businessId && ! (bool) $request->session()->get('onboarding_creating_new')) {
            $businessId = $request->user()->current_business_id;
        }

        $business = $businessId
            ? $request->user()->businesses()->whereKey($businessId)->first()
            : null;

        if ($required && ! $business) {
            abort(404, 'Start the business onboarding process first.');
        }

        if ($business) {
            abort_unless($business->owner_user_id === $request->user()->getKey(), 403);
        }

        return $business;
    }

    private function pageData(?Business $business = null): array
    {
        $choice = request()->session()->get('onboarding_cac_choice');
        if ($business && in_array($business->registration_status, ['registered', 'sandbox'], true)) {
            $choice = 'registered';
        } elseif ($business && $business->registration_status === 'registration_pending') {
            $choice = 'register_now';
        } elseif ($business) {
            $choice ??= 'unregistered';
        }
        $lookupReference = request()->session()->get('onboarding_cac_lookup_reference');
        $lookup = $lookupReference && request()->user()
            ? OnboardingCacLookup::where('user_id', request()->user()->getKey())->where('public_reference', $lookupReference)->first()
            : null;
        $step = $business?->onboarding_step ?? ($choice === 'unregistered' ? 'business' : 'cac_status');

        return [
            'business' => $business?->load('locations'),
            'step' => $step,
            'storeDomain' => config('app.store_domain', 'kobiza.shop'),
            'presets' => BusinessPresets::all(),
            'onboardingCac' => [
                'choice' => $choice,
                'entityType' => request()->session()->get('onboarding_cac_entity_type', 'business_name'),
                'providerMode' => app(CacProviderManager::class)->mode(),
                'live' => (bool) config('cac.live'),
                'lookup' => $lookup ? [
                    'public_reference' => $lookup->public_reference,
                    'status' => $lookup->status,
                    'provider_mode' => $lookup->provider_mode,
                    'message' => $lookup->provider_message,
                    'details' => $lookup->verified_details,
                    'expires_at' => $lookup->expires_at,
                ] : null,
            ],
        ];
    }
}
