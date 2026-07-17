<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ServicePointQrCode;
use App\Services\HospitalityOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PublicHospitalityController extends Controller
{
    public function scan(Request $request, string $token): RedirectResponse
    {
        $qr = ServicePointQrCode::with(['servicePoint.business.hospitalityProfile', 'servicePoint.area'])->where('public_token', $token)->where('status', 'active')->firstOrFail();
        $point = $qr->servicePoint;
        abort_unless($point->status !== 'inactive' && $point->business->status === 'active' && $point->business->hospitalityProfile?->enabled, 404);
        $qr->increment('scan_count');
        $qr->update(['last_scanned_at' => now()]);
        session(['kobiza.hospitality.'.$point->business->public_token => ['service_point_id' => $point->getKey(), 'scanned_at' => now()->toISOString()]]);
        $point->events()->create(['business_id' => $point->business_id, 'event_type' => 'qr.scanned', 'data' => ['referrer' => parse_url((string) $request->headers->get('referer'), PHP_URL_HOST)]]);

        return redirect()->route('public.store.show', $point->business->public_token)->with('success', "Ordering for {$point->code}.");
    }

    public function request(Request $request, string $token, HospitalityOrderService $service): RedirectResponse
    {
        $order = Order::with(['business', 'servicePoint', 'tableSession'])->where('public_token', $token)->whereNotNull('table_session_id')->firstOrFail();
        abort_unless($order->tableSession?->status === 'open', 404);
        $validated = $request->validate(['type' => ['required', Rule::in(['waiter', 'bill'])], 'note' => ['nullable', 'string', 'max:300']]);
        $service->request($order->business, $order, $validated['type'], $validated['note'] ?? null);

        return back()->with('success', $validated['type'] === 'bill' ? 'Your bill request was sent.' : 'A waiter has been notified.');
    }
}
