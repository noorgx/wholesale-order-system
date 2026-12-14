<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Reports\ReportService;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    /**
     * Sales report (staff).
     *
     * Net sales per day and top products for a date range (max 366 days). Cached; `ETag` supported.
     */
    public function sales(Request $request, ReportService $reports): JsonResponse
    {
        Gate::authorize('reports.view');
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        abort_if($from->diffInDays($to) > 366, 422, 'Range too long: at most 366 days');

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'currency' => (string) config('wholesale.currency'),
            'by_day' => $reports->salesByDay($from, $to),
            'top_products' => $reports->topProducts($from, $to),
        ]);
    }

    /** Stock at or below its reorder point (staff). */
    public function lowStock(ReportService $reports): JsonResponse
    {
        Gate::authorize('reports.view');

        return response()->json(['data' => $reports->lowStock()]);
    }

    /** Open receivables by days past due (staff). */
    public function receivables(ReportService $reports): JsonResponse
    {
        Gate::authorize('reports.view');

        return response()->json(['currency' => (string) config('wholesale.currency')] + $reports->receivablesAging(CarbonImmutable::today()));
    }
}
