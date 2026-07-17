<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BusinessController extends Controller
{
    public function switch(Request $request, Business $business, AuditLogger $auditLogger): RedirectResponse
    {
        $membership = $request->user()->businesses()
            ->whereKey($business->getKey())
            ->wherePivot('status', 'active')
            ->exists();

        abort_unless($membership, 403);

        $request->user()->forceFill(['current_business_id' => $business->getKey()])->save();
        $auditLogger->log('business.switched', $business, $request->user(), $business);

        if (! $business->onboarding_completed_at) {
            $request->session()->put('onboarding_business_id', $business->getKey());

            return redirect()->route('onboarding.show');
        }

        return redirect()->route('dashboard')->with('success', "Switched to {$business->name}.");
    }
}
