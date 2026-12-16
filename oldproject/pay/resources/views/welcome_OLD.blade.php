<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Paiement Sécurisé - YoupiLab</title>
    <link href="https://fonts.googleapis.com/css?family=Nunito+Sans:400,400i,700,900&display=swap" rel="stylesheet">

</head>
<style>
    body {
        text-align: center;
        padding: 40px 0;
        background: #EBF0F5;
    }

    h1 {
        color: #88B04B;
        font-family: "Nunito Sans", "Helvetica Neue", sans-serif;
        font-weight: 900;
        font-size: 40px;
        margin-bottom: 10px;
    }

    .card.error div{
        display: flex;
        align-content: center;
        justify-content: center;
        align-items: center
    }

    .card.error h1 {
        color: #EA3323;
    }

    p {
        color: #404F5E;
        font-family: "Nunito Sans", "Helvetica Neue", sans-serif;
        font-size: 20px;
        margin: 0;
    }

    i {
        color: #9ABC66;
        font-size: 100px;
        line-height: 200px;
        margin-left: -15px;
    }

    .card {
        background: white;
        padding: 60px;
        border-radius: 4px;
        box-shadow: 0 2px 3px #C8D0D8;
        display: inline-block;
        margin: 0 auto;
    }

    .d-none{
        display: none !important;
    }

    .form-group{
        display: flex;
        align-items: center;
        justify-content: end;
        align-content: center;
    }
    label{
        margin-right: 5px;
        font-size: 16px;
        font-weight: 500;
    }
</style>

<body>
    @if (!isset($not_found))
        <div class="card" style="height: 650px;margin-bottom:20px">

            <div style="display:flex;justify-content:space-between;align-items:center">
                <div style="max-width: 400px">
                     <img src="{{asset('assets/img/logo.png')}}" alt="logo" style="height: 50px">
                </div>
                <div style="max-width: 400px">
                     <img src="{{asset('assets/img/gi.jpg')}}" alt="logo" style="height: 50px">
                </div>
            </div>

            <h1>Paiement sécurisé</h1>
            <p style="text-align: center">
                Vous vous apprêtez à payer un montant de <br>
                <span style="font-size: 80px;font-weight:bold;color:chocolate">{{$amount}} FCFA</span> <br>
                 à {{$plateform_name}}  <br>

                Veuillez confirmer ou entrer votre numéro de téléphone <span style="font-weight: bold"> {{$service_name}} </span> pour continuer.
            </p>


            <div style="margin-top:20px;display:flex;padding:10px;align-items:center;justify-content:center">

                <form id="form" method="post" action="{{route('start_payment')}}">
                    @csrf

                   <div style="display: flex;align-items:center;margin-bottom:80px">
                        <div style="margin-right: 20px;display:block">
                            @if ($service=="FEDAPAY")

                          <div class="form-group" style="margin-bottom:40px">
                            <label for="fedapay_country">Pays : </label>
                            <select name="country" id="fedapay_country" style="width:250px;font-size:30px;padding:5px;display:block;background-color:white;outline:none;border:solid rgba(0,0,0,0.5) 1px;" onchange="countryChange(this)">
                                @isset($countries)
                                    @foreach($countries as $key => $name)
                                        <option value="{{$key }}" {{$country == $key ? 'selected':''}}>
                                            {{ $name }}
                                        </option>
                                    @endforeach
                                @endisset
                            </select>
                          </div>

                          <div  class="form-group" style="margin-bottom:40px">
                            <label for="fedapay_mode">Opérateur : </label>
                            <select name="mode" id="fedapay_mode" style="width:250px;font-size:30px;padding:5px;display:block;background-color:white;outline:none;border:solid rgba(0,0,0,0.5) 1px;">
                                @isset($all_fedapay_modes)
                                @foreach ($all_fedapay_modes as $key1 => $fedapay_modes)
                                     @foreach($fedapay_modes as $key => $name)
                                         <option class="feda_modes {{$key1}} {{$key1==$country ? '':'d-none'}}" {{$key==$mode ? 'selected':''}} value="{{$key }}">
                                             {{ $name }}
                                         </option>
                                     @endforeach
                                @endforeach
                             @endisset
                            </select>
                          </div>


                            @endif

                            <div class="form-group">

                                <label for="fedapay_mode">Numéro de télephone : </label>
                                <input type="text" name="phone" id="phone" style="height: 40px;width:250px;font-size:30px;padding:5px;margin-bottom:10px" value="{{$phone}}">

                            </div>

                            <input type="hidden" name="reference" value="{{$reference}}">
                        </div>
                    <button type="submit" style="width:150px;height:55px;padding:5px;font-size: 40px;text-decoration:none;background-color:#9ABC66;color:white;border:none;outline:none" class="btn btn-outline-danger mb-2 mt-5" >Payer</button>
                   </div>

                </form>
            </div>


        </div>
    @else
        <div class="card error" style="height: 450px;margin-bottom:80px">
            <div style="border-radius:200px; height:200px; width:200px; background: white; margin:0 auto;">
                <svg xmlns="http://www.w3.org/2000/svg" height="150px" viewBox="0 -960 960 960" width="150px" fill="#EA3323"><path d="M480-280q17 0 28.5-11.5T520-320q0-17-11.5-28.5T480-360q-17 0-28.5 11.5T440-320q0 17 11.5 28.5T480-280Zm-40-160h80v-240h-80v240Zm40 360q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q134 0 227-93t93-227q0-134-93-227t-227-93q-134 0-227 93t-93 227q0 134 93 227t227 93Zm0-320Z"/></svg>
            </div>
            <h1>Erreur</h1>
            <p>Oups! Cette transaction n'existe pas</p>

        </div>
    @endif

    <footer style="height:200px;width:100%">

        <div style="display:flex;justify-content:center;margin-bottom:20px">
            <a href="{{$callback_url}}" style="font-size: 25px;color:#EA3323;font-weight:bold;text-decoration:none;padding:20px 30px;width:200px" class="btn btn-outline-danger mb-2 mt-5" >Quitter</a>

        </div>
        <div>
            <p style="margin: 0px;padding:0px">
                <span>GENERAL INVASION SARL</span>
            </p>
        </div>
    </footer>
    <script>

        var form_set = false;
        document.getElementById("phone").addEventListener("input", function (event) {

            if(!form_set){
                var form = document.getElementById("form");
                form.addEventListener("submit", function (e) {

                    var phone = document.getElementById("phone").value;
                    if(!phone.startsWith("+22901")){
                        e.preventDefault();
                        alert("Veuillez entrez votre numéro au format +22901XXXXXXXX");
                        return false;
                    }

                    return false;

                });
                form_set = true;
            }

        });

        function countryChange(select){
            let value = select.value;

            var options = document.querySelectorAll('.feda_modes');
            for (let index = 0; index < options.length; index++) {
                const option = options[index];
                option.classList.add('d-none');
            }

            options = document.querySelectorAll('.feda_modes.'+value);
            for (let index = 0; index < options.length; index++) {
                const option = options[index];
                option.classList.remove('d-none');
                option.selected = false;
            }

            var first = document.querySelector('.feda_modes.'+value);
            document.getElementById("fedapay_mode").value = first.value;
        }

        document.querySelector("phone").addEventListener("keypress", function (evt) {
            if (evt.which < 48 || evt.which > 57)
            {
                evt.preventDefault();
            }
        });

    </script>
</body>

</html>
