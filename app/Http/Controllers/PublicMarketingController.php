<?php

namespace App\Http\Controllers;

use App\Models\CampaignDelivery;
use App\Models\LoyaltyAccount;
use App\Models\MarketingAttribution;
use App\Models\Product;
use App\Models\ProductAlertRequest;
use App\Models\Referral;
use App\Services\CampaignService;
use App\Services\ConsentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PublicMarketingController extends Controller
{
    public function loyalty(string $account): Response
    {
        $item = LoyaltyAccount::with(['program', 'customer', 'program.business'])->where('public_token', $account)->firstOrFail();
        abort_if($item->program->status !== 'active' || $item->program->business->status !== 'active', 404);

        return Inertia::render('Public/Loyalty', [
            'account' => ['programme' => $item->program->name, 'type' => $item->program->programme_type, 'points' => $item->points_balance, 'cashback' => $item->cashback_balance, 'visits' => $item->visit_count, 'stamps' => $item->stamp_count, 'tier' => $item->tier, 'customer' => Str::before((string) $item->customer->name, ' ')],
            'store' => ['name' => $item->program->business->name, 'public_token' => $item->program->business->public_token, 'currency' => $item->program->business->currency],
        ]);
    }

    public function click(string $delivery, CampaignService $campaigns): RedirectResponse
    {
        $item = CampaignDelivery::with(['campaign', 'campaign.business'])->where('public_token', $delivery)->firstOrFail();
        $campaigns->click($item);
        session(['kobiza.marketing_token' => $item->public_token]);
        MarketingAttribution::firstOrCreate(['business_id' => $item->business_id, 'attribution_token' => $item->public_token], ['campaign_id' => $item->campaign_id, 'campaign_delivery_id' => $item->getKey(), 'source' => 'campaign', 'medium' => $item->channel, 'first_touch_at' => now()]);
        $campaign = $item->campaign;

        return match ($campaign->attachment_type) {
            'product' => redirect()->route('public.products.show', $campaign->attachment_token),
            'event' => redirect()->route('public.events.show', $campaign->attachment_token),
            default => redirect()->route('public.store.show', $campaign->business->public_token),
        };
    }

    public function optOut(Request $request, string $delivery, ConsentService $consents): RedirectResponse
    {
        $item = CampaignDelivery::with(['customer', 'campaign.business'])->where('public_token', $delivery)->firstOrFail();
        if ($item->customer) {
            $consents->record($item->campaign->business, $item->customer, 'promotional', $item->channel, false, 'campaign_opt_out', $request->ip());
        }
        $item->update(['opted_out_at' => now(), 'status' => 'opted_out']);

        return redirect()->route('public.store.show', $item->campaign->business->public_token)->with('success', 'You have opted out of future promotional messages on this channel.');
    }

    public function referral(string $code): RedirectResponse
    {
        $referral = Referral::with('program')->where('referral_code', Str::upper($code))->whereIn('status', ['shared', 'qualified'])->firstOrFail();
        session(['kobiza.referral_code' => $referral->referral_code]);
        MarketingAttribution::firstOrCreate(['business_id' => $referral->business_id, 'attribution_token' => 'ref-'.$referral->public_token], ['referral_id' => $referral->getKey(), 'source' => 'referral', 'medium' => 'customer_link', 'first_touch_at' => now()]);

        return redirect()->route('public.store.show', $referral->program->business->public_token);
    }

    public function alert(Request $request, string $product): RedirectResponse
    {
        $item = Product::with('business')->where('public_token', $product)->where('status', 'active')->firstOrFail();
        $validated = $request->validate(['product_variant_id' => ['nullable', Rule::exists('product_variants', 'id')->where('product_id', $item->getKey())], 'alert_type' => ['required', Rule::in(['restock', 'price_drop'])], 'email' => ['nullable', 'email', 'required_without:phone'], 'phone' => ['nullable', 'string', 'max:40', 'required_without:email'], 'target_price' => ['nullable', 'numeric', 'min:0']]);
        ProductAlertRequest::firstOrCreate(['business_id' => $item->business_id, 'product_id' => $item->getKey(), 'product_variant_id' => $validated['product_variant_id'] ?? null, 'alert_type' => $validated['alert_type'], 'email' => $validated['email'] ?? null, 'phone' => $validated['phone'] ?? null, 'status' => 'waiting'], ['public_token' => Str::random(40), 'target_price' => $validated['target_price'] ?? null]);

        return back()->with('success', 'Alert request saved. We will avoid duplicate notifications.');
    }
}
