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
                     
                    @if (isset($plateform_logo))
                        <img src="{{asset('assets/img/logo.png')}}" alt="logo" style="height: 50px">
                    @else
                        <img src="{{asset('assets/img/logo.png')}}" alt="logo" style="height: 50px">
                    @endif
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

                    @if (isset($reference))
                        <input type="hidden" name="reference" value="{{$reference}}">
                    @endif

                   <div style="margin-bottom:10px">

                    <div class="field_container">
                        <div class="form-group">
                            <label for="amount">Montant : </label>
                            @if (isset($customer_info))
                                <input type="text" id="amount" disabled value="{{$customer_info['amount']}}" required>
                                <input type="hidden" name="amount" value="{{$customer_info['amount']}}" required>
                            @else
                                <input type="text" name="amount" id="amount" value="{{old('amount')}}" required>
                            @endif
                            @if($errors->has('amount'))
                                <span class="help-block">{{ $errors->first('amount') }}</span>
                            @endif
                        </div>
                        <div class="form-group">
                          <label for="phone">Numéro à débiter : </label>
                            @if (isset($customer_info))
                                @if (isset($customer_info['phone']))
                                        <input type="text" name="phone" id="phone" value="{{$customer_info['phone']}}" required>
                                @else
                                    <input type="text" name="phone" id="phone" value="{{old('phone')}}" required>
                                @endif
                            @else
                                <input type="text" name="phone" id="phone" value="{{old('phone')}}" required>
                            @endif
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
                                            @if(isset($customer_info))
                                                @if (isset($customer_info["country"]))
                                                    <option value="{{$key }}" {{$key == $customer_info["country"] ? 'selected':''}}>
                                                        {{ $name }}
                                                    </option>
                                                @else
                                                    <option value="{{$key }}">
                                                        {{ $name }}
                                                    </option>
                                                @endif
                                            @else
                                                <option value="{{$key }}">
                                                    {{ $name }}
                                                </option>
                                            @endif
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
                                            @if(isset($customer_info))
                                                @if (isset($customer_info["mode"]))
                                                    <option class="feda_modes {{$key1}}" value="{{$key }}" id="{{$key}}" {{$key == $customer_info["mode"] ? 'selected':''}}>
                                                        {{ $name }}
                                                    </option>
                                                @else    
                                                    <option class="feda_modes {{$key1}}" value="{{$key }}" id="{{$key}}">
                                                        {{ $name }}
                                                    </option>
                                                @endif
                                            @else
                                                <option class="feda_modes {{$key1}}" value="{{$key }}" id="{{$key}}">
                                                    {{ $name }}
                                                </option>
                                            @endif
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
                        @if (isset($customer_info))
                            @if (isset($customer_info['lastname']))
                                    <input type="text" name="lastname" id="lastname" value="{{$customer_info['lastname']}}" required>
                            @else
                                <input type="text" name="lastname" id="lastname" value="{{old('lastname')}}" required>
                            @endif
                        @else
                            <input type="text" name="lastname" id="lastname" value="{{old('lastname')}}" required>
                        @endif
                        @if($errors->has('phone'))
                            <span class="help-block">{{ $errors->first('lastname') }}</span>
                        @endif
                      </div>
                      <div class="form-group">
                        <label for="firstname">Prénom(s) : </label>
                        @if (isset($customer_info))
                            @if (isset($customer_info['firstname']))
                                    <input  type="text" name="firstname" id="firstname" value="{{$customer_info['firstname']}}" required>
                            @else
                                <input type="text" name="firstname" id="firstname" value="{{old('firstname')}}" required>
                            @endif
                        @else
                            <input type="text" name="firstname" id="firstname" value="{{old('firstname')}}" required>
                        @endif
                        @if($errors->has('phone'))
                            <span class="help-block">{{ $errors->first('firstname') }}</span>
                        @endif
                      </div>
                    </div>

                    <div class="field_container">
                        <div class="form-group">
                          <label for="email">Adresse mail : </label>
                          @if (isset($customer_info))
                            @if (isset($customer_info['email']))
                                    <input type="email" id="email" disabled value="{{$customer_info['email']}}" required>
                                    <input type="hidden" name="email" value="{{$customer_info['email']}}" required>
                            @else
                                    <input type="email" name="email" id="email" value="{{old('email')}}" required>
                            @endif
                          @else
                                <input type="email" name="email" id="email" value="{{old('email')}}" required>
                          @endif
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

                    <input type="hidden" name="plateform_name" value="{{$plateform_name}}">


                    <div style="display:flex;justify-content:center;align-items:center;height:80px;margin-top:30px">
                         <button type="submit" style="width:150px;height:60px;padding:5px;font-size: 25px;text-decoration:none;background-color:rgb(24, 179, 24);color:white;border:none;outline:none;font-weight:bold;cursor: pointer;" class="btn btn-outline-danger" >Payer</button>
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

           /*  if(!form_set){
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
            } */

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
            document.getElementById("fedapay_mode").value = first.value;
        }

       /*  document.getElementById("phone").addEventListener("keypress", function (evt) {
            if (evt.which < 48 || evt.which > 57)
            {
                evt.preventDefault();
            }
        }); */

        window.onload = function(e){
            console.log("window.onload", e, Date.now());

            countryChange(document.getElementById("fedapay_country"));


            @if (isset($customer_info))
                @if (isset($customer_info["mode"]))
                    setTimeout(() => {
                        document.getElementById('{{$customer_info["mode"]}}').selected = true;
                    }, 200);
                @endif
            @endif
        }


    </script>
</body>

</html>
