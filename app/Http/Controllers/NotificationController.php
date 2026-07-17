<?php

namespace App\Http\Controllers;

use App\Models\NotificationPreference;
use App\Support\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $userId = $request->user()->getKey();
        $notifications = $business->merchantNotifications()->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $userId))->when($request->input('state') === 'unread', fn ($q) => $q->whereNull('read_at'))->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')))->latest()->paginate(30)->withQueryString();
        $preference = NotificationPreference::firstOrCreate(['business_id' => $business->getKey(), 'user_id' => $userId]);

        return Inertia::render('Notifications/Index', ['notifications' => $notifications, 'preference' => $preference, 'filters' => $request->only(['state', 'type'])]);
    }

    public function feed(Request $request, CurrentBusiness $currentBusiness): JsonResponse
    {
        $business = $currentBusiness->get();
        $userId = $request->user()->getKey();
        $items = $business->merchantNotifications()->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $userId))->latest()->limit(15)->get();
        $preference = NotificationPreference::firstOrCreate(['business_id' => $business->getKey(), 'user_id' => $userId]);

        return response()->json(['unread' => $items->whereNull('read_at')->count(), 'notifications' => $items, 'preference' => $preference->only(['sound_enabled', 'pwa_enabled'])]);
    }

    public function read(Request $request, string $notification, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $item = $currentBusiness->get()->merchantNotifications()->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $request->user()->getKey()))->findOrFail($notification);
        $item->update(['read_at' => now()]);

        return back();
    }

    public function readAll(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $currentBusiness->get()->merchantNotifications()->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $request->user()->getKey()))->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }

    public function preferences(Request $request, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $validated = $request->validate(['in_app_enabled' => ['required', 'boolean'], 'email_enabled' => ['required', 'boolean'], 'pwa_enabled' => ['required', 'boolean'], 'sound_enabled' => ['required', 'boolean'], 'event_preferences' => ['nullable', 'array']]);
        NotificationPreference::updateOrCreate(['business_id' => $currentBusiness->get()->getKey(), 'user_id' => $request->user()->getKey()], $validated);

        return back()->with('success', 'Notification preferences saved.');
    }
}
