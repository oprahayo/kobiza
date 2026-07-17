<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\AuditLogger;
use App\Services\CustomerStatementService;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $customers = $business->customers()
            ->withCount(['orders' => fn ($query) => $query->where('status', '!=', 'cancelled')])
            ->withSum(['orders as purchases_total' => fn ($query) => $query->where('status', '!=', 'cancelled')], 'grand_total')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = '%'.$request->string('search').'%';
                $query->where(fn ($query) => $query->where('name', 'like', $search)->orWhere('company_name', 'like', $search)->orWhere('email', 'like', $search)->orWhere('phone', 'like', $search));
            })
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Customers/Index', ['customers' => $customers, 'filters' => $request->only(['search', 'type', 'status']), 'currency' => $business->currency]);
    }

    public function create(CurrentBusiness $currentBusiness): Response
    {
        return Inertia::render('Customers/Form', ['customer' => null, 'currency' => $currentBusiness->get()->currency, 'country' => $currentBusiness->get()->country]);
    }

    public function store(Request $request, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $this->validateCustomer($request, $business->currency, $business->country);

        $customer = DB::transaction(function () use ($business, $request, $validated, $auditLogger) {
            $customer = $business->customers()->create([...collect($validated)->except('address')->all(), 'created_by' => $request->user()->getKey()]);
            $this->syncAddress($customer, $business->getKey(), $validated['address'] ?? null);
            $auditLogger->log('customer.created', $business, $request->user(), $customer, newValues: $customer->only(['name', 'company_name', 'email', 'phone']));

            return $customer;
        });

        return redirect()->route('customers.show', $customer)->with('success', 'Customer added.');
    }

    public function show(string $customer, CurrentBusiness $currentBusiness, CustomerStatementService $statements): Response
    {
        $business = $currentBusiness->get();
        $item = $business->customers()->with([
            'addresses', 'notesHistory.user', 'groups:id,name,color', 'tags:id,name,color',
            'orders' => fn ($query) => $query->latest()->limit(20),
            'invoices' => fn ($query) => $query->latest()->limit(20),
            'payments' => fn ($query) => $query->latest()->limit(20),
            'receipts' => fn ($query) => $query->latest()->limit(20),
            'creditTransactions' => fn ($query) => $query->latest()->limit(20),
        ])->findOrFail($customer);
        $validOrders = $item->orders()->where('status', '!=', 'cancelled');
        $account = $statements->build($business, $item);

        return Inertia::render('Customers/Show', [
            'customer' => $item,
            'summary' => [
                'orders' => (clone $validOrders)->count(),
                'purchases' => (float) (clone $validOrders)->sum('grand_total'),
                'paid' => (float) $item->payments()->where('status', 'confirmed')->sum('amount'),
                'outstanding' => (float) $account['current_balance'],
                'credit' => (float) ($item->creditTransactions()->latest('id')->value('balance_after') ?? 0),
            ],
            'groups' => $business->customerGroups()->orderBy('name')->get(['id', 'name', 'color']),
            'tags' => $business->customerTags()->orderBy('name')->get(['id', 'name', 'color']),
            'currency' => $business->currency,
        ]);
    }

    public function edit(string $customer, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Customers/Form', ['customer' => $business->customers()->with('addresses')->findOrFail($customer), 'currency' => $business->currency, 'country' => $business->country]);
    }

    public function update(Request $request, string $customer, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->customers()->findOrFail($customer);
        $validated = $this->validateCustomer($request, $business->currency, $business->country);
        DB::transaction(function () use ($item, $business, $request, $validated, $auditLogger) {
            $old = $item->only(['name', 'company_name', 'email', 'phone', 'credit_limit', 'status']);
            $item->update(collect($validated)->except('address')->all());
            $this->syncAddress($item, $business->getKey(), $validated['address'] ?? null);
            $auditLogger->log('customer.updated', $business, $request->user(), $item, $old, $item->only(array_keys($old)));
        });

        return redirect()->route('customers.show', $item)->with('success', 'Customer updated.');
    }

    public function addNote(Request $request, string $customer, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->customers()->findOrFail($customer);
        $validated = $request->validate(['note' => ['required', 'string', 'min:2', 'max:3000']]);
        $note = $item->notesHistory()->create(['business_id' => $business->getKey(), 'note' => $validated['note'], 'created_by' => $request->user()->getKey()]);
        $auditLogger->log('customer.note_added', $business, $request->user(), $item, newValues: ['note_id' => $note->getKey()]);

        return back()->with('success', 'Customer note added.');
    }

    public function archive(Request $request, string $customer, CurrentBusiness $currentBusiness, AuditLogger $auditLogger): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->customers()->findOrFail($customer);
        $item->update(['status' => 'archived']);
        $item->delete();
        $auditLogger->log('customer.archived', $business, $request->user(), $item);

        return redirect()->route('customers.index')->with('success', 'Customer archived. Transaction history is preserved.');
    }

    private function validateCustomer(Request $request, string $currency, string $country): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(['individual', 'company'])],
            'name' => ['required', 'string', 'max:160'],
            'company_name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'tax_number' => ['nullable', 'string', 'max:80'],
            'currency' => ['required', 'string', 'size:3', Rule::in([$currency])],
            'opening_balance' => ['required', 'numeric', 'min:0', 'max:99999999999.99'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:99999999999.99'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'address.address_line_1' => ['nullable', 'string', 'max:255'],
            'address.address_line_2' => ['nullable', 'string', 'max:255'],
            'address.city' => ['nullable', 'string', 'max:120'],
            'address.state' => ['nullable', 'string', 'max:120'],
            'address.country' => ['required_with:address.address_line_1', 'string', 'size:2', Rule::in([$country])],
            'address.postal_code' => ['nullable', 'string', 'max:30'],
        ]);
    }

    private function syncAddress(Customer $customer, int $businessId, ?array $address): void
    {
        if (blank($address['address_line_1'] ?? null)) {
            return;
        }
        $customer->addresses()->updateOrCreate(['type' => 'billing', 'is_default' => true], [...$address, 'business_id' => $businessId, 'type' => 'billing', 'is_default' => true]);
    }
}
