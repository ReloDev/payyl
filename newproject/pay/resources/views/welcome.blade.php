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
            color: #EA3323;
            font-weight: 900;
            font-size: 22px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-6 col-md-8 text-center">
                <div class="card error shadow-sm border-0 p-5 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div><img src="{{ asset('assets/img/logo.png') }}" alt="logo" style="height: 50px"></div>
                        <div><img src="{{ asset('assets/img/gi.jpg') }}" alt="logo" style="height: 50px"></div>
                    </div>

                    <div class="my-3">
                        <svg xmlns="http://www.w3.org/2000/svg" height="120px" viewBox="0 -960 960 960" width="120px" fill="#EA3323"><path d="M480-280q17 0 28.5-11.5T520-320q0-17-11.5-28.5T480-360q-17 0-28.5 11.5T440-320q0 17 11.5 28.5T480-280Zm-40-160h80v-240h-80v240Zm40 360q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q134 0 227-93t93-227q0-134-93-227t-227-93q-134 0-227 93t-93 227q0 134 93 227t227 93Zm0-320Z"/></svg>
                    </div>
                    <h1>Erreur</h1>
                    <p class="text-secondary">Oups! Cette transaction n'existe pas</p>

                    <div class="mt-4">
                        <a href="{{ $callback_url ?? url('/') }}" class="btn btn-outline-danger btn-lg">Quitter</a>
                    </div>
                </div>

                <footer class="text-secondary mt-3">
                    <p class="mb-0"><span>GENERAL INVASION SARL</span></p>
                </footer>
            </div>
        </div>
    </div>
</body>
</html>
