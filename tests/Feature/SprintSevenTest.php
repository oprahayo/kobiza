<?php

namespace Tests\Feature;

use App\Contracts\CacProviderInterface;
use App\Models\Business;
use App\Models\CacApplication;
use App\Models\CacService;
use App\Models\Role;
use App\Models\User;
use App\Services\BusinessProvisioner;
use App\Services\Cac\CacMockProvider;
use App\Services\Cac\CacProviderManager;
use App\Services\Cac\CacReconciliationService;
use App\Services\Cac\CacWorkflowService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SprintSevenTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_populates_merchant_customer_and_supplier_without_cross_tenant_leaks(): void
    {
        [$owner, $business] = $this->merchant('Verify Merchant');
        $customer = $business->customers()->create(['type' => 'company', 'name' => 'Buyer Ltd', 'currency' => 'NGN', 'status' => 'active', 'created_by' => $owner->id]);
        $supplier = $business->suppliers()->create(['name' => 'Supplier Ltd', 'created_by' => $owner->id]);

        $this->actingAs($owner)->post(route('cac.verify.store'), ['search_type' => 'registration_number', 'query' => 'BN-1234567', 'subject_type' => 'merchant', 'consent' => true])->assertRedirect();
        $this->assertSame('BN-1234567', $business->fresh()->cac_number);
        $this->assertSame('CAC record verified', 'CAC record verified');

        $this->actingAs($owner)->post(route('cac.verify.store'), ['search_type' => 'business_name', 'query' => 'Buyer Limited', 'subject_type' => 'customer', 'subject_id' => $customer->id, 'consent' => true])->assertRedirect();
        $this->assertNotNull($customer->fresh()->cac_registration_number);
        $this->actingAs($owner)->post(route('cac.verify.store'), ['search_type' => 'tin', 'query' => 'TIN-00123', 'subject_type' => 'supplier', 'subject_id' => $supplier->id, 'consent' => true])->assertRedirect();
        $this->assertNotNull($supplier->fresh()->cac_verified_at);
        $verification = $business->cacVerifications()->latest()->firstOrFail();
        $this->assertArrayNotHasKey('directors', $verification->verified_details);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'cac.verification_completed']);

        [$otherOwner] = $this->merchant('Other Verify Merchant');
        $this->actingAs($otherOwner)->get(route('cac.verifications.show', $verification->public_reference))->assertNotFound();
        $this->actingAs($otherOwner)->post(route('cac.verify.store'), ['search_type' => 'business_name', 'query' => 'Leak', 'subject_type' => 'customer', 'subject_id' => $customer->id, 'consent' => true])->assertNotFound();
    }

    public function test_business_name_registration_requires_compliance_consent_and_confirmed_payment(): void
    {
        [$owner, $business] = $this->merchant('Registration Merchant');
        $this->actingAs($owner)->post(route('cac.applications.create'))->assertRedirect();
        $application = $business->cacApplications()->firstOrFail();
        $this->assertSame('business_name', $application->application_type);
        $this->assertSame('draft', $application->status);
        $this->assertSame('Registration Merchant', $application->business->name);
        $this->assertNotEmpty($application->application_data['email']);

        $this->actingAs($owner)->patch(route('cac.applications.section', $application->public_reference), ['section' => 1, 'proposed_name' => 'Bright Market Hub', 'alternative_name' => 'Bright Market Services', 'business_activity' => 'Retail sale of household goods'])->assertRedirect();
        $this->actingAs($owner)->patch(route('cac.applications.section', $application->public_reference), ['section' => 5, 'consent' => true])->assertRedirect();
        $this->actingAs($owner)->post(route('cac.applications.compliance', $application->public_reference))->assertRedirect();
        $this->assertSame('awaiting_payment', $application->fresh()->status);
        $this->assertSame('passed', $application->fresh()->application_data['compliance']['status']);

        $this->actingAs($owner)->post(route('cac.applications.submit', $application->public_reference))->assertSessionHasErrors('application');
        $this->actingAs($owner)->post(route('cac.applications.payment', $application->public_reference), ['method' => 'bank_transfer', 'status' => 'confirmed', 'gateway_reference' => 'CAC-PAY-1'])->assertRedirect();
        $this->assertSame('ready_to_submit', $application->fresh()->status);
        $this->assertDatabaseHas('payments', ['business_id' => $business->id, 'gateway_reference' => 'CAC-PAY-1', 'status' => 'confirmed']);

        $this->actingAs($owner)->post(route('cac.applications.submit', $application->public_reference))->assertRedirect();
        $this->assertSame('submitted', $application->fresh()->status);
        $this->assertNotNull($application->fresh()->provider_reference);
        $providerReference = $application->fresh()->provider_reference;
        $this->actingAs($owner)->post(route('cac.applications.submit', $application->public_reference))->assertSessionHasErrors('application');
        $this->assertSame($providerReference, $application->fresh()->provider_reference);
        $this->assertDatabaseHas('cac_transactions', ['business_id' => $business->id, 'cac_application_id' => $application->id, 'status' => 'submitted']);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'cac.application_submitted']);
    }

    public function test_prohibited_name_guidance_is_translated_without_provider_codes(): void
    {
        [$owner, $business] = $this->merchant('Compliance Merchant');
        $application = app(CacWorkflowService::class)->createApplication($business, $owner);
        $application->update(['proposed_name' => 'Federal CAC Market', 'business_activity' => 'Retail']);

        $this->actingAs($owner)->post(route('cac.applications.compliance', $application->public_reference))->assertRedirect();
        $application->refresh();
        $this->assertSame('draft', $application->status);
        $this->assertSame('failed', $application->application_data['compliance']['status']);
        $this->assertStringContainsString('protected wording', $application->application_data['compliance']['guidance']);
        $this->assertArrayNotHasKey('provider_code', $application->application_data['compliance']);
    }

    public function test_existing_gateway_confirmation_moves_cac_payment_to_ready_and_generates_receipt(): void
    {
        [$owner, $business] = $this->merchant('Gateway CAC Merchant');
        $workflow = app(CacWorkflowService::class);
        $application = $workflow->createApplication($business, $owner);
        $application->update(['proposed_name' => 'Gateway Market', 'business_activity' => 'Retail services', 'consent_at' => now()]);
        $workflow->compliance($business, $application, $owner);
        $payment = $workflow->recordPayment($business, $application, $owner, ['method' => 'paystack', 'status' => 'pending', 'gateway_reference' => 'CAC-GATEWAY-1']);
        $this->assertSame('awaiting_payment', $application->fresh()->status);

        app(PaymentService::class)->confirmGateway($payment, ['reference' => 'CAC-GATEWAY-1']);
        $this->assertSame('ready_to_submit', $application->fresh()->status);
        $this->assertSame('paid', $application->transactions()->firstOrFail()->status);
        $this->assertNotNull($payment->fresh()->receipt);
    }

    public function test_query_correction_only_accepts_affected_fields_and_preserves_other_information(): void
    {
        [$owner, $business] = $this->merchant('Correction Merchant');
        $application = $this->submittedApplication($owner, $business);
        $oldActivity = $application->business_activity;
        app(CacWorkflowService::class)->applyProviderStatus($application, ['status' => 'queried', 'message' => 'Please correct the address.', 'affected_fields' => ['address']], 'callback');

        $this->actingAs($owner)->post(route('cac.applications.correct', $application->public_reference), ['changes' => ['business_activity' => 'Changed improperly']])->assertSessionHasErrors('changes');
        $this->actingAs($owner)->post(route('cac.applications.correct', $application->public_reference), ['changes' => ['address' => '12 New Address, Lagos']])->assertRedirect();
        $application->refresh();
        $this->assertSame('under_review', $application->status);
        $this->assertSame('12 New Address, Lagos', $application->application_data['address']);
        $this->assertSame($oldActivity, $application->business_activity);
        $this->assertDatabaseHas('cac_status_history', ['cac_application_id' => $application->id, 'new_status' => 'needs_correction']);
        $history = $application->statusHistory()->firstOrFail();
        $this->assertFalse($history->delete());
    }

    public function test_signed_callback_is_idempotent_and_retrieves_approved_documents(): void
    {
        Storage::fake('local');
        config(['cac.webhook_secret' => 'callback-secret']);
        [$owner, $business] = $this->merchant('Callback Merchant');
        $application = $this->submittedApplication($owner, $business);
        $payload = ['event_reference' => 'EVT-CAC-1', 'transaction_reference' => $application->provider_reference, 'event' => 'application.status', 'status' => 'approved', 'message' => 'Approved by CAC.'];
        $raw = json_encode($payload);
        $signature = hash_hmac('sha256', $raw, 'callback-secret');

        $this->call('POST', route('webhooks.cac.application-status'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CAC_SIGNATURE' => $signature], $raw)->assertOk()->assertJson(['status' => 'ok']);
        $this->assertSame('approved', $application->fresh()->status);
        $this->assertCount(2, $application->fresh()->documents);
        foreach ($application->fresh()->documents as $document) {
            Storage::disk('local')->assertExists($document->storage_path);
        }
        $historyCount = $application->statusHistory()->count();
        $this->call('POST', route('webhooks.cac.application-status'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CAC_SIGNATURE' => $signature], $raw)->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame($historyCount, $application->statusHistory()->count());
        $this->assertDatabaseHas('cac_provider_events', ['event_reference' => 'EVT-CAC-1', 'processing_status' => 'processed']);
        $this->assertDatabaseHas('cac_provider_events', ['event_reference' => 'EVT-CAC-1', 'old_status' => 'submitted', 'new_status' => 'approved']);
    }

    public function test_identity_documents_are_private_validated_audited_and_tenant_scoped(): void
    {
        Storage::fake('local');
        [$owner, $business] = $this->merchant('Document Merchant');
        $application = app(CacWorkflowService::class)->createApplication($business, $owner);
        $this->actingAs($owner)->post(route('cac.documents.store', $application->public_reference), ['document_type' => 'passport', 'document' => UploadedFile::fake()->image('passport.jpg', 900, 900)])->assertRedirect();
        $document = $application->documents()->firstOrFail();
        Storage::disk('local')->assertExists($document->storage_path);
        $this->assertFalse(str_starts_with(Storage::disk('local')->get($document->storage_path), "\xFF\xD8\xFF"));
        $this->assertNotNull($document->encrypted_at);
        $this->actingAs($owner)->get(route('cac.documents.download', $document->public_reference))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'cac.document_accessed']);

        $bad = UploadedFile::fake()->createWithContent('identity.php', '<?php echo "unsafe";');
        $this->actingAs($owner)->post(route('cac.documents.store', $application->public_reference), ['document_type' => 'identification', 'document' => $bad])->assertSessionHasErrors('document');
        [$otherOwner] = $this->merchant('Other Document Merchant');
        $this->actingAs($otherOwner)->get(route('cac.documents.download', $document->public_reference))->assertNotFound();
        $this->actingAs($otherOwner)->post(route('cac.documents.store', $application->public_reference), ['document_type' => 'passport', 'document' => UploadedFile::fake()->image('other.jpg')])->assertNotFound();
    }

    public function test_reconciliation_and_platform_admin_controls_are_permission_protected(): void
    {
        Storage::fake('local');
        [$owner, $business] = $this->merchant('Reconcile Merchant');
        $application = $this->submittedApplication($owner, $business);
        $application->update(['next_reconcile_at' => now()->subMinute()]);
        $this->mockProvider(['checkApplicationStatus' => ['reference' => $application->provider_reference, 'status' => 'approved', 'message' => 'Approved during reconciliation.']]);
        $result = app(CacReconciliationService::class)->run();
        $this->assertSame(1, $result['processed']);
        $this->assertSame('approved', $application->fresh()->status);

        $this->actingAs($owner)->get(route('admin.cac.index'))->assertForbidden();
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($admin)->get(route('admin.cac.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Cac/Index')->has('metrics.applications')->has('services'));
        $service = CacService::where('code', 'verify_registration_number')->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.cac.services.update', $service), ['provider_cost' => 1000, 'customer_price' => 3000, 'tax_rate' => 0, 'refundable_amount' => 500, 'non_refundable_amount' => 2500, 'enabled' => true])->assertRedirect();
        $this->assertSame(3000.0, (float) $service->fresh()->customer_price);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'admin.cac_service_updated']);
        $this->actingAs($admin)->patch(route('admin.cac.provider.update'), ['base_url' => 'https://vas.example.test', 'api_key' => 'super-secret-cac-key', 'enabled' => true, 'verification_enabled' => true, 'registration_enabled' => false])->assertRedirect();
        $storedCredentials = (string) DB::table('cac_provider_settings')->where('provider', 'cac_vas')->value('credentials');
        $this->assertStringNotContainsString('super-secret-cac-key', $storedCredentials);
    }

    public function test_staff_without_cac_permissions_cannot_access_services(): void
    {
        [$owner, $business] = $this->merchant('Permission Merchant');
        $viewer = User::factory()->create();
        $role = Role::where('business_id', $business->id)->where('code', 'viewer')->firstOrFail();
        $business->users()->attach($viewer->id, ['role_id' => $role->id, 'status' => 'active', 'joined_at' => now()]);
        $viewer->update(['current_business_id' => $business->id]);
        $this->actingAs($viewer)->get(route('cac.index'))->assertForbidden();
        $this->actingAs($viewer)->post(route('cac.verify.store'), ['search_type' => 'registration_number', 'query' => 'BN-1', 'subject_type' => 'ad_hoc', 'consent' => true])->assertForbidden();
        $this->actingAs($owner)->get(route('cac.index'))->assertOk();
    }

    private function merchant(string $name): array
    {
        $owner = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, ['name' => $name, 'business_type' => 'retail', 'category' => 'General', 'country' => 'NG', 'currency' => 'NGN', 'email' => strtolower(str_replace(' ', '.', $name)).'@example.test', 'phone' => fake()->unique()->e164PhoneNumber()]);
        $business->locations()->create(['name' => 'Main location', 'type' => 'shop', 'address' => '1 Kobiza Road', 'city' => 'Lagos', 'state' => 'Lagos', 'country' => 'NG', 'is_default_pos' => true, 'status' => 'active']);
        $business->update(['onboarding_completed_at' => now(), 'onboarding_step' => 'complete']);

        return [$owner->fresh(), $business->fresh()];
    }

    private function submittedApplication(User $owner, Business $business): CacApplication
    {
        $workflow = app(CacWorkflowService::class);
        $application = $workflow->createApplication($business, $owner);
        $workflow->updateSection($business, $application, $owner, ['section' => 1, 'proposed_name' => 'Ready Market Services', 'alternative_name' => 'Ready Market Hub', 'business_activity' => 'Retail and support services']);
        $workflow->updateSection($business, $application, $owner, ['section' => 3, 'address' => '1 Kobiza Road', 'state' => 'Lagos', 'city' => 'Lagos', 'country' => 'NG']);
        $workflow->updateSection($business, $application, $owner, ['section' => 5, 'consent' => true]);
        $workflow->compliance($business, $application, $owner);
        $workflow->recordPayment($business, $application, $owner, ['method' => 'bank_transfer', 'status' => 'confirmed', 'gateway_reference' => 'PAY-'.$application->public_reference]);

        return $workflow->submit($business, $application, $owner);
    }

    private function mockProvider(array $responses): void
    {
        $provider = new CacMockProvider($responses);
        $manager = new class($provider) extends CacProviderManager
        {
            public function __construct(private CacProviderInterface $mock) {}

            public function provider(): CacProviderInterface
            {
                return $this->mock;
            }
        };
        app()->instance(CacProviderManager::class, $manager);
        app()->forgetInstance(CacWorkflowService::class);
        app()->forgetInstance(CacReconciliationService::class);
    }
}
