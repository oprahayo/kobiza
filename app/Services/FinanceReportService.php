<?php

namespace App\Services;

use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStationRoute;
use App\Models\Payment;
use App\Models\TableSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class FinanceReportService
{
    public function summary(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $orders = $this->orders($business, $from, $to);
        $sales = (float) (clone $orders)->sum('grand_total');
        $discounts = (float) (clone $orders)->sum('discount_total');
        $tax = (float) (clone $orders)->sum('tax_total');
        $received = (float) $this->payments($business, $from, $to)->sum('amount');
        $expenseQuery = $business->expenses()->whereDate('expense_date', '>=', $from->toDateString())->whereDate('expense_date', '<=', $to->toDateString());
        $expenses = (float) (clone $expenseQuery)->sum('amount');
        $expenseTax = (float) (clone $expenseQuery)->sum('tax_amount');
        $cogs = (float) OrderItem::query()->where('order_items.business_id', $business->getKey())
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNotIn('orders.status', ['cancelled', 'expired', 'failed'])
            ->whereBetween('orders.created_at', [$from, $to])
            ->selectRaw('COALESCE(SUM(order_items.quantity * COALESCE(order_items.cost_price, 0)), 0) total')->value('total');

        return [
            'sales' => round($sales, 2),
            'received' => round($received, 2),
            'outstanding' => round((float) $business->invoices()->where('balance_total', '>', 0)->whereNotIn('status', ['draft', 'cancelled'])->sum('balance_total'), 2),
            'expenses' => round($expenses, 2),
            'cost_of_goods' => round($cogs, 2),
            'gross_profit' => round($sales - $cogs, 2),
            'estimated_profit' => round($sales - $cogs - $expenses, 2),
            'discounts' => round($discounts, 2),
            'tax_collected' => round($tax, 2),
            'tax_on_expenses' => round($expenseTax, 2),
            'orders' => (clone $orders)->count(),
            'average_order' => (clone $orders)->count() ? round($sales / (clone $orders)->count(), 2) : 0,
        ];
    }

    public function transactions(Business $business, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $payments = $this->payments($business, $from, $to)->with(['customer:id,name', 'receipt:id,payment_id,receipt_number'])->get()->map(fn ($payment) => [
            'id' => 'payment-'.$payment->getKey(), 'type' => 'payment', 'date' => ($payment->payment_date ?? $payment->created_at)->toIso8601String(),
            'reference' => $payment->reference, 'description' => $payment->customer?->name ?: 'Walk-in payment', 'method' => $payment->method,
            'amount' => (float) $payment->amount, 'direction' => 'in', 'status' => $payment->status,
            'url' => $payment->receipt ? route('receipts.show', $payment->receipt) : route('payments.index'),
        ]);
        $expenses = $business->expenses()->with('category:id,name')->whereDate('expense_date', '>=', $from->toDateString())->whereDate('expense_date', '<=', $to->toDateString())->get()->map(fn ($expense) => [
            'id' => 'expense-'.$expense->getKey(), 'type' => 'expense', 'date' => $expense->expense_date->toIso8601String(),
            'reference' => 'EXP-'.str_pad((string) $expense->getKey(), 6, '0', STR_PAD_LEFT), 'description' => $expense->description,
            'method' => $expense->payment_method, 'amount' => (float) $expense->amount, 'direction' => 'out', 'status' => 'recorded',
            'url' => route('finance.expenses.index'),
        ]);

        return $payments->concat($expenses)->sortByDesc('date')->values();
    }

    public function report(Business $business, string $type, CarbonInterface $from, CarbonInterface $to): array
    {
        return match ($type) {
            'sales-channel' => $this->groupOrders($business, $from, $to, 'channel'),
            'sales-location' => $this->salesByLocation($business, $from, $to),
            'sales-staff' => $this->salesByStaff($business, $from, $to),
            'sales-product' => $this->salesByProduct($business, $from, $to),
            'payment-method' => $this->paymentMethods($business, $from, $to),
            'expenses' => $this->expensesByCategory($business, $from, $to),
            'inventory' => $this->inventory($business),
            'customer-balances' => $this->customerBalances($business),
            'cashier-shifts' => $this->cashierShifts($business, $from, $to),
            'hospitality' => $this->hospitality($business, $from, $to),
            'staff-performance' => $this->staffPerformance($business, $from, $to),
            default => ['columns' => ['Metric', 'Value'], 'rows' => collect($this->summary($business, $from, $to))->map(fn ($value, $key) => [str_replace('_', ' ', ucfirst($key)), $value])->values()->all()],
        };
    }

    private function orders(Business $business, CarbonInterface $from, CarbonInterface $to): HasMany
    {
        return $business->orders()->whereNotIn('status', ['cancelled', 'expired', 'failed'])->whereBetween('created_at', [$from, $to]);
    }

    private function payments(Business $business, CarbonInterface $from, CarbonInterface $to): HasMany
    {
        return $business->payments()->where('status', 'confirmed')->whereBetween('payment_date', [$from, $to]);
    }

    private function groupOrders(Business $business, CarbonInterface $from, CarbonInterface $to, string $column): array
    {
        $rows = $this->orders($business, $from, $to)->select($column)->selectRaw('COUNT(*) as orders, SUM(grand_total) as sales')->groupBy($column)->orderByDesc('sales')->get()
            ->map(fn ($row) => [ucwords(str_replace('_', ' ', $row->{$column})), (int) $row->orders, (float) $row->sales])->all();

        return ['columns' => ['Channel', 'Orders', 'Sales'], 'rows' => $rows];
    }

    private function salesByLocation(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->orders($business, $from, $to)->join('locations', 'locations.id', '=', 'orders.location_id')->select('locations.name')->selectRaw('COUNT(*) orders_count, SUM(orders.grand_total) sales')->groupBy('locations.id', 'locations.name')->orderByDesc('sales')->get()->map(fn ($row) => [$row->name, (int) $row->orders_count, (float) $row->sales])->all();

        return ['columns' => ['Location', 'Orders', 'Sales'], 'rows' => $rows];
    }

    private function salesByStaff(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->orders($business, $from, $to)->leftJoin('users', 'users.id', '=', 'orders.created_by')->selectRaw("COALESCE(users.name, 'Online store') staff_name, COUNT(*) orders_count, SUM(orders.grand_total) sales")->groupBy('users.id', 'users.name')->orderByDesc('sales')->get()->map(fn ($row) => [$row->staff_name, (int) $row->orders_count, (float) $row->sales])->all();

        return ['columns' => ['Staff', 'Orders', 'Sales'], 'rows' => $rows];
    }

    private function salesByProduct(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = OrderItem::query()->where('order_items.business_id', $business->getKey())->join('orders', 'orders.id', '=', 'order_items.order_id')->whereNotIn('orders.status', ['cancelled', 'expired', 'failed'])->whereBetween('orders.created_at', [$from, $to])->select('order_items.item_name')->selectRaw('SUM(order_items.quantity) quantity, SUM(order_items.line_total) sales')->groupBy('order_items.item_name')->orderByDesc('sales')->limit(100)->get()->map(fn ($row) => [$row->item_name, (float) $row->quantity, (float) $row->sales])->all();

        return ['columns' => ['Product', 'Quantity', 'Sales'], 'rows' => $rows];
    }

    private function paymentMethods(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $this->payments($business, $from, $to)->select('method')->selectRaw('COUNT(*) transactions, SUM(amount) total')->groupBy('method')->orderByDesc('total')->get()->map(fn ($row) => [ucwords(str_replace('_', ' ', $row->method)), (int) $row->transactions, (float) $row->total])->all();

        return ['columns' => ['Method', 'Transactions', 'Total'], 'rows' => $rows];
    }

    private function expensesByCategory(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $business->expenses()->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')->whereDate('expense_date', '>=', $from->toDateString())->whereDate('expense_date', '<=', $to->toDateString())->select('expense_categories.name')->selectRaw('COUNT(*) entries, SUM(expenses.amount) total')->groupBy('expense_categories.id', 'expense_categories.name')->orderByDesc('total')->get()->map(fn ($row) => [$row->name, (int) $row->entries, (float) $row->total])->all();

        return ['columns' => ['Category', 'Entries', 'Total'], 'rows' => $rows];
    }

    private function inventory(Business $business): array
    {
        $rows = InventoryBalance::where('inventory_balances.business_id', $business->getKey())->join('products', 'products.id', '=', 'inventory_balances.product_id')->join('locations', 'locations.id', '=', 'inventory_balances.location_id')->whereNull('products.deleted_at')->select('products.name product', 'locations.name location', 'inventory_balances.quantity', 'inventory_balances.low_stock_threshold', 'inventory_balances.target_stock')->orderBy('products.name')->get()->map(fn ($row) => [$row->product, $row->location, (float) $row->quantity, (float) $row->low_stock_threshold, (float) ($row->target_stock ?? $row->low_stock_threshold * 2)])->all();

        return ['columns' => ['Product', 'Location', 'Available', 'Low level', 'Target'], 'rows' => $rows];
    }

    private function customerBalances(Business $business): array
    {
        $rows = $business->customers()->withSum(['invoices as invoice_total' => fn ($q) => $q->whereNotIn('status', ['draft', 'cancelled'])], 'grand_total')->withSum(['payments as payment_total' => fn ($q) => $q->where('status', 'confirmed')], 'amount')->withSum(['creditTransactions as credit_total' => fn ($q) => $q->where('type', 'credit')], 'amount')->get()->map(fn ($customer) => [$customer->name, (float) $customer->invoice_total, (float) $customer->payment_total, round((float) $customer->opening_balance + (float) $customer->invoice_total - (float) $customer->payment_total - (float) $customer->credit_total, 2)])->sortByDesc(3)->values()->all();

        return ['columns' => ['Customer', 'Invoiced', 'Paid', 'Balance'], 'rows' => $rows];
    }

    private function cashierShifts(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = $business->cashierShifts()->with(['user:id,name', 'location:id,name'])->whereBetween('opened_at', [$from, $to])->get()->map(fn ($shift) => [$shift->user?->name, $shift->location?->name, $shift->opened_at->format('d M Y H:i'), $shift->status, (float) $shift->expected_closing_cash, (float) ($shift->actual_closing_cash ?? 0), (float) ($shift->cash_difference ?? 0)])->all();

        return ['columns' => ['Cashier', 'Location', 'Opened', 'Status', 'Expected', 'Actual', 'Difference'], 'rows' => $rows];
    }

    private function hospitality(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $tableSales = $this->orders($business, $from, $to)->whereNotNull('service_point_id')->join('service_points', 'service_points.id', '=', 'orders.service_point_id')->leftJoin('venue_areas', 'venue_areas.id', '=', 'service_points.venue_area_id')->select('service_points.name table_name', 'venue_areas.name area_name')->selectRaw('COUNT(*) orders_count, SUM(orders.grand_total) sales')->groupBy('service_points.id', 'service_points.name', 'venue_areas.name')->orderByDesc('sales')->get();
        $prep = OrderStationRoute::where('business_id', $business->getKey())->whereBetween('routed_at', [$from, $to])->whereNotNull('ready_at')->get()->avg(fn ($row) => $row->ready_at->diffInSeconds($row->routed_at) / 60) ?: 0;
        $sessions = TableSession::where('business_id', $business->getKey())->whereBetween('opened_at', [$from, $to])->get();
        $rows = $tableSales->map(fn ($row) => [$row->table_name, $row->area_name, (int) $row->orders_count, (float) $row->sales])->all();
        $hospitalityOrders = $this->orders($business, $from, $to)->whereNotNull('service_point_id')->with(['tableSession.assignedUser:id,name', 'creator:id,name', 'items.product.preparationStation'])->get();
        $waiters = $hospitalityOrders->groupBy(fn ($order) => $order->tableSession?->assignedUser?->name ?? $order->creator?->name ?? 'Unassigned')
            ->map(fn ($items, $name) => ['Orders by waiter', $name, $items->count(), round((float) $items->sum('grand_total'), 2)])->values()->all();
        $products = $hospitalityOrders->flatMap->items->groupBy(fn ($item) => ($item->product?->preparationStation?->type === 'bar' ? 'Drink' : 'Meal').' · '.$item->item_name)
            ->map(fn ($items, $name) => ['Best-selling '.$name, 'Product', round((float) $items->sum('quantity'), 3), round((float) $items->sum('line_total'), 2)])->sortByDesc(2)->take(10)->values()->all();
        $peak = $hospitalityOrders->groupBy(fn ($order) => $order->created_at->format('H:00'))->sortByDesc(fn ($items) => $items->count())->take(5)
            ->map(fn ($items, $hour) => ['Peak order time', $hour, $items->count(), round((float) $items->sum('grand_total'), 2)])->values()->all();
        $metrics = [
            ['Average preparation', 'Minutes', '', round($prep, 1)],
            ['Average table session', 'Minutes', '', round($sessions->whereNotNull('closed_at')->avg(fn ($s) => $s->closed_at->diffInSeconds($s->opened_at) / 60) ?: 0, 1)],
            ['Open table balances', 'Current', $sessions->where('status', 'open')->count(), round((float) $sessions->where('status', 'open')->sum('balance_total'), 2)],
        ];

        return ['columns' => ['Table / Metric', 'Area / Detail', 'Orders / Quantity', 'Sales / Value'], 'rows' => array_merge($rows, $waiters, $products, $peak, $metrics)];
    }

    private function staffPerformance(Business $business, CarbonInterface $from, CarbonInterface $to): array
    {
        $users = $business->users()->get(['users.id', 'users.name']);
        $rows = $users->map(function ($user) use ($business, $from, $to) {
            $orders = Order::where('business_id', $business->getKey())->where('created_by', $user->getKey())->whereBetween('created_at', [$from, $to])->whereNotIn('status', ['cancelled', 'expired', 'failed']);
            $payments = Payment::where('business_id', $business->getKey())->where('recorded_by', $user->getKey())->where('status', 'confirmed')->whereBetween('payment_date', [$from, $to]);
            $refunds = Payment::where('business_id', $business->getKey())->where('recorded_by', $user->getKey())->whereIn('status', ['refunded', 'reversed'])->whereBetween('updated_at', [$from, $to])->sum('amount');
            $adjustments = InventoryMovement::where('business_id', $business->getKey())->where('created_by', $user->getKey())->whereBetween('created_at', [$from, $to])->count();
            $tables = TableSession::where('business_id', $business->getKey())->where('assigned_user_id', $user->getKey())->whereBetween('opened_at', [$from, $to])->count();
            $shiftHours = $business->cashierShifts()->where('user_id', $user->getKey())->whereBetween('opened_at', [$from, $to])->get()->sum(fn ($shift) => ($shift->closed_at ?? now())->diffInSeconds($shift->opened_at) / 3600);

            return [$user->name, (int) (clone $orders)->count(), (float) (clone $orders)->sum('grand_total'), (float) (clone $payments)->sum('amount'), (float) $refunds, (float) (clone $orders)->sum('discount_total'), $adjustments, $tables, round($shiftHours, 2)];
        })->all();

        return ['columns' => ['Staff', 'Orders', 'Sales', 'Payments', 'Refunds', 'Discounts', 'Stock adjustments', 'Tables served', 'Shift hours'], 'rows' => $rows];
    }
}
