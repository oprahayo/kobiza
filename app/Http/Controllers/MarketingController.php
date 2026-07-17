<?php

namespace App\Http\Controllers;

use App\Models\AbandonedCartRecovery;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyReward;
use App\Models\Referral;
use App\Models\ReferralProgram;
use App\Models\SocialAsset;
use App\Services\AbandonedCartService;
use App\Services\AuditLogger;
use App\Services\CampaignService;
use App\Services\CodeService;
use App\Services\CustomerSegmentService;
use App\Services\LoyaltyService;
use App\Services\MarketingReportService;
use App\Services\ReferralService;
use App\Support\CurrentBusiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketingController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness, MarketingReportService $reports): Response
    {
        $business = $currentBusiness->get();

        return Inertia::render('Marketing/Index', [
            'tab' => $request->string('tab', 'overview')->toString(), 'currency' => $business->currency,
            'storeToken' => $business->public_token,
            'overview' => $reports->overview($business), 'campaignReport' => $reports->campaignRows($business),
            'promotions' => $business->promotions()->latest()->get(), 'coupons' => $business->coupons()->latest()->get(),
            'segments' => $business->customerSegments()->latest()->get(), 'campaigns' => $business->campaigns()->with('segment')->withCount('deliveries')->latest()->get(),
            'loyaltyPrograms' => $business->loyaltyPrograms()->withCount(['accounts', 'rewards'])->latest()->get(),
            'loyaltyAccounts' => LoyaltyAccount::where('business_id', $business->getKey())->with(['customer:id,name,phone,email', 'program:id,name,programme_type'])->latest()->limit(200)->get(),
            'referralPrograms' => $business->referralPrograms()->with(['referrals.referrer:id,name,phone'])->latest()->get(),
            'abandonedCarts' => AbandonedCartRecovery::where('business_id', $business->getKey())->with('cart.customer')->latest()->limit(50)->get(),
            'reviews' => $business->reviews()->with(['customer:id,name', 'product:id,name', 'order:id,order_number'])->latest()->limit(50)->get(),
            'events' => $business->marketingEvents()->withCount(['reservations', 'tickets'])->latest()->get(),
            'socialAssets' => SocialAsset::where('business_id', $business->getKey())->latest()->limit(30)->get(),
            'products' => $business->products()->where('status', 'active')->orderBy('name')->get(['id', 'public_token', 'name']),
            'categories' => $business->categories()->orderBy('name')->get(['id', 'name']),
            'locations' => $business->locations()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'customers' => $business->customers()->where('status', 'active')->orderBy('name')->limit(200)->get(['id', 'name', 'phone', 'email']),
        ]);
    }

    public function storePromotion(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:160'], 'promotion_type' => ['required', Rule::in(['percentage', 'fixed', 'buy_one_get_one', 'quantity_reward', 'bundle_pricing', 'free_delivery', 'free_product', 'minimum_spend', 'customer_group_pricing', 'happy_hour', 'location_specific'])], 'value' => ['nullable', 'numeric', 'min:0'], 'minimum_spend' => ['nullable', 'numeric', 'min:0'], 'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'], 'channels' => ['nullable', 'array'], 'channels.*' => [Rule::in(['store', 'pos', 'manual'])], 'location_ids' => ['nullable', 'array'], 'location_ids.*' => [Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'product_ids' => ['nullable', 'array'], 'product_ids.*' => [Rule::exists('products', 'id')->where('business_id', $business->getKey())], 'category_ids' => ['nullable', 'array'], 'category_ids.*' => [Rule::exists('categories', 'id')->where('business_id', $business->getKey())], 'segment_ids' => ['nullable', 'array'], 'segment_ids.*' => [Rule::exists('customer_segments', 'id')->where('business_id', $business->getKey())], 'conditions' => ['nullable', 'array'], 'rewards' => ['nullable', 'array'], 'stackable' => ['nullable', 'boolean']]);
        $promotion = $business->promotions()->create([...$validated, 'public_token' => Str::random(40), 'name' => strip_tags($validated['name']), 'value' => $validated['value'] ?? 0, 'status' => 'active', 'created_by' => $request->user()->getKey()]);
        $audit->log('promotion.created', $business, $request->user(), $promotion, newValues: ['name' => $promotion->name, 'type' => $promotion->promotion_type]);

        return back()->with('success', 'Promotion created.');
    }

    public function promotionAction(Request $request, string $promotion, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->promotions()->where('public_token', $promotion)->firstOrFail();
        $action = $request->validate(['action' => ['required', Rule::in(['pause', 'activate', 'end'])]])['action'];
        $item->update(['status' => match ($action) {
            'pause' => 'paused', 'activate' => 'active', default => 'ended'
        }, 'ends_at' => $action === 'end' ? now() : $item->ends_at]);
        $audit->log('promotion.changed', $business, $request->user(), $item, newValues: ['action' => $action]);

        return back()->with('success', 'Promotion updated.');
    }

    public function storeCoupon(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['code' => ['nullable', 'string', 'max:40', Rule::unique('coupons')->where('business_id', $business->getKey())], 'name' => ['nullable', 'string', 'max:160'], 'discount_type' => ['required', Rule::in(['percentage', 'fixed', 'free_delivery'])], 'discount_value' => ['nullable', 'numeric', 'min:0'], 'minimum_order' => ['nullable', 'numeric', 'min:0'], 'usage_limit' => ['nullable', 'integer', 'min:1'], 'one_per_customer' => ['nullable', 'boolean'], 'starts_at' => ['nullable', 'date'], 'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'], 'channels' => ['nullable', 'array'], 'channels.*' => [Rule::in(['store', 'pos', 'manual'])], 'product_ids' => ['nullable', 'array'], 'product_ids.*' => [Rule::exists('products', 'id')->where('business_id', $business->getKey())], 'category_ids' => ['nullable', 'array'], 'category_ids.*' => [Rule::exists('categories', 'id')->where('business_id', $business->getKey())], 'location_ids' => ['nullable', 'array'], 'location_ids.*' => [Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'segment_ids' => ['nullable', 'array'], 'segment_ids.*' => [Rule::exists('customer_segments', 'id')->where('business_id', $business->getKey())]]);
        $validated['code'] = Str::upper($validated['code'] ?: Str::random(10));
        $coupon = $business->coupons()->create([...$validated, 'public_token' => Str::random(40), 'discount_value' => $validated['discount_type'] === 'free_delivery' ? 0 : ($validated['discount_value'] ?? 0), 'status' => 'active', 'created_by' => $request->user()->getKey()]);
        $audit->log('coupon.created', $business, $request->user(), $coupon, newValues: ['code' => $coupon->code]);

        return back()->with('success', "Coupon {$coupon->code} created.");
    }

    public function couponAction(Request $request, string $coupon, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->coupons()->where('public_token', $coupon)->firstOrFail();
        $action = $request->validate(['action' => ['required', Rule::in(['pause', 'activate', 'end'])]])['action'];
        $item->update(['status' => match ($action) {
            'pause' => 'paused', 'activate' => 'active', default => 'ended'
        }, 'paused_at' => $action === 'pause' ? now() : null, 'ended_at' => $action === 'end' ? now() : null]);
        $audit->log('coupon.changed', $business, $request->user(), $item, newValues: ['action' => $action]);

        return back()->with('success', 'Coupon updated.');
    }

    public function storeSegment(Request $request, CurrentBusiness $currentBusiness, CustomerSegmentService $segments): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:500'], 'filters' => ['required', 'array', 'min:1'], 'filters.*.field' => ['required', Rule::in(['spending', 'order_count', 'product_purchased', 'location', 'sales_channel', 'last_purchase_days', 'customer_tag', 'loyalty_points', 'abandoned_cart', 'outstanding_balance'])], 'filters.*.operator' => ['required', Rule::in(['equals', 'not_equals', 'greater_than', 'at_least', 'less_than', 'at_most', 'is_true'])], 'filters.*.value' => ['nullable']]);
        $segment = $business->customerSegments()->create([...$validated, 'public_token' => Str::random(40), 'name' => strip_tags($validated['name']), 'is_automatic' => true, 'status' => 'active', 'created_by' => $request->user()->getKey()]);
        $segments->refresh($business, $segment);

        return back()->with('success', 'Customer segment saved and refreshed.');
    }

    public function refreshSegment(string $segment, CurrentBusiness $currentBusiness, CustomerSegmentService $segments): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->customerSegments()->where('public_token', $segment)->firstOrFail();
        $segments->refresh($business, $item);

        return back()->with('success', 'Segment refreshed.');
    }

    public function storeCampaign(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:160'], 'purpose' => ['required', 'string', 'max:80'], 'channel' => ['required', Rule::in(['email', 'whatsapp', 'sms'])], 'customer_segment_id' => ['nullable', Rule::exists('customer_segments', 'id')->where('business_id', $business->getKey())], 'coupon_id' => ['nullable', Rule::exists('coupons', 'id')->where('business_id', $business->getKey())], 'template' => ['nullable', 'string', 'max:80'], 'subject' => ['nullable', 'string', 'max:180'], 'message' => ['required', 'string', 'max:5000'], 'attachment_type' => ['nullable', Rule::in(['product', 'coupon', 'event', 'store'])], 'attachment_token' => ['nullable', 'string', 'max:80'], 'scheduled_at' => ['nullable', 'date', 'after:now'], 'requires_approval' => ['nullable', 'boolean']]);
        if (filled($validated['attachment_type'] ?? null)) {
            $token = (string) ($validated['attachment_token'] ?? '');
            $validAttachment = match ($validated['attachment_type']) {
                'store' => hash_equals((string) $business->public_token, $token),
                'product' => $business->products()->where('public_token', $token)->exists(),
                'event' => $business->marketingEvents()->where('public_token', $token)->exists(),
                'coupon' => $business->coupons()->where('public_token', $token)->exists(),
            };
            if (! $validAttachment) {
                throw ValidationException::withMessages(['attachment_token' => 'Choose a valid campaign attachment from this business.']);
            }
        }
        $campaign = $business->campaigns()->create([...$validated, 'public_token' => Str::random(40), 'name' => strip_tags($validated['name']), 'subject' => strip_tags($validated['subject'] ?? ''), 'message' => strip_tags($validated['message']), 'status' => filled($validated['scheduled_at'] ?? null) ? 'scheduled' : 'draft', 'created_by' => $request->user()->getKey()]);

        return redirect()->route('marketing.index', ['tab' => 'campaigns'])->with('success', "Campaign {$campaign->name} saved.");
    }

    public function approveCampaign(string $campaign, Request $request, CurrentBusiness $currentBusiness, CampaignService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->campaigns()->where('public_token', $campaign)->firstOrFail();
        $service->approve($business, $item, $request->user());

        return back()->with('success', 'Campaign approved.');
    }

    public function sendCampaign(string $campaign, Request $request, CurrentBusiness $currentBusiness, CampaignService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->campaigns()->where('public_token', $campaign)->firstOrFail();
        $count = $service->send($business, $item, $request->user());

        return back()->with('success', "Campaign sent to {$count} consented customers.");
    }

    public function testCampaign(string $campaign, Request $request, CurrentBusiness $currentBusiness, CampaignService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->campaigns()->where('public_token', $campaign)->firstOrFail();
        $service->send($business, $item, $request->user(), true);

        return back()->with('success', 'Test message processed with the safe mock provider.');
    }

    public function storeLoyalty(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:160'], 'programme_type' => ['required', Rule::in(['points', 'cashback', 'visits', 'stamp_card'])], 'earn_rate' => ['required', 'numeric', 'gt:0'], 'minimum_spend' => ['nullable', 'numeric', 'min:0'], 'point_value' => ['nullable', 'numeric', 'gt:0'], 'visit_target' => ['nullable', 'integer', 'min:1'], 'stamp_target' => ['nullable', 'integer', 'min:1'], 'expiry_days' => ['nullable', 'integer', 'min:1'], 'tiers' => ['nullable', 'array']]);
        $business->loyaltyPrograms()->create([...$validated, 'public_token' => Str::random(40), 'name' => strip_tags($validated['name']), 'minimum_spend' => $validated['minimum_spend'] ?? 0, 'point_value' => $validated['point_value'] ?? 1, 'status' => 'active', 'created_by' => $request->user()->getKey()]);

        return back()->with('success', 'Loyalty programme created.');
    }

    public function storeReward(Request $request, string $program, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->loyaltyPrograms()->where('public_token', $program)->firstOrFail();
        $validated = $request->validate(['name' => ['required', 'string', 'max:160'], 'reward_type' => ['required', Rule::in(['discount', 'cashback', 'free_product', 'free_delivery'])], 'cost' => ['required', 'numeric', 'gt:0'], 'value' => ['nullable', 'numeric', 'min:0'], 'product_id' => ['nullable', Rule::exists('products', 'id')->where('business_id', $business->getKey())]]);
        $item->rewards()->create([...$validated, 'business_id' => $business->getKey(), 'public_token' => Str::random(40), 'name' => strip_tags($validated['name']), 'value' => $validated['value'] ?? 0, 'status' => 'active']);

        return back()->with('success', 'Loyalty reward added.');
    }

    public function redeemReward(Request $request, string $reward, CurrentBusiness $currentBusiness, LoyaltyService $loyalty): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = LoyaltyReward::where('business_id', $business->getKey())->where('public_token', $reward)->firstOrFail();
        $validated = $request->validate(['customer_id' => ['required', Rule::exists('customers', 'id')->where('business_id', $business->getKey())], 'idempotency_key' => ['required', 'string', 'max:100']]);
        $customer = $business->customers()->findOrFail($validated['customer_id']);
        $loyalty->redeem($business, $customer, $item, $validated['idempotency_key'], $request->user());

        return back()->with('success', 'Reward redeemed.');
    }

    public function loyaltyQr(string $account, CurrentBusiness $currentBusiness, CodeService $codes): HttpResponse
    {
        $business = $currentBusiness->get();
        $item = LoyaltyAccount::where('business_id', $business->getKey())->where('public_token', $account)->firstOrFail();

        return response($codes->qrSvg(route('public.loyalty.show', $item->public_token)), 200, ['Content-Type' => 'image/svg+xml', 'Content-Disposition' => 'inline; filename="loyalty-'.$item->public_token.'.svg"']);
    }

    public function storeReferral(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:160'], 'reward_type' => ['required', Rule::in(['points', 'cashback', 'credit'])], 'referrer_reward' => ['required', 'numeric', 'min:0'], 'new_customer_reward' => ['required', 'numeric', 'min:0'], 'minimum_order' => ['nullable', 'numeric', 'min:0'], 'refund_wait_days' => ['nullable', 'integer', 'min:0', 'max:180']]);
        $business->referralPrograms()->create([...$validated, 'public_token' => Str::random(40), 'name' => strip_tags($validated['name']), 'minimum_order' => $validated['minimum_order'] ?? 0, 'refund_wait_days' => $validated['refund_wait_days'] ?? 0, 'status' => 'active', 'created_by' => $request->user()->getKey()]);

        return back()->with('success', 'Referral programme created.');
    }

    public function createReferralCode(Request $request, string $program, CurrentBusiness $currentBusiness, ReferralService $referrals): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = ReferralProgram::where('business_id', $business->getKey())->where('public_token', $program)->firstOrFail();
        $validated = $request->validate(['customer_id' => ['required', Rule::exists('customers', 'id')->where('business_id', $business->getKey())]]);
        $referral = $referrals->code($business, $item, $business->customers()->findOrFail($validated['customer_id']));

        return back()->with('success', "Referral code {$referral->referral_code} is ready.");
    }

    public function referralQr(string $referral, CurrentBusiness $currentBusiness, CodeService $codes): HttpResponse
    {
        $business = $currentBusiness->get();
        $item = Referral::where('business_id', $business->getKey())->where('public_token', $referral)->firstOrFail();

        return response($codes->qrSvg(route('public.referrals.open', $item->referral_code)), 200, ['Content-Type' => 'image/svg+xml', 'Content-Disposition' => 'inline; filename="referral-'.$item->referral_code.'.svg"']);
    }

    public function identifyAbandoned(CurrentBusiness $currentBusiness, AbandonedCartService $service): RedirectResponse
    {
        $count = $service->identify($currentBusiness->get());

        return back()->with('success', "{$count} newly eligible abandoned carts found.");
    }

    public function closeAbandoned(string $recovery, CurrentBusiness $currentBusiness, AbandonedCartService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = AbandonedCartRecovery::where('business_id', $business->getKey())->where('public_token', $recovery)->firstOrFail();
        $service->close($business, $item);

        return back()->with('success', 'Abandoned cart closed.');
    }

    public function exportCustomers(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): StreamedResponse
    {
        $business = $currentBusiness->get();
        $audit->log('customer.contacts_exported', $business, $request->user(), $business);

        return response()->streamDownload(function () use ($business) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Phone', 'WhatsApp', 'Promotional email', 'Promotional WhatsApp', 'Promotional SMS']);
            $business->customers()->orderBy('name')->each(fn ($c) => fputcsv($out, [$c->name, $c->email, $c->phone, $c->whatsapp, $c->promotional_email ? 'Yes' : 'No', $c->promotional_whatsapp ? 'Yes' : 'No', $c->promotional_sms ? 'Yes' : 'No']));
            fclose($out);
        }, 'kobiza-customer-contacts-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function exportReport(string $format, CurrentBusiness $currentBusiness, MarketingReportService $reports): StreamedResponse|HttpResponse
    {
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);
        $business = $currentBusiness->get();
        $rows = $reports->campaignRows($business);
        if ($format === 'pdf') {
            return Pdf::loadView('pdf.marketing-report', ['business' => $business, 'overview' => $reports->overview($business), 'rows' => $rows])->download('kobiza-marketing-report-'.now()->format('Y-m-d').'.pdf');
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Campaign', 'Channel', 'Status', 'Recipients', 'Delivered', 'Clicked', 'Attributed revenue']);
            foreach ($rows as $row) {
                fputcsv($out, array_values($row));
            } fclose($out);
        }, 'kobiza-marketing-report-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
