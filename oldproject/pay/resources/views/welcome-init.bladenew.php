<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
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
        font-size: 20px;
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
        font-size: normal;
        margin: 0;
    }

    i {
        color: #9ABC66;
        font-size: 40px;
        line-height: 20px;
        margin-left: -15px;
    }

    .card {
        background: white;
        padding: 20px;
        border-radius: 4px;
        box-shadow: 0 2px 3px #C8D0D8;
        display: inline-block;
        margin: 0 auto;
    }

    .d-none{
        display: none !important;
    }

    .form-group{
        display: block;
        margin-right: 20px;
    }

    label{
        margin-right: 5px;
        display: block;
        font-size: small;
        font-weight: 500;
        margin-bottom: 5px;
        text-align: left;
    }

    .form-group input, .form-group select{
        display: block;
        font-size:large;
        padding:5px;
        margin-bottom:10px
    }

    .form-group select{
        font-size:20px;
        background-color:white;
        outline:none;
        border:solid rgba(0,0,0,0.5) 1px;
    }

    .amount_country_container{
        display:flex;
        width:80%;
    }

    .field_container{
        display:flex;
        width:100%;
    }
    .country_block{
        display: flex;
    }

    .help-block{
        font-size: small;
        font-weight: bold;
        color: red;
        display: block;
    }

    @media (max-width: 768px){
        p {
            font-size: small;
        }

        i {
            font-size: large;
            line-height: 10px;
        }

        .card {
            width: 90%;
        }

        img{
            max-width: 120px;
        }
        .form-group {
            display: block;
            margin: auto;
            padding-right: 10px;
            max-width: 70%;
        }

        .form-group input, .form-group select{
            font-size:medium;
        }

        .form-group select{
            font-size:18px;
            background-color:white;
            outline:none;
            border:solid rgba(0,0,0,0.5) 1px;
        }

        .amount_country_container{
            display:block;
        }

        .field_container{
            display:block;
            width:80%;
            padding: auto;
        }
    }
</style>

<body>
    @if (!isset($not_found))
        <div class="card" style="height: auto;margin-bottom:20px;">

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
                Vous vous apprêtez à effectuer un paiement à  <br>
                <span style="text-transform: uppercase;font-size:large;font-weight: 500;">{{$plateform_name}}</span><br>
               Merci pour votre fidélité.
            </p>

            <div style="margin-top:20px;display:flex;padding:10px;align-items:center;justify-content:center">

                <form id="form" method="post" action="{{route('start_payment_init')}}">
                    @csrf

                   <div style="margin-bottom:10px">

                    <div class="field_container">
                        <div class="form-group">
                            <label for="amount">Montant : </label>
                            <input type="text" name="amount" id="amount" 
                                   value="{{ isset($payment_info['amount']) ? $payment_info['amount'] : old('amount') }}" 
                                   required>
                            @if($errors->has('amount'))
                                <span class="help-block">{{ $errors->first('amount') }}</span>
                            @endif
                        </div>
                        <div class="form-group">
                          <label for="phone">Numéro à débiter : </label>
                          <input type="text" name="phone" id="phone" 
                                 value="{{ isset($payment_info['phone_number']) ? $payment_info['phone_number'] : old('phone') }}" 
                                 required>
                          @if($errors->has('phone'))
                              <span class="help-block">{{ $errors->first('phone') }}</span>
                          @endif
                        </div>
                    </div>
                     
                   

                    <div class="amount_country_container">
                        <div class="country_block">
                            <div class="form-group">
                                <label for="fedapay_country">Pays : </label>
                                <select name="country" id="fedapay_country" onchange="countryChange(this)" required>
                                    @isset($countries)
                                        @foreach($countries as $key => $name)
                                            <option value="{{$key}}" 
                                                {{ (isset($payment_info['customer_info']['country']) && $payment_info['customer_info']['country'] == $key) ? 'selected' : '' }}>
                                                {{ $name }}
                                            </option>
                                        @endforeach
                                    @endisset
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="fedapay_mode">Opérateur : </label>
                                <select name="mode" id="fedapay_mode" required>
                                    @isset($all_fedapay_modes)
                                    @foreach ($all_fedapay_modes as $key1 => $fedapay_modes)
                                         @foreach($fedapay_modes as $key => $name)
                                             <option class="feda_modes {{$key1}}" value="{{$key}}">
                                                 {{ $name }}
                                             </option>
                                         @endforeach
                                    @endforeach
                                 @endisset
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="field_container">
                      <div class="form-group">
                        <label for="lastname">Nom : </label>
                        <input type="text" name="lastname" id="lastname" 
                               value="{{ isset($payment_info['customer_info']['lastname']) ? $payment_info['customer_info']['lastname'] : old('lastname') }}" 
                               required>
                        @if($errors->has('lastname'))
                            <span class="help-block">{{ $errors->first('lastname') }}</span>
                        @endif
                      </div>
                      <div class="form-group">
                        <label for="firstname">Prénom(s) : </label>
                        <input type="text" name="firstname" id="firstname" 
                               value="{{ isset($payment_info['customer_info']['firstname']) ? $payment_info['customer_info']['firstname'] : old('firstname') }}" 
                               required>
                        @if($errors->has('firstname'))
                            <span class="help-block">{{ $errors->first('firstname') }}</span>
                        @endif
                      </div>
                    </div>
                     
                     <input type="hidden" name="callback_urls" id="callback_urls" value="{{ isset($payment_info['callback_urls']) ? $payment_info['callback_urls'] : old('callback_urls') }}">

                    <div class="field_container">
                        <div class="form-group">
                          <label for="email">Adresse mail : </label>
                          <input type="email" name="email" id="email" 
                                 value="{{ isset($payment_info['customer_info']['email']) ? $payment_info['customer_info']['email'] : old('email') }}" 
                                 required>
                          @if($errors->has('email'))
                              <span class="help-block">{{ $errors->first('email') }}</span>
                          @endif
                        </div>
                        <div class="form-group">
                            <label for="comment">Commentaire : </label>
                            <input type="text" name="comment" id="comment" value="{{old('comment')}}">
                            @if($errors->has('comment'))
                                <span class="help-block">{{ $errors->first('comment') }}</span>
                            @endif
                        </div>
                    </div>

                    <!-- Champs cachés pour les données supplémentaires -->
                    <input type="hidden" name="plateform_name" value="{{$plateform_name}}">
                    @if(isset($payment_info['reference']))
                        <input type="hidden" name="invoice_id" value="{{ $payment_info['reference'] }}">
                    @endif
                    @if(isset($payment_info['callback_url']))
                        <input type="hidden" name="callback_url" value="{{ $payment_info['callback_url'] }}">
                    @endif

                    <div style="display:flex;justify-content:center;align-items:center;height:80px;margin-top:30px">
                         <button type="submit" style="width:150px;height:60px;padding:5px;font-size: 25px;text-decoration:none;background-color:rgb(24, 179, 24);color:white;border:none;outline:none;font-weight:bold;cursor: pointer;" class="btn btn-outline-danger">Payer</button>
                    </div>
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
            <p>Oups! Page inexistante</p>
        </div>
    @endif

    <footer style="height:200px;width:100%">
        <div>
            <p style="margin: 0px;padding:0px">
                <span>GENERAL INVASION SARL</span>
            </p>
        </div>
    </footer>
    
    <script>
        var form_set = false;
        document.getElementById("phone").addEventListener("input", function (event) {
            // Code existant...
        });

        function countryChange(select){
            let value = select.value;
            console.log(value);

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
            if(first) {
                document.getElementById("fedapay_mode").value = first.value;
            }
        }

        window.onload = function(e){
            console.log("window.onload", e, Date.now());
            countryChange(document.getElementById("fedapay_country"));
        }
    </script>
<script>
    function getQueryParam(name) {
        let url = new URL(window.location.href);
        return url.searchParams.get(name);
    }

    window.onload = function() {
        console.log("Auto-fill check...");

        let paymentInfo = getQueryParam("payment_info");
      
      

        if (paymentInfo) {
            try {
                // Décodage double car encodé 2 fois
                let decoded = decodeURIComponent(decodeURIComponent(paymentInfo));
                console.log("Decoded payment_info:", decoded);

                let data = JSON.parse(decoded);
              
              console.log('data:'+data.callback_urls);
              
              

                // Remplir les champs du formulaire
                if (data.amount) document.getElementById("amount").value = data.amount;
              if (data.callback_urls) document.getElementById("callback_urls").value = data.callback_urls;
                if (data.phone_number) document.getElementById("phone").value = data.phone_number;
                if (data.customer_info) {
                    if (data.customer_info.lastname) document.getElementById("lastname").value = data.customer_info.lastname;
                    if (data.customer_info.firstname) document.getElementById("firstname").value = data.customer_info.firstname;
                    if (data.customer_info.email) document.getElementById("email").value = data.customer_info.email;
                    if (data.customer_info.country) {
                        let countrySelect = document.getElementById("fedapay_country");
                        if (countrySelect) {
                            countrySelect.value = data.customer_info.country;
                            console.log("countrySelect.value", countrySelect.value);
                            
                            countryChange(countrySelect);
                        }
                    }
                }

            } catch (err) {
                console.error("Erreur lors du décodage de payment_info:", err);
            }
        }

        // Appel pour ajuster les modes opérateurs selon le pays
        countryChange(document.getElementById("fedapay_country"));
    }
</script>
</body>
</html>