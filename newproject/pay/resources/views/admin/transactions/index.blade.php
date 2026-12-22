@extends('admin.layouts.app')

@section('title', ($plateform ? 'Transactions — ' . $plateform->name : 'Toutes les transactions') . ' — PAY Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">
            {{ $plateform ? 'Transactions : ' . $plateform->name : 'Toutes les transactions' }}
        </h1>
        @if ($plateform)
            <span class="text-muted small"><code>{{ $plateform->origin }}</code></span>
        @endif
    </div>
    @if ($plateform)
        <a href="{{ route('admin.plateforms.transactions.export', array_merge(['plateform' => $plateform], request()->query())) }}" class="btn btn-outline-success btn-sm">
            Exporter CSV
        </a>
    @endif
</div>

<form method="GET" class="card card-body shadow-sm mb-4">
    <div class="row g-2 align-items-end">
        @if (! $plateform)
            <div class="col-md-2">
                <label class="form-label small mb-1">Plateforme</label>
                <select name="origin" class="form-select form-select-sm">
                    <option value="">Toutes</option>
                    @foreach ($plateforms as $p)
                        <option value="{{ $p->origin }}" @selected(($filters['origin'] ?? '') === $p->origin)>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="col-md-2">
            <label class="form-label small mb-1">Période</label>
            <select name="period" class="form-select form-select-sm">
                <option value="all" @selected(($filters['period'] ?? 'all') === 'all')>Tout</option>
                <option value="today" @selected(($filters['period'] ?? '') === 'today')>Aujourd'hui</option>
                <option value="7d" @selected(($filters['period'] ?? '') === '7d')>7 jours</option>
                <option value="30d" @selected(($filters['period'] ?? '') === '30d')>30 jours</option>
                <option value="custom" @selected(($filters['period'] ?? '') === 'custom')>Personnalisé</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Statut</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">Tous</option>
                @foreach (['INITIALIZED', 'PENDING', 'SUCCESS', 'FAILED', 'REJECTED'] as $st)
                    <option value="{{ $st }}" @selected(($filters['status'] ?? '') === $st)>{{ $st }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Service</label>
            <select name="service" class="form-select form-select-sm">
                <option value="">Tous</option>
                <option value="FEDAPAY" @selected(($filters['service'] ?? '') === 'FEDAPAY')>FEDAPAY</option>
                <option value="MTN MOMO PAY" @selected(($filters['service'] ?? '') === 'MTN MOMO PAY')>MTN MOMO PAY</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Mode</label>
            <input type="text" name="mode" value="{{ $filters['mode'] ?? '' }}" class="form-control form-control-sm" placeholder="ex: mtn_open">
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Tri</label>
            <select name="sort" class="form-select form-select-sm">
                <option value="date_desc" @selected(($filters['sort'] ?? 'date_desc') === 'date_desc')>Date ↓</option>
                <option value="date_asc" @selected(($filters['sort'] ?? '') === 'date_asc')>Date ↑</option>
                <option value="amount_desc" @selected(($filters['sort'] ?? '') === 'amount_desc')>Montant ↓</option>
                <option value="amount_asc" @selected(($filters['sort'] ?? '') === 'amount_asc')>Montant ↑</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small mb-1">Recherche</label>
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" placeholder="Référence, téléphone, e-mail, montant">
        </div>
        <div class="col-md-3">
            <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" name="show_logs" value="1" id="showLogs" @checked(!empty($filters['show_logs']))>
                <label class="form-check-label small" for="showLogs">Afficher le journal technique</label>
            </div>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-primary btn-sm w-100">Filtrer</button>
        </div>
    </div>
</form>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Référence</th>
                    <th>Service</th>
                    <th>Mode</th>
                    <th>Montant</th>
                    <th>Téléphone</th>
                    <th>E-mail</th>
                    <th>Statut</th>
                    <th>Tentatives</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($transactions as $tx)
                    @php($ref = $tx->initial_reference ?? $tx->reference)
                    @php($badge = match($tx->status) { 'SUCCESS' => 'success', 'FAILED', 'REJECTED' => 'danger', default => 'warning' })
                    <tr>
                        <td class="small">{{ $tx->created_at?->format('d/m/Y H:i') }}</td>
                        <td><code>{{ $ref }}</code></td>
                        <td class="small">{{ $tx->service }}</td>
                        <td class="small">{{ $tx->feda_payment_mode ?? '-' }}</td>
                        <td>{{ number_format((int) ($tx->amount ?? 0), 0, ',', ' ') }} Fcfa</td>
                        <td class="small">{{ $tx->phone_number }}</td>
                        <td class="small">{{ $tx->customer_email ?? '-' }}</td>
                        <td><span class="badge bg-{{ $badge }}">{{ $tx->status }}</span></td>
                        <td class="text-center">{{ $tx->initial_reference ? ($attemptCounts[$tx->initial_reference] ?? 1) : 1 }}</td>
                        <td class="text-end">
                            @if ($tx->initial_reference)
                                <a href="{{ route('admin.transactions.show', $tx->initial_reference) }}" class="btn btn-sm btn-outline-primary">Détail</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">Aucune transaction trouvée.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($transactions->hasPages())
        <div class="card-footer bg-white">
            {{ $transactions->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

