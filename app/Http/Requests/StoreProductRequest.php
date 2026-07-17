<?php

namespace App\Http\Requests;

use App\Support\CurrentBusiness;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $businessId = app(CurrentBusiness::class)->id();

        return [
            'type' => ['required', Rule::in(['physical', 'service'])],
            'inventory_type' => ['required', Rule::in(['resale_product', 'ingredient', 'raw_material', 'packaging', 'consumable', 'equipment', 'non_stock_expense'])],
            'storage_area' => ['nullable', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:160'],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('business_id', $businessId)],
            'preparation_station_id' => ['nullable', Rule::exists('preparation_stations', 'id')->where('business_id', $businessId)],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'initial_stock' => ['nullable', 'numeric', 'min:0', 'max:99999999999.999'],
            'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $businessId)],
            'store_visible' => ['required', 'boolean'],
            'status' => ['required', Rule::in(['active', 'draft'])],
            'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'short_description' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:10000'],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999.99'],
            'compare_at_price' => ['nullable', 'numeric', 'gte:selling_price', 'max:99999999999.99'],
            'sku' => ['nullable', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:120'],
            'barcode_type' => ['nullable', Rule::in(['code128', 'ean13', 'ean8', 'upca', 'upce', 'qrcode', 'data_matrix'])],
            'unit' => ['required', 'string', 'max:30'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:9999999.999'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'low_stock_threshold' => ['required', 'numeric', 'min:0', 'max:99999999999.999'],
            'track_inventory' => ['required', 'boolean'],
            'allow_out_of_stock' => ['required', 'boolean'],
            'has_variations' => ['required', 'boolean'],
            'variants' => ['exclude_unless:has_variations,true', 'required', 'array', 'min:1', 'max:100'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['nullable', 'string', 'max:160'],
            'variants.*.selling_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999.99'],
            'variants.*.cost_price' => ['nullable', 'numeric', 'min:0', 'max:99999999999.99'],
            'variants.*.sku' => ['nullable', 'string', 'max:100'],
            'variants.*.barcode' => ['nullable', 'string', 'max:120'],
            'variants.*.barcode_type' => ['nullable', Rule::in(['code128', 'ean13', 'ean8', 'upca', 'upce', 'qrcode', 'data_matrix'])],
            'variants.*.weight' => ['nullable', 'numeric', 'min:0', 'max:9999999.999'],
            'variants.*.stock' => ['nullable', 'numeric', 'min:0', 'max:99999999999.999'],
            'variants.*.option_values' => ['nullable', 'array', 'max:4'],
            'variants.*.option_values.*.option' => ['required_with:variants.*.option_values.*.value', 'string', 'max:80'],
            'variants.*.option_values.*.value' => ['required_with:variants.*.option_values.*.option', 'string', 'max:120'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('inventory_type')) {
            $this->merge(['inventory_type' => 'resale_product']);
        }
        foreach (['sku', 'barcode'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => strtoupper(trim($this->input($field))) ?: null]);
            }
        }
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $barcode = $this->string('barcode')->toString();
            $type = $this->input('barcode_type', 'code128');
            $requiredDigits = ['ean13' => 13, 'ean8' => 8, 'upca' => 12, 'upce' => 8][$type] ?? null;
            if ($barcode && $requiredDigits && (! ctype_digit($barcode) || strlen($barcode) !== $requiredDigits)) {
                $validator->errors()->add('barcode', strtoupper($type).' barcodes must contain exactly '.$requiredDigits.' digits.');
            }

            foreach ($this->input('variants', []) as $index => $variant) {
                $variantBarcode = trim((string) ($variant['barcode'] ?? ''));
                $variantType = $variant['barcode_type'] ?? 'code128';
                $digits = ['ean13' => 13, 'ean8' => 8, 'upca' => 12, 'upce' => 8][$variantType] ?? null;
                if ($variantBarcode && $digits && (! ctype_digit($variantBarcode) || strlen($variantBarcode) !== $digits)) {
                    $validator->errors()->add("variants.{$index}.barcode", strtoupper($variantType).' barcodes must contain exactly '.$digits.' digits.');
                }
            }
        }];
    }
}
