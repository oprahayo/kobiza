<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Location;
use App\Support\BusinessPresets;
use Illuminate\Support\Str;

class BusinessPresetService
{
    public function apply(Business $business, string $presetKey): void
    {
        $preset = BusinessPresets::get($presetKey);
        foreach ($preset['categories'] as $position => $name) {
            $base = Str::slug($name) ?: 'category';
            $slug = $base;
            $suffix = 2;
            while ($business->categories()->where('slug', $slug)->where('name', '!=', $name)->exists()) {
                $slug = "{$base}-{$suffix}";
                $suffix++;
            }
            $business->categories()->firstOrCreate(['name' => $name], ['slug' => $slug, 'position' => $position + 1, 'is_active' => true]);
        }
        foreach ($preset['subcategories'] ?? [] as $parentName => $children) {
            $parent = $business->categories()->where('name', $parentName)->first();
            if (! $parent) {
                continue;
            }
            foreach ($children as $childName) {
                $base = Str::slug($childName) ?: 'category';
                $slug = $base;
                $suffix = 2;
                while ($business->categories()->where('slug', $slug)->exists()) {
                    $slug = "{$base}-{$suffix}";
                    $suffix++;
                }
                $business->categories()->firstOrCreate(['name' => $childName, 'parent_id' => $parent->getKey()], ['slug' => $slug, 'position' => (int) $business->categories()->max('position') + 1, 'is_active' => true]);
            }
        }
        $business->hospitalityProfile()->updateOrCreate([], [
            'enabled' => $preset['hospitality'],
            'template' => $preset['theme'],
            'allow_pay_later' => $preset['hospitality'],
            'auto_assign_staff' => true,
            'order_sound_default' => true,
            'settings' => ['preset' => $presetKey, 'units' => $preset['units']],
        ]);
        $business->storeSetting()->updateOrCreate([], [
            'name' => $business->name,
            'status' => 'published',
            'theme' => $preset['theme'],
            'brand_color' => $business->brand_color ?: '#FE6207',
            'whatsapp' => $business->whatsapp,
            'online_only' => false,
            'delivery_enabled' => false,
            'pickup_enabled' => ! $preset['hospitality'],
            'paystack_enabled' => true,
            'bank_transfer_enabled' => true,
            'pay_at_pickup_enabled' => false,
            'cash_on_delivery_enabled' => false,
            'reservation_minutes' => $preset['hospitality'] ? 240 : 30,
            'homepage_sections' => $preset['store_sections'],
        ]);
    }

    public function applyLocationDefaults(Business $business, Location $location): void
    {
        if (! $business->hospitalityProfile?->enabled) {
            return;
        }
        $area = $business->venueAreas()->firstOrCreate(
            ['location_id' => $location->getKey(), 'name' => 'Main Area'],
            ['position' => 1, 'status' => 'active'],
        );
        foreach (['kitchen' => 'Kitchen', 'bar' => 'Bar', 'grill' => 'Grill', 'dessert' => 'Dessert', 'shisha' => 'Shisha', 'general' => 'General'] as $type => $name) {
            $business->preparationStations()->firstOrCreate(['name' => $name], ['location_id' => $location->getKey(), 'type' => $type, 'status' => 'active']);
        }
        $stations = $business->preparationStations()->get()->keyBy('type');
        foreach ($business->categories as $category) {
            if ($category->parent?->preparation_station_id) {
                $category->update(['preparation_station_id' => $category->parent->preparation_station_id]);

                continue;
            }
            $name = Str::lower($category->name);
            $type = str_contains($name, 'dessert') || str_contains($name, 'pastr') ? 'dessert'
                : (str_contains($name, 'drink') || str_contains($name, 'beer') || str_contains($name, 'wine') || str_contains($name, 'cocktail') || str_contains($name, 'spirit') ? 'bar'
                : (str_contains($name, 'shisha') ? 'shisha' : 'kitchen'));
            $category->update(['preparation_station_id' => $stations->get($type)?->getKey() ?: $stations->get('general')?->getKey()]);
        }
        if (! $area->servicePoints()->exists()) {
            $point = $area->servicePoints()->create(['business_id' => $business->getKey(), 'location_id' => $location->getKey(), 'code' => 'T01', 'name' => 'Table 01', 'type' => 'table', 'capacity' => 4, 'status' => 'available']);
            $point->qrCode()->create(['business_id' => $business->getKey(), 'public_token' => Str::random(40), 'status' => 'active']);
        }
    }
}
