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
            font-weight: 900;
            font-size: 22px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-6 col-md-8 text-center">
                <div class="card shadow-sm border-0 p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div><img src="{{ asset('assets/img/logo.png') }}" alt="logo" style="height: 50px"></div>
                        <div><img src="{{ asset('assets/img/gi.jpg') }}" alt="logo" style="height: 50px"></div>
                    </div>

                    @if ($status === 'FAILED')
                        <div class="my-4">
                            <svg xmlns="http://www.w3.org/2000/svg" height="150px" viewBox="0 -960 960 960" width="150px" fill="#EA3323"><path d="M480-280q17 0 28.5-11.5T520-320q0-17-11.5-28.5T480-360q-17 0-28.5 11.5T440-320q0 17 11.5 28.5T480-280Zm-40-160h80v-240h-80v240Zm40 360q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q134 0 227-93t93-227q0-134-93-227t-227-93q-134 0-227 93t-93 227q0 134 93 227t227 93Zm0-320Z"/></svg>
                        </div>
                        <h1 style="color: red">La transaction a echouée </h1>
                    @endif

                    @if ($status === 'PENDING')
                        <div class="my-4">
                            <span style="color: blue; font-size: 120px; line-height: 1">...</span>
                        </div>
                        <h1 style="color: blue">Votre transaction est toujours en cours</h1>
                    @endif

                    @if ($status === 'SUCCESSFUL')
                        <div class="my-4">
                            <svg xmlns="http://www.w3.org/2000/svg" width="150px" height="150px" fill="#18b318" viewBox="0 0 16 16">
                                <path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/>
                            </svg>
                        </div>
                        <h1 style="color: #18b318">Votre transaction a été effectuée avec succès</h1>
                    @endif

                    <div class="mt-4">
                        <a href="{{ route('start_pay_to') }}" class="btn btn-outline-danger btn-lg">Quitter</a>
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
