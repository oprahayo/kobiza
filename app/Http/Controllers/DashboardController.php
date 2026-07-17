<?php

namespace App\Http\Controllers;

use App\Support\CurrentBusiness;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $orders = $business->orders();
        $sales = (float) (clone $orders)->whereNotIn('status', ['cancelled', 'expired'])->sum('grand_total');
        $received = (float) $business->payments()->where('status', 'confirmed')->sum('amount');
        $outstanding = (float) $business->invoices()->whereIn('status', ['sent', 'viewed', 'partially_paid', 'overdue'])->sum('balance_total');
        $monthly = $business->orders()->where('created_at', '>=', now()->startOfMonth()->subMonths(5))->whereNotIn('status', ['cancelled', 'expired'])->get(['created_at', 'grand_total'])->groupBy(fn ($order) => $order->created_at->format('Y-m'))->map(fn ($items) => $items->sum('grand_total'));
        $months = collect(range(5, 0))->map(fn ($offset) => now()->startOfMonth()->subMonths($offset));

        return Inertia::render('Dashboard', [
            'business' => $business,
            'metrics' => [
                'sales' => $sales,
                'received' => $received,
                'outstanding' => $outstanding,
                'orders' => (clone $orders)->count(),
            ],
            'salesChart' => $months->map(fn ($month) => ['label' => $month->format('M'), 'value' => (float) ($monthly[$month->format('Y-m')] ?? 0)]),
            'recentOrders' => $business->orders()->with('customer:id,name')->latest()->limit(5)->get(['id', 'customer_id', 'order_number', 'grand_total', 'status', 'created_at']),
            'lowStock' => $business->products()->where('track_inventory', true)->whereHas('inventoryBalances', fn ($query) => $query->whereColumn('quantity', '<=', 'low_stock_threshold'))->withSum('inventoryBalances as stock', 'quantity')->limit(5)->get(['id', 'name', 'sku']),
            'pendingPayments' => $business->payments()->with('order:id,order_number')->whereIn('status', ['pending', 'under_review'])->latest()->limit(5)->get(['id', 'order_id', 'reference', 'amount', 'status']),
            'recentActivity' => $business->merchantNotifications()->latest()->limit(5)->get(['id', 'title', 'message', 'created_at']),
        ]);
    }
}
