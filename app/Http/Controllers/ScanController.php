<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\EventTicket;
use App\Models\Location;
use App\Services\ProductScanResolver;
use App\Support\CurrentBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ScanController extends Controller
{
    public function workspace(Request $request, string $mode, CurrentBusiness $currentBusiness): Response
    {
        abort_unless(in_array($mode, ['products', 'inventory'], true), 404);
        $business = $currentBusiness->get();
        $permission = $mode === 'inventory' ? 'adjust_inventory' : 'manage_products';
        abort_unless($request->user()->hasBusinessPermission($business, $permission), 403);

        return Inertia::render('Scanner/Index', [
            'mode' => $mode === 'inventory' ? 'inventory' : 'lookup',
            'locations' => $business->locations()->where('status', 'active')->orderByDesc('is_default_pos')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function resolve(Request $request, CurrentBusiness $currentBusiness, ProductScanResolver $resolver): JsonResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'barcode_value' => ['required', 'string', 'max:1000'],
            'barcode_format' => ['nullable', 'string', 'max:40'],
            'scan_source' => ['required', Rule::in(['web_camera', 'keyboard', 'manual', 'image_upload', 'android_native', 'terminal', 'offline_cache'])],
            'timestamp' => ['required', 'date'],
            'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())->where('status', 'active')],
            'mode' => ['required', Rule::in(['pos', 'lookup', 'inventory', 'receiving', 'event'])],
        ]);
        $this->authoriseMode($request, $business, $validated['mode']);
        $location = $business->locations()->where('status', 'active')->findOrFail($validated['location_id']);
        if ($validated['mode'] === 'event') {
            $ticket = EventTicket::with(['event:id,name,starts_at,ends_at,allows_reentry', 'reservation:id,name'])
                ->where('business_id', $business->getKey())
                ->where(fn ($query) => $query->where('public_token', trim($validated['barcode_value']))->orWhere('ticket_number', trim($validated['barcode_value'])))
                ->first();
            if (! $ticket) {
                return response()->json(['found' => false, 'message' => 'Ticket Not Found', 'scan' => $this->scanResult($validated)], 404);
            }

            return response()->json(['found' => true, 'scan' => $this->scanResult($validated), 'match' => ['event_ticket' => ['token' => $ticket->public_token, 'ticket_number' => $ticket->ticket_number, 'status' => $ticket->status, 'check_in_count' => $ticket->check_in_count, 'guest_name' => $ticket->reservation?->name], 'event' => $ticket->event?->only(['name', 'starts_at', 'ends_at', 'allows_reentry']), 'location' => $location->only(['id', 'name'])]]);
        }
        $match = $resolver->resolve($business, $location, $validated['barcode_value'], $request->getHost());

        if (! $match) {
            return response()->json([
                'found' => false,
                'message' => 'Product Not Found',
                'scan' => $this->scanResult($validated),
            ], 404);
        }

        return response()->json([
            'found' => true,
            'scan' => $this->scanResult($validated),
            'match' => $match,
        ]);
    }

    public function cache(Request $request, CurrentBusiness $currentBusiness, ProductScanResolver $resolver): JsonResponse
    {
        $business = $currentBusiness->get();
        $validated = $request->validate([
            'location_id' => ['required', Rule::exists('locations', 'id')->where('business_id', $business->getKey())->where('status', 'active')],
            'mode' => ['required', Rule::in(['pos', 'lookup', 'inventory', 'receiving', 'event'])],
        ]);
        $this->authoriseMode($request, $business, $validated['mode']);
        $location = Location::where('business_id', $business->getKey())->findOrFail($validated['location_id']);

        return response()->json([
            'business_id' => $business->getKey(),
            'location_id' => $location->getKey(),
            'generated_at' => now()->toISOString(),
            'products' => $validated['mode'] === 'event' ? [] : $resolver->cache($business, $location),
        ]);
    }

    private function authoriseMode(Request $request, Business $business, string $mode): void
    {
        $permission = match ($mode) {
            'pos' => 'create_orders',
            'inventory' => 'adjust_inventory',
            'receiving' => 'receive_stock',
            'event' => 'manage_events',
            default => 'manage_products',
        };

        abort_unless($request->user()->hasBusinessPermission($business, $permission), 403);
        if ($mode === 'pos') {
            abort_unless($request->user()->hasBusinessPermission($business, 'use_pos'), 403);
        }
    }

    private function scanResult(array $validated): array
    {
        return [
            'barcode_value' => trim($validated['barcode_value']),
            'barcode_format' => $validated['barcode_format'] ?? 'unknown',
            'scan_source' => $validated['scan_source'],
            'timestamp' => $validated['timestamp'],
        ];
    }
}
