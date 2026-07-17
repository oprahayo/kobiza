<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\CodeService;
use App\Services\HospitalityOrderService;
use App\Services\PaymentService;
use App\Support\CurrentBusiness;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class HospitalityController extends Controller
{
    public function index(CurrentBusiness $currentBusiness): InertiaResponse
    {
        $business = $currentBusiness->get();
        $profile = $business->hospitalityProfile()->firstOrCreate([], ['enabled' => false, 'template' => 'restaurant', 'allow_pay_later' => true, 'auto_assign_staff' => true, 'order_sound_default' => true]);

        return Inertia::render('Hospitality/Index', [
            'profile' => $profile,
            'locations' => $business->locations()->where('status', 'active')->get(['id', 'name']),
            'areas' => $business->venueAreas()->with('location:id,name')->withCount('servicePoints')->orderBy('position')->get(),
            'servicePoints' => $business->servicePoints()->with(['area:id,name', 'location:id,name', 'qrCode:id,service_point_id,public_token,scan_count', 'assignments.user:id,name'])->orderBy('code')->get()->map(fn ($point) => [
                ...$point->toArray(), 'qr_url' => $point->qrCode ? route('hospitality.points.qr', $point) : null,
            ]),
            'stations' => $business->preparationStations()->withCount('routes')->orderBy('name')->get(),
            'sessions' => $business->tableSessions()->with(['servicePoint.area', 'assignedUser:id,name'])->withCount('orders')->where('status', 'open')->latest('opened_at')->get(),
            'orders' => $business->orders()->with(['servicePoint.area', 'tableSession.assignedUser:id,name', 'stationRoutes.station:id,name', 'stationRoutes.item:id,order_id,item_name,quantity,description'])->whereNotNull('service_point_id')->whereNotIn('hospitality_status', ['closed', 'cancelled'])->latest()->limit(40)->get(),
            'staff' => $business->users()->wherePivot('status', 'active')->get(['users.id', 'users.name']),
            'alerts' => $business->staffOrderAlerts()->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', auth()->id()))->latest()->limit(30)->get(),
            'currency' => $business->currency,
        ]);
    }

    public function updateProfile(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'template' => ['required', Rule::in(['restaurant', 'bar_lounge', 'club', 'cafe'])],
            'allow_pay_later' => ['required', 'boolean'],
            'auto_assign_staff' => ['required', 'boolean'],
            'order_sound_default' => ['required', 'boolean'],
            'opening_hours' => ['nullable', 'string', 'max:500'],
        ]);
        $profile = $business->hospitalityProfile()->firstOrCreate();
        $old = $profile->toArray();
        $profile->update([...$validated, 'opening_hours' => filled($validated['opening_hours'] ?? null) ? ['display' => $validated['opening_hours']] : null]);
        $theme = $validated['template'];
        $business->storeSetting()->updateOrCreate([], ['name' => $business->name, 'status' => 'published', 'theme' => $theme, 'brand_color' => $business->brand_color ?: '#FE6207']);
        $audit->log('hospitality.profile_updated', $business, $request->user(), $profile, $old, $profile->fresh()->toArray());

        return back()->with('success', 'Hospitality Mode settings saved.');
    }

    public function storeArea(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())], 'name' => ['required', 'string', 'max:100']]);
        $area = $business->venueAreas()->firstOrCreate($validated, ['position' => (int) $business->venueAreas()->max('position') + 1, 'status' => 'active']);
        $audit->log('hospitality.area_saved', $business, $request->user(), $area, newValues: $validated);

        return back()->with('success', 'Venue area added.');
    }

    public function bulkPoints(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'venue_area_id' => ['required', Rule::exists('venue_areas', 'id')->where('business_id', $business->getKey())],
            'type' => ['required', Rule::in(['table', 'seat', 'booth', 'vip_area', 'bar_stool', 'room', 'cabana', 'counter', 'parking_bay', 'salon_chair'])],
            'prefix' => ['required', 'string', 'max:8', 'regex:/^[A-Za-z0-9]+$/'],
            'start' => ['required', 'integer', 'min:0', 'max:9999'],
            'quantity' => ['required', 'integer', 'min:1', 'max:200'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'seats' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
        $area = $business->venueAreas()->findOrFail($validated['venue_area_id']);
        DB::transaction(function () use ($business, $area, $validated) {
            for ($index = 0; $index < $validated['quantity']; $index++) {
                $number = $validated['start'] + $index;
                $code = Str::upper($validated['prefix']).str_pad((string) $number, 2, '0', STR_PAD_LEFT);
                $point = $business->servicePoints()->firstOrCreate(['code' => $code], ['location_id' => $area->location_id, 'venue_area_id' => $area->getKey(), 'name' => Str::headline($validated['type']).' '.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'type' => $validated['type'], 'capacity' => $validated['capacity'], 'status' => 'available']);
                $point->qrCode()->firstOrCreate([], ['business_id' => $business->getKey(), 'public_token' => Str::random(40), 'status' => 'active']);
                for ($seat = 1; $seat <= ($validated['seats'] ?? 0); $seat++) {
                    $point->seats()->firstOrCreate(['code' => $code.'-S'.$seat], ['business_id' => $business->getKey(), 'name' => 'Seat '.$seat, 'status' => 'available']);
                }
            }
        });
        $audit->log('hospitality.service_points_bulk_created', $business, $request->user(), 'service_points', newValues: ['area_id' => $area->getKey(), 'quantity' => $validated['quantity'], 'prefix' => $validated['prefix']]);

        return back()->with('success', "{$validated['quantity']} service points and QR codes configured.");
    }

    public function assign(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'service_point_ids' => ['nullable', 'array', 'max:200', 'required_without:venue_area_id'],
            'service_point_ids.*' => [Rule::exists('service_points', 'id')->where('business_id', $business->getKey())],
            'venue_area_id' => ['nullable', 'required_without:service_point_ids', Rule::exists('venue_areas', 'id')->where('business_id', $business->getKey())],
            'user_id' => ['required', Rule::exists('business_user', 'user_id')->where('business_id', $business->getKey())->where('status', 'active')],
            'replace' => ['nullable', 'boolean'],
        ]);
        $points = $business->servicePoints()
            ->when(filled($validated['venue_area_id'] ?? null), fn ($query) => $query->where('venue_area_id', $validated['venue_area_id']))
            ->when(blank($validated['venue_area_id'] ?? null), fn ($query) => $query->whereIn('id', $validated['service_point_ids'] ?? []))
            ->get();
        foreach ($points as $point) {
            if ($validated['replace'] ?? false) {
                $point->assignments()->delete();
            }
            $point->assignments()->updateOrCreate(['user_id' => $validated['user_id']], ['business_id' => $business->getKey(), 'role' => 'waiter', 'active' => true]);
        }
        $audit->log('hospitality.staff_assigned', $business, $request->user(), 'service_points', newValues: ['service_point_ids' => $points->pluck('id')->all(), 'user_id' => $validated['user_id'], 'replace' => (bool) ($validated['replace'] ?? false)]);

        return back()->with('success', "Waiter assignment saved for {$points->count()} service points.");
    }

    public function updatePoint(Request $request, string $point, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $servicePoint = $business->servicePoints()->findOrFail($point);
        $validated = $request->validate([
            'status' => ['required', Rule::in(['available', 'inactive'])],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        if ($validated['status'] === 'inactive' && $servicePoint->sessions()->where('status', 'open')->exists()) {
            return back()->withErrors(['status' => 'Close the active table session before disabling this service point.']);
        }
        $old = $servicePoint->only(array_keys($validated));
        $servicePoint->update(array_filter($validated, fn ($value) => $value !== null));
        $audit->log('hospitality.service_point_updated', $business, $request->user(), $servicePoint, $old, $servicePoint->fresh()->only(array_keys($validated)));

        return back()->with('success', "{$servicePoint->code} updated.");
    }

    public function storeStation(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['name' => ['required', 'string', 'max:100'], 'type' => ['required', Rule::in(['kitchen', 'bar', 'grill', 'dessert', 'shisha', 'general'])], 'location_id' => ['nullable', Rule::exists('locations', 'id')->where('business_id', $business->getKey())]]);
        $station = $business->preparationStations()->firstOrCreate(['name' => $validated['name']], [...$validated, 'status' => 'active']);
        $audit->log('hospitality.station_saved', $business, $request->user(), $station, newValues: $validated);

        return back()->with('success', 'Preparation station added.');
    }

    public function assignStation(Request $request, CurrentBusiness $currentBusiness, AuditLogger $audit): RedirectResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate(['station_id' => ['required', Rule::exists('preparation_stations', 'id')->where('business_id', $business->getKey())], 'target_type' => ['required', Rule::in(['product', 'category'])], 'target_id' => ['required', 'integer']]);
        $relation = $validated['target_type'] === 'product' ? $business->products() : $business->categories();
        $target = $relation->findOrFail($validated['target_id']);
        $old = $target->preparation_station_id;
        $target->update(['preparation_station_id' => $validated['station_id']]);
        $audit->log('hospitality.preparation_route_assigned', $business, $request->user(), $target, ['preparation_station_id' => $old], ['preparation_station_id' => $validated['station_id']]);

        return back()->with('success', 'Preparation route saved.');
    }

    public function orderStatus(Request $request, string $order, CurrentBusiness $currentBusiness, HospitalityOrderService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->orders()->whereNotNull('service_point_id')->findOrFail($order);
        $validated = $request->validate(['status' => ['required', Rule::in(['new', 'accepted', 'preparing', 'ready', 'served', 'awaiting_payment', 'paid', 'closed', 'cancelled'])]]);
        $service->transition($business, $item, $request->user(), $validated['status']);

        return back()->with('success', 'Hospitality order status updated.');
    }

    public function closeSession(Request $request, string $session, CurrentBusiness $currentBusiness, HospitalityOrderService $service): RedirectResponse
    {
        $business = $currentBusiness->get();
        $item = $business->tableSessions()->findOrFail($session);
        $service->close($business, $item, $request->user());

        return back()->with('success', 'Table session closed.');
    }

    public function recordSessionPayment(Request $request, string $session, CurrentBusiness $currentBusiness, PaymentService $payments, HospitalityOrderService $hospitality): RedirectResponse
    {
        $business = $currentBusiness->get();
        $tableSession = $business->tableSessions()->findOrFail($session);
        $hospitality->refreshSession($tableSession);
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999999.99'],
            'method' => ['required', Rule::in(['cash', 'bank_transfer', 'external_pos'])],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $amount = round((float) $validated['amount'], 2);
        if ($amount > (float) $tableSession->fresh()->balance_total) {
            return back()->withErrors(['amount' => 'Payment cannot exceed the table session balance.']);
        }

        DB::transaction(function () use ($business, $tableSession, $payments, $request, $validated, $amount, $hospitality) {
            $remaining = $amount;
            $orders = $tableSession->orders()->with('invoice')->where('balance_total', '>', 0)->oldest()->get();
            foreach ($orders as $order) {
                if ($remaining <= 0) {
                    break;
                }
                $invoice = $order->invoice;
                if (! $invoice || (float) $invoice->balance_total <= 0) {
                    continue;
                }
                $allocation = min($remaining, (float) $invoice->balance_total);
                $payments->record($business, $invoice, $request->user(), [
                    'amount' => $allocation,
                    'method' => $validated['method'],
                    'status' => 'confirmed',
                    'gateway_reference' => $validated['reference'] ?? null,
                    'notes' => trim('Table session '.$tableSession->public_token.' '.($validated['notes'] ?? '')),
                    'payment_date' => now(),
                ]);
                $remaining = round($remaining - $allocation, 2);
            }
            if ($remaining > 0.009) {
                throw ValidationException::withMessages(['amount' => 'No outstanding session invoice can receive the remaining payment.']);
            }
            $hospitality->refreshSession($tableSession);
        });

        return back()->with('success', 'Table session payment recorded and receipt generated.');
    }

    public function alerts(CurrentBusiness $currentBusiness): JsonResponse
    {
        $business = $currentBusiness->get();

        return response()->json(['alerts' => $business->staffOrderAlerts()->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', auth()->id()))->whereNull('seen_at')->latest()->limit(30)->get()]);
    }

    public function pointQr(string $point, CurrentBusiness $currentBusiness, CodeService $codes): Response
    {
        $item = $currentBusiness->get()->servicePoints()->with('qrCode')->findOrFail($point);
        abort_unless($item->qrCode, 404);

        return response($codes->qrSvg(route('public.hospitality.scan', $item->qrCode->public_token)), 200, ['Content-Type' => 'image/svg+xml', 'Content-Disposition' => 'inline; filename="'.$item->code.'-qr.svg"']);
    }

    public function printPoints(Request $request, CurrentBusiness $currentBusiness, CodeService $codes): View
    {
        $business = $currentBusiness->get();
        $ids = collect(explode(',', (string) $request->query('points')))->filter()->map(fn ($id) => (int) $id)->take(200);
        $points = $business->servicePoints()->with(['area', 'qrCode'])->when($ids->isNotEmpty(), fn ($query) => $query->whereIn('id', $ids))->orderBy('code')->get();

        return view('hospitality.service-point-qr', ['business' => $business, 'points' => $points, 'codes' => $codes]);
    }
}
