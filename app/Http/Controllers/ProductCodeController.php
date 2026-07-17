<?php

namespace App\Http\Controllers;

use App\Models\QrScanEvent;
use App\Services\CodeService;
use App\Support\CurrentBusiness;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProductCodeController extends Controller
{
    public function barcode(string $product, CurrentBusiness $currentBusiness, CodeService $codes): Response
    {
        $item = $currentBusiness->get()->products()->findOrFail($product);
        $value = $item->barcode ?: $item->sku;
        abort_unless($value, 404);

        return response($codes->barcodeSvg($value, $item->barcode_type), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="'.$item->sku.'-barcode.svg"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function qr(string $product, CurrentBusiness $currentBusiness, CodeService $codes): Response
    {
        $item = $currentBusiness->get()->products()->findOrFail($product);

        return response($codes->qrSvg(route('public.products.scan', $item->public_token)), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="'.$item->sku.'-product-qr.svg"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function variantBarcode(string $product, string $variant, CurrentBusiness $currentBusiness, CodeService $codes): Response
    {
        $item = $currentBusiness->get()->products()->findOrFail($product);
        $variation = $item->variants()->findOrFail($variant);
        $value = $variation->barcode ?: $variation->sku;
        abort_unless($value, 404);

        return response($codes->barcodeSvg($value, $variation->barcode_type), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="'.$variation->sku.'-barcode.svg"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function labels(Request $request, string $product, CurrentBusiness $currentBusiness, CodeService $codes): View
    {
        $validated = $request->validate([
            'format' => ['nullable', Rule::in(['single', 'a4', 'thermal', 'custom'])],
            'copies' => ['nullable', 'integer', 'min:1', 'max:100'],
            'width' => ['nullable', 'numeric', 'min:25', 'max:210'],
            'height' => ['nullable', 'numeric', 'min:15', 'max:297'],
        ]);
        $item = $currentBusiness->get()->products()->findOrFail($product);
        $value = $item->barcode ?: $item->sku;
        abort_unless($value, 404);

        return view('codes.product-labels', [
            'product' => $item,
            'labelName' => $item->name,
            'barcodeValue' => $value,
            'barcode' => $codes->barcodeSvg($value, $item->barcode_type),
            'format' => $validated['format'] ?? 'single',
            'copies' => $validated['copies'] ?? (($validated['format'] ?? null) === 'a4' ? 30 : 1),
            'width' => $validated['width'] ?? 50,
            'height' => $validated['height'] ?? 30,
        ]);
    }

    public function variantLabels(Request $request, string $product, string $variant, CurrentBusiness $currentBusiness, CodeService $codes): View
    {
        $validated = $request->validate([
            'format' => ['nullable', Rule::in(['single', 'a4', 'thermal', 'custom'])],
            'copies' => ['nullable', 'integer', 'min:1', 'max:100'],
            'width' => ['nullable', 'numeric', 'min:25', 'max:210'],
            'height' => ['nullable', 'numeric', 'min:15', 'max:297'],
        ]);
        $item = $currentBusiness->get()->products()->findOrFail($product);
        $variation = $item->variants()->findOrFail($variant);
        $value = $variation->barcode ?: $variation->sku;
        abort_unless($value, 404);

        return view('codes.product-labels', [
            'product' => $item,
            'labelName' => $item->name.' · '.$variation->name,
            'barcodeValue' => $value,
            'barcode' => $codes->barcodeSvg($value, $variation->barcode_type),
            'format' => $validated['format'] ?? 'single',
            'copies' => $validated['copies'] ?? (($validated['format'] ?? null) === 'a4' ? 30 : 1),
            'width' => $validated['width'] ?? 50,
            'height' => $validated['height'] ?? 30,
        ]);
    }

    public function centre(CurrentBusiness $currentBusiness): InertiaResponse
    {
        $business = $currentBusiness->get();

        return Inertia::render('Codes/Index', [
            'store' => [
                'name' => $business->name,
                'public_url' => route('public.store.show', $business->public_token),
                'qr_url' => route('codes.store.qr'),
            ],
            'products' => $business->products()->where('status', 'active')->latest()->limit(50)->get(['id', 'name', 'sku', 'public_token', 'qr_scan_count'])->map(fn ($product) => [
                ...$product->toArray(),
                'public_url' => route('public.products.show', $product->public_token),
                'qr_url' => route('products.codes.qr', $product),
                'barcode_url' => route('products.codes.barcode', $product),
            ]),
            'invoices' => $business->invoices()->latest()->limit(30)->get(['id', 'invoice_number', 'status', 'balance_total', 'public_token'])->map(fn ($invoice) => [
                ...$invoice->toArray(),
                'public_url' => route('public.invoices.show', $invoice->public_token),
                'qr_url' => route('codes.invoices.qr', $invoice),
            ]),
            'receipts' => $business->receipts()->latest()->limit(30)->get(['id', 'receipt_number', 'amount', 'public_token'])->map(fn ($receipt) => [
                ...$receipt->toArray(),
                'public_url' => route('public.receipts.show', $receipt->public_token),
                'qr_url' => route('codes.receipts.qr', $receipt),
            ]),
            'currency' => $business->currency,
            'analytics' => [
                'total_scans' => QrScanEvent::where('business_id', $business->getKey())->count(),
                'added_to_cart' => QrScanEvent::where('business_id', $business->getKey())->whereNotNull('added_to_cart_at')->count(),
                'orders' => QrScanEvent::where('business_id', $business->getKey())->whereNotNull('order_id')->distinct()->count('order_id'),
                'by_type' => QrScanEvent::where('business_id', $business->getKey())->selectRaw('qr_type, count(*) as total')->groupBy('qr_type')->pluck('total', 'qr_type'),
                'by_device' => QrScanEvent::where('business_id', $business->getKey())->selectRaw('device_category, count(*) as total')->groupBy('device_category')->pluck('total', 'device_category'),
            ],
        ]);
    }

    public function storeQr(CurrentBusiness $currentBusiness, CodeService $codes): Response
    {
        $business = $currentBusiness->get();

        return $this->qrResponse($codes, route('public.store.scan', $business->public_token), 'kobiza-store-qr.svg');
    }

    public function storeTemplate(Request $request, string $template, CurrentBusiness $currentBusiness, CodeService $codes): View
    {
        abort_unless(in_array($template, ['business-card', 'product-label', 'a4', 'social-post', 'table-card'], true), 404);
        $business = $currentBusiness->get();

        return view('codes.store-template', [
            'business' => $business,
            'template' => $template,
            'qr' => $codes->qrSvg(route('public.store.scan', $business->public_token)),
            'publicUrl' => route('public.store.show', $business->public_token),
        ]);
    }

    public function invoiceQr(string $invoice, CurrentBusiness $currentBusiness, CodeService $codes): Response
    {
        $item = $currentBusiness->get()->invoices()->findOrFail($invoice);

        return $this->qrResponse($codes, route('public.invoices.scan', $item->public_token), $item->invoice_number.'-payment-qr.svg');
    }

    public function receiptQr(string $receipt, CurrentBusiness $currentBusiness, CodeService $codes): Response
    {
        $item = $currentBusiness->get()->receipts()->findOrFail($receipt);

        return $this->qrResponse($codes, route('public.receipts.scan', $item->public_token), $item->receipt_number.'-verification-qr.svg');
    }

    private function qrResponse(CodeService $codes, string $url, string $filename): Response
    {
        return response($codes->qrSvg($url), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
