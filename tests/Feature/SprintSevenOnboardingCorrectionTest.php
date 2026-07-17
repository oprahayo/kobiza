<?php

namespace Tests\Feature;

use App\Models\OnboardingCacLookup;
use App\Models\User;
use App\Services\Cac\CacWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SprintSevenOnboardingCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_cac_decision_is_the_first_verified_user_onboarding_step(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Index')
                ->where('step', 'cac_status')
                ->where('business', null)
                ->where('onboardingCac.choice', null));
    }

    public function test_registered_business_is_found_by_live_backend_and_populates_one_workspace(): void
    {
        config([
            'cac.live' => true,
            'cac.base_url' => 'https://vas.example.test',
            'cac.api_key' => 'backend-only-secret',
        ]);
        Http::fake(['https://vas.example.test/*' => Http::response([
            'status' => 'verified',
            'message' => 'Matching CAC record found.',
            'details' => [
                'registered_name' => 'Kobiza Verified Traders',
                'registration_number' => 'BN-7654321',
                'entity_type' => 'Business Name',
                'registration_date' => '2023-04-20',
                'registered_address' => '14 Commerce Road, Lagos',
                'status' => 'Active',
                'line_of_business' => 'Retail commerce',
                'tin' => 'TIN-99001',
            ],
        ])]);
        $user = User::factory()->create(['phone' => '+2348001002000']);

        $this->actingAs($user)->post(route('onboarding.cac.decision'), ['decision' => 'registered', 'entity_type' => 'business_name'])->assertRedirect();
        $this->actingAs($user)->post(route('onboarding.cac.lookup'), ['entity_type' => 'business_name', 'registration_number' => 'BN-7654321', 'consent' => true])->assertRedirect();
        $lookup = OnboardingCacLookup::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('live', $lookup->provider_mode);
        $this->assertSame('verified', $lookup->status);

        $other = User::factory()->create();
        $this->actingAs($other)->post(route('onboarding.cac.confirm', $lookup->public_reference))->assertNotFound();
        $this->actingAs($user)->post(route('onboarding.cac.confirm', $lookup->public_reference))->assertRedirect(route('onboarding.show'));

        $business = $user->fresh()->currentBusiness;
        $this->assertSame('Kobiza Verified Traders', $business->name);
        $this->assertSame('BN-7654321', $business->cac_number);
        $this->assertSame('registered', $business->registration_status);
        $this->assertTrue($business->cac_registered);
        $this->assertNotNull($business->cac_verified_at);
        $this->assertSame('pending_verification', $business->cac_ownership_status);
        $this->assertSame([], $business->unregistered_restrictions);
        $this->assertSame('14 Commerce Road, Lagos', $business->locations()->firstOrFail()->address);
        $this->assertSame('Kobiza Verified Traders', $business->storeSetting()->firstOrFail()->name);
        $this->assertDatabaseHas('cac_verifications', ['business_id' => $business->id, 'status' => 'verified', 'registration_number' => 'BN-7654321']);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'cac.onboarding_record_confirmed']);
        Http::assertSent(fn ($request) => $request->url() === 'https://vas.example.test/api/vas/verify/registration-number'
            && $request->hasHeader('x-api-key', 'backend-only-secret'));
        $this->actingAs($user)->get(route('onboarding.show'))->assertDontSee('backend-only-secret');
    }

    public function test_unregistered_choice_creates_a_working_but_clearly_marked_workspace(): void
    {
        $user = User::factory()->create(['phone' => '+2348003004000']);
        $this->actingAs($user)->post(route('onboarding.cac.decision'), ['decision' => 'unregistered', 'entity_type' => 'business_name'])->assertRedirect();
        $this->actingAs($user)->post(route('onboarding.business'), [
            'name' => 'Unregistered Market', 'business_type' => 'retail', 'category' => 'General',
            'country' => 'NG', 'currency' => 'NGN', 'email' => 'market@example.test',
            'phone' => '+2348003004000', 'whatsapp' => '+2348003004000',
        ])->assertRedirect();
        $business = $user->fresh()->currentBusiness;
        $this->assertSame('unregistered', $business->registration_status);
        $this->assertFalse($business->cac_registered);
        $this->assertContains('cac_verified_badge', $business->unregistered_restrictions);
        $this->assertNotNull($business->storeSetting);
        $this->assertNotNull($business->locations()->first());

        $location = $business->locations()->firstOrFail();
        $this->actingAs($user)->post(route('onboarding.location'), [
            'name' => $location->name, 'type' => 'shop', 'address' => '1 Market Road', 'city' => 'Lagos',
            'state' => 'Lagos', 'country' => 'NG', 'phone' => $business->phone,
            'allows_pickup' => true, 'is_shipping_origin' => true, 'is_default_pos' => true,
        ])->assertRedirect();
        $this->actingAs($user)->post(route('onboarding.operations'), [
            'weekly_order_volume' => '0-10', 'staff_count' => 1, 'location_count' => 1,
            'sells_online' => true, 'existing_system' => null,
        ])->assertRedirect();
        $this->actingAs($user)->post(route('onboarding.store'), [
            'store_slug' => $business->store_slug, 'description' => 'A working unregistered store.', 'brand_color' => '#FE6207',
        ])->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('products.create'))->assertOk();
        $this->actingAs($user)->get(route('pos.index'))->assertOk();
        $this->actingAs($user)->get(route('invoices.create'))->assertOk();
    }

    public function test_register_now_creates_one_workspace_and_approval_upgrades_it_without_data_loss(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['first_name' => 'Ada', 'phone' => '+2348005006000']);
        $response = $this->actingAs($user)->post(route('onboarding.cac.decision'), ['decision' => 'register_now', 'entity_type' => 'business_name']);
        $business = $user->fresh()->currentBusiness;
        $application = $business->cacApplications()->firstOrFail();
        $response->assertRedirect(route('cac.applications.show', $application->public_reference));
        $this->assertSame('registration_pending', $business->registration_status);
        $this->assertNotNull($business->onboarding_completed_at);
        $this->assertTrue((bool) data_get($application->application_data, 'onboarding_flow'));

        $product = $business->products()->create([
            'type' => 'physical', 'name' => 'Preserved Product', 'slug' => 'preserved-product',
            'public_token' => Str::random(40), 'selling_price' => 5000, 'cost_price' => 2000,
            'sku' => 'KEEP-001', 'unit' => 'piece', 'tax_rate' => 0, 'track_inventory' => true,
            'allow_out_of_stock' => true, 'store_visible' => true, 'has_variations' => false,
            'status' => 'active', 'created_by' => $user->id,
        ]);
        $customer = $business->customers()->create(['type' => 'individual', 'name' => 'Preserved Customer', 'currency' => 'NGN', 'opening_balance' => 0, 'status' => 'active', 'created_by' => $user->id]);
        $order = $business->orders()->create([
            'location_id' => $business->locations()->value('id'), 'customer_id' => $customer->id,
            'order_number' => 'ORD-KEEP01', 'public_token' => Str::random(40), 'channel' => 'pos',
            'currency' => 'NGN', 'subtotal' => 5000, 'discount_total' => 0, 'tax_total' => 0,
            'grand_total' => 5000, 'paid_total' => 0, 'balance_total' => 5000,
            'payment_status' => 'unpaid', 'fulfilment_status' => 'pending', 'status' => 'pending', 'created_by' => $user->id,
        ]);

        config(['cac.live' => true, 'cac.base_url' => 'https://vas.example.test', 'cac.api_key' => 'secret']);
        Http::fake([
            'https://vas.example.test/api/vas/business-name/certificate/*' => Http::response('%PDF-1.4 certificate %%EOF', 200, ['content-type' => 'application/pdf']),
            'https://vas.example.test/api/vas/business-name/status-report/*' => Http::response('%PDF-1.4 status report %%EOF', 200, ['content-type' => 'application/pdf']),
        ]);
        $application->update(['status' => 'under_review', 'provider_reference' => 'CAC-TXN-KEEP-1', 'submitted_at' => now()]);
        app(CacWorkflowService::class)->applyProviderStatus($application->fresh(), [
            'status' => 'approved', 'message' => 'Approved.',
            'details' => [
                'registered_name' => 'Ada Preserved Ventures', 'registration_number' => 'BN-1234000',
                'entity_type' => 'Business Name', 'registration_date' => '2026-07-15',
                'registered_address' => '9 New Address, Abuja', 'status' => 'Active',
                'line_of_business' => 'Retail services',
            ],
        ], 'reconciliation');

        $business->refresh();
        $this->assertSame('registered', $business->registration_status);
        $this->assertSame('Ada Preserved Ventures', $business->registered_name);
        $this->assertSame('BN-1234000', $business->cac_number);
        $this->assertTrue($business->cac_registered);
        $this->assertSame($product->id, $business->products()->whereKey($product->id)->value('id'));
        $this->assertSame($customer->id, $business->customers()->whereKey($customer->id)->value('id'));
        $this->assertSame($order->id, $business->orders()->whereKey($order->id)->value('id'));
        $this->assertCount(2, $application->fresh()->documents);
        foreach ($application->fresh()->documents as $document) {
            $stored = Storage::disk('local')->get($document->storage_path);
            $this->assertFalse(str_starts_with($stored, '%PDF-'));
            $this->assertNotNull($document->encrypted_at);
        }
        $this->assertNotNull($application->fresh()->workspace_upgraded_at);
    }
}
