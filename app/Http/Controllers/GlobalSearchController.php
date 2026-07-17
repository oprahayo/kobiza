<?php

namespace App\Http\Controllers;

use App\Support\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GlobalSearchController extends Controller
{
    public function __invoke(Request $request, CurrentBusiness $currentBusiness): JsonResponse
    {
        $query = trim($request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q']);
        $business = $currentBusiness->get();
        $like = '%'.$query.'%';
        $groups = [];
        $groups['Products'] = $business->products()->with('variants:id,product_id,name,barcode,sku')->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('barcode', 'like', $like)->orWhereHas('variants', fn ($v) => $v->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('barcode', 'like', $like)))->limit(6)->get()->map(fn ($item) => ['label' => $item->name, 'meta' => $item->sku, 'url' => route('products.show', $item)]);
        $groups['Orders'] = $business->orders()->where('order_number', 'like', $like)->limit(6)->get()->map(fn ($item) => ['label' => $item->order_number, 'meta' => Str::headline($item->status), 'url' => route('orders.show', $item)]);
        $groups['Invoices'] = $business->invoices()->where('invoice_number', 'like', $like)->limit(6)->get()->map(fn ($item) => ['label' => $item->invoice_number, 'meta' => Str::headline($item->status), 'url' => route('invoices.show', $item)]);
        $groups['Receipts'] = $business->receipts()->where('receipt_number', 'like', $like)->limit(6)->get()->map(fn ($item) => ['label' => $item->receipt_number, 'meta' => $item->currency.' '.$item->amount, 'url' => route('receipts.show', $item)]);
        $groups['Customers'] = $business->customers()->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('company_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like))->limit(6)->get()->map(fn ($item) => ['label' => $item->name, 'meta' => $item->phone ?: $item->email, 'url' => route('customers.show', $item)]);
        $groups['Service points'] = $business->servicePoints()->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like))->limit(6)->get()->map(fn ($item) => ['label' => $item->name, 'meta' => Str::headline($item->status), 'url' => route('hospitality.index', ['point' => $item->getKey()])]);
        $groups['Staff'] = $business->users()->where(fn ($q) => $q->where('users.name', 'like', $like)->orWhere('users.email', 'like', $like)->orWhere('users.phone', 'like', $like))->limit(6)->get()->map(fn ($item) => ['label' => $item->name, 'meta' => $item->email, 'url' => route('staff.index')]);

        return response()->json(['groups' => collect($groups)->map(fn ($items) => $items->values())->filter(fn ($items) => $items->isNotEmpty())]);
    }
}
