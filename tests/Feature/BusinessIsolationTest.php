<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\BusinessProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_cannot_switch_to_an_unrelated_business(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $provisioner = app(BusinessProvisioner::class);
        $firstBusiness = $provisioner->create($firstUser, $this->businessData('First Business'));
        $secondBusiness = $provisioner->create($secondUser, $this->businessData('Second Business'));

        $this->actingAs($firstUser)
            ->post(route('businesses.switch', $secondBusiness))
            ->assertForbidden();

        $this->assertSame($firstBusiness->id, $firstUser->fresh()->current_business_id);
    }

    public function test_permissions_are_checked_inside_the_current_business(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $business = app(BusinessProvisioner::class)->create($owner, $this->businessData('Protected Business'));
        $business->update(['onboarding_completed_at' => now()]);
        $role = Role::create([
            'business_id' => $business->id,
            'name' => 'Restricted',
            'code' => 'restricted',
        ]);
        $business->users()->attach($viewer->id, [
            'role_id' => $role->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $viewer->update(['current_business_id' => $business->id]);

        $this->actingAs($viewer)->get(route('dashboard'))->assertForbidden();

        $viewPermission = Permission::where('code', 'view_dashboard')->firstOrFail();
        $role->permissions()->attach($viewPermission);
        $this->actingAs($viewer)->get(route('dashboard'))->assertOk();
    }

    public function test_users_without_a_business_are_sent_to_onboarding(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('onboarding.show'));
    }

    private function businessData(string $name): array
    {
        return [
            'name' => $name,
            'business_type' => 'service',
            'category' => 'Consulting',
            'country' => 'NG',
            'currency' => 'NGN',
            'phone' => fake()->unique()->e164PhoneNumber(),
        ];
    }
}
