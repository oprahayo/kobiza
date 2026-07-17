<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Review;
use App\Services\AuditLogger;
use App\Support\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    public function create(string $order): Response
    {
        $item = Order::with(['business', 'customer', 'items.product'])->where('public_token', $order)->where('payment_status', 'paid')->firstOrFail();

        return Inertia::render('Public/Review', ['order' => ['token' => $item->public_token, 'number' => $item->order_number, 'store' => $item->business->name, 'items' => $item->items->map(fn ($line) => ['product_id' => $line->product_id, 'name' => $line->item_name])]]);
    }

    public function store(Request $request, string $order): RedirectResponse
    {
        $item = Order::with('items')->where('public_token', $order)->where('payment_status', 'paid')->firstOrFail();
        $validated = $request->validate(['review_type' => ['required', Rule::in(['product', 'service', 'store', 'hospitality_order'])], 'product_id' => ['nullable', 'integer'], 'rating' => ['required', 'integer', 'between:1,5'], 'review_text' => ['nullable', 'string', 'max:3000'], 'image' => ['nullable', 'image', 'max:4096']]);
        if ($validated['product_id'] ?? null) {
            abort_unless($item->items->contains('product_id', $validated['product_id']), 404);
        }
        $path = $request->file('image')?->store('review-images/'.$item->business_id, 'local');
        Review::firstOrCreate(['order_id' => $item->getKey(), 'product_id' => $validated['product_id'] ?? null, 'review_type' => $validated['review_type']], ['business_id' => $item->business_id, 'customer_id' => $item->customer_id, 'public_token' => Str::random(40), 'rating' => $validated['rating'], 'review_text' => strip_tags($validated['review_text'] ?? ''), 'image_path' => $path, 'verified_purchase' => true, 'status' => 'pending']);

        return back()->with('success', 'Thank you. Your verified review was submitted for moderation.');
    }

    public function moderate(Request $request, string $review, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->reviews()->where('public_token', $review)->firstOrFail();
        $status = $request->validate(['status' => ['required', Rule::in(['published', 'hidden', 'rejected'])]])['status'];
        $item->update(['status' => $status, 'moderated_at' => now(), 'moderated_by' => $request->user()->getKey()]);
        $audit->log('review.moderated', $business, $request->user(), $item, newValues: ['status' => $status]);

        return back()->with('success', 'Review moderation updated.');
    }

    public function reply(Request $request, string $review, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->reviews()->where('public_token', $review)->firstOrFail();
        $message = $request->validate(['reply' => ['required', 'string', 'max:2000']])['reply'];
        $item->update(['merchant_reply' => strip_tags($message), 'replied_at' => now()]);

        return back()->with('success', 'Merchant reply saved.');
    }

    public function image(string $review, CurrentBusiness $currentBusiness)
    {
        $business = $currentBusiness->get();
        $item = $business->reviews()->where('public_token', $review)->firstOrFail();
        abort_unless($item->image_path && Storage::disk('local')->exists($item->image_path), 404);

        return Storage::disk('local')->response($item->image_path);
    }
}
