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
        height: max-content;
        width: 40%;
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

    .amount_span{
        font-size: 70px;
        font-weight:bold;
        color:chocolate;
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

        .amount_span{
            font-size: 20px;
        }

    }
</style>

<body>
    @if (!isset($not_found))
    <div class="card" style="margin-bottom:20px">

        <div style="display:flex;justify-content:space-between;align-items:center">
            <div style="max-width: 400px">
                 <img src="{{asset('assets/img/logo.png')}}" alt="logo" style="height: 50px">
            </div>
            <div style="max-width: 400px">
                 <img src="{{asset('assets/img/gi.jpg')}}" alt="logo" style="height: 50px">
            </div>
        </div>

            <div id="payment_status">

                <h1>Bravo</h1>
                <p style="text-align: center">
                    Votre paiement a été initialisé, veuillez confirmer la transaction pour terminer <br>
                    Vous pouvez réessayer 03 fois <br>
                    ou quitter dès que vous aurez validé le paiement <br>

                </p>


                 <h1 style="color: blue">En attente de confirmation ...</h1>
            </div>

            <div class="m-5" style="margin-top:80px;display:flex;justify-content:space-between">

                @if ($count_transactions >= 3 )
                    <a id="retry_link" href="#" style="font-size: 30px;text-decoration:none;color:dimgrey" class="btn btn-outline-danger mb-2 mt-5" >Réessayer</a>
                @else
                    <a id="retry_link" href="{{route('make_payment',['reference' => $reference,'mode' => isset($mode)? $mode:null,'country' => isset($country)? $country:null,'number' => isset($phone_number) ? $phone_number:null ])}}" style="font-size: 30px;text-decoration:none;color:dimgrey" class="btn btn-outline-danger mb-2 mt-5" >Réessayer</a>
                @endif


                <a href="{{route('quit',['reference' => $reference])}}" style="font-size: 30px;color:#EA3323;text-decoration:none" class="btn btn-outline-danger mb-2 mt-5" >Quitter</a>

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

    <footer style="height:150px;width:100%">
        <div>
            <p style="margin: 0px;padding:0px">
                <span>GENERAL INVASION SARL</span>
            </p>
        </div>
    </footer>

    <script>
        var reference = "{{$reference}}";
        var check_status_url_pattern = "{{$check_status_url}}";

        function openInNewTab(href) {
            Object.assign(document.createElement('a'), {
                target: '_blank',
                rel: 'noopener noreferrer',
                href: href,
            }).click();
        }

        function checkPaymentStatus() {
            var fetch_url = check_status_url_pattern.replace(":reference",reference);

            fetch(fetch_url) // api for the get request
            .then(response => {
                console.log(response)
                return response.json()
            })
            .then(data => {
               console.log(data);
                if(data["status"]){
                    var status = data["status"];
                    var url_pattern = data["url"];
                    var redirect = url_pattern.replace(":reference",reference);
                    if(status != "PENDING"){

                        var html = '<div style="margin-top:40px;border-radius:200px; height:50; width:200px; background: white; margin:0 auto;"> <svg xmlns="http://www.w3.org/2000/svg" width="30px" height="30px" fill="#18b318" class="bi bi-check" viewBox="0 0 16 16"> <path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/> </svg> </div> <h1 style="color: #18b318">Votre transaction a été effectuée avec succès</h1>';
                        if(status =="FAILED"){
                            html = ' <div style="margin-top:40px;border-radius:200px; height:200px; width:200px; background: white; margin:0 auto;"> <svg xmlns="http://www.w3.org/2000/svg" height="150px" viewBox="0 -960 960 960" width="150px" fill="#EA3323"><path d="M480-280q17 0 28.5-11.5T520-320q0-17-11.5-28.5T480-360q-17 0-28.5 11.5T440-320q0 17 11.5 28.5T480-280Zm-40-160h80v-240h-80v240Zm40 360q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q134 0 227-93t93-227q0-134-93-227t-227-93q-134 0-227 93t-93 227q0 134 93 227t227 93Zm0-320Z"/></svg> </div> <h1 style="color: red">La transaction a echouée </h1>';
                        }
                        html+='<p style="text-align: center"> Vous serez redirigé dans <b> 03 secondes </b> </p>';
                        document.getElementById("payment_status").innerHTML = html;

                        setTimeout(() => {
                            // Simulate a mouse click:
                            window.location.href = redirect;
                            }, 3000);

                        clearInterval(myInterval);
                    }
                }
            });


        }

        var myInterval = setInterval(() => {
            checkPaymentStatus();
        }, 2000);
    </script>
</body>

</html>
