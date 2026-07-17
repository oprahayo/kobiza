<?php

namespace App\Services;

use App\Models\Business;
use App\Models\InventoryBalance;

class AttentionService
{
    public function alerts(Business $business): array
    {
        $alerts = collect();
        $overdue = $business->invoices()->whereDate('due_date', '<', today())->where('balance_total', '>', 0)->whereNotIn('status', ['draft', 'cancelled'])->count();
        if ($overdue) {
            $alerts->push($this->item('overdue_invoices', 'high', "{$overdue} overdue invoice".($overdue === 1 ? '' : 's'), 'Collect payment or send a reminder.', route('invoices.index', ['status' => 'overdue'])));
        }
        $low = InventoryBalance::where('business_id', $business->getKey())->whereColumn('quantity', '<=', 'low_stock_threshold')->count();
        if ($low) {
            $alerts->push($this->item('low_stock', 'normal', "{$low} low-stock item".($low === 1 ? '' : 's'), 'Restock or adjust the location quantity.', route('inventory.alerts')));
        }
        $failed = $business->payments()->whereIn('status', ['failed', 'reversed'])->count();
        if ($failed) {
            $alerts->push($this->item('failed_payments', 'high', "{$failed} failed payment".($failed === 1 ? '' : 's'), 'Review and contact the customer.', route('payments.index', ['status' => 'failed'])));
        }
        $proof = $business->payments()->whereIn('status', ['pending', 'under_review'])->whereNotNull('proof_path')->count();
        if ($proof) {
            $alerts->push($this->item('proof_review', 'high', "{$proof} transfer proof".($proof === 1 ? '' : 's').' to review', 'Confirm or reject the submitted proof.', route('payments.index', ['status' => 'under_review'])));
        }
        $pending = $business->orders()->whereIn('status', ['pending', 'awaiting_payment'])->count();
        if ($pending) {
            $alerts->push($this->item('pending_orders', 'normal', "{$pending} pending order".($pending === 1 ? '' : 's'), 'Confirm payment or continue fulfilment.', route('orders.index', ['status' => 'pending'])));
        }
        $tables = $business->tableSessions()->where('status', 'open')->where('balance_total', '>', 0)->count();
        if ($tables) {
            $alerts->push($this->item('open_tables', 'high', "{$tables} open table balance".($tables === 1 ? '' : 's'), 'Collect payment before closing the session.', route('hospitality.index')));
        }
        $shifts = $business->cashierShifts()->where(fn ($q) => $q->where('status', 'open')->where('opened_at', '<', now()->subHours(16))->orWhere('approval_required', true)->whereNull('approved_at'))->count();
        if ($shifts) {
            $alerts->push($this->item('shift_problems', 'high', "{$shifts} cashier shift issue".($shifts === 1 ? '' : 's'), 'Close the long-running shift or approve its cash difference.', route('finance.shifts.index')));
        }
        $subscriptionDate = $business->subscription?->trial_ends_at ?? $business->subscription?->renews_at ?? $business->subscription?->ends_at;
        if ($subscriptionDate && $subscriptionDate->between(now(), now()->addDays(7))) {
            $alerts->push($this->item('subscription_expiry', 'normal', 'Subscription action required', 'Your '.$business->subscription->plan_name.' plan expires '.$subscriptionDate->diffForHumans().'.', route('profile.edit')));
        }

        return $alerts->values()->all();
    }

    private function item(string $type, string $priority, string $title, string $message, string $url): array
    {
        return compact('type', 'priority', 'title', 'message', 'url');
    }
}
