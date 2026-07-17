<?php

namespace App\Http\Controllers;

use App\Models\CustomerCreditTransaction;
use App\Services\AuditLogger;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CustomerOperationsController extends Controller
{
    public function storeGroup(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('customer_groups')->where('business_id', $business->getKey())], 'description' => ['nullable', 'string', 'max:500'], 'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/']]);
        $business->customerGroups()->create([...$validated, 'color' => $validated['color'] ?? '#FE851D']);

        return back()->with('success', 'Customer group added.');
    }

    public function storeTag(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:50', Rule::unique('customer_tags')->where('business_id', $business->getKey())], 'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/']]);
        $business->customerTags()->create([...$validated, 'color' => $validated['color'] ?? '#040B26']);

        return back()->with('success', 'Customer tag added.');
    }

    public function syncLabels(Request $request, string $customer, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->customers()->findOrFail($customer);
        $validated = $request->validate([
            'group_ids' => ['array'], 'group_ids.*' => [Rule::exists('customer_groups', 'id')->where('business_id', $business->getKey())],
            'tag_ids' => ['array'], 'tag_ids.*' => [Rule::exists('customer_tags', 'id')->where('business_id', $business->getKey())],
        ]);
        $groupIds = collect($validated['group_ids'] ?? [])->mapWithKeys(fn ($id) => [$id => ['business_id' => $business->getKey()]])->all();
        $tagIds = collect($validated['tag_ids'] ?? [])->mapWithKeys(fn ($id) => [$id => ['business_id' => $business->getKey()]])->all();
        $item->groups()->sync($groupIds);
        $item->tags()->sync($tagIds);
        $auditLogger->log('customer.labels_updated', $business, $request->user(), $item, newValues: ['group_ids' => array_keys($groupIds), 'tag_ids' => array_keys($tagIds)]);

        return back()->with('success', 'Customer groups and tags updated.');
    }

    public function applyCredit(Request $request, string $customer, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->customers()->findOrFail($customer);
        $validated = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:99999999999.99'], 'type' => ['required', Rule::in(['credit', 'debit'])], 'notes' => ['nullable', 'string', 'max:1000']]);
        $transaction = DB::transaction(function () use ($business, $item, $validated, $request) {
            $last = CustomerCreditTransaction::where('business_id', $business->getKey())->where('customer_id', $item->getKey())->lockForUpdate()->latest('id')->first();
            $balance = (float) ($last?->balance_after ?? 0) + ($validated['type'] === 'credit' ? (float) $validated['amount'] : -(float) $validated['amount']);
            if ($balance < 0) {
                abort(422, 'The debit exceeds the available customer credit.');
            }

            return $item->creditTransactions()->create(['business_id' => $business->getKey(), ...$validated, 'balance_after' => $balance, 'reference' => 'CRD-'.Str::upper(Str::random(10)), 'created_by' => $request->user()->getKey()]);
        });
        $auditLogger->log('customer.credit_'.$validated['type'], $business, $request->user(), $transaction, newValues: ['customer_id' => $item->getKey(), 'amount' => $validated['amount'], 'balance_after' => $transaction->balance_after]);

        return back()->with('success', 'Customer credit updated.');
    }
}
