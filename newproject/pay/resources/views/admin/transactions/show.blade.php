@extends('admin.layouts.app')

@section('title', 'Transaction ' . $reference . ' — PAY Admin')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h4 mb-0">Transaction <code>{{ $reference }}</code></h1>
        @if ($plateform)
            <span class="text-muted small">{{ $plateform->name }} (<code>{{ $plateform->origin }}</code>)</span>
        @else
            <span class="text-muted small"><code>{{ $paymentRow->origin }}</code></span>
        @endif
    </div>
    <form method="POST" action="{{ route('admin.transactions.refresh', $reference) }}">
        @csrf
        <button type="submit" class="btn btn-primary btn-sm">Vérifier le statut</button>
    </form>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Résumé</div>
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-md-3"><strong>Service :</strong> {{ $paymentRow->service }}</div>
            <div class="col-md-3"><strong>Mode :</strong> {{ $paymentRow->feda_payment_mode ?? '-' }}</div>
            <div class="col-md-3"><strong>Montant :</strong> {{ number_format((int) ($paymentRow->amount ?? 0), 0, ',', ' ') }} Fcfa</div>
            <div class="col-md-3">
                <strong>Statut :</strong>
                @php($badge = match($paymentRow->status) { 'SUCCESS' => 'success', 'FAILED', 'REJECTED' => 'danger', default => 'warning' })
                <span class="badge bg-{{ $badge }}">{{ $paymentRow->status }}</span>
            </div>
            <div class="col-md-3"><strong>Téléphone :</strong> {{ $paymentRow->phone_number }}</div>
            <div class="col-md-3"><strong>E-mail :</strong> {{ $paymentRow->customer_email ?? '-' }}</div>
            <div class="col-md-6"><strong>Callback URL :</strong> <code>{{ $paymentRow->callback_url ?? '-' }}</code></div>
            <div class="col-12">
                <strong>Lien de paiement :</strong>
                <div class="input-group input-group-sm mt-1" style="max-width: 600px;">
                    <input type="text" class="form-control" id="paymentLinkInput" value="{{ $paymentLink }}" readonly>
                    <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('paymentLinkInput').value)">Copier</button>
                </div>
            </div>
        </div>
    </div>
</div>

<h2 class="h5 mb-3">Chronologie ({{ $timeline->count() }} ligne(s))</h2>
@foreach ($timeline as $index => $item)
    @php($row = $item['model'])
    @php($rowBadge = match($row->status) { 'SUCCESS' => 'success', 'FAILED', 'REJECTED' => 'danger', default => 'warning' })
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="small text-muted">{{ $row->created_at?->format('d/m/Y H:i:s') }}</span>
                <strong class="ms-2">{{ $row->type }}</strong>
                <span class="badge bg-{{ $rowBadge }} ms-2">{{ $row->status }}</span>
            </div>
            <code class="small">{{ $row->reference }}</code>
        </div>
        <div class="card-body">
            <div class="accordion" id="acc-{{ $index }}">
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed py-2 small" type="button" data-bs-toggle="collapse" data-bs-target="#req-{{ $index }}">
                            Request
                        </button>
                    </h2>
                    <div id="req-{{ $index }}" class="accordion-collapse collapse">
                        <div class="accordion-body p-2">
                            <pre class="mb-0 small bg-light p-2 rounded" style="max-height: 300px; overflow: auto;">{{ $item['request_formatted'] ?: '(vide)' }}</pre>
                        </div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed py-2 small" type="button" data-bs-toggle="collapse" data-bs-target="#res-{{ $index }}">
                            Response
                        </button>
                    </h2>
                    <div id="res-{{ $index }}" class="accordion-collapse collapse">
                        <div class="accordion-body p-2">
                            <pre class="mb-0 small bg-light p-2 rounded" style="max-height: 300px; overflow: auto;">{{ $item['response_formatted'] ?: '(vide)' }}</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endforeach
@endsection

