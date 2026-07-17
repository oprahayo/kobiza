<?php

namespace App\Http\Middleware;

use App\Support\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCurrentBusiness
{
    public function __construct(private readonly CurrentBusiness $currentBusiness) {}

    public function handle(Request $request, Closure $next): Response|RedirectResponse
    {
        $user = $request->user();
        $business = null;

        if ($user->current_business_id) {
            $business = $user->businesses()
                ->wherePivot('status', 'active')
                ->whereKey($user->current_business_id)
                ->first();
        }

        $business ??= $user->businesses()->wherePivot('status', 'active')->first();

        if (! $business) {
            return redirect()->route('onboarding.show');
        }

        if ($user->current_business_id !== $business->getKey()) {
            $user->forceFill(['current_business_id' => $business->getKey()])->save();
        }

        if (! $business->onboarding_completed_at) {
            return redirect()->route('onboarding.show');
        }

        $this->currentBusiness->set($business);

        return $next($request);
    }
}
