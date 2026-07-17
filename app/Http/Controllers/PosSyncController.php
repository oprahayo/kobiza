<?php

namespace App\Http\Controllers;

use App\Services\SalesService;
use App\Support\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PosSyncController extends Controller
{
    public function __invoke(Request $request, CurrentBusiness $currentBusiness, SalesService $sales): JsonResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'client_reference' => ['required', 'string', 'max:80'],
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')],
            'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())->where('status', 'active')],
            'shipping_total' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'customer_note' => ['nullable', 'string', 'max:2000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $business->getKey())->where('status', 'active')->whereNull('deleted_at')],
            'items.*.product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $business->getKey())->where('status', 'active')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999.999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'items.*.discount' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'items.*.tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
        ]);

        $existing = $business->orders()->where('client_reference', $validated['client_reference'])->first();
        if ($existing) {
            return response()->json($this->payload($existing, true));
        }

        $order = $sales->createManualOrder($business, $request->user(), [
            ...$validated,
            'channel' => 'pos',
        ]);

        return response()->json($this->payload($order, false), 201);
    }

    private function payload($order, bool $duplicate): array
    {
        return [
            'synced' => true,
            'duplicate' => $duplicate,
            'order' => [
                'id' => $order->getKey(),
                'order_number' => $order->order_number,
                'url' => route('orders.show', $order),
            ],
        ];
    }
}
