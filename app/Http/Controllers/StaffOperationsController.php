<?php

namespace App\Http\Controllers;

use App\Services\FinanceReportService;
use App\Support\CurrentBusiness;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffOperationsController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness, FinanceReportService $reports): Response
    {
        $business = $currentBusiness->get();
        $from = $request->filled('from') ? now()->parse($request->string('from'))->startOfDay() : now()->startOfMonth();
        $to = $request->filled('to') ? now()->parse($request->string('to'))->endOfDay() : now()->endOfDay();

        return Inertia::render('Operations/Staff', ['staff' => $business->users()->with('currentBusiness')->get()->map(fn ($user) => ['id' => $user->getKey(), 'name' => $user->name, 'email' => $user->email, 'status' => $user->pivot->status, 'role' => $user->roleFor($business)?->name, 'location_id' => $user->pivot->location_id]), 'performance' => $reports->report($business, 'staff-performance', $from, $to), 'locations' => $business->locations()->get(['id', 'name']), 'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()], 'currency' => $business->currency]);
    }
}
