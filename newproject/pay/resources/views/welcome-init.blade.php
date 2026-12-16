<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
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
        h1.title-success {
            color: #88B04B;
            font-weight: 900;
            font-size: 22px;
        }
        h1.title-error {
            color: #EA3323;
            font-weight: 900;
            font-size: 22px;
        }
        .d-none {
            display: none !important;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-7 col-md-9">
                @if (!isset($not_found))
                    <div class="card shadow-sm border-0 p-4 mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                @if (!empty($custom_logo))
                                    <img src="{{ $custom_logo }}" alt="logo" style="height: 50px">
                                @elseif (!empty($plateform_logo))
                                    <img src="{{ $plateform_logo }}" alt="logo" style="height: 50px">
                                @else
                                    <img src="{{ asset('assets/img/logo.png') }}" alt="logo" style="height: 50px">
                                @endif
                            </div>
                            <div>
                                <img src="{{ asset('assets/img/gi.jpg') }}" alt="logo" style="height: 50px">
                            </div>
                        </div>

                        <div class="text-center mb-4">
                            <h1 class="title-success mb-2">Paiement sécurisé</h1>
                            <p class="text-secondary mb-1">
                                Vous vous apprêtez à effectuer un paiement à <br>
                                <span class="text-uppercase fs-5 fw-semibold text-dark">{{ $plateform_name }}</span><br>
                                Merci pour votre fidélité.
                            </p>
                        </div>

                        <form id="form" method="post" action="{{ route('start_payment_init') }}">
                            @csrf

                            @if (isset($reference))
                                <input type="hidden" name="reference" value="{{ $reference }}">
                            @endif

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="amount" class="form-label">Montant : </label>
                                    @if (isset($customer_info) && isset($customer_info['amount']))
                                        <input type="text" class="form-control" id="amount" disabled value="{{ $customer_info['amount'] }}" required>
                                        <input type="hidden" name="amount" value="{{ $customer_info['amount'] }}" required>
                                    @else
                                        <input type="text" class="form-control" name="amount" id="amount" value="{{ old('amount') }}" required>
                                    @endif
                                    @if ($errors->has('amount'))
                                        <span class="text-danger small fw-bold">{{ $errors->first('amount') }}</span>
                                    @endif
                                </div>

                                <div class="col-md-6">
                                    <label for="phone" class="form-label">Téléphone : </label>
                                    @if (isset($customer_info) && isset($customer_info['phone']))
                                        <input type="text" class="form-control" name="phone" id="phone" value="{{ $customer_info['phone'] }}" required>
                                    @else
                                        <input type="text" class="form-control" name="phone" id="phone" value="{{ old('phone') }}" required>
                                    @endif
                                    @if ($errors->has('phone'))
                                        <span class="text-danger small fw-bold">{{ $errors->first('phone') }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="fedapay_country" class="form-label">Pays : </label>
                                    <select class="form-select" name="country" id="fedapay_country" onchange="countryChange(this)" required>
                                        @isset($countries)
                                            @foreach ($countries as $key => $name)
                                                <option value="{{ $key }}" {{ isset($customer_info['country']) && $key === $customer_info['country'] ? 'selected' : '' }}>
                                                    {{ $name }}
                                                </option>
                                            @endforeach
                                        @endisset
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label for="fedapay_mode" class="form-label">Opérateur : </label>
                                    <select class="form-select" name="mode" id="fedapay_mode" required>
                                        @isset($all_fedapay_modes)
                                            @foreach ($all_fedapay_modes as $key1 => $modes)
                                                @foreach ($modes as $key => $name)
                                                    <option class="feda_modes {{ $key1 }}" value="{{ $key }}" id="{{ $key }}" {{ isset($customer_info['mode']) && $key === $customer_info['mode'] ? 'selected' : '' }}>
                                                        {{ $name }}
                                                    </option>
                                                @endforeach
                                            @endforeach
                                        @endisset
                                    </select>
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="lastname" class="form-label">Nom : </label>
                                    @if (isset($customer_info) && isset($customer_info['lastname']))
                                        <input type="text" class="form-control" name="lastname" id="lastname" value="{{ $customer_info['lastname'] }}" required>
                                    @else
                                        <input type="text" class="form-control" name="lastname" id="lastname" value="{{ old('lastname') }}" required>
                                    @endif
                                    @if ($errors->has('lastname'))
                                        <span class="text-danger small fw-bold">{{ $errors->first('lastname') }}</span>
                                    @endif
                                </div>

                                <div class="col-md-6">
                                    <label for="firstname" class="form-label">Prénom(s) : </label>
                                    @if (isset($customer_info) && isset($customer_info['firstname']))
                                        <input type="text" class="form-control" name="firstname" id="firstname" value="{{ $customer_info['firstname'] }}" required>
                                    @else
                                        <input type="text" class="form-control" name="firstname" id="firstname" value="{{ old('firstname') }}" required>
                                    @endif
                                    @if ($errors->has('firstname'))
                                        <span class="text-danger small fw-bold">{{ $errors->first('firstname') }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="email" class="form-label">Adresse mail : </label>
                                    @if (isset($customer_info) && isset($customer_info['email']))
                                        <input type="email" class="form-control" id="email" disabled value="{{ $customer_info['email'] }}" required>
                                        <input type="hidden" name="email" value="{{ $customer_info['email'] }}" required>
                                    @else
                                        <input type="email" class="form-control" name="email" id="email" value="{{ old('email') }}" required>
                                    @endif
                                    @if ($errors->has('email'))
                                        <span class="text-danger small fw-bold">{{ $errors->first('email') }}</span>
                                    @endif
                                </div>

                                <div class="col-md-6">
                                    <label for="comment" class="form-label">Commentaire : </label>
                                    <input type="text" class="form-control" name="comment" id="comment" value="{{ old('comment') }}">
                                    @if ($errors->has('comment'))
                                        <span class="text-danger small fw-bold">{{ $errors->first('comment') }}</span>
                                    @endif
                                </div>
                            </div>

                            <input type="hidden" name="plateform_name" value="{{ $plateform_name }}">

                            <div class="text-center mt-4">
                                <button type="submit" class="btn btn-success btn-lg px-5 fw-bold">Payer</button>
                            </div>
                        </form>
                    </div>
                @else
                    <div class="card shadow-sm border-0 p-5 text-center mb-4">
                        <div class="mb-3">
                            <svg xmlns="http://www.w3.org/2000/svg" height="120px" viewBox="0 -960 960 960" width="120px" fill="#EA3323"><path d="M480-280q17 0 28.5-11.5T520-320q0-17-11.5-28.5T480-360q-17 0-28.5 11.5T440-320q0 17 11.5 28.5T480-280Zm-40-160h80v-240h-80v240Zm40 360q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q134 0 227-93t93-227q0-134-93-227t-227-93q-134 0-227 93t-93 227q0 134 93 227t227 93Zm0-320Z"/></svg>
                        </div>
                        <h1 class="title-error">Erreur</h1>
                        <p class="text-secondary">Oups! Page inexistante</p>
                    </div>
                @endif

                <footer class="text-center text-secondary mt-3">
                    <p class="mb-0"><span>GENERAL INVASION SARL</span></p>
                </footer>
            </div>
        </div>
    </div>

    <script>
        function countryChange(select) {
            if (!select) return;
            var value = select.value;
            var options = document.querySelectorAll('.feda_modes');
            for (var i = 0; i < options.length; i++) {
                options[i].classList.add('d-none');
            }
            options = document.querySelectorAll('.feda_modes.' + value);
            for (var i = 0; i < options.length; i++) {
                options[i].classList.remove('d-none');
                options[i].selected = false;
            }
            var first = document.querySelector('.feda_modes.' + value);
            if (first) {
                document.getElementById("fedapay_mode").value = first.value;
            }
        }

        window.onload = function () {
            countryChange(document.getElementById("fedapay_country"));
            @if (isset($customer_info) && isset($customer_info['mode']))
                setTimeout(function () {
                    var el = document.getElementById(@json($customer_info['mode']));
                    if (el) el.selected = true;
                }, 200);
            @endif
        };
    </script>
</body>
</html>
