<?php

namespace App\Services;

use App\Models\Business;
use App\Models\ProductCostHistory;
use App\Models\PurchaseOrderItem;
use App\Models\StockReceiptItem;
use App\Models\SupplierBill;
use App\Models\SupplierReturn;
use Carbon\CarbonInterface;

class ProcurementReportService
{
    public const TYPES = ['purchases-supplier', 'purchases-product', 'purchases-category', 'purchases-location', 'supplier-balances', 'overdue-bills', 'stock-received', 'damaged-items', 'supplier-returns', 'cost-changes', 'delivery-performance'];

    public function report(Business $business, string $type, CarbonInterface $from, CarbonInterface $to): array
    {
        return match ($type) {
            'purchases-product' => $this->purchasesProduct($business, $from, $to),
            'purchases-category' => $this->purchasesCategory($business, $from, $to),
            'purchases-location' => $this->purchasesLocation($business, $from, $to),
            'supplier-balances' => $this->supplierBalances($business),
            'overdue-bills' => $this->overdueBills($business),
            'stock-received' => $this->received($business, $from, $to, false),
            'damaged-items' => $this->received($business, $from, $to, true),
            'supplier-returns' => $this->returns($business, $from, $to),
            'cost-changes' => $this->costChanges($business, $from, $to),
            'delivery-performance' => $this->delivery($business, $from, $to),
            default => $this->purchasesSupplier($business, $from, $to),
        };
    }

    private function purchasesSupplier(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $business->purchaseOrders()->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')->whereBetween('purchase_orders.order_date', [$from, $to])->whereNotIn('purchase_orders.status', ['cancelled', 'rejected'])->selectRaw('suppliers.name, COUNT(*) orders_count, SUM(purchase_orders.total) total')->groupBy('suppliers.id', 'suppliers.name')->orderByDesc('total')->get()->map(fn ($r) => [$r->name, (int) $r->orders_count, (float) $r->total])->all();

        return ['columns' => ['Supplier', 'Purchase orders', 'Total'], 'rows' => $rows];
    }

    private function purchasesProduct(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = PurchaseOrderItem::where('purchase_order_items.business_id', $business->getKey())->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')->whereBetween('purchase_orders.order_date', [$from, $to])->whereNotIn('purchase_orders.status', ['cancelled', 'rejected'])->selectRaw('purchase_order_items.item_name, SUM(purchase_order_items.ordered_quantity) quantity, SUM(purchase_order_items.line_total) total')->groupBy('purchase_order_items.item_name')->orderByDesc('total')->get()->map(fn ($r) => [$r->item_name, (float) $r->quantity, (float) $r->total])->all();

        return ['columns' => ['Product', 'Quantity ordered', 'Total'], 'rows' => $rows];
    }

    private function purchasesCategory(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = PurchaseOrderItem::where('purchase_order_items.business_id', $business->getKey())->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')->join('products', 'products.id', '=', 'purchase_order_items.product_id')->leftJoin('categories', 'categories.id', '=', 'products.category_id')->whereBetween('purchase_orders.order_date', [$from, $to])->whereNotIn('purchase_orders.status', ['cancelled', 'rejected'])->selectRaw("COALESCE(categories.name, 'Uncategorised') category_name, SUM(purchase_order_items.ordered_quantity) quantity, SUM(purchase_order_items.line_total) total")->groupBy('categories.name')->orderByDesc('total')->get()->map(fn ($r) => [$r->category_name, (float) $r->quantity, (float) $r->total])->all();

        return ['columns' => ['Category', 'Quantity ordered', 'Total'], 'rows' => $rows];
    }

    private function purchasesLocation(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $business->purchaseOrders()->join('locations', 'locations.id', '=', 'purchase_orders.location_id')->whereBetween('purchase_orders.order_date', [$from, $to])->whereNotIn('purchase_orders.status', ['cancelled', 'rejected'])->selectRaw('locations.name, COUNT(*) orders_count, SUM(purchase_orders.total) total')->groupBy('locations.id', 'locations.name')->get()->map(fn ($r) => [$r->name, (int) $r->orders_count, (float) $r->total])->all();

        return ['columns' => ['Location', 'Purchase orders', 'Total'], 'rows' => $rows];
    }

    private function supplierBalances(Business $business): array
    {
        return ['columns' => ['Supplier', 'Balance', 'Available credit'], 'rows' => $business->suppliers()->orderByDesc('balance_cache')->get()->map(fn ($s) => [$s->name, (float) $s->balance_cache, (float) $s->credit_balance])->all()];
    }

    private function overdueBills(Business $business): array
    {
        $rows = SupplierBill::where('supplier_bills.business_id', $business->getKey())->join('suppliers', 'suppliers.id', '=', 'supplier_bills.supplier_id')->whereIn('supplier_bills.status', ['unpaid', 'partial', 'overdue', 'disputed'])->whereDate('supplier_bills.due_date', '<', today())->select('supplier_bills.bill_number', 'suppliers.name', 'supplier_bills.due_date', 'supplier_bills.balance_total')->get()->map(fn ($r) => [$r->bill_number, $r->name, (string) $r->due_date, (float) $r->balance_total])->all();

        return ['columns' => ['Bill', 'Supplier', 'Due date', 'Balance'], 'rows' => $rows];
    }

    private function received(Business $business, CarbonInterface $from, CarbonInterface $to, bool $damaged): array
    {
        $rows = StockReceiptItem::where('stock_receipt_items.business_id', $business->getKey())->join('stock_receipts', 'stock_receipts.id', '=', 'stock_receipt_items.stock_receipt_id')->join('products', 'products.id', '=', 'stock_receipt_items.product_id')->join('locations', 'locations.id', '=', 'stock_receipts.location_id')->whereBetween('stock_receipts.received_at', [$from, $to])->when($damaged, fn ($q) => $q->where('stock_receipt_items.damaged_quantity', '>', 0))->select('stock_receipts.receipt_number', 'products.name', 'locations.name as location_name', $damaged ? 'stock_receipt_items.damaged_quantity' : 'stock_receipt_items.accepted_quantity', 'stock_receipt_items.line_total')->get()->map(fn ($r) => [$r->receipt_number, $r->name, $r->location_name, (float) ($damaged ? $r->damaged_quantity : $r->accepted_quantity), (float) $r->line_total])->all();

        return ['columns' => ['Receipt', 'Product', 'Location', $damaged ? 'Damaged' : 'Received', 'Value'], 'rows' => $rows];
    }

    private function returns(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = SupplierReturn::where('supplier_returns.business_id', $business->getKey())->join('suppliers', 'suppliers.id', '=', 'supplier_returns.supplier_id')->whereBetween('supplier_returns.returned_at', [$from, $to])->select('supplier_returns.return_number', 'suppliers.name', 'supplier_returns.reason', 'supplier_returns.resolution', 'supplier_returns.total')->get()->map(fn ($r) => [$r->return_number, $r->name, str_replace('_', ' ', $r->reason), str_replace('_', ' ', $r->resolution), (float) $r->total])->all();

        return ['columns' => ['Return', 'Supplier', 'Reason', 'Resolution', 'Total'], 'rows' => $rows];
    }

    private function costChanges(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = ProductCostHistory::where('product_cost_histories.business_id', $business->getKey())->join('products', 'products.id', '=', 'product_cost_histories.product_id')->leftJoin('suppliers', 'suppliers.id', '=', 'product_cost_histories.supplier_id')->whereBetween('product_cost_histories.created_at', [$from, $to])->select('products.name', 'suppliers.name as supplier_name', 'product_cost_histories.previous_cost', 'product_cost_histories.purchase_cost', 'product_cost_histories.weighted_average_cost', 'product_cost_histories.change_percent', 'product_cost_histories.review_selling_price')->latest('product_cost_histories.created_at')->get()->map(fn ($r) => [$r->name, $r->supplier_name, (float) ($r->previous_cost ?? 0), (float) $r->purchase_cost, (float) $r->weighted_average_cost, (float) $r->change_percent, $r->review_selling_price ? 'Review' : 'No change'])->all();

        return ['columns' => ['Product', 'Supplier', 'Previous', 'Purchase cost', 'Weighted average', 'Change %', 'Selling price'], 'rows' => $rows];
    }

    private function delivery(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $orders = $business->purchaseOrders()->with(['supplier:id,name', 'receipts:id,purchase_order_id,received_at'])->whereBetween('order_date', [$from, $to])->whereNotNull('expected_delivery_date')->get()->groupBy('supplier_id')->map(function ($items) {
            $delivered = $items->filter(fn ($po) => $po->receipts->isNotEmpty());
            $onTime = $delivered->filter(fn ($po) => $po->receipts->min('received_at')->startOfDay()->lte($po->expected_delivery_date))->count();
            $days = $delivered->avg(fn ($po) => $po->order_date->diffInDays($po->receipts->min('received_at')));

            return [$items->first()->supplier?->name, $items->count(), $delivered->count(), $onTime, round((float) $days, 1)];
        })->values()->all();

        return ['columns' => ['Supplier', 'Orders', 'Delivered', 'On time', 'Average lead days'], 'rows' => $orders];
    }
}
