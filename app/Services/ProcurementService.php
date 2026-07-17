<?php

namespace App\Services;

use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\MerchantNotification;
use App\Models\Product;
use App\Models\ProductCostHistory;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockReceipt;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\SupplierReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProcurementService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly InventoryService $inventory,
        private readonly SupplierLedgerService $ledger,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function createPurchaseOrder(Business $business, User $user, array $data): PurchaseOrder
    {
        if ($existing = PurchaseOrder::where('business_id', $business->getKey())->where('idempotency_key', $data['idempotency_key'])->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($business, $user, $data) {
            $supplier = $business->suppliers()->where('status', 'active')->findOrFail($data['supplier_id']);
            $location = $business->locations()->where('status', 'active')->findOrFail($data['location_id']);
            $lines = collect($data['items'])->map(function (array $line) use ($business) {
                $product = $business->products()->findOrFail($line['product_id']);
                $variant = filled($line['product_variant_id'] ?? null) ? $product->variants()->findOrFail($line['product_variant_id']) : null;
                if ($product->has_variations && ! $variant) {
                    throw ValidationException::withMessages(['items' => "Choose a variation for {$product->name}."]);
                }
                $quantity = (float) $line['quantity'];
                $cost = (float) $line['unit_cost'];
                $taxRate = (float) ($line['tax_rate'] ?? 0);
                if ($quantity <= 0 || $cost < 0) {
                    throw ValidationException::withMessages(['items' => 'Each item needs a valid quantity and cost.']);
                }
                $subtotal = round($quantity * $cost, 2);

                return compact('product', 'variant', 'quantity', 'cost', 'taxRate', 'subtotal');
            });
            $subtotal = round((float) $lines->sum('subtotal'), 2);
            $taxTotal = round((float) $lines->sum(fn ($line) => $line['subtotal'] * $line['taxRate'] / 100), 2);
            $total = $subtotal + $taxTotal;
            $approvalRequired = $this->approvalRequired($business, $user, (int) $location->getKey(), $total, $lines);
            $order = PurchaseOrder::create([
                'business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(), 'location_id' => $location->getKey(),
                'public_token' => Str::random(40), 'purchase_order_number' => $this->numbers->next($business, 'purchase_order', 'PO'),
                'idempotency_key' => $data['idempotency_key'], 'currency' => $business->currency, 'order_date' => today(),
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null, 'subtotal' => $subtotal,
                'tax_total' => $taxTotal, 'total' => $total, 'status' => $approvalRequired ? 'pending_approval' : 'approved',
                'approval_status' => $approvalRequired ? 'pending' : 'not_required', 'notes' => $data['notes'] ?? null,
                'created_by' => $user->getKey(),
            ]);
            foreach ($lines as $line) {
                $order->items()->create([
                    'business_id' => $business->getKey(), 'product_id' => $line['product']->getKey(),
                    'product_variant_id' => $line['variant']?->getKey(), 'item_name' => $line['product']->name.($line['variant'] ? ' · '.$line['variant']->name : ''),
                    'inventory_type' => $line['product']->inventory_type, 'ordered_quantity' => $line['quantity'], 'unit_cost' => $line['cost'],
                    'tax_rate' => $line['taxRate'], 'line_total' => round($line['subtotal'] * (1 + $line['taxRate'] / 100), 2),
                ]);
            }
            $this->activity($business, $supplier, 'purchase_order_created', $order, "{$order->purchase_order_number} created", $user, ['approval_status' => $order->approval_status]);
            $this->auditLogger->log('purchase_order.created', $business, $user, $order, newValues: ['supplier_id' => $supplier->getKey(), 'total' => $total, 'approval_status' => $order->approval_status]);
            if ($approvalRequired) {
                MerchantNotification::create(['business_id' => $business->getKey(), 'type' => 'purchase_approval', 'priority' => 'high', 'title' => 'Purchase order needs approval', 'message' => "{$order->purchase_order_number} is waiting for approval.", 'action_url' => route('procurement.purchase-orders.show', $order->public_token), 'data' => ['purchase_order_id' => $order->getKey()]]);
            }

            return $order;
        });
    }

    public function approve(Business $business, PurchaseOrder $order, User $user): PurchaseOrder
    {
        $this->assertOrder($business, $order);
        if ($order->approval_status === 'approved') {
            return $order;
        }
        if ($order->approval_status !== 'pending') {
            throw ValidationException::withMessages(['approval' => 'This purchase order is not waiting for approval.']);
        }
        $order->update(['status' => 'approved', 'approval_status' => 'approved', 'approved_by' => $user->getKey(), 'approved_at' => now(), 'rejected_by' => null, 'rejected_at' => null, 'rejection_reason' => null]);
        $this->activity($business, $order->supplier, 'purchase_order_approved', $order, "{$order->purchase_order_number} approved", $user);
        $this->auditLogger->log('purchase_order.approved', $business, $user, $order, newValues: ['approved_at' => $order->approved_at]);

        return $order;
    }

    public function reject(Business $business, PurchaseOrder $order, User $user, string $reason): PurchaseOrder
    {
        $this->assertOrder($business, $order);
        if ($order->approval_status !== 'pending') {
            throw ValidationException::withMessages(['approval' => 'This purchase order is not waiting for approval.']);
        }
        $order->update(['status' => 'rejected', 'approval_status' => 'rejected', 'rejected_by' => $user->getKey(), 'rejected_at' => now(), 'rejection_reason' => $reason]);
        $this->activity($business, $order->supplier, 'purchase_order_rejected', $order, "{$order->purchase_order_number} rejected", $user, ['reason' => $reason]);
        $this->auditLogger->log('purchase_order.rejected', $business, $user, $order, newValues: ['reason' => $reason]);

        return $order;
    }

    public function cancel(Business $business, PurchaseOrder $order, User $user, string $reason): PurchaseOrder
    {
        $this->assertOrder($business, $order);
        if (in_array($order->status, ['received', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => 'This purchase order can no longer be cancelled.']);
        }
        $order->update(['status' => 'cancelled', 'cancellation_reason' => $reason, 'cancelled_by' => $user->getKey(), 'cancelled_at' => now()]);
        $this->activity($business, $order->supplier, 'purchase_order_cancelled', $order, "{$order->purchase_order_number} cancelled", $user, ['reason' => $reason]);
        $this->auditLogger->log('purchase_order.cancelled', $business, $user, $order, newValues: ['reason' => $reason]);

        return $order;
    }

    public function receive(Business $business, User $user, array $data, ?PurchaseOrder $order = null): StockReceipt
    {
        if ($existing = StockReceipt::where('business_id', $business->getKey())->where('idempotency_key', $data['idempotency_key'])->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($business, $user, $data, $order) {
            if ($order) {
                $order = PurchaseOrder::where('business_id', $business->getKey())->lockForUpdate()->findOrFail($order->getKey());
                if (! in_array($order->status, ['approved', 'partially_received'], true)) {
                    throw ValidationException::withMessages(['purchase_order' => 'Only approved, open purchase orders can receive stock.']);
                }
            }
            $supplierId = $order?->supplier_id ?? $data['supplier_id'];
            $locationId = $data['location_id'] ?? $order?->location_id;
            $supplier = $business->suppliers()->findOrFail($supplierId);
            $location = $business->locations()->where('status', 'active')->findOrFail($locationId);
            $receipt = StockReceipt::create([
                'business_id' => $business->getKey(), 'purchase_order_id' => $order?->getKey(), 'supplier_id' => $supplier->getKey(),
                'location_id' => $location->getKey(), 'public_token' => Str::random(40), 'receipt_number' => $this->numbers->next($business, 'stock_receipt', 'GRN'),
                'idempotency_key' => $data['idempotency_key'], 'status' => 'completed', 'excess_confirmed' => (bool) ($data['excess_confirmed'] ?? false),
                'notes' => $data['notes'] ?? null, 'received_by' => $user->getKey(), 'received_at' => now(),
            ]);

            $receiptTotal = 0.0;
            foreach ($data['items'] as $line) {
                $poItem = null;
                if ($order) {
                    $poItem = PurchaseOrderItem::where('business_id', $business->getKey())->where('purchase_order_id', $order->getKey())->lockForUpdate()->findOrFail($line['purchase_order_item_id']);
                }
                $product = $business->products()->findOrFail($line['product_id'] ?? $poItem?->product_id);
                $variantId = $line['product_variant_id'] ?? $poItem?->product_variant_id;
                $variant = $variantId ? $product->variants()->findOrFail($variantId) : null;
                $receivedNow = (float) $line['received_now'];
                $damaged = (float) ($line['damaged_quantity'] ?? 0);
                $rejected = (float) ($line['rejected_quantity'] ?? 0);
                $accepted = round($receivedNow - $damaged - $rejected, 3);
                if ($receivedNow <= 0 || $damaged < 0 || $rejected < 0 || $accepted < 0) {
                    throw ValidationException::withMessages(['items' => 'Received, damaged and rejected quantities are inconsistent.']);
                }
                $ordered = (float) ($poItem?->ordered_quantity ?? $receivedNow);
                $previous = (float) ($poItem?->received_quantity ?? 0);
                if ($order && $previous + $accepted > $ordered && ! $receipt->excess_confirmed) {
                    throw ValidationException::withMessages(['excess_confirmed' => "Confirm the excess quantity received for {$product->name}."]);
                }
                $stockProduct = filled($line['substitute_product_id'] ?? null) ? $business->products()->findOrFail($line['substitute_product_id']) : $product;
                $stockVariant = null;
                if (filled($line['substitute_product_id'] ?? null) && filled($line['substitute_variant_id'] ?? null)) {
                    $stockVariant = $stockProduct->variants()->findOrFail($line['substitute_variant_id']);
                } elseif ($stockProduct->is($product)) {
                    $stockVariant = $variant;
                }
                $unitCost = (float) ($line['unit_cost'] ?? $poItem?->unit_cost ?? 0);
                $remaining = max(0, round($ordered - ($previous + $accepted), 3));
                $receiptItem = $receipt->items()->create([
                    'business_id' => $business->getKey(), 'purchase_order_item_id' => $poItem?->getKey(), 'product_id' => $product->getKey(),
                    'product_variant_id' => $variant?->getKey(), 'substitute_product_id' => $stockProduct->is($product) ? null : $stockProduct->getKey(),
                    'substitute_variant_id' => $stockProduct->is($product) ? null : $stockVariant?->getKey(), 'ordered_quantity' => $ordered,
                    'previously_received' => $previous, 'received_now' => $receivedNow, 'damaged_quantity' => $damaged,
                    'rejected_quantity' => $rejected, 'accepted_quantity' => $accepted, 'remaining_quantity' => $remaining,
                    'unit_cost' => $unitCost, 'line_total' => round($accepted * $unitCost, 2),
                ]);
                if ($accepted > 0) {
                    $quantityBefore = (float) InventoryBalance::where('business_id', $business->getKey())->where('location_id', $location->getKey())->where('product_id', $stockProduct->getKey())->when($stockVariant, fn ($q) => $q->where('product_variant_id', $stockVariant->getKey()), fn ($q) => $q->whereNull('product_variant_id'))->value('quantity');
                    $this->updateCost($business, $supplier, $stockProduct, $stockVariant, $unitCost, $accepted, $quantityBefore, $receiptItem, $user);
                    $this->inventory->adjust($business, $stockProduct, $location, $stockVariant, 'add', $accepted, 'purchase_receipt', "Stock received on {$receipt->receipt_number}", $user, $receipt);
                }
                if ($poItem) {
                    $poItem->update(['received_quantity' => $previous + $accepted, 'damaged_quantity' => (float) $poItem->damaged_quantity + $damaged, 'rejected_quantity' => (float) $poItem->rejected_quantity + $rejected]);
                }
                $receiptTotal += $accepted * $unitCost;
            }

            if ($order) {
                $complete = $order->items()->get()->every(fn ($item) => (float) $item->received_quantity >= (float) $item->ordered_quantity);
                $order->update(['status' => $complete ? 'received' : 'partially_received']);
            }
            $this->activity($business, $supplier, 'stock_received', $receipt, "{$receipt->receipt_number} received at {$location->name}", $user, ['total' => round($receiptTotal, 2)]);
            $this->auditLogger->log('procurement.stock_received', $business, $user, $receipt, newValues: ['purchase_order_id' => $order?->getKey(), 'supplier_id' => $supplier->getKey(), 'total' => round($receiptTotal, 2)]);

            if ($data['create_bill'] ?? false) {
                $this->ledger->createBill($business, $supplier, $user, ['amount' => $receiptTotal, 'due_date' => $data['due_date'] ?? null, 'purchase_order_id' => $order?->getKey(), 'stock_receipt_id' => $receipt->getKey(), 'status' => 'draft', 'idempotency_key' => 'receipt-bill-'.$receipt->public_token]);
            }

            return $receipt;
        });
    }

    public function quickRestock(Business $business, User $user, array $data): StockReceipt
    {
        $receipt = $this->receive($business, $user, ['supplier_id' => $data['supplier_id'], 'location_id' => $data['location_id'], 'idempotency_key' => $data['idempotency_key'], 'create_bill' => (bool) ($data['create_bill'] ?? false), 'due_date' => $data['due_date'] ?? null, 'items' => [[
            'product_id' => $data['product_id'], 'product_variant_id' => $data['product_variant_id'] ?? null,
            'received_now' => $data['quantity'], 'damaged_quantity' => 0, 'rejected_quantity' => 0, 'unit_cost' => $data['unit_cost'],
        ]]], null);
        if (! ($data['create_bill'] ?? false) && ! $receipt->wasRecentlyCreated) {
            return $receipt;
        }
        if (! ($data['create_bill'] ?? false) && ! $receipt->supplier->transactions()->where('reference_type', $receipt->getMorphClass())->where('reference_id', $receipt->getKey())->exists()) {
            $amount = (float) $receipt->items()->sum('line_total');
            $this->ledger->recordPurchase($business, $receipt->supplier, $user, $amount, $receipt, "Quick restock {$receipt->receipt_number}");
        }

        return $receipt;
    }

    public function returnToSupplier(Business $business, User $user, array $data): SupplierReturn
    {
        if ($existing = SupplierReturn::where('business_id', $business->getKey())->where('idempotency_key', $data['idempotency_key'])->first()) {
            return $existing;
        }

        return DB::transaction(function () use ($business, $user, $data) {
            $supplier = $business->suppliers()->findOrFail($data['supplier_id']);
            $location = $business->locations()->findOrFail($data['location_id']);
            $return = SupplierReturn::create(['business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(), 'purchase_order_id' => $data['purchase_order_id'] ?? null, 'stock_receipt_id' => $data['stock_receipt_id'] ?? null, 'location_id' => $location->getKey(), 'public_token' => Str::random(40), 'return_number' => $this->numbers->next($business, 'supplier_return', 'SRET'), 'idempotency_key' => $data['idempotency_key'], 'reason' => $data['reason'], 'resolution' => $data['resolution'], 'notes' => $data['notes'] ?? null, 'created_by' => $user->getKey(), 'returned_at' => now()]);
            $total = 0.0;
            foreach ($data['items'] as $line) {
                $product = $business->products()->findOrFail($line['product_id']);
                $variant = filled($line['product_variant_id'] ?? null) ? $product->variants()->findOrFail($line['product_variant_id']) : null;
                $quantity = (float) $line['quantity'];
                $cost = (float) $line['unit_cost'];
                $lineTotal = round($quantity * $cost, 2);
                $return->items()->create(['business_id' => $business->getKey(), 'product_id' => $product->getKey(), 'product_variant_id' => $variant?->getKey(), 'quantity' => $quantity, 'unit_cost' => $cost, 'line_total' => $lineTotal]);
                $this->inventory->adjust($business, $product, $location, $variant, 'deduct', $quantity, 'supplier_return', "Returned on {$return->return_number}: ".str_replace('_', ' ', $data['reason']), $user, $return);
                $total += $lineTotal;
            }
            $return->update(['total' => round($total, 2)]);
            $this->ledger->credit($business, $supplier, $user, $total, $return, "Supplier return {$return->return_number}", $data['resolution'] === 'supplier_credit');
            $this->activity($business, $supplier, 'supplier_return', $return, "{$return->return_number} returned", $user, ['total' => round($total, 2), 'reason' => $data['reason']]);
            $this->auditLogger->log('supplier.return_completed', $business, $user, $return, newValues: ['supplier_id' => $supplier->getKey(), 'total' => round($total, 2), 'reason' => $data['reason']]);

            return $return;
        });
    }

    private function updateCost(Business $business, Supplier $supplier, Product $product, ?ProductVariant $variant, float $cost, float $received, float $quantityBefore, object $source, User $user): void
    {
        $target = $variant ?: $product;
        $previous = (float) ($target->last_purchase_cost ?? $target->cost_price ?? 0);
        $oldAverage = (float) ($target->weighted_average_cost ?? $target->cost_price ?? $cost);
        $weighted = $quantityBefore + $received > 0 ? round(($quantityBefore * $oldAverage + $received * $cost) / ($quantityBefore + $received), 2) : round($cost, 2);
        $change = $previous > 0 ? round((($cost - $previous) / $previous) * 100, 2) : 0;
        $review = $previous > 0 && $change >= 10;
        $target->update(['last_purchase_cost' => $cost, 'weighted_average_cost' => $weighted, 'cost_price' => $weighted]);
        ProductCostHistory::create(['business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(), 'product_id' => $product->getKey(), 'product_variant_id' => $variant?->getKey(), 'previous_cost' => $previous ?: null, 'purchase_cost' => $cost, 'weighted_average_cost' => $weighted, 'change_percent' => $change, 'review_selling_price' => $review, 'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(), 'created_by' => $user->getKey()]);
        SupplierProduct::updateOrCreate(['business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(), 'product_id' => $product->getKey(), 'product_variant_id' => $variant?->getKey()], ['last_cost' => $cost]);
        if ($review) {
            MerchantNotification::create(['business_id' => $business->getKey(), 'type' => 'cost_increase', 'priority' => 'high', 'title' => 'Review selling price', 'message' => "{$product->name} purchase cost increased by {$change}%. Kobiza did not change its selling price.", 'action_url' => route('products.edit', $product), 'data' => ['product_id' => $product->getKey(), 'change_percent' => $change]]);
        }
        $this->auditLogger->log('product.purchase_cost_updated', $business, $user, $product, ['cost' => $previous], ['last_purchase_cost' => $cost, 'weighted_average_cost' => $weighted, 'change_percent' => $change]);
    }

    private function approvalRequired(Business $business, User $user, int $locationId, float $total, $lines): bool
    {
        $role = $user->roleFor($business)?->code;

        return $business->purchaseApprovalRules()->where('is_active', true)->get()->contains(function ($rule) use ($locationId, $total, $lines, $role) {
            if ($rule->amount_threshold !== null && $total < (float) $rule->amount_threshold) {
                return false;
            }
            if ($rule->location_id && $rule->location_id !== $locationId) {
                return false;
            }
            if ($rule->requester_role && $rule->requester_role !== $role) {
                return false;
            }
            if ($rule->category_id && ! $lines->contains(fn ($line) => $line['product']->category_id === $rule->category_id)) {
                return false;
            }
            if ($rule->inventory_type && ! $lines->contains(fn ($line) => $line['product']->inventory_type === $rule->inventory_type)) {
                return false;
            }

            return true;
        });
    }

    private function activity(Business $business, Supplier $supplier, string $type, object $subject, string $description, User $user, array $data = []): void
    {
        DB::table('procurement_activities')->insert(['business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(), 'activity_type' => $type, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'description' => $description, 'data' => $data ? json_encode($data) : null, 'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function assertOrder(Business $business, PurchaseOrder $order): void
    {
        abort_unless($order->business_id === $business->getKey(), 404);
    }
}
