<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PlatformStats;
use Illuminate\View\View;

class OverviewController extends Controller
{
    public function __invoke(PlatformStats $stats): View
    {
        $weeks = $stats->newShopsPerWeek();

        return view('admin.overview', [
            'totals' => $stats->totals(),
            'weeks' => $weeks,
            'maxWeek' => max(1, $weeks->max('count')),
            'actions' => $stats->recentPlatformActions(),
        ]);
    }
}
