<?php

namespace App\Http\Middleware;

use App\Support\CurrentBusiness;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $currentBusiness = app(CurrentBusiness::class)->get() ?? $user?->currentBusiness;
        $permissions = $user && $currentBusiness
            ? $user->roleFor($currentBusiness)?->permissions->pluck('code')->values()->all() ?? []
            : [];
        $setupSteps = $currentBusiness ? [
            ['label' => 'Complete your business profile', 'description' => 'Review the business details Kobiza uses across invoices, receipts and your store.', 'complete' => (bool) $currentBusiness->onboarding_completed_at, 'href' => route('store.edit'), 'target' => 'store-essentials'],
            ['label' => 'Add your first product', 'description' => 'Add a product or menu item. Currency, location and stock defaults are already selected.', 'complete' => $currentBusiness->products()->exists(), 'href' => route('products.create'), 'target' => 'add-product'],
            ['label' => 'Configure your online store', 'description' => 'Publish the store and confirm how customers receive orders.', 'complete' => $currentBusiness->storeSetting?->status === 'published', 'href' => route('store.edit'), 'target' => 'publish-store'],
            ['label' => 'Open Kobiza POS', 'description' => 'Use the shared sales screen on a phone, tablet or POS device.', 'complete' => $currentBusiness->orders()->where('channel', 'pos')->exists(), 'href' => route('pos.index'), 'target' => 'pos-sale'],
            ['label' => 'Create an invoice', 'description' => 'Issue a professional invoice using saved customer and business defaults.', 'complete' => $currentBusiness->invoices()->exists(), 'href' => route('invoices.create'), 'target' => 'create-invoice'],
            ['label' => 'Complete your first sale', 'description' => 'Record or receive payment and let Kobiza generate the receipt.', 'complete' => $currentBusiness->payments()->where('status', 'confirmed')->exists(), 'href' => route('orders.index'), 'target' => 'orders-list'],
        ] : [];
        $setupCompleted = collect($setupSteps)->where('complete', true)->count();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user?->only(['id', 'name', 'first_name', 'last_name', 'email', 'phone', 'nationality', 'is_platform_admin', 'email_verified_at']),
                'businesses' => $user?->businesses()
                    ->wherePivot('status', 'active')
                    ->get(['businesses.id', 'businesses.name', 'businesses.slug', 'businesses.store_slug', 'businesses.onboarding_completed_at'])
                    ->map(fn ($business) => [
                        'id' => $business->getKey(),
                        'name' => $business->name,
                        'slug' => $business->slug,
                        'store_slug' => $business->store_slug,
                        'onboarding_complete' => (bool) $business->onboarding_completed_at,
                    ]) ?? [],
                'currentBusiness' => $currentBusiness?->only([
                    'id', 'name', 'slug', 'store_slug', 'public_token', 'country', 'currency', 'business_type', 'brand_color', 'logo_path',
                    'registration_status', 'cac_registered', 'cac_number', 'registered_name', 'cac_verified_at',
                ]),
                'permissions' => $permissions,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'workspaceSetup' => [
                'completed' => $setupCompleted,
                'total' => count($setupSteps),
                'progress' => count($setupSteps) ? (int) round(($setupCompleted / count($setupSteps)) * 100) : 0,
                'steps' => $setupSteps,
            ],
            'notificationSummary' => [
                'unread' => $currentBusiness && $user ? $currentBusiness->merchantNotifications()->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->getKey()))->whereNull('read_at')->count() : 0,
            ],
        ];
    }
}
