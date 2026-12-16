<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Paiement Sécurisé - YoupiLab</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css?family=Nunito+Sans:400,400i,700,900&display=swap" rel="stylesheet">
    <style>
        body {
            background: #EBF0F5;
            font-family: "Nunito Sans", "Helvetica Neue", sans-serif;
            padding: 40px 0;
        }
        h1 {
            color: #88B04B;
            font-weight: 900;
            font-size: 22px;
        }
        .card.error h1 {
            color: #EA3323;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-6 col-md-8 text-center">
                @if (!isset($not_found))
                    <div class="card shadow-sm border-0 p-4 mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div><img src="{{ asset('assets/img/logo.png') }}" alt="logo" style="height: 50px"></div>
                            <div><img src="{{ asset('assets/img/gi.jpg') }}" alt="logo" style="height: 50px"></div>
                        </div>

                        <div id="payment_status">
                            <h1>Bravo</h1>
                            <p class="text-secondary">
                                Votre paiement a été initialisé, veuillez confirmer la transaction pour terminer <br>
                                Vous pouvez réessayer 03 fois <br>
                                ou quitter dès que vous aurez validé le paiement <br>
                            </p>
                            <h1 style="color: blue" class="mt-3">En attente de confirmation ...</h1>
                        </div>

                        <div class="mt-5 d-flex justify-content-between">
                            @if ($count_transactions >= 3)
                                <a id="retry_link" href="#" class="btn btn-outline-secondary btn-lg">Réessayer</a>
                            @else
                                <a id="retry_link" href="{{ route('make_payment', ['reference' => $reference, 'mode' => $mode ?? null, 'country' => $country ?? null, 'number' => $phone_number ?? null]) }}" class="btn btn-outline-secondary btn-lg">Réessayer</a>
                            @endif

                            <a href="{{ route('quit', ['reference' => $reference]) }}" class="btn btn-outline-danger btn-lg">Quitter</a>
                        </div>
                    </div>
                @else
                    <div class="card error shadow-sm border-0 p-5 mb-4">
                        <div class="mb-3">
                            <svg xmlns="http://www.w3.org/2000/svg" height="120px" viewBox="0 -960 960 960" width="120px" fill="#EA3323"><path d="M480-280q17 0 28.5-11.5T520-320q0-17-11.5-28.5T480-360q-17 0-28.5 11.5T440-320q0 17 11.5 28.5T480-280Zm-40-160h80v-240h-80v240Zm40 360q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q134 0 227-93t93-227q0-134-93-227t-227-93q-134 0-227 93t-93 227q0 134 93 227t227 93Zm0-320Z"/></svg>
                        </div>
                        <h1>Erreur</h1>
                        <p>Oups! Cette transaction n'existe pas</p>
                    </div>
                @endif

                <footer class="text-secondary mt-3">
                    <p class="mb-0"><span>GENERAL INVASION SARL</span></p>
                </footer>
            </div>
        </div>
    </div>

    @if (!isset($not_found))
    <script>
        var reference = @json($reference);
        var check_status_url_pattern = @json($check_status_url);

        function checkPaymentStatus() {
            var fetch_url = check_status_url_pattern.replace(":reference", reference);

            fetch(fetch_url)
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (data["status"]) {
                        var status = data["status"];
                        var url_pattern = data["url"];
                        var redirect = url_pattern.replace(":reference", reference);
                        if (status !== "PENDING") {
                            var html = '<div class="my-3"><svg xmlns="http://www.w3.org/2000/svg" width="80px" height="80px" fill="#18b318" viewBox="0 0 16 16"><path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/></svg></div><h1 style="color: #18b318">Votre transaction a été effectuée avec succès</h1>';
                            if (status === "FAILED") {
                                html = '<div class="my-3"><svg xmlns="http://www.w3.org/2000/svg" height="100px" viewBox="0 -960 960 960" width="100px" fill="#EA3323"><path d="M480-280q17 0 28.5-11.5T520-320q0-17-11.5-28.5T480-360q-17 0-28.5 11.5T440-320q0 17 11.5 28.5T480-280Zm-40-160h80v-240h-80v240Zm40 360q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q134 0 227-93t93-227q0-134-93-227t-227-93q-134 0-227 93t-93 227q0 134 93 227t227 93Zm0-320Z"/></svg></div><h1 style="color: red">La transaction a echouée </h1>';
                            }
                            html += '<p class="text-center">Vous serez redirigé dans <b>03 secondes</b></p>';
                            document.getElementById("payment_status").innerHTML = html;

                            setTimeout(function () {
                                window.location.href = redirect;
                            }, 3000);

                            clearInterval(myInterval);
                        }
                    }
                });
        }

        var myInterval = setInterval(function () {
            checkPaymentStatus();
        }, 2000);
    </script>
    @endif
</body>
</html>
