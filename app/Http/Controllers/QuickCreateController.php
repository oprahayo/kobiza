<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\AuditLogger;
use App\Services\ProductService;
use App\Support\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class QuickCreateController extends Controller
{
    public function customer(Request $request, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): JsonResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);
        $customer = $business->customers()->create([...$validated, 'type' => 'individual', 'currency' => $business->currency, 'status' => 'active', 'created_by' => $request->user()->getKey()]);
        $auditLogger->log('customer.quick_created', $business, $request->user(), $customer);

        return response()->json(['customer' => $customer->only(['id', 'name', 'phone', 'email'])], 201);
    }

    public function category(Request $request, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): JsonResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('categories')->where('business_id', $business->getKey())]]);
        $category = Category::create(['business_id' => $business->getKey(), 'name' => $validated['name'], 'slug' => $this->categorySlug($business->getKey(), $validated['name']), 'is_active' => true, 'position' => $business->categories()->max('position') + 1]);
        $auditLogger->log('category.quick_created', $business, $request->user(), $category);

        return response()->json(['category' => $category->only(['id', 'name'])], 201);
    }

    public function product(Request $request, CurrentBusiness $currentBusiness, ProductService $products): JsonResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'type' => ['required', Rule::in(['physical', 'service'])],
        ]);
        $product = $products->create($business, $request->user(), [
            ...$validated,
            'category_id' => null,
            'initial_stock' => 0,
            'location_id' => $business->locations()->where('status', 'active')->orderByDesc('is_default_pos')->value('id'),
            'store_visible' => false,
            'status' => 'active',
            'unit' => $validated['type'] === 'service' ? 'service' : 'piece',
            'low_stock_threshold' => 5,
            'track_inventory' => $validated['type'] === 'physical',
            'allow_out_of_stock' => false,
            'has_variations' => false,
            'variants' => [],
        ]);

        return response()->json(['product' => $product->only(['id', 'name', 'sku', 'selling_price', 'tax_rate', 'has_variations'])], 201);
    }

    private function categorySlug(int $businessId, string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $suffix = 2;
        while (Category::where('business_id', $businessId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
