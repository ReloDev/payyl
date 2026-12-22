<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plateform;
use App\Models\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PlateformController extends Controller
{
    public function show(Plateform $plateform): View
    {
        $since = now()->subDays(29)->startOfDay();

        $allRecent = Transaction::query()
            ->where('origin', $plateform->origin)
            ->whereIn('type', ['REQUEST PAYMENT FROM USER', 'CREATE PAYMENT URL'])
            ->whereNotNull('initial_reference')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get([
                'id',
                'initial_reference',
                'service',
                'feda_payment_mode',
                'status',
                'amount',
                'phone_number',
                'customer_email',
                'created_at',
            ])
            ->unique('initial_reference');

        $latestTen = $allRecent->take(10);

        $last30Days = $allRecent->filter(
            fn (Transaction $t) => $t->created_at !== null && $t->created_at->greaterThanOrEqualTo($since)
        );

        $dailyStats = [];
        for ($i = 29; $i >= 0; $i--) {
            $day = now()->subDays($i)->format('Y-m-d');
            $dailyStats[$day] = ['count' => 0, 'amount' => 0];
        }

        foreach ($last30Days as $tx) {
            $day = $tx->created_at->format('Y-m-d');
            if (isset($dailyStats[$day])) {
                $dailyStats[$day]['count']++;
                if ($tx->status === 'SUCCESS') {
                    $dailyStats[$day]['amount'] += (int) ($tx->amount ?? 0);
                }
            }
        }

        $byService = $last30Days->groupBy('service')->map->count();
        $byMode = $last30Days->groupBy(fn (Transaction $t) => $t->feda_payment_mode ?: 'N/A')->map->count();

        return view('admin.plateforms.show', [
            'plateform' => $plateform,
            'latestTransactions' => $latestTen,
            'dailyStats' => $dailyStats,
            'byService' => $byService,
            'byMode' => $byMode,
        ]);
    }

    public function regenerateToken(Plateform $plateform): RedirectResponse
    {
        $plateform->api_token = Str::random(60);
        $plateform->token_created_at = now();
        $plateform->save();

        return back()->with('status', 'Jeton API régénéré avec succès.');
    }
}

