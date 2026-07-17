<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\InvoiceReminderService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceReminderController extends Controller
{
    public function store(Request $request, string $invoice, CurrentBusiness $currentBusiness, InvoiceReminderService $reminders): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->invoices()->findOrFail($invoice);
        $validated = $request->validate(['timing' => ['required', Rule::in(['before_due', 'on_due', 'overdue', 'custom'])], 'offset_days' => ['nullable', 'integer', 'min:0', 'max:365'], 'channel' => ['required', Rule::in(['email', 'whatsapp', 'in_app'])], 'scheduled_for' => ['nullable', 'required_if:timing,custom', 'date', 'after:now']]);
        $reminders->schedule($business, $item, $request->user(), $validated);

        return back()->with('success', 'Payment reminder scheduled.');
    }

    public function toggle(Request $request, string $invoice, string $schedule, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->invoices()->findOrFail($invoice);
        $reminder = $item->reminderSchedules()->findOrFail($schedule);
        $validated = $request->validate(['status' => ['required', Rule::in(['scheduled', 'paused', 'cancelled'])]]);
        $reminder->update($validated);
        $auditLogger->log('invoice.reminder_status_changed', $business, $request->user(), $reminder, newValues: $validated);

        return back()->with('success', 'Reminder updated.');
    }

    public function send(Request $request, string $invoice, CurrentBusiness $currentBusiness, InvoiceReminderService $reminders): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->invoices()->with('customer')->findOrFail($invoice);
        $channel = $request->validate(['channel' => ['required', Rule::in(['email', 'in_app'])]])['channel'];
        $reminders->send($business, $item, $request->user(), null, $channel);

        return back()->with('success', 'Payment reminder sent.');
    }
}
