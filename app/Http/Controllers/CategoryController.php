<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\AuditLogger;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Categories/Index', [
            'categories' => $business->categories()
                ->with('parent:id,name')
                ->withCount('products')
                ->orderBy('position')
                ->orderBy('name')
                ->get(),
            'stations' => $business->preparationStations()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'parent_id' => ['nullable', Rule::exists('categories', 'id')->where('business_id', $business->getKey())],
            'preparation_station_id' => ['nullable', Rule::exists('preparation_stations', 'id')->where('business_id', $business->getKey())],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ]);
        $category = $business->categories()->create([
            ...$validated,
            'slug' => $this->uniqueSlug($business->getKey(), $validated['name']),
            'position' => (int) $business->categories()->max('position') + 1,
        ]);
        $auditLogger->log('category.created', $business, $request->user(), $category, newValues: $validated);

        return back()->with('success', 'Category created.');
    }

    public function update(Request $request, string $category, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->categories()->findOrFail($category);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'parent_id' => [
                'nullable',
                Rule::exists('categories', 'id')->where('business_id', $business->getKey()),
                Rule::notIn([$item->getKey()]),
            ],
            'preparation_station_id' => ['nullable', Rule::exists('preparation_stations', 'id')->where('business_id', $business->getKey())],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ]);
        $old = $item->only(array_keys($validated));
        $item->update($validated);
        $auditLogger->log('category.updated', $business, $request->user(), $item, $old, $validated);

        return back()->with('success', 'Category updated.');
    }

    public function reorder(Request $request, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'category_ids' => ['required', 'array'],
            'category_ids.*' => ['integer', Rule::exists('categories', 'id')->where('business_id', $business->getKey())],
        ]);

        DB::transaction(function () use ($business, $validated) {
            foreach ($validated['category_ids'] as $position => $id) {
                $business->categories()->whereKey($id)->update(['position' => $position]);
            }
        });
        $auditLogger->log('categories.reordered', $business, $request->user(), Category::class, newValues: ['category_ids' => $validated['category_ids']]);

        return back()->with('success', 'Category order saved.');
    }

    private function uniqueSlug(int $businessId, string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $suffix = 2;

        while (Category::where('business_id', $businessId)->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
