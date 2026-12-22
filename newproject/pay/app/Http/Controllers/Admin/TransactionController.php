<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plateform;
use App\Models\Transaction;
use App\Repositories\FedaPayRepository;
use App\Repositories\MTNMoMoRepository;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionController extends Controller
{
    private const PAYMENT_TYPES = ['REQUEST PAYMENT FROM USER', 'CREATE PAYMENT URL'];

    private const LOG_TYPES = ['CHECK PAYMENT STATUS', 'CHECK ACCOUNT BALANCE'];

    public function __construct(
        private readonly MTNMoMoRepository $mtnRepository,
        private readonly FedaPayRepository $fedaPayRepository,
    ) {}

    public function index(Request $request, ?Plateform $plateform = null): View
    {
        $filtered = $this->getFilteredTransactions($request, $plateform);

        $perPage = 25;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $items = $filtered->slice(($page - 1) * $perPage, $perPage)->values();

        $paginator = new LengthAwarePaginator(
            $items,
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $initialRefs = $items->pluck('initial_reference')->filter()->unique()->values()->all();
        $attemptCounts = $initialRefs === []
            ? collect()
            : Transaction::query()
                ->whereIn('initial_reference', $initialRefs)
                ->selectRaw('initial_reference, COUNT(*) as total')
                ->groupBy('initial_reference')
                ->pluck('total', 'initial_reference');

        return view('admin.transactions.index', [
            'plateform' => $plateform,
            'plateforms' => $plateform ? collect() : Plateform::query()->orderBy('name')->get(),
            'transactions' => $paginator,
            'attemptCounts' => $attemptCounts,
            'filters' => $request->query(),
        ]);
    }

    public function export(Request $request, Plateform $plateform): StreamedResponse
    {
        $filtered = $this->getFilteredTransactions($request, $plateform);
        $filename = 'transactions_'.$plateform->id.'_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($filtered) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Date',
                'Reference',
                'Type',
                'Service',
                'Mode',
                'Montant',
                'Telephone',
                'Email',
                'Statut',
            ], ';');

            foreach ($filtered as $tx) {
                fputcsv($handle, [
                    $tx->created_at?->format('Y-m-d H:i:s'),
                    $tx->initial_reference ?? $tx->reference,
                    $tx->type,
                    $tx->service,
                    $tx->feda_payment_mode,
                    $tx->amount,
                    $tx->phone_number,
                    $tx->customer_email,
                    $tx->status,
                ], ';');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function show(string $reference): View
    {
        $rows = Transaction::query()
            ->where('initial_reference', $reference)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            abort(404, 'Transaction introuvable.');
        }

        $paymentRow = $rows->reverse()->first(
            fn (Transaction $t) => in_array($t->type, self::PAYMENT_TYPES, true)
        ) ?? $rows->last();

        $plateform = Plateform::where('origin', $paymentRow->origin)->first();

        $timeline = $rows->map(function (Transaction $row) {
            return [
                'model' => $row,
                'request_formatted' => $this->formatPayload($row->request),
                'response_formatted' => $this->formatPayload($row->response),
            ];
        });

        return view('admin.transactions.show', [
            'reference' => $reference,
            'paymentRow' => $paymentRow,
            'plateform' => $plateform,
            'timeline' => $timeline,
            'paymentLink' => rtrim((string) config('app.url'), '/').'/entry_point/'.$reference,
        ]);
    }

    public function refresh(string $reference): RedirectResponse
    {
        $paymentRow = Transaction::query()
            ->where('initial_reference', $reference)
            ->whereIn('type', self::PAYMENT_TYPES)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if (! $paymentRow) {
            return back()->with('error', 'Transaction introuvable.');
        }

        if ($paymentRow->service === 'MTN MOMO PAY') {
            $result = $this->mtnRepository->payment_status_direct($reference, $paymentRow->origin);
        } elseif ($paymentRow->service === 'FEDAPAY') {
            $result = $this->fedaPayRepository->payment_status_direct($reference, $paymentRow->origin);
        } else {
            return back()->with('error', "Service {$paymentRow->service} non pris en charge.");
        }

        if (isset($result['status'])) {
            return back()->with('status', 'Statut vérifié auprès du fournisseur : '.$result['status']);
        }

        return back()->with('error', $result['error'] ?? 'Impossible de vérifier le statut.');
    }

    private function getFilteredTransactions(Request $request, ?Plateform $plateform): Collection
    {
        $showLogs = $request->boolean('show_logs');
        $types = $showLogs ? array_merge(self::PAYMENT_TYPES, self::LOG_TYPES) : self::PAYMENT_TYPES;

        $query = Transaction::query()->whereIn('type', $types);

        if ($plateform !== null) {
            $query->where('origin', $plateform->origin);
        } elseif ($request->filled('origin')) {
            $query->where('origin', (string) $request->query('origin'));
        }

        [$from, $to] = $this->resolvePeriod(
            (string) $request->query('period', 'all'),
            $request->query('from'),
            $request->query('to')
        );

        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }
        if ($to !== null) {
            $query->where('created_at', '<=', $to);
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('service')) {
            $query->where('service', (string) $request->query('service'));
        }

        if ($request->filled('mode')) {
            $query->where('feda_payment_mode', (string) $request->query('mode'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('initial_reference', 'like', '%'.$search.'%')
                    ->orWhere('reference', 'like', '%'.$search.'%')
                    ->orWhere('phone_number', 'like', '%'.$search.'%')
                    ->orWhere('customer_email', 'like', '%'.$search.'%')
                    ->orWhere('amount', 'like', '%'.$search.'%');
            });
        }

        $rows = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get([
                'id',
                'reference',
                'initial_reference',
                'service',
                'origin',
                'type',
                'status',
                'phone_number',
                'amount',
                'customer_email',
                'feda_payment_mode',
                'created_at',
            ]);

        if (! $showLogs) {
            $rows = $rows->unique('initial_reference')->values();
        }

        $sort = (string) $request->query('sort', 'date_desc');

        return match ($sort) {
            'date_asc' => $rows->sortBy(fn (Transaction $t) => [$t->created_at?->timestamp ?? 0, $t->id])->values(),
            'amount_desc' => $rows->sortByDesc(fn (Transaction $t) => (int) ($t->amount ?? 0))->values(),
            'amount_asc' => $rows->sortBy(fn (Transaction $t) => (int) ($t->amount ?? 0))->values(),
            default => $rows->values(),
        };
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

    private function formatPayload(?string $payload): string
    {
        if ($payload === null || $payload === '') {
            return '';
        }

        $decoded = json_decode($payload, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $formatted = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $payload;
        } else {
            $formatted = $payload;
        }

        if (mb_strlen($formatted) > 20000) {
            return mb_substr($formatted, 0, 20000)."\n... [tronqué à 20 000 caractères]";
        }

        return $formatted;
    }
}
