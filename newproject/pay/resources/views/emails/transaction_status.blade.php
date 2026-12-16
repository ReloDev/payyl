<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>
        @if ($transaction_status === 'SUCCESSFUL')
            Paiement effectué avec succès
        @else
            Votre paiement a échoué
        @endif
    </title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light py-4">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card shadow-sm">
                    <div class="text-center p-4">
                        <img src="{{ asset('assets/img/gi.jpg') }}" height="50" width="200" class="img-fluid" alt="GENERAL INVASION SARL">
                    </div>
                    @if ($transaction_status === 'SUCCESSFUL')
                        <div class="card-header text-white text-center p-4" style="background-color: #18b318;">
                            <h3 class="card-title h5 mb-0">
                                Votre paiement à GENERAL INVASION SARL de <br><br>
                                <span class="fw-bold fs-2">{{ $transaction->amount }} Fcfa</span> <br><br>
                                a été effectué avec succès
                            </h3>
                        </div>
                    @else
                        <div class="card-header bg-danger text-white text-center p-4">
                            <h3 class="card-title h5 mb-0">
                                Votre paiement à GENERAL INVASION SARL de <br><br>
                                <span class="fw-bold fs-2">{{ $transaction->amount }} Fcfa</span> <br><br>
                                a échoué
                            </h3>
                        </div>
                    @endif

                    <div class="card-body p-4">
                        <p class="fw-bold">Détails</p>
                        <ul class="list-unstyled mb-0">
                            <li><strong>Référence : </strong><span>{{ $transaction->initial_reference }}</span></li>
                            <li><strong>Date : </strong><span>{{ $transaction->created_at ? $transaction->created_at->format('Y-m-d  h:i:s') : '' }}</span></li>
                        </ul>
                    </div>

                    <div class="card-footer text-center p-4 bg-light">
                        <p class="mb-1">GENERAL INVASION SARL</p>
                        <p class="mb-1"><a href="https://youpilab.com/components" class="text-danger">Notre boutique : YoupiLab Components</a></p>
                        <p class="mb-1">Godomey Togoudo, République du Bénin</p>
                        <p class="mb-0"><a href="tel:+22961041622" class="text-danger">+229 61041622</a></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
