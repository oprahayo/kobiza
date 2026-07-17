<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CacApplication;
use App\Models\CacProviderEvent;
use App\Models\CacProviderSetting;
use App\Models\CacService;
use App\Models\CacTransaction;
use App\Models\CacVerification;
use App\Services\AuditLogger;
use App\Services\Cac\CacReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CacAdminController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Cac/Index', [
            'metrics' => ['applications' => CacApplication::count(), 'verifications' => CacVerification::count(), 'queried' => CacApplication::where('status', 'needs_correction')->count(), 'paid_not_submitted' => CacApplication::whereNotNull('paid_at')->whereNull('submitted_at')->count(), 'callback_failures' => CacProviderEvent::where('processing_status', 'failed')->count(), 'reconciliation' => CacApplication::whereNotNull('next_reconcile_at')->where('next_reconcile_at', '<=', now())->count()],
            'services' => CacService::orderBy('service_type')->orderBy('name')->get(),
            'applications' => CacApplication::with('business:id,name')->latest()->limit(50)->get(),
            'events' => CacProviderEvent::where('processing_status', 'failed')->latest()->limit(30)->get(['id', 'event_reference', 'transaction_reference', 'event_type', 'error_message', 'created_at']),
            'transactions' => CacTransaction::with(['business:id,name', 'service:id,name'])->where('refundable_amount', '>', 0)->latest()->limit(30)->get(),
            'audit' => AuditLog::where('action', 'like', '%cac%')->latest()->limit(30)->get(['id', 'user_id', 'action', 'entity_type', 'entity_id', 'created_at']),
            'provider' => CacProviderSetting::where('provider', 'cac_vas')->first()?->only(['provider', 'feature_flags', 'enabled']),
            'liveIntegration' => (bool) config('cac.live'),
        ]);
    }

    public function service(Request $request, CacService $service, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate(['provider_cost' => ['required', 'numeric', 'min:0'], 'customer_price' => ['required', 'numeric', 'min:0'], 'tax_rate' => ['required', 'numeric', 'between:0,100'], 'refundable_amount' => ['required', 'numeric', 'min:0'], 'non_refundable_amount' => ['required', 'numeric', 'min:0'], 'enabled' => ['required', 'boolean']]);
        $old = $service->only(array_keys($validated));
        $service->update($validated);
        $auditLogger->log('admin.cac_service_updated', null, $request->user(), $service, $old, $validated);

        return back()->with('success', 'CAC service settings updated.');
    }

    public function provider(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate(['base_url' => ['nullable', 'url', 'max:500'], 'api_key' => ['nullable', 'string', 'max:500'], 'enabled' => ['required', 'boolean'], 'verification_enabled' => ['required', 'boolean'], 'registration_enabled' => ['required', 'boolean']]);
        $existing = CacProviderSetting::where('provider', 'cac_vas')->first();
        $credentials = $existing?->credentials ?? [];
        if (filled($validated['base_url'] ?? null)) {
            $credentials['base_url'] = $validated['base_url'];
        }
        if (filled($validated['api_key'] ?? null)) {
            $credentials['api_key'] = $validated['api_key'];
        }
        $setting = CacProviderSetting::updateOrCreate(['provider' => 'cac_vas'], ['credentials' => $credentials, 'feature_flags' => ['verification' => $validated['verification_enabled'], 'registration' => $validated['registration_enabled']], 'enabled' => $validated['enabled']]);
        $auditLogger->log('admin.cac_provider_updated', null, $request->user(), $setting, newValues: ['enabled' => $setting->enabled, 'feature_flags' => $setting->feature_flags]);

        return back()->with('success', 'CAC provider settings saved securely.');
    }

    public function reconcile(Request $request, ?string $reference, CacReconciliationService $reconciliation, AuditLogger $auditLogger): RedirectResponse
    {
        $application = $reference ? CacApplication::where('public_reference', $reference)->firstOrFail() : null;
        $result = $reconciliation->run($application);
        $auditLogger->log('admin.cac_reconciliation_run', null, $request->user(), $application ?? CacApplication::class, newValues: $result);

        return back()->with('success', "Reconciliation completed: {$result['processed']} processed, {$result['failed']} failed.");
    }

    public function retryEvent(Request $request, CacProviderEvent $event, CacReconciliationService $reconciliation, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless($event->application, 422);
        $event->update(['processing_status' => 'retrying', 'error_message' => null]);
        $result = $reconciliation->run($event->application);
        $event->update(['processing_status' => $result['failed'] ? 'failed' : 'processed', 'processed_at' => $result['failed'] ? null : now()]);
        $auditLogger->log('admin.cac_callback_retried', null, $request->user(), $event, newValues: $result);

        return back()->with('success', 'Callback retry completed.');
    }

    public function refund(Request $request, CacTransaction $transaction, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:'.$transaction->refundable_amount], 'reason' => ['required', 'string', 'max:500']]);
        abort_if($transaction->status === 'refunded', 422);
        $transaction->update(['status' => 'refunded']);
        $auditLogger->log('admin.cac_refund_recorded', $transaction->business, $request->user(), $transaction, newValues: $validated);

        return back()->with('success', 'Refund recorded for finance processing.');
    }
}
