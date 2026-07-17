<?php

namespace App\Http\Controllers;

use App\Models\EventReservation;
use App\Models\EventTicket;
use App\Models\EventTicketType;
use App\Models\MarketingEvent;
use App\Services\AuditLogger;
use App\Services\CodeService;
use App\Services\EventService;
use App\Support\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MarketingEventController extends Controller
{
    public function store(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:5000'], 'image' => ['nullable', 'image', 'max:5120'], 'venue' => ['required', 'string', 'max:255'], 'location_id' => ['nullable', Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'capacity' => ['nullable', 'integer', 'min:1'], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'], 'sales_start_at' => ['nullable', 'date'], 'sales_end_at' => ['nullable', 'date', 'before_or_equal:ends_at'], 'allows_service_point_reservations' => ['nullable', 'boolean'], 'allows_reentry' => ['nullable', 'boolean'], 'status' => ['nullable', Rule::in(['draft', 'published'])]]);
        unset($validated['image']);
        $validated['image_path'] = $request->file('image')?->store('marketing-events/'.$business->getKey(), 'public');
        $event = $business->marketingEvents()->create([...$validated, 'public_token' => Str::random(40), 'name' => strip_tags($validated['name']), 'description' => strip_tags($validated['description'] ?? ''), 'venue' => strip_tags($validated['venue']), 'status' => $validated['status'] ?? 'draft', 'created_by' => $request->user()->getKey()]);
        $audit->log('marketing.event_created', $business, $request->user(), $event);

        return redirect()->route('marketing.events.show', $event->public_token)->with('success', 'Event created.');
    }

    public function show(string $event, CurrentBusiness $currentBusiness): Response
    {
        $business = $currentBusiness->get();
        $item = $business->marketingEvents()->where('public_token', $event)->with(['ticketTypes', 'reservations.tickets', 'tickets'])->firstOrFail();

        return Inertia::render('Marketing/EventShow', ['event' => $item, 'locations' => $business->locations()->where('status', 'active')->get(['id', 'name']), 'currency' => $business->currency, 'businessId' => $business->getKey()]);
    }

    public function storeTicketType(Request $request, string $event, CurrentBusiness $currentBusiness): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->marketingEvents()->where('public_token', $event)->firstOrFail();
        $validated = $request->validate(['name' => ['required', 'string', 'max:120'], 'price' => ['required', 'numeric', 'min:0'], 'deposit' => ['nullable', 'numeric', 'min:0', 'lte:price'], 'capacity' => ['nullable', 'integer', 'min:1']]);
        $item->ticketTypes()->create([...$validated, 'business_id' => $business->getKey(), 'name' => strip_tags($validated['name']), 'deposit' => $validated['deposit'] ?? 0, 'status' => 'active']);

        return back()->with('success', 'Ticket type added.');
    }

    public function checkIn(Request $request, string $event, CurrentBusiness $currentBusiness, EventService $events): JsonResponse|RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->marketingEvents()->where('public_token', $event)->firstOrFail();
        $validated = $request->validate(['code' => ['required', 'string', 'max:100'], 'scan_source' => ['required', Rule::in(['web_camera', 'keyboard', 'manual', 'image_upload', 'android_native', 'terminal'])], 'idempotency_key' => ['required', 'string', 'max:100'], 'location_id' => ['nullable', Rule::exists('locations', 'id')->where('business_id', $business->getKey())]]);
        $result = $events->checkIn($business, $request->user(), $validated['code'], $validated['scan_source'], $validated['idempotency_key'], $validated['location_id'] ?? null);
        abort_unless($result['ticket']->marketing_event_id === $item->getKey(), 404);
        if ($request->expectsJson()) {
            return response()->json(['result' => $result['result'], 'ticket' => $result['ticket']->only(['ticket_number', 'status', 'check_in_count'])]);
        }

        return back()->with('success', 'Check-in result: '.str_replace('_', ' ', $result['result']).'.');
    }

    public function publicShow(string $event): Response
    {
        $item = MarketingEvent::with(['ticketTypes' => fn ($q) => $q->where('status', 'active'), 'location', 'business.storeSetting'])->where('public_token', $event)->where('status', 'published')->firstOrFail();
        abort_if($item->business->status !== 'active', 404);

        return Inertia::render('Public/Event', ['event' => $item, 'store' => ['name' => $item->business->name, 'public_token' => $item->business->public_token, 'currency' => $item->business->currency, 'brand_color' => $item->business->brand_color ?: '#FE6207']]);
    }

    public function reserve(Request $request, string $event, EventService $events): RedirectResponse
    {
        $item = MarketingEvent::where('public_token', $event)->where('status', 'published')->firstOrFail();
        $business = $item->business;
        $validated = $request->validate(['ticket_type_id' => ['required', Rule::exists('event_ticket_types', 'id')->where('marketing_event_id', $item->getKey())->where('status', 'active')], 'name' => ['required', 'string', 'max:160'], 'email' => ['nullable', 'email', 'required_without:phone'], 'phone' => ['nullable', 'string', 'max:40', 'required_without:email'], 'quantity' => ['required', 'integer', 'min:1', 'max:20'], 'service_point_id' => ['nullable', Rule::exists('service_points', 'id')->where('business_id', $business->getKey())]]);
        $type = EventTicketType::where('business_id', $business->getKey())->findOrFail($validated['ticket_type_id']);
        $reservation = $events->reserve($business, $item, $type, $validated);

        return redirect()->route('public.events.reservations.show', $reservation->public_token);
    }

    public function reservation(string $reservation): Response
    {
        $item = EventReservation::with(['event.business', 'ticketType', 'tickets', 'order.invoice'])->where('public_token', $reservation)->firstOrFail();

        return Inertia::render('Public/EventReservation', ['reservation' => $item, 'store' => ['name' => $item->event->business->name, 'public_token' => $item->event->business->public_token, 'currency' => $item->event->business->currency]]);
    }

    public function ticket(string $ticket): Response
    {
        $item = EventTicket::with(['event.business', 'reservation', 'ticketType'])->where('public_token', $ticket)->firstOrFail();

        return Inertia::render('Public/EventTicket', ['ticket' => $item, 'qrUrl' => route('public.events.tickets.qr', $item->public_token), 'store' => ['name' => $item->event->business->name, 'public_token' => $item->event->business->public_token]]);
    }

    public function ticketQr(string $ticket, CodeService $codes): HttpResponse
    {
        $item = EventTicket::where('public_token', $ticket)->firstOrFail();

        return response($codes->qrSvg($item->public_token), 200, ['Content-Type' => 'image/svg+xml', 'Content-Disposition' => 'inline; filename="'.$item->ticket_number.'-qr.svg"', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function cancelReservation(Request $request, string $reservation): RedirectResponse
    {
        $item = EventReservation::where('public_token', $reservation)->firstOrFail();
        $request->validate(['contact' => ['required', 'string', 'max:255']]);
        $contact = Str::lower($request->string('contact')->toString());
        abort_unless(Str::lower((string) $item->email) === $contact || $item->phone === $request->string('contact')->toString(), 403);
        $item->update(['status' => 'cancelled']);
        $item->tickets()->update(['status' => 'cancelled']);

        return back()->with('success', $item->paid_total > 0 ? 'Reservation cancelled. Any refund must follow the linked payment record.' : 'Reservation cancelled.');
    }
}
