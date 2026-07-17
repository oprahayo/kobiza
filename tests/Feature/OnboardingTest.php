<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_verified_user_can_complete_business_onboarding(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->post(route('onboarding.cac.decision'), ['decision' => 'unregistered', 'entity_type' => 'business_name'])->assertRedirect();

        $this->from(route('onboarding.show'))->post(route('onboarding.business'), [
            'name' => 'Sunrise Market',
            'business_type' => 'retail',
            'category' => 'Food and grocery',
            'country' => 'NG',
            'currency' => 'NGN',
            'email' => 'hello@sunrise.test',
            'phone' => '+2348001112233',
            'whatsapp' => '+2348001112233',
        ])->assertRedirect(route('onboarding.show'));

        $business = Business::where('name', 'Sunrise Market')->firstOrFail();
        $this->assertSame($business->id, $user->fresh()->current_business_id);
        $this->assertCount(8, $business->roles);
        $this->assertTrue($user->hasBusinessPermission($business, 'view_dashboard'));

        $this->from(route('onboarding.show'))->post(route('onboarding.location'), [
            'name' => 'Main shop',
            'type' => 'shop',
            'address' => '12 Market Road',
            'city' => 'Lagos',
            'state' => 'Lagos',
            'country' => 'NG',
            'phone' => '+2348001112233',
            'allows_pickup' => true,
            'is_shipping_origin' => true,
            'is_default_pos' => true,
        ])->assertRedirect(route('onboarding.show'));

        $this->from(route('onboarding.show'))->post(route('onboarding.operations'), [
            'weekly_order_volume' => '11-50',
            'staff_count' => 3,
            'location_count' => 1,
            'sells_online' => true,
            'existing_system' => 'Spreadsheets',
        ])->assertRedirect(route('onboarding.show'));

        $this->post(route('onboarding.store'), [
            'store_slug' => 'sunrise-market',
            'description' => 'Fresh groceries delivered with care.',
            'brand_color' => '#FE6207',
        ])->assertRedirect(route('dashboard'));

        $business->refresh();
        $this->assertNotNull($business->onboarding_completed_at);
        $this->assertSame('sunrise-market', $business->store_slug);
        $this->assertDatabaseHas('locations', ['business_id' => $business->id, 'name' => 'Main shop']);
        $this->assertDatabaseHas('audit_logs', ['business_id' => $business->id, 'action' => 'business.onboarding.completed']);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_store_urls_are_unique(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $this->completeUntilStore($firstUser, 'First Shop');
        $this->actingAs($firstUser)->post(route('onboarding.store'), [
            'store_slug' => 'shared-store',
            'brand_color' => '#FE6207',
        ])->assertRedirect(route('dashboard'));

        $this->completeUntilStore($secondUser, 'Second Shop');
        $this->actingAs($secondUser)->from(route('onboarding.show'))->post(route('onboarding.store'), [
            'store_slug' => 'shared-store',
            'brand_color' => '#FE6207',
        ])->assertSessionHasErrors('store_slug');
    }

    public function test_audit_logs_cannot_be_changed_through_the_model(): void
    {
        $log = AuditLog::create(['action' => 'test.created']);
        $log->action = 'test.changed';

        $this->assertFalse($log->save());
        $this->assertSame('test.created', $log->fresh()->action);
        $this->assertFalse($log->delete());
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
    }

    private function completeUntilStore(User $user, string $name): void
    {
        $this->actingAs($user);
        $this->post(route('onboarding.cac.decision'), ['decision' => 'unregistered', 'entity_type' => 'business_name']);
        $this->post(route('onboarding.business'), [
            'name' => $name,
            'business_type' => 'retail',
            'category' => 'General',
            'country' => 'NG',
            'currency' => 'NGN',
            'phone' => fake()->unique()->e164PhoneNumber(),
        ]);
        $this->post(route('onboarding.location'), [
            'name' => 'Main location',
            'type' => 'shop',
            'country' => 'NG',
            'allows_pickup' => true,
            'is_shipping_origin' => true,
            'is_default_pos' => true,
        ]);
        $this->post(route('onboarding.operations'), [
            'weekly_order_volume' => '0-10',
            'staff_count' => 1,
            'location_count' => 1,
            'sells_online' => false,
        ]);
    }
}
