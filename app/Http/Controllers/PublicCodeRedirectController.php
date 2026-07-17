<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\QrScanEvent;
use App\Models\Receipt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicCodeRedirectController extends Controller
{
    public function invoice(Request $request, string $token): RedirectResponse
    {
        $invoice = Invoice::with('business')->where('public_token', $token)->firstOrFail();
        abort_if($invoice->business->status !== 'active' || in_array($invoice->status, ['draft', 'cancelled'], true), 404);
        $this->record($request, $invoice->business_id, 'invoice', $invoice);

        return redirect()->route('public.invoices.show', $token);
    }

    public function receipt(Request $request, string $token): RedirectResponse
    {
        $receipt = Receipt::with('business')->where('public_token', $token)->firstOrFail();
        abort_if($receipt->business->status !== 'active', 404);
        $this->record($request, $receipt->business_id, 'receipt', $receipt);

        return redirect()->route('public.receipts.show', $token);
    }

    private function record(Request $request, int $businessId, string $type, $model): void
    {
        $agent = Str::lower((string) $request->userAgent());
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        QrScanEvent::create([
            'business_id' => $businessId, 'qr_type' => $type,
            'scannable_type' => $model->getMorphClass(), 'scannable_id' => $model->getKey(),
            'session_token' => hash('sha256', session()->getId()),
            'referrer_host' => is_string($host) ? Str::limit($host, 255, '') : null,
            'device_category' => str_contains($agent, 'mobile') ? 'phone' : (str_contains($agent, 'tablet') || str_contains($agent, 'ipad') ? 'tablet' : 'desktop'),
        ]);
    }
}
