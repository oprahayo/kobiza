<?php

namespace App\Http\Controllers;

use App\Services\FinanceReportService;
use App\Support\CurrentBusiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ReportController extends Controller
{
    private const TYPES = ['summary', 'sales-channel', 'sales-product', 'sales-location', 'sales-staff', 'payment-method', 'expenses', 'inventory', 'customer-balances', 'cashier-shifts', 'hospitality', 'staff-performance'];

    public function index(Request $request, CurrentBusiness $currentBusiness, FinanceReportService $reports): Response
    {
        [$business, $type, $from, $to] = $this->context($request, $currentBusiness);

        return Inertia::render('Reports/Index', ['report' => $reports->report($business, $type, $from, $to), 'summary' => $reports->summary($business, $from, $to), 'type' => $type, 'types' => self::TYPES, 'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()], 'currency' => $business->currency]);
    }

    public function export(Request $request, string $format, CurrentBusiness $currentBusiness, FinanceReportService $reports): SymfonyResponse
    {
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);
        [$business, $type, $from, $to] = $this->context($request, $currentBusiness);
        $report = $reports->report($business, $type, $from, $to);
        $filename = 'kobiza-'.Str::slug($type).'-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.'.$format;
        if ($format === 'pdf') {
            return Pdf::loadView('pdf.report', compact('business', 'report', 'type', 'from', 'to'))->setPaper('a4', 'landscape')->download($filename);
        }

        return response()->streamDownload(function () use ($report) {
            $output = fopen('php://output', 'w');
            fputcsv($output, $report['columns']);
            foreach ($report['rows'] as $row) {
                fputcsv($output, $row);
            } fclose($output);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function context(Request $request, CurrentBusiness $currentBusiness): array
    {
        $validated = $request->validate(['type' => ['nullable', Rule::in(self::TYPES)], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $business = $currentBusiness->get();
        $type = $validated['type'] ?? 'summary';
        if ($type === 'staff-performance') {
            abort_unless($request->user()->hasBusinessPermission($business, 'view_staff_reports'), 403);
        }
        $from = isset($validated['from']) ? now()->parse($validated['from'])->startOfDay() : now()->startOfMonth();
        $to = isset($validated['to']) ? now()->parse($validated['to'])->endOfDay() : now()->endOfDay();

        return [$business, $type, $from, $to];
    }
}
