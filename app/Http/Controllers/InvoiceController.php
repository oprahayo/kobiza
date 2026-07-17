<?php

namespace App\Http\Controllers;

use App\Mail\InvoiceMail;
use App\Models\Product;
use App\Services\CodeService;
use App\Services\InvoiceService;
use App\Support\CurrentBusiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class InvoiceController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $invoices = $business->invoices()->with('customer:id,name,company_name')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = '%'.$request->string('search').'%';
                $query->where(fn ($query) => $query->where('invoice_number', 'like', $search)->orWhereHas('customer', fn ($query) => $query->where('name', 'like', $search)->orWhere('company_name', 'like', $search)));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()->paginate(20)->withQueryString();

        return Inertia::render('Invoices/Index', [
            'invoices' => $invoices,
            'filters' => $request->only(['search', 'status']),
            'summary' => [
                'total' => (float) $business->invoices()->whereNotIn('status', ['draft', 'cancelled'])->sum('grand_total'),
                'paid' => (float) $business->invoices()->sum('paid_total'),
                'outstanding' => (float) $business->invoices()->whereNotIn('status', ['draft', 'cancelled'])->sum('balance_total'),
                'overdue' => (float) $business->invoices()->whereDate('due_date', '<', today())->where('balance_total', '>', 0)->sum('balance_total'),
            ],
            'currency' => $business->currency,
        ]);
    }

    public function create(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Invoices/Create', [
            ...$this->formData($business),
            'selectedCustomerId' => $request->integer('customer') ?: null,
            'defaults' => [
                'issue_date' => today()->toDateString(),
                'due_date' => today()->addDays(7)->toDateString(),
                'location_id' => $business->locations()->where('status', 'active')->orderByDesc('is_default_pos')->value('id'),
                'currency' => $business->currency,
                'payment_instructions' => $business->payment_instructions,
            ],
        ]);
    }

    public function store(Request $request, CurrentBusiness $currentBusiness, InvoiceService $invoices): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate($this->rules($business->getKey()));
        $invoice = $invoices->create($business, $request->user(), $validated);

        return redirect()->route('invoices.show', $invoice)->with('success', $invoice->status === 'draft' ? 'Invoice draft saved.' : 'Invoice created. You can now share it or record payment.');
    }

    public function fromOrder(Request $request, string $order, CurrentBusiness $currentBusiness, InvoiceService $invoices): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->orders()->findOrFail($order);
        $invoice = $invoices->createFromOrder($business, $item, $request->user());

        return redirect()->route('invoices.show', $invoice)->with('success', 'Invoice created from order.');
    }

    public function show(string $invoice, CurrentBusiness $currentBusiness, CodeService $codes): Response
    {
        $business = $currentBusiness->get();
        $item = $business->invoices()->with(['customer', 'location', 'order', 'items', 'activities.user', 'allocations.payment.receipt', 'reminderSchedules' => fn ($query) => $query->latest(), 'reminderLogs' => fn ($query) => $query->latest()->limit(20)])->findOrFail($invoice);

        return Inertia::render('Invoices/Show', [
            'invoice' => $item,
            'business' => $business->only(['name', 'email', 'phone', 'whatsapp', 'bank_name', 'bank_account_name', 'bank_account_number', 'registered_name', 'cac_number', 'tin', 'cac_entity_type', 'cac_verified_at']),
            'publicUrl' => route('public.invoices.show', $item->public_token),
            'qrDataUri' => $codes->qrDataUri(route('public.invoices.show', $item->public_token)),
            'currency' => $business->currency,
        ]);
    }

    public function pdf(string $invoice, CurrentBusiness $currentBusiness, CodeService $codes): SymfonyResponse
    {
        $business = $currentBusiness->get();
        $item = $business->invoices()->with(['customer', 'location', 'items'])->findOrFail($invoice);

        return Pdf::loadView('pdf.invoice', [
            'invoice' => $item,
            'business' => $business,
            'qr' => $codes->qrDataUri(route('public.invoices.show', $item->public_token), 180),
        ])->setPaper('a4')->download($item->invoice_number.'.pdf');
    }

    public function email(Request $request, string $invoice, CurrentBusiness $currentBusiness, InvoiceService $invoices): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->invoices()->with(['customer', 'items'])->findOrFail($invoice);
        $email = $request->validate(['email' => ['nullable', 'email', 'max:255']])['email'] ?? $item->customer?->email;
        if (! $email) {
            return back()->with('error', 'Add a customer email address before sending this invoice.');
        }
        Mail::to($email)->send(new InvoiceMail($item));
        $invoices->markSent($item, $business, $request->user(), 'email');

        return back()->with('success', 'Invoice emailed to '.$email.'.');
    }

    public function whatsapp(Request $request, string $invoice, CurrentBusiness $currentBusiness, InvoiceService $invoices): SymfonyResponse
    {
        $business = $currentBusiness->get();
        $item = $business->invoices()->with('customer')->findOrFail($invoice);
        $phone = preg_replace('/\D+/', '', $item->customer?->whatsapp ?: $item->customer?->phone ?: '');
        $message = "Hello, your invoice {$item->invoice_number} for {$item->currency} ".number_format((float) $item->grand_total, 2).' is ready: '.route('public.invoices.show', $item->public_token);
        $invoices->markSent($item, $business, $request->user(), 'whatsapp');

        return Inertia::location('https://wa.me/'.$phone.'?text='.rawurlencode($message));
    }

    private function formData($business): array
    {
        return [
            'customers' => $business->customers()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'company_name', 'phone', 'email']),
            'locations' => $business->locations()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'products' => $business->products()->with('variants')->where('status', 'active')->orderBy('name')->get()->map(fn (Product $product) => [
                'id' => $product->getKey(),
                'name' => $product->name,
                'sku' => $product->sku,
                'selling_price' => $product->selling_price,
                'tax_rate' => $product->tax_rate,
                'has_variations' => $product->has_variations,
                'variants' => $product->variants->where('status', 'active')->map(fn ($variant) => ['id' => $variant->getKey(), 'name' => $variant->name, 'selling_price' => $variant->selling_price]),
            ]),
            'currency' => $business->currency,
        ];
    }

    private function rules(int $businessId): array
    {
        return [
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('business_id', $businessId)->whereNull('deleted_at')],
            'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $businessId)],
            'issue_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'shipping_total' => ['nullable', 'numeric', 'min:0', 'max:99999999999.99'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'terms' => ['nullable', 'string', 'max:3000'],
            'payment_instructions' => ['nullable', 'string', 'max:3000'],
            'save_as_draft' => ['required', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $businessId)->whereNull('deleted_at')],
            'items.*.product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $businessId)->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999.999'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:99999999999.99'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
        ];
    }
}
