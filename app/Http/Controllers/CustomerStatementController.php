<?php

namespace App\Http\Controllers;

use App\Mail\CustomerStatementMail;
use App\Services\AuditLogger;
use App\Services\CustomerStatementService;
use App\Support\CurrentBusiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CustomerStatementController extends Controller
{
    public function show(Request $request, string $customer, CurrentBusiness $currentBusiness, CustomerStatementService $statements): Response
    {
        [$business, $item, $from, $to] = $this->context($request, $customer, $currentBusiness);

        return Inertia::render('Customers/Statement', [
            'customer' => $item->only(['id', 'name', 'company_name', 'email', 'phone', 'whatsapp']),
            'statement' => $statements->build($business, $item, $from, $to),
            'filters' => ['from' => $from?->toDateString(), 'to' => $to?->toDateString()],
            'currency' => $business->currency,
        ]);
    }

    public function pdf(Request $request, string $customer, CurrentBusiness $currentBusiness, CustomerStatementService $statements): SymfonyResponse
    {
        [$business, $item, $from, $to] = $this->context($request, $customer, $currentBusiness);

        return Pdf::loadView('pdf.customer-statement', ['business' => $business, 'customer' => $item, 'statement' => $statements->build($business, $item, $from, $to), 'from' => $from, 'to' => $to])
            ->setPaper('a4')->download('kobiza-statement-'.Str::slug($item->name).'-'.today()->format('Y-m-d').'.pdf');
    }

    public function createLink(Request $request, string $customer, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->customers()->findOrFail($customer);
        $validated = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:90']]);
        $link = $item->statementLinks()->create(['business_id' => $business->getKey(), 'public_token' => Str::random(64), 'date_from' => $validated['from'] ?? null, 'date_to' => $validated['to'] ?? null, 'expires_at' => now()->addDays($validated['expires_in_days'] ?? 30), 'created_by' => $request->user()->getKey()]);
        $auditLogger->log('customer.statement_link_created', $business, $request->user(), $link, newValues: ['expires_at' => $link->expires_at]);

        return back()->with('success', 'Secure statement link created: '.route('public.statements.show', $link->public_token));
    }

    public function email(Request $request, string $customer, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->customers()->findOrFail($customer);
        $email = $request->validate(['email' => ['nullable', 'email']])['email'] ?? $item->email;
        if (! $email) {
            return back()->with('error', 'Add a customer email address before sending a statement.');
        }
        $link = $item->statementLinks()->create(['business_id' => $business->getKey(), 'public_token' => Str::random(64), 'expires_at' => now()->addDays(30), 'created_by' => $request->user()->getKey()]);
        Mail::to($email)->send(new CustomerStatementMail($link));
        $auditLogger->log('customer.statement_emailed', $business, $request->user(), $item, newValues: ['email' => $email]);

        return back()->with('success', 'Statement emailed to '.$email.'.');
    }

    public function whatsapp(Request $request, string $customer, CurrentBusiness $currentBusiness): SymfonyResponse
    {
        $business = $currentBusiness->get();
        $item = $business->customers()->findOrFail($customer);
        $link = $item->statementLinks()->create(['business_id' => $business->getKey(), 'public_token' => Str::random(64), 'expires_at' => now()->addDays(30), 'created_by' => $request->user()->getKey()]);
        $phone = preg_replace('/\D+/', '', $item->whatsapp ?: $item->phone ?: '');

        return Inertia::location('https://wa.me/'.$phone.'?text='.rawurlencode('Your account statement from '.$business->name.': '.route('public.statements.show', $link->public_token)));
    }

    private function context(Request $request, string $customer, CurrentBusiness $currentBusiness): array
    {
        $validated = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $business = $currentBusiness->get();
        $item = $business->customers()->findOrFail($customer);

        return [$business, $item, isset($validated['from']) ? now()->parse($validated['from'])->startOfDay() : null, isset($validated['to']) ? now()->parse($validated['to'])->endOfDay() : null];
    }
}
