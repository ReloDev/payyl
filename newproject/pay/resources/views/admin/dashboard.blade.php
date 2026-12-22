@extends('admin.layouts.app')

@section('title', 'Tableau de bord — PAY Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <h1 class="h3 mb-0">Tableau de bord des plateformes</h1>
    <form method="GET" action="{{ route('admin.dashboard') }}" class="d-flex flex-wrap gap-2 align-items-center">
        <select name="period" class="form-select form-select-sm" style="width: auto;" onchange="this.form.submit()">
            <option value="today" @selected($period === 'today')>Aujourd'hui</option>
            <option value="7d" @selected($period === '7d')>7 derniers jours</option>
            <option value="30d" @selected($period === '30d')>30 derniers jours</option>
            <option value="all" @selected($period === 'all')>Tout</option>
            <option value="custom" @selected($period === 'custom')>Personnalisé</option>
        </select>
        @if ($period === 'custom')
            <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm" style="width: auto;">
            <input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm" style="width: auto;">
            <button type="submit" class="btn btn-sm btn-primary">Filtrer</button>
        @endif
    </form>
</div>

<div class="row g-3">
    @forelse ($cards as $card)
        @php($p = $card['plateform'])
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <h2 class="h5 card-title mb-1">{{ $p->name }}</h2>
                    <p class="text-muted small mb-3"><code>{{ $p->origin }}</code></p>

                    <div class="mb-2 small">
                        <strong>Jeton créé le :</strong>
                        {{ $p->token_created_at ? \Carbon\Carbon::parse($p->token_created_at)->format('d/m/Y H:i') : 'Jamais' }}
                    </div>

                    <div class="row text-center my-3 g-2">
                        <div class="col-3">
                            <div class="border rounded p-2 bg-white">
                                <div class="fw-bold">{{ $card['total'] }}</div>
                                <div class="text-muted" style="font-size: 0.75rem;">Total</div>
                            </div>
                        </div>
                        <div class="col-3">
                            <div class="border rounded p-2 bg-white">
                                <div class="fw-bold text-success">{{ $card['success_count'] }}</div>
                                <div class="text-muted" style="font-size: 0.75rem;">Réussis</div>
                            </div>
                        </div>
                        <div class="col-3">
                            <div class="border rounded p-2 bg-white">
                                <div class="fw-bold text-warning">{{ $card['pending_count'] }}</div>
                                <div class="text-muted" style="font-size: 0.75rem;">Attente</div>
                            </div>
                        </div>
                        <div class="col-3">
                            <div class="border rounded p-2 bg-white">
                                <div class="fw-bold text-danger">{{ $card['failed_count'] }}</div>
                                <div class="text-muted" style="font-size: 0.75rem;">Échoués</div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-1">
                        <strong>Montant réussi :</strong>
                        <span class="fw-bold text-success">{{ number_format($card['success_amount'], 0, ',', ' ') }} Fcfa</span>
                    </div>
                    <div class="small text-muted mb-3">
                        <strong>Dernier paiement :</strong>
                        {{ $card['last_payment_at'] ? $card['last_payment_at']->format('d/m/Y H:i') : 'Aucun' }}
                    </div>
                </div>
                <div class="card-footer bg-white d-flex gap-2">
                    <a href="{{ route('admin.plateforms.show', $p) }}" class="btn btn-sm btn-outline-primary flex-fill">Fiche</a>
                    <a href="{{ route('admin.plateforms.transactions', $p) }}" class="btn btn-sm btn-primary flex-fill">Transactions</a>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12">
            <div class="alert alert-info">Aucune plateforme enregistrée.</div>
        </div>
    @endforelse
</div>
@endsection

