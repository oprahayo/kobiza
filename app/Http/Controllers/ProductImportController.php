<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\ProductService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    public function index(CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Products/Import', [
            'locations' => $business->locations()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['name', 'type', 'category', 'selling_price', 'cost_price', 'sku', 'barcode', 'stock', 'publish_to_store']);
            fputcsv($stream, ['Example cotton shirt', 'physical', 'Fashion', '15000', '8000', 'SHIRT-001', '', '10', 'yes']);
            fclose($stream);
        }, 'kobiza-product-import.csv', ['Content-Type' => 'text/csv']);
    }

    public function store(Request $request, CurrentBusiness $currentBusiness, ProductService $products): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'location_id' => ['required', 'exists:locations,id'],
        ]);
        $location = $business->locations()->findOrFail($validated['location_id']);
        $handle = fopen($validated['file']->getRealPath(), 'r');
        $header = array_map(fn ($value) => Str::snake(trim((string) $value)), fgetcsv($handle) ?: []);
        $required = ['name', 'selling_price'];

        if (array_diff($required, $header)) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'The CSV must include name and selling_price columns.']);
        }

        $created = 0;
        $errors = [];
        $rowNumber = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $rowNumber++;

            if (count($row) !== count($header) || collect($row)->every(fn ($value) => blank($value))) {
                continue;
            }

            $data = array_combine($header, $row);

            try {
                if (blank($data['name'] ?? null) || ! is_numeric($data['selling_price'] ?? null)) {
                    throw ValidationException::withMessages(['row' => 'Name and a numeric selling price are required.']);
                }

                $categoryId = null;

                if (filled($data['category'] ?? null)) {
                    $category = Category::firstOrCreate(
                        ['business_id' => $business->getKey(), 'name' => trim($data['category'])],
                        [
                            'slug' => Str::slug($data['category']).'-'.Str::lower(Str::random(4)),
                            'position' => (int) $business->categories()->max('position') + 1,
                            'is_active' => true,
                        ],
                    );
                    $categoryId = $category->getKey();
                }

                $products->create($business, $request->user(), [
                    'type' => in_array($data['type'] ?? null, ['physical', 'service'], true) ? $data['type'] : 'physical',
                    'name' => trim($data['name']),
                    'category_id' => $categoryId,
                    'selling_price' => (float) $data['selling_price'],
                    'cost_price' => is_numeric($data['cost_price'] ?? null) ? (float) $data['cost_price'] : null,
                    'compare_at_price' => null,
                    'sku' => filled($data['sku'] ?? null) ? strtoupper(trim($data['sku'])) : null,
                    'barcode' => filled($data['barcode'] ?? null) ? trim($data['barcode']) : null,
                    'unit' => 'piece',
                    'weight' => null,
                    'tax_rate' => null,
                    'low_stock_threshold' => 5,
                    'track_inventory' => ($data['type'] ?? 'physical') !== 'service',
                    'allow_out_of_stock' => false,
                    'store_visible' => in_array(strtolower($data['publish_to_store'] ?? ''), ['yes', 'true', '1'], true),
                    'has_variations' => false,
                    'status' => 'active',
                    'initial_stock' => is_numeric($data['stock'] ?? null) ? (float) $data['stock'] : 0,
                    'location_id' => $location->getKey(),
                    'images' => [],
                    'variants' => [],
                ]);
                $created++;
            } catch (ValidationException $exception) {
                $errors[] = "Row {$rowNumber}: ".collect($exception->errors())->flatten()->first();
            }
        }

        fclose($handle);

        if ($created === 0 && $errors) {
            throw ValidationException::withMessages(['file' => implode(' ', array_slice($errors, 0, 3))]);
        }

        $message = "{$created} product".($created === 1 ? '' : 's').' imported.';

        if ($errors) {
            $message .= ' '.count($errors).' row(s) were skipped: '.implode(' ', array_slice($errors, 0, 2));
        }

        return redirect()->route('products.index')->with('success', $message);
    }
}
