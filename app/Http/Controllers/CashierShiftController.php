<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CashierShiftController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Finance/Shifts', [
            'shifts' => $business->cashierShifts()->with(['user:id,name', 'location:id,name', 'approver:id,name'])->latest('opened_at')->paginate(25),
            'activeShift' => $business->cashierShifts()->where('user_id', $request->user()->getKey())->where('status', 'open')->with('location:id,name')->first(),
            'locations' => $business->locations()->where('status', 'active')->orderByDesc('is_default_pos')->get(['id', 'name']),
            'currency' => $business->currency,
        ]);
    }

    public function open(Request $request, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'opening_cash' => ['required', 'numeric', 'min:0', 'max:99999999999.99']]);
        if ($business->cashierShifts()->where('user_id', $request->user()->getKey())->where('status', 'open')->exists()) {
            return back()->with('error', 'Close your current shift before opening another.');
        }
        $shift = $business->cashierShifts()->create([...$validated, 'user_id' => $request->user()->getKey(), 'public_token' => Str::random(40), 'opened_at' => now()]);
        $auditLogger->log('cashier_shift.opened', $business, $request->user(), $shift, newValues: $validated);

        return back()->with('success', 'Cashier shift opened.');
    }

    public function close(Request $request, string $shift, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->cashierShifts()->where('status', 'open')->findOrFail($shift);
        abort_unless($item->user_id === $request->user()->getKey() || $request->user()->hasBusinessPermission($business, 'view_revenue'), 403);
        $validated = $request->validate(['actual_closing_cash' => ['required', 'numeric', 'min:0', 'max:99999999999.99'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $payments = $business->payments()->with(['order:id,location_id', 'allocations.invoice:id,location_id'])->where('status', 'confirmed')->where('recorded_by', $item->user_id)->whereBetween('payment_date', [$item->opened_at, now()])->get()->filter(fn ($payment) => ($payment->order?->location_id ?? $payment->allocations->first()?->invoice?->location_id) === $item->location_id);
        $breakdown = $payments->groupBy('method')->map(fn ($rows) => round((float) $rows->sum('amount'), 2))->all();
        $expected = round((float) $item->opening_cash + (float) ($breakdown['cash'] ?? 0), 2);
        $difference = round((float) $validated['actual_closing_cash'] - $expected, 2);
        $item->update([...$validated, 'payment_breakdown' => $breakdown, 'expected_closing_cash' => $expected, 'cash_difference' => $difference, 'approval_required' => abs($difference) > 0.009, 'status' => abs($difference) > 0.009 ? 'awaiting_approval' : 'closed', 'closed_at' => now()]);
        $auditLogger->log('cashier_shift.closed', $business, $request->user(), $item, newValues: ['expected' => $expected, 'actual' => $validated['actual_closing_cash'], 'difference' => $difference]);

        return back()->with('success', abs($difference) > 0.009 ? 'Shift closed and sent for manager approval.' : 'Shift closed and balanced.');
    }

    public function approve(Request $request, string $shift, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        abort_unless($request->user()->hasBusinessPermission($business, 'view_revenue'), 403);
        $item = $business->cashierShifts()->where('approval_required', true)->findOrFail($shift);
        abort_if($item->user_id === $request->user()->getKey(), 403, 'A different authorised manager must approve this shift.');
        $item->update(['status' => 'closed', 'approved_by' => $request->user()->getKey(), 'approved_at' => now()]);
        $auditLogger->log('cashier_shift.approved', $business, $request->user(), $item, newValues: ['difference' => $item->cash_difference]);

        return back()->with('success', 'Cash difference approved.');
    }
}
