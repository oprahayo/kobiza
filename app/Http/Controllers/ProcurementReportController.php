<?php

namespace App\Http\Controllers;

use App\Services\ProcurementReportService;
use App\Support\CurrentBusiness;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ProcurementReportController extends Controller
{
    public function index(Request $request, CurrentBusiness $currentBusiness, ProcurementReportService $reports): Response
    {
        [$business, $type, $from, $to] = $this->context($request, $currentBusiness);

        return Inertia::render('Procurement/Reports', ['report' => $reports->report($business, $type, $from, $to), 'type' => $type, 'types' => ProcurementReportService::TYPES, 'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()], 'currency' => $business->currency]);
    }

    public function export(Request $request, string $format, CurrentBusiness $currentBusiness, ProcurementReportService $reports): SymfonyResponse
    {
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);
        [$business, $type, $from, $to] = $this->context($request, $currentBusiness);
        $report = $reports->report($business, $type, $from, $to);
        $filename = 'kobiza-procurement-'.Str::slug($type).'-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.'.$format;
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
        $validated = $request->validate(['type' => ['nullable', Rule::in(ProcurementReportService::TYPES)], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $business = $currentBusiness->get();
        $type = $validated['type'] ?? ProcurementReportService::TYPES[0];
        $from = isset($validated['from']) ? now()->parse($validated['from'])->startOfDay() : now()->startOfMonth();
        $to = isset($validated['to']) ? now()->parse($validated['to'])->endOfDay() : now()->endOfDay();

        return [$business, $type, $from, $to];
    }
}
