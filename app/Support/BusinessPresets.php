<?php

namespace App\Support;

class BusinessPresets
{
    public static function all(): array
    {
        $presets = [
            'retail' => self::preset('Retail', ['General', 'New arrivals', 'Best sellers'], ['piece', 'pack', 'box']),
            'restaurant' => self::preset('Restaurant', ['Starters', 'Main meals', 'Drinks', 'Desserts'], ['plate', 'portion', 'bottle'], 'restaurant', true),
            'bar' => self::preset('Bar', ['Beer', 'Wine', 'Spirits', 'Cocktails', 'Small chops'], ['bottle', 'glass', 'shot'], 'bar_lounge', true),
            'lounge' => self::preset('Lounge', ['Food', 'Cocktails', 'Bottle service', 'Shisha'], ['plate', 'bottle', 'glass'], 'bar_lounge', true),
            'club' => self::preset('Club', ['Bottle service', 'Cocktails', 'VIP packages', 'Shisha'], ['bottle', 'glass', 'package'], 'club', true),
            'cafe' => self::preset('Café', ['Coffee', 'Tea', 'Pastries', 'Breakfast', 'Cold drinks'], ['cup', 'piece', 'plate'], 'cafe', true),
            'grocery' => self::preset('Grocery', ['Groceries', 'Fresh food', 'Beverages', 'Household'], ['piece', 'pack', 'kg']),
            'fashion' => self::preset('Fashion', ['Clothing', 'Shoes', 'Bags', 'Accessories'], ['piece', 'pair', 'set']),
            'electronics' => self::preset('Electronics', ['Phones', 'Computers', 'Accessories', 'Appliances'], ['piece', 'pack', 'set']),
            'beauty' => self::preset('Beauty and Wellness', ['Skin care', 'Hair care', 'Treatments', 'Wellness'], ['piece', 'session', 'bottle']),
            'professional_services' => self::preset('Professional Services', ['Consultation', 'Projects', 'Retainers', 'Training'], ['service', 'hour', 'project'], 'services'),
            'education' => self::preset('Education', ['Courses', 'Classes', 'Materials', 'Subscriptions'], ['course', 'session', 'term'], 'services'),
            'other' => self::preset('Other', ['General'], ['piece', 'service', 'unit']),
        ];
        $subcategories = [
            'retail' => ['General' => ['Everyday items', 'Special offers']],
            'restaurant' => ['Starters' => ['Soups', 'Small plates'], 'Main meals' => ['Rice meals', 'Grills', 'Local dishes'], 'Drinks' => ['Soft drinks', 'Juices', 'Water'], 'Desserts' => ['Cakes', 'Ice cream']],
            'bar' => ['Beer' => ['Lager', 'Stout'], 'Spirits' => ['Whisky', 'Gin', 'Vodka'], 'Cocktails' => ['Classic cocktails', 'Signature cocktails']],
            'lounge' => ['Food' => ['Main meals', 'Small chops'], 'Cocktails' => ['Classic cocktails', 'Mocktails'], 'Bottle service' => ['Standard', 'Premium']],
            'club' => ['Bottle service' => ['Standard', 'Premium'], 'VIP packages' => ['Tables', 'Celebrations']],
            'cafe' => ['Coffee' => ['Hot coffee', 'Iced coffee'], 'Pastries' => ['Cakes', 'Breads'], 'Breakfast' => ['Light breakfast', 'Full breakfast']],
            'grocery' => ['Groceries' => ['Grains', 'Canned food'], 'Fresh food' => ['Fruit', 'Vegetables'], 'Beverages' => ['Water', 'Soft drinks']],
            'fashion' => ['Clothing' => ['Men', 'Women', 'Children'], 'Shoes' => ['Casual', 'Formal'], 'Accessories' => ['Jewellery', 'Belts']],
            'electronics' => ['Phones' => ['Smartphones', 'Feature phones'], 'Computers' => ['Laptops', 'Desktops'], 'Accessories' => ['Chargers', 'Cables']],
            'beauty' => ['Skin care' => ['Face care', 'Body care'], 'Hair care' => ['Products', 'Services'], 'Treatments' => ['Facials', 'Massage']],
            'professional_services' => ['Consultation' => ['Remote', 'On-site'], 'Projects' => ['Fixed price', 'Milestone']],
            'education' => ['Courses' => ['Online', 'In person'], 'Materials' => ['Books', 'Downloads']],
        ];
        foreach ($presets as $key => &$preset) {
            $preset['subcategories'] = $subcategories[$key] ?? [];
        }
        unset($preset);

        return $presets;
    }

    public static function get(string $key): array
    {
        return self::all()[$key] ?? self::all()['other'];
    }

    private static function preset(string $label, array $categories, array $units, string $theme = 'essential', bool $hospitality = false): array
    {
        return compact('label', 'categories', 'units', 'theme', 'hospitality') + [
            'store_sections' => ['search', 'categories', 'catalogue', 'store_info'],
            'defaults' => ['currency' => 'NGN', 'tax_rate' => 0, 'track_inventory' => ! in_array($theme, ['services'], true)],
        ];
    }
}
