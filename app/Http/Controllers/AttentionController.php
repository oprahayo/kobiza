<?php

namespace App\Http\Controllers;

use App\Services\AttentionService;
use App\Support\CurrentBusiness;
use Inertia\Inertia;
use Inertia\Response;

class AttentionController extends Controller
{
    public function __invoke(CurrentBusiness $currentBusiness, AttentionService $attention): Response
    {
        return Inertia::render('Operations/Attention', ['alerts' => $attention->alerts($currentBusiness->get())]);
    }
}
