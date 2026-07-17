<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Order;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PromotionService
{
    public function quote(Business $business, ?Customer $customer, Location $location, string $channel, array $items, float $shipping = 0, ?string $couponCode = null, ?string $attemptToken = null, ?Carbon $at = null): array
    {
        $at ??= now($location->timezone ?: $business->timezone ?: config('app.timezone'));
        $gross = collect($items)->map(fn ($item) => round((float) $item['quantity'] * (float) $item['unit_price'], 2))->all();
        $lineDiscounts = array_fill(0, count($items), 0.0);
        $shippingDiscount = 0.0;
        $applied = [];
        $subtotal = array_sum($gross);

        $promotions = $business->promotions()->where('status', 'active')->orderBy('priority')->get();
        foreach ($promotions as $promotion) {
            if (! $this->eligible($promotion, $customer, $location, $channel, $items, $subtotal, $at)) {
                continue;
            }
            [$discounts, $shippingValue] = $this->calculate($promotion, $items, $gross, $shipping);
            if (array_sum($discounts) + $shippingValue <= 0) {
                continue;
            }
            foreach ($discounts as $index => $discount) {
                $lineDiscounts[$index] = min($gross[$index], $lineDiscounts[$index] + $discount);
            }
            $shippingDiscount = min($shipping, $shippingDiscount + $shippingValue);
            $applied[] = ['id' => $promotion->getKey(), 'token' => $promotion->public_token, 'name' => $promotion->name, 'type' => $promotion->promotion_type, 'discount' => round(array_sum($discounts) + $shippingValue, 2)];
            if (! $promotion->stackable) {
                break;
            }
        }

        $coupon = null;
        if (filled($couponCode)) {
            $coupon = $this->validateCoupon($business, $customer, $location, $channel, $items, $subtotal, $couponCode, $attemptToken ?: Str::uuid()->toString(), $at);
            if ($coupon->discount_type === 'free_delivery') {
                $couponDiscount = max(0, $shipping - $shippingDiscount);
                $shippingDiscount += $couponDiscount;
            } else {
                $eligibleIndexes = $this->eligibleItemIndexes($coupon->product_ids, $coupon->category_ids, $items);
                $remainingGross = collect($eligibleIndexes)->sum(fn ($index) => max(0, $gross[$index] - $lineDiscounts[$index]));
                $couponDiscount = $coupon->discount_type === 'percentage'
                    ? round($remainingGross * min(100, (float) $coupon->discount_value) / 100, 2)
                    : min($remainingGross, (float) $coupon->discount_value);
                $this->distribute($lineDiscounts, $gross, $eligibleIndexes, $couponDiscount);
            }
            $applied[] = ['id' => null, 'coupon_id' => $coupon->getKey(), 'name' => $coupon->name ?: $coupon->code, 'type' => 'coupon', 'discount' => $couponDiscount];
        }

        return [
            'attempt_token' => $attemptToken ?: Str::uuid()->toString(),
            'coupon_id' => $coupon?->getKey(),
            'coupon_code' => $coupon?->code,
            'line_discounts' => array_map(fn ($value) => round($value, 2), $lineDiscounts),
            'shipping_discount' => round($shippingDiscount, 2),
            'discount_total' => round(array_sum($lineDiscounts) + $shippingDiscount, 2),
            'applied' => $applied,
        ];
    }

    public function validateCoupon(Business $business, ?Customer $customer, Location $location, string $channel, array $items, float $subtotal, string $code, string $attemptToken, Carbon $at): Coupon
    {
        $coupon = $business->coupons()->whereRaw('UPPER(code) = ?', [Str::upper(trim($code))])->first();
        $reason = null;
        if (! $coupon) {
            $reason = 'Coupon code was not found.';
        } elseif ($coupon->status !== 'active' || $coupon->paused_at || $coupon->ended_at) {
            $reason = 'Coupon is not active.';
        } elseif ($coupon->starts_at && $at->lt($coupon->starts_at)) {
            $reason = 'Coupon has not started.';
        } elseif ($coupon->expires_at && $at->gt($coupon->expires_at)) {
            $reason = 'Coupon has expired.';
        } elseif ($coupon->minimum_order !== null && $subtotal < (float) $coupon->minimum_order) {
            $reason = 'Order does not meet the coupon minimum.';
        } elseif ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            $reason = 'Coupon usage limit has been reached.';
        } elseif ($coupon->channels && ! in_array($channel, $coupon->channels, true)) {
            $reason = 'Coupon is not available on this sales channel.';
        } elseif ($coupon->location_ids && ! in_array($location->getKey(), array_map('intval', $coupon->location_ids), true)) {
            $reason = 'Coupon is not available at this location.';
        } elseif ($coupon->one_per_customer && $customer && PromotionRedemption::where('business_id', $business->getKey())->where('coupon_id', $coupon->getKey())->where('customer_id', $customer->getKey())->where('status', 'successful')->exists()) {
            $reason = 'This customer has already used the coupon.';
        } elseif ($coupon->segment_ids && (! $customer || ! $customer->segments()->whereIn('customer_segments.id', $coupon->segment_ids)->exists())) {
            $reason = 'Coupon is not available for this customer.';
        } elseif (! $this->eligibleItemIndexes($coupon->product_ids, $coupon->category_ids, $items)) {
            $reason = 'No cart item is eligible for this coupon.';
        }

        if ($reason) {
            PromotionRedemption::firstOrCreate(
                ['business_id' => $business->getKey(), 'attempt_token' => $attemptToken],
                ['coupon_id' => $coupon?->getKey(), 'customer_id' => $customer?->getKey(), 'code' => Str::upper(trim($code)), 'status' => 'rejected', 'failure_reason' => $reason, 'context' => ['channel' => $channel, 'location_id' => $location->getKey(), 'subtotal' => $subtotal]],
            );
            throw ValidationException::withMessages(['coupon_code' => $reason]);
        }

        return $coupon;
    }

    public function finalise(Business $business, Order $order, ?Customer $customer, array $quote): void
    {
        DB::transaction(function () use ($business, $order, $customer, $quote) {
            foreach ($quote['applied'] as $index => $applied) {
                $token = $quote['attempt_token'].':'.$index;
                $redemption = PromotionRedemption::firstOrCreate(
                    ['business_id' => $business->getKey(), 'attempt_token' => $token],
                    ['promotion_id' => $applied['id'] ?? null, 'coupon_id' => $applied['coupon_id'] ?? null, 'customer_id' => $customer?->getKey(), 'order_id' => $order->getKey(), 'code' => $quote['coupon_code'], 'status' => 'successful', 'discount_amount' => $applied['discount'], 'context' => ['channel' => $order->channel, 'location_id' => $order->location_id]],
                );
                if ($redemption->wasRecentlyCreated && $redemption->coupon_id) {
                    Coupon::where('business_id', $business->getKey())->whereKey($redemption->coupon_id)->lockForUpdate()->increment('used_count');
                }
            }
        });
    }

    private function eligible(Promotion $promotion, ?Customer $customer, Location $location, string $channel, array $items, float $subtotal, Carbon $at): bool
    {
        if ($promotion->starts_at && $at->lt($promotion->starts_at) || $promotion->ends_at && $at->gt($promotion->ends_at)) {
            return false;
        }
        if ($promotion->minimum_spend !== null && $subtotal < (float) $promotion->minimum_spend) {
            return false;
        }
        if ($promotion->channels && ! in_array($channel, $promotion->channels, true)) {
            return false;
        }
        if ($promotion->location_ids && ! in_array($location->getKey(), array_map('intval', $promotion->location_ids), true)) {
            return false;
        }
        if ($promotion->segment_ids && (! $customer || ! $customer->segments()->whereIn('customer_segments.id', $promotion->segment_ids)->exists())) {
            return false;
        }
        if (! $this->eligibleItemIndexes($promotion->product_ids, $promotion->category_ids, $items)) {
            return false;
        }
        if ($promotion->promotion_type === 'happy_hour') {
            $conditions = $promotion->conditions ?? [];
            if (($conditions['days'] ?? []) && ! in_array($at->dayOfWeek, array_map('intval', $conditions['days']), true)) {
                return false;
            }
            $time = $at->format('H:i');
            if (($conditions['start_time'] ?? null) && $time < $conditions['start_time']) {
                return false;
            }
            if (($conditions['end_time'] ?? null) && $time > $conditions['end_time']) {
                return false;
            }
        }

        return true;
    }

    private function calculate(Promotion $promotion, array $items, array $gross, float $shipping): array
    {
        $indexes = $this->eligibleItemIndexes($promotion->product_ids, $promotion->category_ids, $items);
        $discounts = array_fill(0, count($items), 0.0);
        $eligibleGross = collect($indexes)->sum(fn ($index) => $gross[$index]);
        $value = (float) $promotion->value;
        $conditions = $promotion->conditions ?? [];
        $shippingDiscount = 0.0;
        $amount = 0.0;
        switch ($promotion->promotion_type) {
            case 'free_delivery': $shippingDiscount = $shipping;
                break;
            case 'percentage':
            case 'customer_group_pricing':
            case 'happy_hour':
            case 'location_specific': $amount = $eligibleGross * min(100, $value) / 100;
                break;
            case 'fixed':
            case 'minimum_spend': $amount = min($eligibleGross, $value);
                break;
            case 'buy_one_get_one':
                $buy = max(1, (int) ($conditions['buy_quantity'] ?? 1));
                $free = max(1, (int) ($conditions['free_quantity'] ?? 1));
                foreach ($indexes as $index) {
                    $sets = floor((float) $items[$index]['quantity'] / ($buy + $free));
                    $discounts[$index] = min($gross[$index], $sets * $free * (float) $items[$index]['unit_price']);
                }
                break;
            case 'quantity_reward':
                $minimum = max(1, (float) ($conditions['minimum_quantity'] ?? 2));
                foreach ($indexes as $index) {
                    if ((float) $items[$index]['quantity'] >= $minimum) {
                        $discounts[$index] = $gross[$index] * min(100, $value) / 100;
                    }
                }
                break;
            case 'bundle_pricing': $amount = max(0, $eligibleGross - (float) (($promotion->rewards ?? [])['bundle_price'] ?? $value));
                break;
            case 'free_product':
                $rewardProduct = (int) (($promotion->rewards ?? [])['product_id'] ?? 0);
                $rewardQty = max(1, (float) (($promotion->rewards ?? [])['quantity'] ?? 1));
                foreach ($items as $index => $item) {
                    if ((int) $item['product_id'] === $rewardProduct) {
                        $discounts[$index] = min($gross[$index], $rewardQty * (float) $item['unit_price']);
                    }
                }
                break;
        }
        if ($amount > 0) {
            $this->distribute($discounts, $gross, $indexes, min($eligibleGross, $amount));
        }

        return [array_map(fn ($discount) => round($discount, 2), $discounts), round($shippingDiscount, 2)];
    }

    private function eligibleItemIndexes(?array $productIds, ?array $categoryIds, array $items): array
    {
        $restricted = (bool) ($productIds || $categoryIds);

        return collect($items)->keys()->filter(function ($index) use ($restricted, $productIds, $categoryIds, $items) {
            if (! $restricted) {
                return true;
            }

            return in_array((int) $items[$index]['product_id'], array_map('intval', $productIds ?? []), true)
                || in_array((int) ($items[$index]['category_id'] ?? 0), array_map('intval', $categoryIds ?? []), true);
        })->values()->all();
    }

    private function distribute(array &$discounts, array $gross, array $indexes, float $amount): void
    {
        $total = collect($indexes)->sum(fn ($index) => max(0, $gross[$index] - $discounts[$index]));
        if ($total <= 0 || $amount <= 0) {
            return;
        }
        $remaining = min($total, $amount);
        foreach ($indexes as $position => $index) {
            $available = max(0, $gross[$index] - $discounts[$index]);
            $share = $position === array_key_last($indexes) ? $remaining : round($amount * ($available / $total), 2);
            $share = min($available, $remaining, $share);
            $discounts[$index] += $share;
            $remaining -= $share;
        }
    }
}
