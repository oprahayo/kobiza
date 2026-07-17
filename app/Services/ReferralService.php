<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Customer;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\Referral;
use App\Models\ReferralProgram;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReferralService
{
    public function code(Business $business, ReferralProgram $program, Customer $customer): Referral
    {
        abort_unless($program->business_id === $business->getKey() && $customer->business_id === $business->getKey(), 404);

        return Referral::firstOrCreate(
            ['referral_program_id' => $program->getKey(), 'referrer_customer_id' => $customer->getKey(), 'referred_customer_id' => null],
            ['business_id' => $business->getKey(), 'public_token' => Str::random(40), 'referral_code' => Str::upper(Str::random(8)), 'status' => 'shared'],
        );
    }

    public function qualifyPaidOrder(Business $business, Order $order): ?Referral
    {
        if (! $order->referral_code || ! $order->customer_id || $order->payment_status !== 'paid') {
            return null;
        }
        $referral = Referral::where('business_id', $business->getKey())->where('referral_code', Str::upper($order->referral_code))->first();
        if (! $referral || $referral->referrer_customer_id === $order->customer_id || $referral->status === 'rewarded') {
            return null;
        }
        $program = $referral->program;
        if ($program->status !== 'active' || (float) $order->grand_total < (float) $program->minimum_order) {
            return null;
        }
        if ($business->orders()->where('customer_id', $order->customer_id)->where('payment_status', 'paid')->whereKeyNot($order->getKey())->exists()) {
            $referral->update(['fraud_status' => 'ineligible_existing_customer', 'status' => 'rejected']);

            return $referral;
        }
        $referral->update(['referred_customer_id' => $order->customer_id, 'qualifying_order_id' => $order->getKey(), 'qualified_at' => now(), 'reward_available_at' => now()->addDays($program->refund_wait_days), 'status' => 'qualified']);
        if ($program->refund_wait_days === 0) {
            $this->release($business, $referral);
        }

        return $referral->fresh();
    }

    public function release(Business $business, Referral $referral): Referral
    {
        abort_unless($referral->business_id === $business->getKey(), 404);
        if ($referral->status !== 'qualified' || $referral->reward_available_at?->isFuture()) {
            return $referral;
        }

        return DB::transaction(function () use ($business, $referral) {
            $referral = Referral::where('business_id', $business->getKey())->lockForUpdate()->findOrFail($referral->getKey());
            if ($referral->status === 'rewarded') {
                return $referral;
            }
            $program = $referral->program;
            foreach ([[$referral->referrer_customer_id, (float) $program->referrer_reward, 'referrer'], [$referral->referred_customer_id, (float) $program->new_customer_reward, 'new_customer']] as [$customerId, $reward, $side]) {
                if (! $customerId || $reward <= 0) {
                    continue;
                }
                $loyalty = $business->loyaltyPrograms()->where('status', 'active')->first();
                if (! $loyalty) {
                    continue;
                }
                $account = LoyaltyAccount::firstOrCreate(['loyalty_program_id' => $loyalty->getKey(), 'customer_id' => $customerId], ['business_id' => $business->getKey(), 'public_token' => Str::random(40)]);
                $key = "referral:{$referral->getKey()}:{$side}";
                if (LoyaltyTransaction::where('business_id', $business->getKey())->where('idempotency_key', $key)->exists()) {
                    continue;
                }
                $account->update(['points_balance' => (float) $account->points_balance + $reward]);
                LoyaltyTransaction::create(['business_id' => $business->getKey(), 'loyalty_account_id' => $account->getKey(), 'order_id' => $referral->qualifying_order_id, 'idempotency_key' => $key, 'transaction_type' => 'referral_reward', 'points' => $reward, 'balance_after' => $account->points_balance, 'description' => 'Referral reward']);
            }
            $referral->update(['status' => 'rewarded', 'rewarded_at' => now()]);

            return $referral;
        });
    }

    public function releaseDue(Business $business): int
    {
        $count = 0;
        Referral::where('business_id', $business->getKey())
            ->where('status', 'qualified')
            ->where('reward_available_at', '<=', now())
            ->orderBy('id')
            ->each(function (Referral $referral) use ($business, &$count): void {
                if ($this->release($business, $referral)->status === 'rewarded') {
                    $count++;
                }
            });

        return $count;
    }
}
