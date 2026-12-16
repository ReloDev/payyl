<!DOCTYPE html>
<html>
<head>
    <title>
        @if ($transaction_status == "SUCCESSFUL")
            Paiement effectué avec succès
        @else
            Votre paiement a échoué
        @endif
    </title>
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/youpilab/css/bootstrap.min.css')}}" media="all" />

</head>

<body>
    <div class="row">
        <div class="container">
            <div class="col-md-8 col-md-offset-2">
                <div class="card">
                    <div style="text-align:center;">
                        <img src="{{asset('assets/img/gi.jpg')}}" height="50" width="200" class="card-img-top" style="padding:5%" alt="...">
                    </div>
                    @if ($transaction_status == "SUCCESSFUL")
                    <div class="card-header" style="background-color: #18b318; color:white; padding:5%; text-align:center">
                        <h3 class="card-title" style="font-size: large;font-weight:500">
                            Votre paiement à GENERAL INVASION SARL de <br> <br>
                            <span style="font-weight: bold;font-size:xx-large">{{$transaction->amount}} Fcfa </span> <br> <br>
                            a été effectué avec succès
                        </h3>
                    </div>
                    @else
                    <div class="card-header" style="background-color: red; color:white; padding:5%; text-align:center">
                        <h3 class="card-title" style="font-size: large;font-weight:500">
                            Votre paiement à GENERAL INVASION SARL de <br> <br>
                            <span style="font-weight: bold;font-size:xx-large">{{$transaction->amount}} Fcfa </span> <br> <br>
                            a échoué
                        </h3>
                    </div>
                    @endif

                    <div class="card-body" style="padding: 5%">
                        <div style="margin-top: 30px">
                            <p><span style="font-weight: bold">Détails</span></p>

                            <ul style="list-style: none">
                                <li>
                                    <span style="font-weight: 500">Référence : </span> <span>{{$transaction->initial_reference}}</span>
                                </li>
                                <li>
                                    <span style="font-weight: 500">Date : </span> <span>{{date_format($transaction->created_at, "Y-m-d  h:i:s")}}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                    <div class="card-footer" style="padding:5%; background-color:#f7f7f7; text-align:center">
                        <p style="text-align: center">GENERAL INVASION SARL</p>
                        <p><a href="https://youpilab.com/components" style="color:red">Notre boutique : YoupiLab Components</a></p>
                        <p>Godomey Togoudo, République du Bénin</p>
                        <p><a href="tel:+22967041622" style="color:red">+229 61041622</a></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>

</html>
