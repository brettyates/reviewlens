<?php

namespace App\Http\Controllers;

use App\Usage\UsageReport;
use Inertia\Inertia;
use Inertia\Response;

class UsageController extends Controller
{
    /**
     * Read-only AI spend totals. No auth, like the rest of the app; totals only.
     */
    public function __invoke(UsageReport $report): Response
    {
        return Inertia::render('usage', ['usage' => $report->build()]);
    }
}
