<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Customer;
use App\Models\CustomerSegment;
use Illuminate\Support\Carbon;

class CustomerSegmentService
{
    public function refresh(Business $business, CustomerSegment $segment): CustomerSegment
    {
        abort_unless($segment->business_id === $business->getKey(), 404);
        $ids = $business->customers()->where('status', 'active')->get()->filter(fn (Customer $customer) => $this->matches($customer, $segment->filters ?? []))->pluck('id');
        $segment->customers()->sync($ids->mapWithKeys(fn ($id) => [$id => ['business_id' => $business->getKey(), 'source' => 'automatic']])->all());
        $segment->update(['member_count' => $ids->count(), 'last_refreshed_at' => now()]);

        return $segment->fresh('customers');
    }

    public function matches(Customer $customer, array $filters): bool
    {
        foreach ($this->normalise($filters) as $filter) {
            $field = $filter['field'];
            $operator = $filter['operator'] ?? 'equals';
            $expected = $filter['value'] ?? null;
            $orders = $customer->orders()->where('payment_status', 'paid');
            $actual = match ($field) {
                'spending' => (float) (clone $orders)->sum('grand_total'),
                'order_count' => (int) (clone $orders)->count(),
                'product_purchased' => (clone $orders)->whereHas('items', fn ($q) => $q->where('product_id', $expected))->exists() ? (string) $expected : null,
                'location' => (clone $orders)->where('location_id', $expected)->exists() ? (string) $expected : null,
                'sales_channel' => (clone $orders)->where('channel', $expected)->exists() ? (string) $expected : null,
                'last_purchase_days' => optional((clone $orders)->latest()->first())->created_at ? Carbon::parse((clone $orders)->latest()->value('created_at'))->diffInDays(now()) : 999999,
                'customer_tag' => $customer->tags()->where('customer_tags.id', $expected)->exists() ? (string) $expected : null,
                'loyalty_points' => (float) $customer->loyaltyAccounts()->sum('points_balance'),
                'abandoned_cart' => $customer->business->carts()->where('customer_id', $customer->getKey())->where('status', 'active')->where('last_activity_at', '<=', now()->subMinutes(30))->exists(),
                'outstanding_balance' => (float) $customer->invoices()->sum('balance_total'),
                default => null,
            };
            if (! $this->compare($actual, $operator, $expected)) {
                return false;
            }
        }

        return true;
    }

    private function normalise(array $filters): array
    {
        if (array_is_list($filters)) {
            return $filters;
        }

        return collect($filters)->map(fn ($value, $field) => ['field' => $field, 'operator' => is_array($value) ? ($value['operator'] ?? 'equals') : 'equals', 'value' => is_array($value) ? ($value['value'] ?? null) : $value])->values()->all();
    }

    private function compare(mixed $actual, string $operator, mixed $expected): bool
    {
        return match ($operator) {
            'greater_than' => (float) $actual > (float) $expected,
            'at_least', 'gte' => (float) $actual >= (float) $expected,
            'less_than' => (float) $actual < (float) $expected,
            'at_most', 'lte' => (float) $actual <= (float) $expected,
            'not_equals' => (string) $actual !== (string) $expected,
            'is_true' => (bool) $actual,
            default => (string) $actual === (string) $expected,
        };
    }
}
