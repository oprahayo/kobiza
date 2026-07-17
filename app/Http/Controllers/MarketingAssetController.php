<?php

namespace App\Http\Controllers;

use App\Models\SocialAsset;
use App\Services\CodeService;
use App\Support\CurrentBusiness;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MarketingAssetController extends Controller
{
    public function store(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['asset_type' => ['required', Rule::in(['social_square', 'story', 'whatsapp_status', 'printable_poster', 'counter_display', 'qr_promotion_card'])], 'subject_type' => ['required', Rule::in(['promotion', 'coupon', 'event', 'product', 'store'])], 'subject_token' => ['required', 'string', 'max:80'], 'headline' => ['required', 'string', 'max:160'], 'message' => ['nullable', 'string', 'max:1000']]);
        $validSubject = match ($validated['subject_type']) {
            'store' => hash_equals((string) $business->public_token, $validated['subject_token']),
            'product' => $business->products()->where('public_token', $validated['subject_token'])->exists(),
            'event' => $business->marketingEvents()->where('public_token', $validated['subject_token'])->exists(),
            'coupon' => $business->coupons()->where('public_token', $validated['subject_token'])->exists(),
            'promotion' => $business->promotions()->where('public_token', $validated['subject_token'])->exists(),
        };
        if (! $validSubject) {
            throw ValidationException::withMessages(['subject_token' => 'Choose a valid item from this business.']);
        }
        $asset = SocialAsset::create([...$validated, 'business_id' => $business->getKey(), 'public_token' => Str::random(40), 'headline' => strip_tags($validated['headline']), 'message' => strip_tags($validated['message'] ?? ''), 'brand_snapshot' => ['business_name' => $business->name, 'brand_color' => $business->brand_color ?: '#FE6207', 'logo_path' => $business->logo_path], 'created_by' => $request->user()->getKey()]);

        return redirect()->route('marketing.assets.show', $asset->public_token);
    }

    public function show(string $asset, CurrentBusiness $currentBusiness, CodeService $codes): View
    {
        $business = $currentBusiness->get();
        $item = SocialAsset::where('business_id', $business->getKey())->where('public_token', $asset)->firstOrFail();
        $url = match ($item->subject_type) {
            'product' => route('public.products.show', $item->subject_token), 'event' => route('public.events.show', $item->subject_token), default => route('public.store.show', $business->public_token)
        };

        return view('marketing.social-asset', ['asset' => $item, 'business' => $business, 'qr' => $codes->qrSvg($url), 'url' => $url]);
    }
}
