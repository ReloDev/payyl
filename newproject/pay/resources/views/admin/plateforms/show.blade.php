@extends('admin.layouts.app')

@section('title', $plateform->name . ' — PAY Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h3 mb-0">{{ $plateform->name }}</h1>
        <span class="text-muted"><code>{{ $plateform->origin }}</code></span>
    </div>
    <div class="d-flex gap-2">
        <form method="POST" action="{{ route('admin.plateforms.token', $plateform) }}">
            @csrf
            <button type="submit" class="btn btn-warning btn-sm" onclick="return confirm('Régénérer le jeton API ? L\'ancien jeton sera invalidé.')">Régénérer le jeton</button>
        </form>
        <a href="{{ route('admin.plateforms.transactions', $plateform) }}" class="btn btn-primary btn-sm">Toutes les transactions</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Informations</div>
            <div class="card-body">
                <p class="mb-2"><strong>Jeton créé le :</strong> {{ $plateform->token_created_at ? \Carbon\Carbon::parse($plateform->token_created_at)->format('d/m/Y H:i') : 'Jamais' }}</p>
                <p class="mb-0"><strong>Jeton actuel :</strong> <code>{{ $plateform->api_token ? \Illuminate\Support\Str::mask($plateform->api_token, '*', 8, -4) : 'Aucun' }}</code></p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Par service (30 j)</div>
            <div class="card-body">
                @forelse ($byService as $service => $count)
                    <div class="d-flex justify-content-between small mb-1">
                        <span>{{ $service }}</span>
                        <span class="fw-bold">{{ $count }}</span>
                    </div>
                @empty
                    <span class="text-muted small">Aucune donnée</span>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Par mode (30 j)</div>
            <div class="card-body">
                @forelse ($byMode as $mode => $count)
                    <div class="d-flex justify-content-between small mb-1">
                        <span>{{ $mode }}</span>
                        <span class="fw-bold">{{ $count }}</span>
                    </div>
                @empty
                    <span class="text-muted small">Aucune donnée</span>
                @endforelse
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Activité sur 30 jours</div>
    <div class="card-body">
        <canvas id="dailyChart" height="90"></canvas>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">10 dernières transactions</div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Référence</th>
                    <th>Service</th>
                    <th>Mode</th>
                    <th>Montant</th>
                    <th>Statut</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($latestTransactions as $tx)
                    <tr>
                        <td class="small">{{ $tx->created_at?->format('d/m/Y H:i') }}</td>
                        <td><code>{{ $tx->initial_reference }}</code></td>
                        <td class="small">{{ $tx->service }}</td>
                        <td class="small">{{ $tx->feda_payment_mode ?? '-' }}</td>
                        <td>{{ number_format((int) ($tx->amount ?? 0), 0, ',', ' ') }} Fcfa</td>
                        <td>
                            @php($badge = match($tx->status) { 'SUCCESS' => 'success', 'FAILED', 'REJECTED' => 'danger', default => 'warning' })
                            <span class="badge bg-{{ $badge }}">{{ $tx->status }}</span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.transactions.show', $tx->initial_reference) }}" class="btn btn-sm btn-outline-primary">Détail</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-3">Aucune transaction.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const stats = @json($dailyStats);
const labels = Object.keys(stats);
const counts = labels.map(d => stats[d].count);
const amounts = labels.map(d => stats[d].amount);

new Chart(document.getElementById('dailyChart'), {
    type: 'bar',
    data: {
        labels,
        datasets: [
            { label: 'Paiements', data: counts, yAxisID: 'y', backgroundColor: 'rgba(13, 110, 253, 0.5)' },
            { label: 'Montant réussi (Fcfa)', data: amounts, type: 'line', yAxisID: 'y1', borderColor: 'rgba(25, 135, 84, 1)', tension: 0.2 }
        ]
    },
    options: {
        scales: {
            y: { beginAtZero: true, position: 'left' },
            y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false } }
        }
    }
});
</script>
@endpush

