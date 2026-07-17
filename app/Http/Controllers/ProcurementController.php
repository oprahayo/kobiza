<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Services\ProcurementService;
use App\Support\CurrentBusiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ProcurementController extends Controller
{
    public function dashboard(CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Procurement/Index', ['metrics' => ['suppliers' => $business->suppliers()->where('status', 'active')->count(), 'open_orders' => $business->purchaseOrders()->whereIn('status', ['pending_approval', 'approved', 'partially_received'])->count(), 'pending_approval' => $business->purchaseOrders()->where('approval_status', 'pending')->count(), 'amount_owed' => (float) $business->suppliers()->sum('balance_cache'), 'overdue_bills' => $business->supplierBills()->whereIn('status', ['unpaid', 'partial', 'overdue'])->whereDate('due_date', '<', today())->count()], 'recentOrders' => $business->purchaseOrders()->with('supplier:id,name')->latest()->limit(8)->get(), 'currency' => $business->currency, 'approvalRules' => $business->purchaseApprovalRules()->latest()->get(), 'locations' => $business->locations()->where('status', 'active')->orderBy('name')->get(['id', 'name']), 'categories' => $business->categories()->orderBy('name')->get(['id', 'name']), 'roles' => $business->roles()->orderBy('name')->get(['code', 'name'])]);
    }

    public function orders(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $orders = $business->purchaseOrders()->with(['supplier:id,name', 'location:id,name'])->withCount('items')->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))->when($request->filled('search'), function ($q) use ($request) {
            $search = '%'.$request->string('search').'%';
            $q->where(fn ($x) => $x->where('purchase_order_number', 'like', $search)->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $search)));
        })->latest()->paginate(20)->withQueryString();

        return Inertia::render('Procurement/PurchaseOrders/Index', ['orders' => $orders, 'filters' => $request->only(['search', 'status']), 'currency' => $business->currency]);
    }

    public function createOrder(CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Procurement/PurchaseOrders/Create', $this->formOptions($business));
    }

    public function storeOrder(Request $request, CurrentBusiness $currentBusiness, ProcurementService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('business_id', $business->getKey())->where('status', 'active')], 'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())->where('status', 'active')], 'expected_delivery_date' => ['nullable', 'date', 'after_or_equal:today'], 'notes' => ['nullable', 'string', 'max:3000'], 'idempotency_key' => ['required', 'string', 'max:80'], 'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.quantity' => ['required', 'numeric', 'gt:0'], 'items.*.unit_cost' => ['required', 'numeric', 'min:0'], 'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100']]);
        $order = $service->createPurchaseOrder($business, $request->user(), $validated);

        return redirect()->route('procurement.purchase-orders.show', $order->public_token)->with('success', $order->approval_status === 'pending' ? 'Purchase order created and sent for approval.' : 'Purchase order created.');
    }

    public function showOrder(string $order, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $item = $business->purchaseOrders()->where('public_token', $order)->with(['supplier', 'location', 'creator:id,name', 'approver:id,name', 'items.product:id,name,sku,barcode', 'items.variant:id,name,sku,barcode', 'receipts.receiver:id,name', 'bills'])->firstOrFail();
        $activities = DB::table('procurement_activities')->where('business_id', $business->getKey())->where('subject_type', $item->getMorphClass())->where('subject_id', $item->getKey())->latest()->get();

        return Inertia::render('Procurement/PurchaseOrders/Show', ['order' => $item, 'activities' => $activities, 'currency' => $business->currency, 'shareUrl' => 'https://wa.me/?text='.rawurlencode("Purchase order {$item->purchase_order_number}: ".route('public.purchase-orders.pdf', $item->public_token))]);
    }

    public function approve(Request $request, string $order, CurrentBusiness $currentBusiness, ProcurementService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->purchaseOrders()->where('public_token', $order)->firstOrFail();
        $service->approve($business, $item, $request->user());

        return back()->with('success', 'Purchase order approved.');
    }

    public function reject(Request $request, string $order, CurrentBusiness $currentBusiness, ProcurementService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->purchaseOrders()->where('public_token', $order)->firstOrFail();
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $service->reject($business, $item, $request->user(), $validated['reason']);

        return back()->with('success', 'Purchase order rejected.');
    }

    public function cancel(Request $request, string $order, CurrentBusiness $currentBusiness, ProcurementService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->purchaseOrders()->where('public_token', $order)->firstOrFail();
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $service->cancel($business, $item, $request->user(), $validated['reason']);

        return back()->with('success', 'Purchase order cancelled.');
    }

    public function pdf(string $order, CurrentBusiness $currentBusiness): SymfonyResponse
    {
        $business = $currentBusiness->get();
        $item = $business->purchaseOrders()->where('public_token', $order)->with(['supplier', 'location', 'items'])->firstOrFail();

        return Pdf::loadView('pdf.purchase-order', compact('business', 'item'))->download('kobiza-'.$item->purchase_order_number.'.pdf');
    }

    public function publicPdf(string $order): SymfonyResponse
    {
        $item = PurchaseOrder::where('public_token', $order)->with(['business', 'supplier', 'location', 'items'])->firstOrFail();
        $business = $item->business;
        abort_if($business->status === 'suspended', 404);

        return Pdf::loadView('pdf.purchase-order', compact('business', 'item'))->stream('kobiza-'.$item->purchase_order_number.'.pdf');
    }

    public function email(Request $request, string $order, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->purchaseOrders()->where('public_token', $order)->with('supplier')->firstOrFail();
        $validated = $request->validate(['email' => ['nullable', 'email']]);
        $email = $validated['email'] ?? $item->supplier->email;
        if (! $email) {
            return back()->withErrors(['email' => 'Add the supplier email address first.']);
        } $pdf = Pdf::loadView('pdf.purchase-order', ['business' => $business, 'item' => $item->load(['location', 'items'])])->output();
        Mail::raw("Please find purchase order {$item->purchase_order_number} from {$business->name} attached.", fn ($message) => $message->to($email)->subject("Purchase order {$item->purchase_order_number}")->attachData($pdf, 'kobiza-'.$item->purchase_order_number.'.pdf', ['mime' => 'application/pdf']));

        return back()->with('success', 'Purchase order emailed.');
    }

    public function receivePage(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $order = null;
        if ($request->filled('order')) {
            $order = $business->purchaseOrders()->where('public_token', $request->string('order'))->with(['supplier:id,name', 'items.product:id,name,sku,barcode,has_variations', 'items.variant:id,name,sku,barcode'])->firstOrFail();
        }

        return Inertia::render('Procurement/Receive', [...$this->formOptions($business), 'order' => $order]);
    }

    public function receive(Request $request, CurrentBusiness $currentBusiness, ProcurementService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $order = null;
        if ($request->filled('purchase_order_token')) {
            $order = $business->purchaseOrders()->where('public_token', $request->string('purchase_order_token'))->firstOrFail();
        }
        $validated = $request->validate(['supplier_id' => ['required_without:purchase_order_token', Rule::exists('suppliers', 'id')->where('business_id', $business->getKey())], 'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'idempotency_key' => ['required', 'string', 'max:80'], 'excess_confirmed' => ['nullable', 'boolean'], 'create_bill' => ['nullable', 'boolean'], 'due_date' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:3000'], 'items' => ['required', 'array', 'min:1'], 'items.*.purchase_order_item_id' => ['nullable', 'integer'], 'items.*.product_id' => ['nullable', Rule::exists('products', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.substitute_product_id' => ['nullable', Rule::exists('products', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.substitute_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.received_now' => ['required', 'numeric', 'gt:0'], 'items.*.damaged_quantity' => ['nullable', 'numeric', 'min:0'], 'items.*.rejected_quantity' => ['nullable', 'numeric', 'min:0'], 'items.*.unit_cost' => ['nullable', 'numeric', 'min:0']]);
        $receipt = $service->receive($business, $request->user(), $validated, $order);

        return redirect()->route('procurement.receipts.show', $receipt->public_token)->with('success', 'Stock received and inventory updated.');
    }

    public function receipt(string $receipt, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $item = $business->stockReceipts()->where('public_token', $receipt)->with(['supplier', 'location', 'receiver:id,name', 'purchaseOrder:id,public_token,purchase_order_number', 'items.product:id,name,sku', 'items.variant:id,name,sku'])->firstOrFail();

        return Inertia::render('Procurement/ReceiptShow', ['receipt' => $item, 'currency' => $business->currency]);
    }

    public function quickRestockPage(CurrentBusiness $currentBusiness): Response
    {
        return Inertia::render('Procurement/QuickRestock', $this->formOptions($currentBusiness->get()));
    }

    public function quickRestock(Request $request, CurrentBusiness $currentBusiness, ProcurementService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('business_id', $business->getKey())], 'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'quantity' => ['required', 'numeric', 'gt:0'], 'unit_cost' => ['required', 'numeric', 'min:0'], 'create_bill' => ['nullable', 'boolean'], 'due_date' => ['nullable', 'date'], 'idempotency_key' => ['required', 'string', 'max:80']]);
        $receipt = $service->quickRestock($business, $request->user(), $validated);

        return redirect()->route('procurement.receipts.show', $receipt->public_token)->with('success', 'Quick restock completed.');
    }

    public function returnPage(CurrentBusiness $currentBusiness): Response
    {
        return Inertia::render('Procurement/Return', $this->formOptions($currentBusiness->get()));
    }

    public function returnStore(Request $request, CurrentBusiness $currentBusiness, ProcurementService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('business_id', $business->getKey())], 'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'reason' => ['required', Rule::in(['damaged', 'wrong_product', 'expired', 'excess', 'quality_issue', 'other'])], 'resolution' => ['required', Rule::in(['supplier_credit', 'refund'])], 'notes' => ['nullable', 'string', 'max:3000'], 'idempotency_key' => ['required', 'string', 'max:80'], 'items' => ['required', 'array', 'min:1'], 'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('business_id', $business->getKey())->whereNull('deleted_at')], 'items.*.quantity' => ['required', 'numeric', 'gt:0'], 'items.*.unit_cost' => ['required', 'numeric', 'min:0']]);
        $return = $service->returnToSupplier($business, $request->user(), $validated);

        return redirect()->route('procurement.suppliers.show', $return->supplier->public_token)->with('success', 'Supplier return completed and stock updated.');
    }

    public function rule(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:160'], 'amount_threshold' => ['nullable', 'numeric', 'min:0'], 'location_id' => ['nullable', Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'requester_role' => ['nullable', 'string', 'max:80'], 'category_id' => ['nullable', Rule::exists('categories', 'id')->where('business_id', $business->getKey())], 'inventory_type' => ['nullable', Rule::in(['resale_product', 'ingredient', 'raw_material', 'packaging', 'consumable', 'equipment', 'non_stock_expense'])]]);
        $business->purchaseApprovalRules()->create([...$validated, 'created_by' => $request->user()->getKey()]);

        return back()->with('success', 'Purchase approval rule saved.');
    }

    private function formOptions($business): array
    {
        return ['suppliers' => $business->suppliers()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'phone', 'payment_terms_days']), 'locations' => $business->locations()->where('status', 'active')->orderByDesc('is_default_pos')->orderBy('name')->get(['id', 'name']), 'products' => $business->products()->with('variants:id,product_id,name,sku,barcode,cost_price,last_purchase_cost')->orderBy('name')->get(['id', 'name', 'sku', 'barcode', 'has_variations', 'cost_price', 'last_purchase_cost', 'inventory_type']), 'currency' => $business->currency, 'businessId' => $business->getKey()];
    }
}
