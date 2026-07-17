<?php

namespace App\Services\Cac;

use App\Models\Business;
use App\Models\CacApplication;
use App\Models\CacService;
use App\Models\CacVerification;
use App\Models\Customer;
use App\Models\OnboardingCacLookup;
use App\Models\Payment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BusinessProvisioner;
use App\Services\DocumentNumberService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CacWorkflowService
{
    public function __construct(
        private readonly CacProviderManager $providers,
        private readonly CacDocumentService $documents,
        private readonly AuditLogger $auditLogger,
        private readonly DocumentNumberService $numbers,
        private readonly BusinessProvisioner $provisioner,
    ) {}

    public function confirmOnboardingVerification(Business $business, User $user, OnboardingCacLookup $lookup): CacVerification
    {
        abort_unless($lookup->user_id === $user->getKey() && $lookup->status === 'verified', 404);
        $service = CacService::where('code', 'verify_registration_number')->where('enabled', true)->firstOrFail();
        $details = $lookup->verified_details ?? [];
        $isLive = $lookup->provider_mode === 'live';
        $verification = $business->cacVerifications()->create([
            'cac_service_id' => $service->getKey(),
            'public_reference' => Str::random(40),
            'subject_type' => 'merchant',
            'search_type' => 'registration_number',
            'query_hash' => $lookup->query_hash,
            'status' => $isLive ? 'verified' : 'sandbox',
            'registered_name' => $details['registered_name'] ?? null,
            'registration_number' => $details['registration_number'] ?? null,
            'tin' => $details['tin'] ?? null,
            'entity_type' => $details['entity_type'] ?? null,
            'verified_details' => $details,
            'provider_response' => ['provider' => $lookup->provider, 'mode' => $lookup->provider_mode, 'message' => $lookup->provider_message],
            'consent_at' => $lookup->consent_at,
            'consent_user_id' => $user->getKey(),
            'verified_at' => $isLive ? now() : null,
        ]);
        $business->cacTransactions()->create([
            'cac_service_id' => $service->getKey(),
            'cac_verification_id' => $verification->getKey(),
            'public_reference' => Str::random(40),
            'currency' => $business->currency,
            'customer_payment' => $service->customer_price,
            'provider_cost' => $service->provider_cost,
            'service_charge' => max(0, (float) $service->customer_price - (float) $service->provider_cost),
            'tax_amount' => round((float) $service->customer_price * (float) $service->tax_rate / 100, 2),
            'refundable_amount' => $service->refundable_amount,
            'non_refundable_amount' => $service->non_refundable_amount,
            'status' => 'completed',
            'created_by' => $user->getKey(),
        ]);
        $this->applyRegisteredBusinessProfile($business, $details, $user, $isLive);
        $this->auditLogger->log('cac.onboarding_record_confirmed', $business, $user, $verification, newValues: ['provider_mode' => $lookup->provider_mode, 'status' => $verification->status]);

        return $verification;
    }

    public function applyRegisteredBusinessProfile(Business $business, array $details, ?User $user = null, bool $verified = true): Business
    {
        $registeredName = $details['registered_name'] ?? $details['legal_name'] ?? null;
        $registrationNumber = $details['registration_number'] ?? $details['cac_number'] ?? null;
        $registeredAddress = $details['registered_address'] ?? $details['address'] ?? null;
        $lineOfBusiness = $details['line_of_business'] ?? $details['business_activity'] ?? null;
        $business->update([
            'name' => $registeredName ?: $business->name,
            'registered_name' => $registeredName ?: $business->registered_name,
            'cac_number' => $registrationNumber ?: $business->cac_number,
            'tin' => $details['tin'] ?? $business->tin,
            'cac_entity_type' => $details['entity_type'] ?? $business->cac_entity_type,
            'cac_registration_date' => $details['registration_date'] ?? $business->cac_registration_date,
            'cac_registered_address' => $registeredAddress ?: $business->cac_registered_address,
            'cac_business_status' => $details['status'] ?? $business->cac_business_status,
            'line_of_business' => $lineOfBusiness ?: $business->line_of_business,
            'category' => $lineOfBusiness ?: $business->category,
            'cac_registered' => $verified && filled($registrationNumber),
            'registration_status' => $verified && filled($registrationNumber) ? 'registered' : ($verified ? 'approved_pending_details' : 'sandbox'),
            'cac_verified_at' => $verified && filled($registrationNumber) ? now() : null,
            'cac_ownership_status' => $verified ? 'pending_verification' : 'not_started',
            'unregistered_restrictions' => $verified && filled($registrationNumber) ? [] : config('cac.unregistered_restrictions'),
            'cac_upgraded_at' => $verified && filled($registrationNumber) ? now() : null,
        ]);
        $business = $this->provisioner->ensureCommerceDefaults($business, $user ?: $business->owner, $details);
        $business->storeSetting?->update(['name' => $registeredName ?: $business->name, 'address' => $registeredAddress ?: $business->storeSetting?->address]);
        $business->locations()->where('is_default_pos', true)->first()?->update(['address' => $registeredAddress ?: $business->locations()->where('is_default_pos', true)->value('address')]);

        return $business->fresh(['locations', 'storeSetting']);
    }

    public function verify(Business $business, User $user, array $data): CacVerification
    {
        abort_unless($this->providers->featureEnabled('verification'), 503, 'CAC verification is temporarily unavailable.');
        $serviceCode = ($data['premium'] ?? false) ? 'premium_validation' : match ($data['search_type']) {
            'registration_number' => 'verify_registration_number', 'business_name' => 'verify_business_name', 'tin' => 'verify_tin',
        };
        $service = CacService::where('code', $serviceCode)->where('enabled', true)->firstOrFail();
        $provider = $this->providers->provider();
        $result = match ($data['search_type']) {
            'registration_number' => $provider->verifyByRegistrationNumber($data['query'], ['premium' => (bool) ($data['premium'] ?? false)]),
            'business_name' => $provider->verifyByBusinessName($data['query'], ['premium' => (bool) ($data['premium'] ?? false)]),
            'tin' => $provider->verifyByTin($data['query'], ['premium' => (bool) ($data['premium'] ?? false)]),
        };
        $permitted = $service->permitted_fields ?? [];
        $details = Arr::only((array) ($result['details'] ?? []), $permitted);

        return DB::transaction(function () use ($business, $user, $data, $service, $provider, $result, $details) {
            $verification = $business->cacVerifications()->create([
                'cac_service_id' => $service->getKey(), 'public_reference' => Str::random(40),
                'subject_type' => $data['subject_type'], 'subject_id' => $data['subject_id'] ?? null,
                'search_type' => $data['search_type'], 'query_hash' => hash_hmac('sha256', Str::lower(trim($data['query'])), config('app.key')),
                'status' => ($result['status'] ?? null) === 'verified' ? 'verified' : 'not_found',
                'registered_name' => $details['registered_name'] ?? null, 'registration_number' => $details['registration_number'] ?? null,
                'tin' => $details['tin'] ?? null, 'entity_type' => $details['entity_type'] ?? null,
                'verified_details' => $details, 'provider_response' => ['provider' => $provider->name(), 'message' => $result['message'] ?? null],
                'consent_at' => now(), 'consent_user_id' => $user->getKey(), 'verified_at' => ($result['status'] ?? null) === 'verified' ? now() : null,
            ]);
            $business->cacTransactions()->create([
                'cac_service_id' => $service->getKey(), 'cac_verification_id' => $verification->getKey(), 'public_reference' => Str::random(40),
                'currency' => $business->currency, 'customer_payment' => $service->customer_price, 'provider_cost' => $service->provider_cost,
                'service_charge' => max(0, (float) $service->customer_price - (float) $service->provider_cost), 'tax_amount' => round((float) $service->customer_price * (float) $service->tax_rate / 100, 2),
                'refundable_amount' => $service->refundable_amount, 'non_refundable_amount' => $service->non_refundable_amount,
                'status' => 'completed', 'created_by' => $user->getKey(),
            ]);
            if ($verification->status === 'verified') {
                $this->populateSubject($business, $verification);
            }
            $this->auditLogger->log('cac.verification_completed', $business, $user, $verification, newValues: ['reference' => $verification->public_reference, 'search_type' => $verification->search_type, 'subject_type' => $verification->subject_type, 'status' => $verification->status]);

            return $verification->fresh('service');
        });
    }

    public function createApplication(Business $business, User $user): CacApplication
    {
        $service = CacService::where('code', 'business_name_registration')->where('enabled', true)->firstOrFail();
        $location = $business->locations()->where('status', 'active')->orderByDesc('is_default_pos')->first();
        $base = (float) $service->customer_price;
        $tax = round($base * (float) $service->tax_rate / 100, 2);
        $application = $business->cacApplications()->create([
            'user_id' => $user->getKey(), 'cac_service_id' => $service->getKey(), 'public_reference' => Str::random(40),
            'application_type' => 'business_name', 'status' => 'draft', 'current_step' => 1,
            'application_data' => ['email' => $business->email ?: $user->email, 'phone' => $business->phone ?: $user->phone, 'address' => $location?->address, 'state' => $location?->state, 'city' => $location?->city, 'nationality' => $user->nationality ?: 'Nigerian', 'business_category' => $business->category],
            'customer_payment' => $base + $tax, 'provider_cost' => $service->provider_cost,
            'service_charge' => max(0, $base - (float) $service->provider_cost), 'tax_amount' => $tax,
            'refundable_amount' => $service->refundable_amount, 'non_refundable_amount' => $service->non_refundable_amount,
        ]);
        $application->parties()->create(['party_type' => 'owner', 'position' => 0, 'personal_data' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'nationality' => $user->nationality ?: 'Nigerian']]);
        $this->status($application, 'draft', 'Application started.', $user, 'kobiza', true);

        return $application;
    }

    public function updateSection(Business $business, CacApplication $application, User $user, array $data): CacApplication
    {
        abort_unless($application->business_id === $business->getKey() && in_array($application->status, ['draft', 'awaiting_payment', 'needs_correction'], true), 404);
        $section = (int) $data['section'];
        $current = $application->application_data ?? [];
        $allowed = match ($section) {
            1 => ['proposed_name', 'alternative_name', 'business_activity'],
            2 => ['parties'], 3 => ['address', 'state', 'city', 'country'], 4 => [], 5 => ['consent'], default => [],
        };
        $payload = Arr::only($data, $allowed);
        if ($section === 1) {
            $application->fill(Arr::only($payload, ['proposed_name', 'alternative_name', 'business_activity']));
        }
        if ($section === 2 && isset($payload['parties'])) {
            $application->parties()->delete();
            foreach ($payload['parties'] as $position => $party) {
                $application->parties()->create(['party_type' => $party['party_type'] ?? ($position ? 'partner' : 'owner'), 'personal_data' => Arr::only($party, ['name', 'email', 'phone', 'nationality', 'date_of_birth', 'residential_address', 'identification_type', 'identification_number']), 'position' => $position]);
            }
        } elseif ($section !== 1) {
            $application->application_data = [...$current, ...Arr::except($payload, ['parties', 'consent'])];
        }
        if ($section === 5 && ($payload['consent'] ?? false)) {
            $application->consent_at = now();
        }
        $application->current_step = max($application->current_step, min(5, $section + 1));
        $application->save();
        $this->auditLogger->log('cac.application_section_saved', $business, $user, $application, newValues: ['section' => $section]);

        return $application->fresh(['parties', 'documents']);
    }

    public function compliance(Business $business, CacApplication $application, User $user): array
    {
        abort_unless($this->providers->featureEnabled('registration'), 503, 'CAC business-name registration is temporarily unavailable.');
        abort_unless($application->business_id === $business->getKey(), 404);
        $result = $this->providers->provider()->checkBusinessName($application->only(['proposed_name', 'alternative_name', 'business_activity']));
        $data = $application->application_data ?? [];
        $data['compliance'] = Arr::only($result, ['status', 'guidance', 'recommended_actions', 'similar_names', 'suggested_names', 'certificate_requirements', 'affected_fields']);
        $application->update(['application_data' => $data, 'query_fields' => $result['affected_fields'] ?? [], 'query_explanation' => $result['guidance'] ?? null]);
        if (($result['status'] ?? null) === 'passed') {
            $this->status($application, 'awaiting_payment', 'Name check completed. Payment is required before submission.', $user);
        }
        $this->auditLogger->log('cac.compliance_checked', $business, $user, $application, newValues: ['result' => $result['status'] ?? 'failed']);

        return $data['compliance'];
    }

    public function recordPayment(Business $business, CacApplication $application, User $user, array $data): Payment
    {
        abort_unless($application->business_id === $business->getKey() && $application->status === 'awaiting_payment', 422, 'The application is not ready for payment.');

        return DB::transaction(function () use ($business, $application, $user, $data) {
            $payment = Payment::firstOrCreate(
                ['business_id' => $business->getKey(), 'gateway_reference' => $data['gateway_reference'] ?? 'CAC-'.$application->public_reference],
                ['public_token' => Str::random(40), 'reference' => $this->numbers->next($business, 'payment', 'PAY'), 'method' => $data['method'], 'provider' => $data['method'] === 'paystack' ? 'paystack' : 'cac_service', 'currency' => $business->currency, 'amount' => $application->customer_payment, 'status' => $data['status'], 'payment_date' => now(), 'notes' => 'CAC business-name registration '.$application->public_reference, 'recorded_by' => $user->getKey(), 'verified_by' => $data['status'] === 'confirmed' ? $user->getKey() : null, 'verified_at' => $data['status'] === 'confirmed' ? now() : null],
            );
            $transaction = $business->cacTransactions()->firstOrCreate(
                ['cac_application_id' => $application->getKey()],
                ['cac_service_id' => $application->cac_service_id, 'payment_id' => $payment->getKey(), 'public_reference' => Str::random(40), 'currency' => $business->currency, 'customer_payment' => $application->customer_payment, 'provider_cost' => $application->provider_cost, 'service_charge' => $application->service_charge, 'tax_amount' => $application->tax_amount, 'refundable_amount' => $application->refundable_amount, 'non_refundable_amount' => $application->non_refundable_amount, 'status' => $payment->status === 'confirmed' ? 'paid' : 'pending', 'created_by' => $user->getKey()],
            );
            if (! $transaction->payment_id) {
                $transaction->update(['payment_id' => $payment->getKey()]);
            }
            if ($payment->status === 'confirmed') {
                $application->update(['paid_at' => now()]);
                $this->status($application, 'ready_to_submit', 'Payment confirmed. Review and submit the application.', $user);
            }
            $this->auditLogger->log('cac.payment_recorded', $business, $user, $application, newValues: ['payment_reference' => $payment->reference, 'status' => $payment->status, 'amount' => $payment->amount]);

            return $payment;
        });
    }

    public function submit(Business $business, CacApplication $application, User $user): CacApplication
    {
        abort_unless($this->providers->featureEnabled('registration'), 503, 'CAC business-name registration is temporarily unavailable.');
        abort_unless($application->business_id === $business->getKey(), 404);
        if ($application->status !== 'ready_to_submit' || ! $application->paid_at || ! $application->transactions()->whereHas('payment', fn ($q) => $q->where('status', 'confirmed'))->exists()) {
            throw ValidationException::withMessages(['application' => 'Confirm the customer payment before submitting to CAC.']);
        }
        if (! $application->consent_at) {
            throw ValidationException::withMessages(['consent' => 'Customer consent is required before submission.']);
        }
        if ($application->parties()->count() < 1) {
            throw ValidationException::withMessages(['parties' => 'Add at least one owner.']);
        }

        $claimed = CacApplication::whereKey($application->getKey())
            ->where('status', 'ready_to_submit')
            ->whereNull('provider_reference')
            ->update(['status' => 'submitting', 'submission_started_at' => now()]);
        if ($claimed !== 1) {
            throw ValidationException::withMessages(['application' => 'This application has already been submitted or is currently being submitted.']);
        }
        $application->refresh();
        try {
            $payload = $this->providerPayload($application->fresh(['parties', 'documents']));
            $result = $this->providers->provider()->registerBusinessName($payload);
            abort_unless(filled($result['reference'] ?? null), 502, 'CAC did not return a transaction reference.');
            $application->update(['provider_reference' => $result['reference'], 'submitted_at' => now(), 'last_provider_check_at' => now(), 'next_reconcile_at' => now()->addMinutes(config('cac.status_poll_interval'))]);
            $this->status($application, $this->normaliseStatus($result['status'] ?? 'submitted'), $result['message'] ?? 'Application submitted.', $user, 'provider');
            $application->transactions()->update(['provider_reference' => $result['reference'], 'status' => 'submitted']);
            $this->auditLogger->log('cac.application_submitted', $business, $user, $application, newValues: ['public_reference' => $application->public_reference, 'provider_reference' => $result['reference']]);
        } catch (Throwable $error) {
            $application->update(['status' => 'ready_to_submit', 'submission_started_at' => null]);
            throw $error;
        }

        return $application->fresh();
    }

    public function correct(Business $business, CacApplication $application, User $user, array $changes): CacApplication
    {
        abort_unless($application->business_id === $business->getKey() && $application->status === 'needs_correction', 404);
        $affected = $application->query_fields ?? [];
        $unexpected = array_diff(array_keys($changes), $affected);
        if ($unexpected) {
            throw ValidationException::withMessages(['changes' => 'Only the fields identified by CAC can be corrected here.']);
        }
        $current = $application->application_data ?? [];
        foreach ($changes as $key => $value) {
            if (in_array($key, ['proposed_name', 'alternative_name', 'business_activity'], true)) {
                $application->{$key} = $value;
            } else {
                $current[$key] = $value;
            }
        }
        $application->application_data = $current;
        $application->save();
        $result = $this->providers->provider()->updateQueriedApplication((string) $application->provider_reference, $this->providerPayload($application->fresh(['parties', 'documents'])));
        $application->update(['query_fields' => [], 'query_explanation' => null, 'last_provider_check_at' => now(), 'next_reconcile_at' => now()->addMinutes(config('cac.reconcile_after_minutes'))]);
        $this->status($application, $this->normaliseStatus($result['status'] ?? 'under_review'), $result['message'] ?? 'Corrections submitted.', $user, 'provider');
        $this->auditLogger->log('cac.application_corrected', $business, $user, $application, newValues: ['changed_fields' => array_keys($changes)]);

        return $application->fresh();
    }

    public function applyProviderStatus(CacApplication $application, array $result, string $source = 'provider'): CacApplication
    {
        $status = $this->normaliseStatus((string) ($result['status'] ?? 'under_review'));
        $updates = ['last_provider_check_at' => now(), 'next_reconcile_at' => in_array($status, ['failed', 'cancelled'], true) ? null : now()->addMinutes(config('cac.status_poll_interval'))];
        if ($status === 'needs_correction') {
            $updates['query_fields'] = $result['affected_fields'] ?? [];
            $updates['query_explanation'] = $result['message'] ?? 'CAC needs a correction.';
        }
        if ($status === 'approved') {
            $updates['approved_at'] = now();
        }
        $application->update($updates);
        $this->status($application, $status, $result['message'] ?? null, null, $source);
        if ($status === 'approved') {
            $delivered = $this->retrieveApprovedDocuments($application->fresh());
            if ($delivered && $this->providers->mode() === 'live') {
                $details = (array) ($result['details'] ?? []);
                $this->applyRegisteredBusinessProfile($application->business, [
                    ...$details,
                    'registered_name' => $details['registered_name'] ?? $application->proposed_name,
                    'line_of_business' => $details['line_of_business'] ?? $application->business_activity,
                ], $application->user, true);
                $application->update(['workspace_upgraded_at' => now(), 'next_reconcile_at' => null]);
                $this->auditLogger->log('cac.workspace_upgraded', $application->business, $application->user, $application, newValues: ['registration_number' => data_get($details, 'registration_number')]);
            }
        }

        return $application->fresh();
    }

    public function retrieveApprovedDocuments(CacApplication $application): bool
    {
        if (! $application->provider_reference || $application->status !== 'approved') {
            return false;
        }
        try {
            $provider = $this->providers->provider();
            $this->documents->storeProviderDocument($application->business, $application, 'certificate', $provider->downloadCertificate($application->provider_reference));
            $this->documents->storeProviderDocument($application->business, $application, 'status_report', $provider->downloadStatusReport($application->provider_reference));
            $data = $application->application_data ?? [];
            $application->update(['application_data' => [...$data, 'document_delivery' => ['status' => 'delivered', 'completed_at' => now()->toIso8601String()]]]);
            $application->business->merchantNotifications()->create(['user_id' => $application->user_id, 'type' => 'cac_documents', 'title' => 'CAC documents are ready', 'message' => 'Your CAC certificate and status report are available for secure download.', 'action_url' => route('cac.documents.index'), 'data' => ['application_reference' => $application->public_reference]]);

            return true;
        } catch (Throwable $error) {
            $data = $application->application_data ?? [];
            $application->update(['application_data' => [...$data, 'document_delivery' => ['status' => 'failed', 'last_attempt_at' => now()->toIso8601String()]], 'next_reconcile_at' => now()->addMinutes(config('cac.status_poll_interval'))]);
            report($error);

            return false;
        }
    }

    public function status(CacApplication $application, string $status, ?string $message, User|int|null $user = null, string $source = 'kobiza', bool $forceHistory = false): void
    {
        abort_unless(in_array($status, CacApplication::STATUSES, true), 422);
        $previous = $application->status;
        $changed = $previous !== $status;
        if ($changed) {
            $application->update(['status' => $status]);
        }
        if ($forceHistory || $changed) {
            $application->statusHistory()->create(['business_id' => $application->business_id, 'previous_status' => $forceHistory ? null : $previous, 'new_status' => $status, 'message' => $message, 'source' => $source, 'changed_by' => $user instanceof User ? $user->getKey() : $user]);
            $application->business->merchantNotifications()->create(['user_id' => $application->user_id, 'type' => 'cac_application', 'priority' => $status === 'needs_correction' ? 'high' : 'normal', 'title' => $this->label($status), 'message' => $message ?: 'Your CAC application status changed.', 'action_url' => route('cac.applications.show', $application->public_reference), 'data' => ['application_reference' => $application->public_reference, 'status' => $status]]);
        }
    }

    public function normaliseStatus(string $status): string
    {
        return match (Str::of($status)->lower()->replace([' ', '-'], '_')->value()) {
            'queried', 'query', 'needs_correction', 'cac_needs_a_correction' => 'needs_correction',
            'conditional', 'conditionally_approved', 'conditional_approval' => 'conditional_approval',
            'success', 'completed', 'approved' => 'approved', 'declined', 'rejected', 'failed' => 'failed',
            'processing', 'in_review', 'under_review' => 'under_review', 'cancelled', 'canceled' => 'cancelled', default => 'submitted',
        };
    }

    public function label(string $status): string
    {
        return match ($status) {
            'awaiting_payment' => 'Awaiting Payment', 'ready_to_submit' => 'Ready to Submit', 'under_review' => 'Under Review', 'conditional_approval' => 'Conditional Approval', 'needs_correction' => 'CAC Needs a Correction', default => Str::headline($status)
        };
    }

    private function populateSubject(Business $business, CacVerification $verification): void
    {
        $values = ['cac_registration_number' => $verification->registration_number, 'tax_number' => $verification->tin, 'cac_entity_type' => $verification->entity_type, 'cac_verified_at' => $verification->verified_at];
        if ($verification->subject_type === 'merchant') {
            $business->update(['cac_registered' => true, 'cac_number' => $verification->registration_number, 'tin' => $verification->tin, 'registered_name' => $verification->registered_name, 'cac_entity_type' => $verification->entity_type, 'cac_verified_at' => $verification->verified_at]);
        }
        if ($verification->subject_type === 'customer') {
            Customer::where('business_id', $business->getKey())->whereKey($verification->subject_id)->firstOrFail()->update([...$values, 'company_name' => $verification->registered_name]);
        }
        if ($verification->subject_type === 'supplier') {
            $supplier = Supplier::where('business_id', $business->getKey())->whereKey($verification->subject_id)->firstOrFail();
            $supplier->update([...$values, 'name' => $verification->registered_name ?: $supplier->name]);
        }
    }

    private function providerPayload(CacApplication $application): array
    {
        return ['transaction_reference' => $application->public_reference, 'proposed_name' => $application->proposed_name, 'alternative_name' => $application->alternative_name, 'business_activity' => $application->business_activity, 'details' => $application->application_data, 'parties' => $application->parties->map(fn ($party) => ['type' => $party->party_type, ...$party->personal_data])->all(), 'documents' => $application->documents->map(fn ($document) => ['type' => $document->document_type, 'reference' => $document->public_reference])->all(), 'callback_url' => route('webhooks.cac.application-status')];
    }
}
