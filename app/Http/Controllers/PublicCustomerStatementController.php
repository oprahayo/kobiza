<?php

namespace App\Http\Controllers;

use App\Models\CustomerStatementLink;
use App\Services\CustomerStatementService;
use Barryvdh\DomPDF\Facade\Pdf;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PublicCustomerStatementController extends Controller
{
    public function show(string $token, CustomerStatementService $statements): Response
    {
        $link = $this->link($token);
        $link->increment('access_count');
        $link->update(['last_accessed_at' => now()]);

        $statement = $statements->build($link->business, $link->customer, $link->date_from?->startOfDay(), $link->date_to?->endOfDay());
        $statement['rows'] = $statement['rows']->map(fn ($row) => collect($row)->except('url')->all());

        return Inertia::render('Public/Statement', ['business' => $link->business->only(['name', 'email', 'phone', 'logo_path']), 'customer' => $link->customer->only(['name', 'company_name']), 'statement' => $statement, 'currency' => $link->business->currency, 'token' => $token]);
    }

    public function pdf(string $token, CustomerStatementService $statements): SymfonyResponse
    {
        $link = $this->link($token);

        return Pdf::loadView('pdf.customer-statement', ['business' => $link->business, 'customer' => $link->customer, 'statement' => $statements->build($link->business, $link->customer, $link->date_from?->startOfDay(), $link->date_to?->endOfDay()), 'from' => $link->date_from, 'to' => $link->date_to])->setPaper('a4')->download('customer-statement.pdf');
    }

    private function link(string $token): CustomerStatementLink
    {
        return CustomerStatementLink::with(['business', 'customer'])->where('public_token', $token)->where('expires_at', '>', now())->firstOrFail();
    }
}
