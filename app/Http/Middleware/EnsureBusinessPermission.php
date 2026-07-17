<?php

namespace App\Http\Middleware;

use App\Support\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessPermission
{
    public function __construct(private readonly CurrentBusiness $currentBusiness) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $business = $this->currentBusiness->get();

        abort_unless(
            $business && $request->user()->hasBusinessPermission($business, $permission),
            403,
        );

        return $next($request);
    }
}
