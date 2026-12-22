<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plateform;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $period = (string) $request->query('period', '30d');
        [$from, $to] = $this->resolvePeriod($period, $request->query('from'), $request->query('to'));

        $plateforms = Plateform::query()->orderBy('name')->get();

        $cards = $plateforms->map(function (Plateform $plateform) use ($from, $to) {
            $query = Transaction::query()
                ->where('origin', $plateform->origin)
                ->whereIn('type', ['REQUEST PAYMENT FROM USER', 'CREATE PAYMENT URL'])
                ->whereNotNull('initial_reference');

            if ($from !== null) {
                $query->where('created_at', '>=', $from);
            }
            if ($to !== null) {
                $query->where('created_at', '<=', $to);
            }

            $rows = $query
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['id', 'initial_reference', 'status', 'amount', 'created_at'])
                ->unique('initial_reference');

            $successRows = $rows->where('status', 'SUCCESS');
            $pendingRows = $rows->whereIn('status', ['INITIALIZED', 'PENDING']);
            $failedRows = $rows->whereIn('status', ['FAILED', 'REJECTED']);

            $successAmount = $successRows->sum(fn (Transaction $t) => (int) ($t->amount ?? 0));
            $lastPayment = $rows->first()?->created_at;

            return [
                'plateform' => $plateform,
                'total' => $rows->count(),
                'success_count' => $successRows->count(),
                'pending_count' => $pendingRows->count(),
                'failed_count' => $failedRows->count(),
                'success_amount' => $successAmount,
                'last_payment_at' => $lastPayment,
            ];
        });

        return view('admin.dashboard', [
            'cards' => $cards,
            'period' => $period,
            'from' => $request->query('from'),
            'to' => $request->query('to'),
        ]);
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function resolvePeriod(string $period, ?string $from, ?string $to): array
    {
        return match ($period) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            '7d' => [now()->subDays(7)->startOfDay(), now()->endOfDay()],
            '30d' => [now()->subDays(30)->startOfDay(), now()->endOfDay()],
            'custom' => [
                $from ? Carbon::parse($from)->startOfDay() : null,
                $to ? Carbon::parse($to)->endOfDay() : null,
            ],
            default => [null, null],
        };
    }
}

