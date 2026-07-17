<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Customer;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoyaltyService
{
    public function awardPaidOrder(Business $business, Order $order): void
    {
        if ($order->business_id !== $business->getKey() || ! $order->customer_id || $order->payment_status !== 'paid') {
            return;
        }
        foreach ($business->loyaltyPrograms()->where('status', 'active')->get() as $program) {
            if ((float) $order->grand_total < (float) $program->minimum_spend) {
                continue;
            }
            DB::transaction(function () use ($business, $order, $program) {
                $account = LoyaltyAccount::firstOrCreate(['loyalty_program_id' => $program->getKey(), 'customer_id' => $order->customer_id], ['business_id' => $business->getKey(), 'public_token' => Str::random(40)]);
                $key = 'order-earned:'.$order->getKey().':'.$program->getKey();
                if (LoyaltyTransaction::where('business_id', $business->getKey())->where('idempotency_key', $key)->exists()) {
                    return;
                }
                $points = in_array($program->programme_type, ['points', 'stamp_card', 'visits'], true) ? round((float) $order->grand_total * (float) $program->earn_rate, 2) : 0;
                $cashback = $program->programme_type === 'cashback' ? round((float) $order->grand_total * (float) $program->earn_rate / 100, 2) : 0;
                $account->increment('visit_count');
                if ($program->programme_type === 'stamp_card') {
                    $account->increment('stamp_count');
                }
                $account->update(['points_balance' => (float) $account->points_balance + $points, 'cashback_balance' => (float) $account->cashback_balance + $cashback, 'tier' => $this->tier($program, (float) $account->points_balance + $points)]);
                LoyaltyTransaction::create(['business_id' => $business->getKey(), 'loyalty_account_id' => $account->getKey(), 'order_id' => $order->getKey(), 'idempotency_key' => $key, 'transaction_type' => 'earn', 'points' => $points, 'cashback' => $cashback, 'balance_after' => $program->programme_type === 'cashback' ? $account->cashback_balance : $account->points_balance, 'description' => "Reward earned from {$order->order_number}", 'expires_at' => $program->expiry_days ? now()->addDays($program->expiry_days) : null]);
            });
        }
    }

    public function redeem(Business $business, Customer $customer, LoyaltyReward $reward, string $idempotencyKey, ?User $user = null): LoyaltyTransaction
    {
        $program = LoyaltyProgram::where('business_id', $business->getKey())->findOrFail($reward->loyalty_program_id);
        $account = LoyaltyAccount::where('business_id', $business->getKey())->where('loyalty_program_id', $program->getKey())->where('customer_id', $customer->getKey())->lockForUpdate()->firstOrFail();
        if ((float) $account->points_balance < (float) $reward->cost) {
            throw ValidationException::withMessages(['reward' => 'The customer does not have enough loyalty points.']);
        }

        return DB::transaction(function () use ($business, $account, $reward, $idempotencyKey, $user) {
            if ($existing = LoyaltyTransaction::where('business_id', $business->getKey())->where('idempotency_key', $idempotencyKey)->first()) {
                return $existing;
            }
            $account->update(['points_balance' => (float) $account->points_balance - (float) $reward->cost]);

            return LoyaltyTransaction::create(['business_id' => $business->getKey(), 'loyalty_account_id' => $account->getKey(), 'loyalty_reward_id' => $reward->getKey(), 'idempotency_key' => $idempotencyKey, 'transaction_type' => 'redeem', 'points' => -((float) $reward->cost), 'balance_after' => $account->points_balance, 'description' => "Redeemed {$reward->name}", 'created_by' => $user?->getKey()]);
        });
    }

    public function reverseOrder(Business $business, Order $order): void
    {
        foreach (LoyaltyTransaction::where('business_id', $business->getKey())->where('order_id', $order->getKey())->where('transaction_type', 'earn')->get() as $earned) {
            $key = 'refund-reversal:'.$earned->getKey();
            if (LoyaltyTransaction::where('business_id', $business->getKey())->where('idempotency_key', $key)->exists()) {
                continue;
            }
            $account = LoyaltyAccount::lockForUpdate()->findOrFail($earned->loyalty_account_id);
            $account->update(['points_balance' => max(0, (float) $account->points_balance - (float) $earned->points), 'cashback_balance' => max(0, (float) $account->cashback_balance - (float) $earned->cashback)]);
            LoyaltyTransaction::create(['business_id' => $business->getKey(), 'loyalty_account_id' => $account->getKey(), 'order_id' => $order->getKey(), 'idempotency_key' => $key, 'transaction_type' => 'refund_reversal', 'points' => -((float) $earned->points), 'cashback' => -((float) $earned->cashback), 'balance_after' => $account->points_balance, 'description' => "Reward reversed after refund for {$order->order_number}"]);
        }
    }

    public function expireDue(Business $business): int
    {
        $count = 0;
        LoyaltyTransaction::where('business_id', $business->getKey())
            ->where('transaction_type', 'earn')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->each(function (LoyaltyTransaction $earned) use ($business, &$count): void {
                DB::transaction(function () use ($business, $earned, &$count): void {
                    $key = 'expiry:'.$earned->getKey();
                    if (LoyaltyTransaction::where('business_id', $business->getKey())->where('idempotency_key', $key)->exists()) {
                        return;
                    }

                    $account = LoyaltyAccount::where('business_id', $business->getKey())->lockForUpdate()->findOrFail($earned->loyalty_account_id);
                    $points = min((float) $account->points_balance, max(0, (float) $earned->points));
                    $cashback = min((float) $account->cashback_balance, max(0, (float) $earned->cashback));
                    $account->update(['points_balance' => (float) $account->points_balance - $points, 'cashback_balance' => (float) $account->cashback_balance - $cashback]);
                    LoyaltyTransaction::create(['business_id' => $business->getKey(), 'loyalty_account_id' => $account->getKey(), 'order_id' => $earned->order_id, 'idempotency_key' => $key, 'transaction_type' => 'expiry', 'points' => -$points, 'cashback' => -$cashback, 'balance_after' => $account->fresh()->points_balance, 'description' => 'Expired loyalty reward']);
                    $count++;
                });
            });

        return $count;
    }

    private function tier(LoyaltyProgram $program, float $points): ?string
    {
        return collect($program->tiers ?? [])->sortBy('minimum_points')->filter(fn ($tier) => $points >= (float) ($tier['minimum_points'] ?? 0))->last()['name'] ?? null;
    }
}
