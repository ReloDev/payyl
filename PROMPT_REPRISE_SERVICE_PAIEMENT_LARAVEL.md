# PROMPT — Reconstruire le service de paiement « PAY » en Laravel

> **Comment utiliser ce document**
> 1. Copiez-le en entier dans votre assistant de code (Claude Code, Cursor, etc.) ou donnez-le à un développeur.
> 2. Demandez de suivre le **plan de livraison par étapes** (section 15), une étape à la fois.
> 3. Tout ce qui est écrit entre guillemets (messages, JSON, textes d'écran) est **textuel** : il doit être repris au caractère près, **espaces de fin compris**.
> 4. Les écarts volontaires par rapport au service d'origine (corrections de bugs) sont **tous listés en section 13**. Il n'y en a pas d'autres.

---

## 1. Rôle et objectif

Tu es un développeur Laravel senior. Tu dois **reconstruire de zéro** un service de paiement centralisé existant, appelé ici « PAY ». Le service d'origine (Laravel, base MySQL `paydb`) :

- sert de **passerelle de paiement Mobile Money** pour plusieurs sites clients, appelés **plateformes** ;
- s'appuie sur deux fournisseurs : **FedaPay** (Bénin, Togo, Niger, Côte d'Ivoire, Sénégal, Guinée, Mali, Burkina Faso, cartes) et **MTN MoMo Collection** (MTN Bénin en direct) ;
- expose une **API REST** authentifiée par jeton Bearer (un jeton par plateforme) ;
- expose des **pages publiques** de paiement (formulaire, attente de confirmation, résultat) ;
- n'a **aucune interface d'administration**.

**Ta mission :**
1. Reproduire **à l'identique** le comportement de chaque route (entrées, logique, sorties textuelles, codes HTTP).
2. Utiliser **exactement** le schéma de base de données de la section 4 (aucune colonne ajoutée, renommée ou supprimée).
3. Ajouter **une interface d'administration** pour consulter les transactions **plateforme par plateforme** (section 12).
4. Appliquer les corrections listées en section 13, et rien d'autre.

### Règles d'or

1. **Fidélité** : mêmes URL, mêmes méthodes HTTP, mêmes noms de champs, mêmes messages, mêmes codes HTTP. Les fautes d'orthographe d'origine (`create_acess_token`, `X-GI-Pateform-Origin`, `plateforms`, `PAYMENT_SEVICES`, `Transaction éffectuée`) **sont conservées** : des clients existants en dépendent.
2. **Aucun secret dans le code** : tout passe par `.env` + `config/*.php`.
3. **Aucune migration qui s'écarte du schéma** de la section 4.
4. Les erreurs métier renvoient du JSON au format `{"message": "..."}` (sauf les pages web, voir section 9).
5. Ne porte **pas** la route `GET /test` ni les contrôleurs inutilisés de l'original (`ServeController`, `Api\TransactionController`, `TransactionControllerold`).

---

## 2. Vue d'ensemble du service d'origine

### Acteurs

| Acteur | Rôle |
|---|---|
| **Plateforme** | Un site client (ex. `youpilab.com/components`, `youpihost.com`). Identifiée par son `origin`, elle obtient un `api_token` pour appeler l'API. |
| **Client final** | La personne qui paie. Elle arrive sur une page de PAY ou est redirigée vers FedaPay. |
| **FedaPay / MTN MoMo** | Fournisseurs de paiement. |

### Les deux parcours de paiement

**Parcours A — Lien de paiement (le plus courant)**
1. La plateforme appelle `POST /api/store_transaction_only` avec la référence et le montant.
2. PAY enregistre la transaction et renvoie une `redirect_url`.
3. La plateforme redirige son client vers cette URL (`/entry_point/{reference}`), qui affiche le formulaire de paiement prérempli.
4. Le client choisit pays/opérateur, valide : PAY déclenche le paiement (push USSD) ou redirige vers la page FedaPay (modes `other_*`).
5. La page « En attente de confirmation… » interroge `GET /payment_status_json/{reference}` toutes les 2 secondes, puis redirige vers le `callback_url` de la plateforme avec le statut.

**Parcours B — Paiement direct par API**
La plateforme appelle `POST /api/request_payment` (ou `POST /init_payment`) : PAY déclenche immédiatement le paiement sur le téléphone du client, sans page. La plateforme suit ensuite l'état avec `POST /api/payment_status`.

**Parcours C — Paiement libre**
Le client ouvre `GET /` (formulaire vierge de la plateforme « GENERAL INVASION SARL »), saisit nom, e-mail, montant, etc.

### Notion clé : `reference` et `initial_reference`

- Une **transaction logique** = une `initial_reference` (fournie par la plateforme, ou un UUID généré par PAY).
- Plusieurs **lignes** de la table `transactions` partagent la même `initial_reference` : la ligne initiale, puis **une ligne par tentative de paiement**, puis des lignes de **journal** (contrôles de statut, soldes).
- Le **nombre de lignes** pour une `initial_reference` sert de **compteur de tentatives** (max. 3, voir section 10.2).

---

## 3. Stack et architecture

- **PHP 8.2+**, **Laravel 11** (ou 10), MySQL 8, Composer.
- SDK FedaPay : `fedapay/fedapay-php` (dernière version stable ; vérifier la présence de `FedaPay\Balance`).
- Appels MTN MoMo via le client HTTP de Laravel (`Illuminate\Support\Facades\Http`) avec **vérification SSL activée**.
- Interface : Blade + Bootstrap 5 (pages publiques et administration).
- E-mail : `Mail` de Laravel (driver SMTP via `.env`).
- Tests : Pest ou PHPUnit (`Http::fake()` pour MTN, une interface `FedaPayGateway` à mocker pour FedaPay).

### Arborescence imposée

```
app/
  Http/
    Controllers/
      Auth/AccessTokenController.php
      TransactionController.php          # routes API + pages publiques
      Admin/{AuthController,DashboardController,PlateformController,TransactionController}.php
    Middleware/BearerTokenAuthenticate.php   # alias: auth.bearer_token
  Mail/TransactionStatusMail.php
  Models/{Transaction,Plateform,FedapayCustomer,User}.php
  Repositories/{FedaPayRepository,MTNMoMoRepository}.php
config/{constants.php,fedapay.php,mtn.php}
resources/views/{welcome-init,secure_payment,payment_status,welcome}.blade.php
resources/views/emails/transaction_status.blade.php
resources/views/admin/...
routes/{api.php,web.php}
```

Les **repositories** portent la logique fournisseur (`FedaPayRepository`, `MTNMoMoRepository`) avec les mêmes méthodes publiques que l'original (voir section 11).

---

## 4. Base de données — schéma EXACT (source de vérité)

Base : `paydb`, moteur InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`. Les migrations doivent produire **exactement** ces tables. Les tables `failed_jobs`, `migrations`, `password_resets`, `users` sont les tables standard de Laravel (génère-les telles quelles).

```sql
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(191) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
);

CREATE TABLE `fedapay_customers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `firstname` varchar(191) NOT NULL,
  `lastname` varchar(191) NOT NULL,
  `email` varchar(191) NOT NULL,
  `number` varchar(191) NOT NULL,
  `country` varchar(191) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `feda_id` int DEFAULT NULL,
  PRIMARY KEY (`id`)
);

CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(191) NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
);

CREATE TABLE `password_resets` (
  `email` varchar(191) NOT NULL,
  `token` varchar(191) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  KEY `password_resets_email_index` (`email`)
);

CREATE TABLE `plateforms` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `origin` varchar(150) NOT NULL,
  `name` varchar(191) NOT NULL,
  `api_token` varchar(80) DEFAULT NULL,
  `token_created_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `plateforms_origin_unique` (`origin`),
  UNIQUE KEY `plateforms_api_token_unique` (`api_token`)
);

CREATE TABLE `transactions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reference` varchar(191) DEFAULT NULL,
  `initial_reference` varchar(191) DEFAULT NULL,
  `feda_initial_transaction_id` int DEFAULT NULL,
  `feda_payment_mode` varchar(191) DEFAULT NULL,
  `feda_currency_json` varchar(191) DEFAULT NULL,
  `feda_transaction_id` int DEFAULT NULL,
  `feda_customer_id` int DEFAULT NULL,
  `service` varchar(191) NOT NULL,
  `origin` varchar(191) NOT NULL,
  `type` varchar(191) NOT NULL,
  `status` varchar(191) NOT NULL,
  `phone_number` varchar(191) NOT NULL,
  `callback_url` varchar(191) DEFAULT NULL,
  `amount` varchar(191) DEFAULT NULL,
  `comment` varchar(191) DEFAULT NULL,
  `customer_email` varchar(191) DEFAULT NULL,
  `request` longtext NOT NULL,
  `response` longtext,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
);

CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(191) NOT NULL,
  `email` varchar(191) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(191) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
);
```

### Règles sur la table `transactions`

- `service`, `origin`, `type`, `status`, `phone_number`, `request` sont **NOT NULL** : tout `INSERT` doit les fournir (`request` vaut `""` ou `"{}"` quand il n'y a rien, `phone_number` vaut `""` pour un contrôle de solde).
- `amount` est une **chaîne** : toujours l'écrire en string (`"" . $amount`), comparer en `(int)`.
- `feda_initial_transaction_id` et `feda_currency_json` ne sont **jamais renseignées** par le code d'origine ; `feda_currency_json`, si elle est renseignée, contient un JSON du type `{"iso":"XOF"}` (lue par `transaction_url`).
- `$fillable` du modèle `Transaction` : `origin, request, response, service, type, status, amount, comment, customer_email, phone_number, reference, initial_reference, callback_url, feda_customer_id, feda_initial_transaction_id, feda_transaction_id, feda_currency_json, feda_payment_mode`.
- `$fillable` de `Plateform` : `origin, name, api_token, token_created_at`.
- `$fillable` de `FedapayCustomer` : `firstname, lastname, email, number, country, feda_id`.
- `users` n'a **pas** de colonne de rôle : tout utilisateur existant est administrateur (section 12).

---

## 5. Configuration

### 5.1 `.env.example` (aucune valeur réelle)

```dotenv
APP_NAME=PAY
APP_ENV=production
APP_DEBUG=false
APP_URL=https://pay.example.com

DB_CONNECTION=mysql
DB_DATABASE=paydb
# DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD

FEDAPAY_ENVIRONMENT=sandbox        # sandbox | live
FEDAPAY_SECRET_KEY=sk_sandbox_xxx

MTN_BASE_URL=https://proxy.momoapi.mtn.com/collection
MTN_TARGET_ENVIRONMENT=mtnbenin
MTN_API_USER=
MTN_API_KEY=
MTN_SUBSCRIPTION_KEY_PRIMARY=
MTN_SUBSCRIPTION_KEY_SECONDARY=
MTN_CALLBACK_URL=https://youpilab.com/components/backoffice/api/mtn_momo/request_pay_callback

PAY_PHONE_FORCE_BJ_PREFIX=true     # voir section 10.1
PAY_DEFAULT_PLATFORM_ORIGIN=pay.generalinvasion.com
PAY_DEFAULT_PLATFORM_NAME="GENERAL INVASION SARL"

MAIL_MAILER=smtp
# MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS, MAIL_FROM_NAME
```

### 5.2 `config/fedapay.php`

```php
return [
    'secret_key'  => env('FEDAPAY_SECRET_KEY'),
    'environment' => env('FEDAPAY_ENVIRONMENT', 'sandbox'),
];
```

### 5.3 `config/constants.php` (valeurs **exactes**)

```php
return [
    'ALLOWED_ORIGINS' => [
        "youpilab.com/components",
        "youpilab.com/components/backoffice",
        "youpihost.com",
    ],

    'PLATEFORMS_NAME' => [
        "youpilab.com/components"            => "YoupiLab Components",
        "youpilab.com/components/backoffice" => "YoupiLab Components Backoffice",
        "pay.generalinvasion.com"            => "GENERAL INVASION SARL",
        "youpihost.com"                      => "Youpihost",
    ],

    'PLATEFORMS_SLUG' => [
        "youpilab-components" => "YoupiLab Components",
        "youpilab-iot"        => "YoupiLab IoT",
        "youpilab-pay"        => "GENERAL INVASION SARL",
        "youpihost"           => "Youpihost",
    ],

    'PLATEFORMS_LOGOS' => [
        "youpilab.com/components"            => null,
        "youpilab.com/components/backoffice" => null,
    ],

    // La clé est volontairement mal orthographiée (PAYMENT_SEVICES), comme dans l'original.
    'PAYMENT_SEVICES' => [
        "mtn_momo_pay" => "MTN MOMO PAY",
        "feda_pay"     => "FEDAPAY",
    ],

    'TRANSACTION_TYPES' => [
        "request_payment"       => "REQUEST PAYMENT FROM USER",
        "create_payment_url"    => "CREATE PAYMENT URL",
        "check_payment_status"  => "CHECK PAYMENT STATUS",
        "check_account_balance" => "CHECK ACCOUNT BALANCE",
    ],

    'TRANSACTION_STATUS' => [
        "initialized" => "INITIALIZED",
        "created"     => "CREATED",
        "pending"     => "PENDING",
        "approuved"   => "APPROUVED",
        "success"     => "SUCCESS",
        "rejected"    => "REJECTED",
        "failed"      => "FAILED",
    ],
];
```

> Ces valeurs de `PAYMENT_SEVICES` sont **renvoyées telles quelles** dans les erreurs de l'API (champ `allowed_are`) : `{"mtn_momo_pay":"MTN MOMO PAY","feda_pay":"FEDAPAY"}`.

### 5.4 Pays et modes de paiement (formulaire public)

À placer dans `TransactionController` (propriétés publiques) ou dans `config/constants.php`.

```php
$countries = [
    'bj' => "Bénin", 'tg' => "Togo", 'ne' => "Niger", 'ci' => "Côte d'Ivoire",
    'sn' => "Sénégal", 'gn' => "Guinée", 'ml' => "Mali", 'bf' => "Burkina Faso",
    'other_country' => "Autre",
];

$all_fedapay_modes = [
    "bj" => ["mtn_open" => "MTN", "moov" => "MOOV", "other_celtiis" => "CELTIIS",
             "other_bmo" => "BMO", "other_coris_money" => "CORIS MONEY"],
    "tg" => ["moov_tg" => "MOOV", "togocel" => "TOGOCEL"],
    "ne" => ["airtel_ne" => "AIRTEL"],
    "ci" => ["mtn_ci" => "MTN", "other_moov" => "MOOV", "other_wave" => "WAVE", "other_orange" => "ORANGE"],
    "sn" => ["free" => "Free Sénégal", "other_wave" => "WAVE", "other_orange" => "ORANGE"],
    "gn" => ["mtn_open_gn" => "MTN"],
    "bf" => ["other_moov" => "MOOV", "other_orange" => "ORANGE"],
    "ml" => ["other_orange" => "ORANGE"],
    "other_country" => ["other_mode" => "Visa/MasterCard"],
];
```

**Règle sur le préfixe du mode :**
- mode qui **contient `other`** → **paiement avec redirection** vers la page hébergée FedaPay ;
- sinon → **paiement direct** (push USSD, `sendNowWithToken`).

---

## 6. Plateformes et authentification

### 6.1 Principe

- Une plateforme = une ligne de `plateforms` (`origin` unique, `name`, `api_token` unique de 60 caractères, `token_created_at`).
- Les plateformes **autorisées à demander un jeton** sont celles de `ALLOWED_ORIGINS`.
- Un jeton **est régénéré à chaque demande** : l'ancien jeton cesse de fonctionner.

### 6.2 Middleware `auth.bearer_token` (classe `BearerTokenAuthenticate`)

Appliqué aux routes API protégées (section 7).

```php
public function handle($request, Closure $next)
{
    $token = $request->bearerToken();
    if ($token !== null && $token !== '') {                       // CORRECTION D1 (voir section 13)
        $plateform = Plateform::where('api_token', $token)->first();
        if ($plateform != null) {
            return $next($request);
        }
    }
    return response()->json(['message' => 'Unauthenticated'], 403);
}
```

Réponse en cas d'échec : **HTTP 403**, corps exact : `{"message":"Unauthenticated"}`.

Dans les contrôleurs, une méthode utilitaire `getRequestPlateform($request)` retrouve la plateforme par `Plateform::where('api_token', $request->bearerToken())->first()` (avec la même garde sur jeton vide) et renvoie `null` si absente. Les routes qui l'appellent renvoient aussi `403 {"message":"Unauthenticated"}` quand elle vaut `null`.

---

## 7. API — `routes/api.php` (préfixe automatique `/api`)

Toutes les routes sont en **POST**. Les 5 premières sont dans le groupe `middleware(['auth.bearer_token'])`.

| Méthode | URL | Nom | Contrôleur |
|---|---|---|---|
| POST | `/api/account_balance` | `account_balance` | `TransactionController@account_balance` |
| POST | `/api/payment_status` | `payment_status` | `TransactionController@payment_status` |
| POST | `/api/request_payment` | `request_payment` | `TransactionController@request_payment` |
| POST | `/api/store_transaction_only` | `store_transaction_only` | `TransactionController@store_transaction_only` |
| POST | `/api/store_transaction_only_whmcs` | `store_transaction_only_whmcs` | `TransactionController@store_transaction_only_whmcs` |
| POST | `/api/create_acess_token` | `access_token.create` | `Auth\AccessTokenController@create` (sans middleware) |

CORS : chemins `api/*`, origines `*`, sans credentials (config `cors.php` standard).

**Message commun « service inconnu »** (HTTP 500) :
```json
{
  "message": "Payment Service <valeur reçue> not found ",
  "allowed_are": { "mtn_momo_pay": "MTN MOMO PAY", "feda_pay": "FEDAPAY" }
}
```
(Notez l'**espace** avant le guillemet fermant : `not found `.)

**Champs manquants** : l'original plante avec une erreur PHP brute (« Undefined array key … »). Dans la reconstruction, un champ obligatoire absent renvoie `500` + `{"message":"Undefined array key \"<champ>\""}` (même forme que l'original, jamais de page d'erreur HTML). Pour `payment_service` absent dans `account_balance`, `request_payment`, `payment_status`, considérer la valeur comme `null` → message « service inconnu » ci-dessus (`Payment Service  not found `, avec deux espaces).

---

### 7.1 `POST /api/create_acess_token`

**But** : obtenir (ou renouveler) le jeton Bearer d'une plateforme.

**En-tête requis** : `X-GI-Pateform-Origin: <origin>` (aucun corps, aucun Bearer).

**Logique**
1. Lire l'en-tête `X-GI-Pateform-Origin`.
2. S'il est présent **et** contenu dans `constants.ALLOWED_ORIGINS` :
   - générer `Str::random(60)` ;
   - chercher la plateforme par `origin` ; si elle n'existe pas, la **créer** avec `name = PLATEFORMS_NAME[origin]` et `origin` ;
   - mettre `api_token = <jeton>` et `token_created_at = now()` ; sauvegarder.
3. Sinon : refuser.

**Réponses**

| Cas | HTTP | Corps |
|---|---|---|
| Succès | 200 | `{"message":"Success","token":"<60 caractères>"}` |
| En-tête absent ou origine non autorisée | 403 | `{"message":"Unauthorized"}` |
| Exception | **200** (oui, 200) | `{"message":"<message de l'exception>"}` |

**Exemple**
```bash
curl -X POST https://pay.example.com/api/create_acess_token \
  -H "X-GI-Pateform-Origin: youpilab.com/components"
```

---

### 7.2 `POST /api/account_balance`

**But** : consulter le solde du compte chez un fournisseur.

**Corps JSON** : `{"payment_service": "MTN MOMO PAY"}` ou `{"payment_service": "FEDAPAY"}`

**Logique**
- `payment_service == "MTN MOMO PAY"` → `MTNMoMoRepository::account_balance($plateform->origin)`.
- `payment_service == "FEDAPAY"` → `FedaPayRepository::account_balance($plateform->origin)`.
- Autre valeur → 500 « service inconnu » (voir plus haut).

**MTN MOMO PAY**
1. Obtenir un jeton d'accès MTN (section 11.2), puis `GET {MTN_BASE_URL}/v1_0/account/balance` avec en-têtes `Authorization: Bearer <token>`, `X-Target-Environment: mtnbenin`, `Cache-Control: no-cache`, `Ocp-Apim-Subscription-Key`.
2. Journaliser une ligne `transactions` : `origin = <origine plateforme>`, `service = "MTN MOMO PAY"`, `type = "CHECK ACCOUNT BALANCE"`, `status = "SUCCESS"`, `phone_number = ""`, `request = "{}"`, `response = <corps brut MTN>`.
3. Réponse **200** : `{"message":"Transaction effectuée","balance":"<availableBalance> <currency>"}` — exemple `"balance":"150000 XOF"`.

**FEDAPAY**
1. Appeler `\FedaPay\Balance::all()` (environnement/clé issus de `config/fedapay.php`).
2. Réponse **200** : `{"message":"Transaction effectuée","balance":<somme des montants>,"balances":[<objets balance>]}` ; `balance` est la somme du champ `amount` de chaque solde.
3. Aucune ligne n'est écrite dans `transactions` pour FedaPay.

**Erreur (toute exception)** : **500** `{"message":"<message de l'exception>"}`.

---

### 7.3 `POST /api/payment_status`

**But** : connaître l'état d'une transaction.

**Corps JSON** : `{"reference": "<initial_reference>"}`

**Logique**
1. Trouver la ligne la plus récente : `Transaction::where('initial_reference', $reference)` triée par `created_at` desc puis `id` desc.
2. Si aucune ligne : **500** `{"message":"Transaction inexistante"}` (CORRECTION D7).
3. Selon `ligne->service` :
   - `MTN MOMO PAY` → `MTNMoMoRepository::payment_status($reference, $origin)` ;
   - `FEDAPAY` → `FedaPayRepository::payment_status($reference, $origin)`.

**Réponses (mode JSON des repositories)**

| Cas | HTTP | Corps |
|---|---|---|
| Statut trouvé | 200 | `{"message":"Transaction trouvée","status":"<STATUT>"}` |
| Statut non reconnu | 500 | `{"message":"Status inconnu","status":null}` |
| Transaction non payée chez le fournisseur (MTN : ligne sans `request`) | 500 | `{"message":"Transaction non initialisée"}` |
| Transaction introuvable (ou FedaPay sans `feda_transaction_id`) | 500 | `{"message":"Transaction inexistante"}` |
| Exception | 500 | `{"message":"<message>"}` |

`<STATUT>` vaut :
- **MTN** : la valeur `status` renvoyée par MTN (`PENDING`, `SUCCESSFUL`, `FAILED`) ;
- **FedaPay** : la valeur convertie (tableau de la section 11.1.4) : `PENDING`, `SUCCESSFUL` ou `FAILED`.

**Effet de bord** : à chaque statut trouvé, une **ligne de journal** est créée (voir 11.1.4 et 11.2.4).

---

### 7.4 `POST /api/request_payment`

**But** : déclencher un paiement immédiat (USSD push) sans page.

**Corps JSON**
```json
{
  "payment_service": "MTN MOMO PAY",
  "payment_info": { ... }
}
```

**Logique**
- `MTN MOMO PAY` → `MTNMoMoRepository::request_payment($payment_info, $origin, "json")`.
- `FEDAPAY` → si `payment_info.amount` est défini **et < 100** : **500** `{"message":"Veuillez choisir un montant superieur a 100"}` ; sinon `FedaPayRepository::request_payment($payment_info, $origin, "json")`.
- Autre → 500 « service inconnu ».

**`payment_info` pour MTN MOMO PAY**

| Champ | Obligatoire | Description |
|---|---|---|
| `phone_number` | oui | Numéro (les `+` et espaces sont retirés avant l'appel MTN) |
| `amount` | oui | Montant en XOF |
| `reference` | oui | **UUID v4** choisi par l'appelant (envoyé à MTN comme `X-Reference-Id`) |
| `callback_url` | non | Stocké dans la transaction |
| `comment` | non | Stocké dans `transactions.comment` |
| `customer_email` | non | Stocké dans `transactions.customer_email` |

**Réponses MTN (mode JSON)**

| Cas | HTTP | Corps |
|---|---|---|
| MTN répond `202` | 200 | `{"message":"Transaction initialisée","reference":"<uuid>","request":"<corps JSON envoyé à MTN, en chaîne>","response":"<réponse brute MTN, en chaîne>","code":202}` |
| MTN répond autre chose que 202 | 500 | `{"message":"Transaction non initialisée ","result":{"code":<http>,"response":"<brut>","request":"<corps envoyé>","reference":"<uuid>"}}` (espace final dans le message) |
| Exception | 500 | `{"message":"<message>"}` |

En cas de succès, une ligne `transactions` est créée (section 11.2.3).

**`payment_info` pour FEDAPAY**

| Champ | Obligatoire | Description |
|---|---|---|
| `reference` | oui | Référence de la transaction (chaîne) |
| `amount` | oui | Entier ≥ 100 |
| `mode` | oui | Mode FedaPay **direct** (`mtn_open`, `moov`, `moov_tg`, `togocel`, `airtel_ne`, `mtn_ci`, …) |
| `phone_number` | oui | Numéro du payeur |
| `customer_info` | oui | `{ "email", "firstname", "lastname", "number"?, "country"? }` (`country` : défaut `bj`) |
| `currency` | non | Défaut `{"iso":"XOF"}` |
| `callback_url` | non | Stocké |
| `customer_email` | non | Stocké |

**Réponses FEDAPAY (mode JSON)**

| Cas | HTTP | Corps |
|---|---|---|
| Succès | 200 | `{"message":"Transaction initialisée","reference":"<reference>","request":"<JSON en chaîne>","response":"<JSON en chaîne>","code":0}` |
| Exception | 500 | `{"message":"<message>"}` |

Détail du déroulé FedaPay : section 11.1.3.

---

### 7.5 `POST /api/store_transaction_only`

**But** : enregistrer une transaction et obtenir l'URL de paiement à donner au client (parcours A).

**Corps JSON**
```json
{
  "payment_service": "FEDAPAY",
  "payment_info": {
    "reference": "CMD-2026-0001",
    "amount": 5000,
    "phone_number": "+2290197000000",
    "mode": "other_celtiis",
    "callback_url": "https://site-client.com/retour?status=:status",
    "customer_info": { "email": "a@b.com", "firstname": "Awa", "lastname": "Koné", "country": "bj", "number": "+2290197000000" }
  }
}
```

- `payment_service` : **optionnel**. Défaut : `"FEDAPAY"`. S'il est fourni mais inconnu : **500** « service inconnu » (avec `allowed_are`).
- `payment_info.reference`, `amount`, `phone_number` : obligatoires. `mode`, `callback_url`, `customer_info` : optionnels (mais `customer_info` est nécessaire pour FEDAPAY avec `mode`, voir ci-dessous).

**Logique**
1. Plateforme introuvable → **403** `{"message":"Unauthenticated"}`.
2. Chercher `Transaction::where('reference', $reference)->first()`. **Si elle existe déjà** → ne rien créer, renvoyer l'existante (voir réponse).
3. Sinon :
   - `is_fedapay = (service == "FEDAPAY")` ;
   - appeler `FedaPayRepository::store_transaction_and_customer($payment_info, $is_fedapay)` (section 11.1.2) → renvoie `['feda_transaction','feda_customer','redirect_url']` ou `null` ;
   - créer la ligne `transactions` :

| Colonne | Valeur |
|---|---|
| `feda_transaction_id` | `details.feda_transaction` (si `details` non nul) |
| `feda_customer_id` | `details.feda_customer` (si `details` non nul) |
| `reference` | `payment_info.reference` |
| `initial_reference` | `payment_info.reference` |
| `origin` | `origin` de la plateforme authentifiée |
| `service` | service retenu |
| `type` | `"CREATE PAYMENT URL"` |
| `status` | `"PENDING"` |
| `phone_number` | `payment_info.phone_number` |
| `amount` | `"" . payment_info.amount` |
| `feda_payment_mode` | `"" . payment_info.mode` (seulement si `mode` fourni) |
| `response` | `""` |
| `request` | `""` |
| `callback_url` | `payment_info.callback_url` si la clé existe, **sinon** `"TRANSACTION STATUS :status"` |

4. `redirect_url` :
   - celle renvoyée par `store_transaction_and_customer` (URL de la page FedaPay) quand le mode contient `other` ;
   - **sinon** `route('entry_point', ['reference' => $reference])` = `{APP_URL}/entry_point/{reference}`.

**Réponses**

| Cas | HTTP | Corps |
|---|---|---|
| Succès (création ou transaction déjà existante) | 200 | `{"message":"Transaction created","transaction":{…},"redirect_url":"<url>"}` |
| Service inconnu | 500 | message « service inconnu » |
| Exception | 500 | `{"message":"<message>"}` |

`transaction` = le modèle JSON. À la **création**, il contient uniquement les attributs assignés + `updated_at`, `created_at`, `id` (dates au format ISO 8601 UTC : `2026-12-15T10:12:27.000000Z`). Si la transaction **existait**, c'est la ligne complète (toutes colonnes, y compris les `null`). Exemple (création) :

```json
{
  "message": "Transaction created",
  "transaction": {
    "feda_transaction_id": 123456,
    "feda_customer_id": 789,
    "reference": "CMD-2026-0001",
    "initial_reference": "CMD-2026-0001",
    "origin": "youpilab.com/components",
    "service": "FEDAPAY",
    "type": "CREATE PAYMENT URL",
    "status": "PENDING",
    "phone_number": "+2290197000000",
    "amount": "5000",
    "feda_payment_mode": "other_celtiis",
    "response": "",
    "request": "",
    "callback_url": "https://site-client.com/retour?status=:status",
    "updated_at": "2026-12-15T10:12:27.000000Z",
    "created_at": "2026-12-15T10:12:27.000000Z",
    "id": 27332
  },
  "redirect_url": "https://process.fedapay.com/<token>"
}
```

**Placeholders dans `callback_url`** : `:status` est remplacé par le statut final (`SUCCESSFUL`, `FAILED`, `PENDING`) ; `:reference` par la référence (voir 10.4).

---

### 7.6 `POST /api/store_transaction_only_whmcs`

**État dans l'original** : la route est déclarée mais la méthode `store_transaction_only_whmcs` **n'existe pas** dans le contrôleur en service (elle n'existe que dans un ancien fichier `TransactionControllerold.php`). L'appel provoque donc toujours une erreur 500.

**Dans la reconstruction**, implémenter la version de l'ancien fichier (connecteur WHMCS, forcé sur FEDAPAY) :

1. Plateforme introuvable → 403 `{"message":"Unauthenticated"}`.
2. Lire les champs **à plat** : `invoice_id`, `phone`, `amount`, `callback_url`, `email`, `first_name`, `last_name`, `country`.
3. Construire :
```php
$payment_info = [
  "reference"     => $request->input("invoice_id"),
  "phone_number"  => $request->input("phone"),
  "amount"        => intval($request->input("amount")),
  "callback_urls" => $request->input("callback_url"),
  "customer_info" => [
      "email"     => $request->input("email"),
      "firstname" => $request->input("first_name"),
      "lastname"  => $request->input("last_name"),
      "country"   => strtolower($request->input("country")),
      "number"    => $request->input("phone"),
  ],
];
```
4. Rediriger vers `route('start_pay_to', ['payment_info' => urlencode(json_encode($payment_info)), 'is_youpihostplateform' => 1])`.
5. Exception → 500 `{"message":"<message>"}`.

> Note : la page `GET /` d'origine **ignore** les paramètres `payment_info` et `is_youpihostplateform`. Garder ce comportement (la redirection aboutit au formulaire libre).

---

## 8. Route de paiement direct hors `/api` : `POST /init_payment`

Route **web**, exemptée de CSRF (`VerifyCsrfToken::$except = ['/init_payment']`). L'authentification Bearer est vérifiée **dans la méthode** (pas par middleware).

**Corps JSON** : identique à `/api/request_payment` (`payment_service`, `payment_info`).

**Logique**
1. Plateforme introuvable → **403** `{"message":"Unauthenticated"}`.
2. Service `MTN MOMO PAY` → `MTNMoMoRepository::request_payment($payment_info, $origin, "array")`.
3. Service `FEDAPAY` : `amount < 100` → **500** `{"message":"Veuillez choisir un montant superieur a 100"}` ; sinon `FedaPayRepository::request_payment($payment_info, $origin, "array")`.
4. Résultat par défaut `$res = ['error' => "Payment Service <x> not found "]`.
5. Si `count($res) != 0` → **500** `{"message":"Paiement non initialisée","result":<$res>}`.
6. Sinon → **200** `{"message":"Payment initialisé "}` (espace final).
7. Exception → **500** `{"message":"<message>"}`.

En mode `"array"`, les repositories renvoient `[]` en cas de succès, et en cas d'échec :
- MTN : le tableau `{code, response, request, reference}` ;
- exception : `{"error":"<message>"}`.

---

## 9. Pages publiques — `routes/web.php`

| Méthode | URL | Nom | Rôle |
|---|---|---|---|
| GET | `/` | `start_pay_to` | Formulaire libre / retour de FedaPay |
| POST | `/start_payment_init` | `start_payment_init` | Soumission du formulaire |
| POST | `/init_payment` | `init_payment` | Voir section 8 |
| GET | `/make_payment/{reference}/{number?}/{mode?}/{country?}` | `make_payment` | Lancer / relancer un paiement |
| POST | `/start_payment` | `start_payment` | Idem via formulaire (`reference`, `phone`, `mode`, `country`) |
| GET | `/quit/{reference}` | `quit` | Bouton « Quitter » |
| GET | `/entry_point/{reference}` | `entry_point` | Page de paiement d'une transaction existante |
| GET | `/payment_status_json/{reference}` | `payment_status_json` | Sondage du statut (JSON) |
| GET | `/default_callback/{status}` | `default_callback` | Page de résultat |

(La route `GET /test` de l'original ne doit **pas** être reprise.)

### 9.1 `GET /` — `start_pay_to`

**Cas 1 : paramètre `status` présent** (retour de la page hébergée FedaPay, ex. `/?id=123&status=approved`)
1. Convertir le statut FedaPay :
   - `pending` → `PENDING` ;
   - `approved`, `refunded`, `transferred` → `SUCCESSFUL` ;
   - `declined`, `canceled` → `FAILED` ;
   - tout autre → `FAILED`.
2. Retrouver `Transaction::where('feda_transaction_id', $request->id)->first()` ; si elle est introuvable (CORRECTION D7) : afficher la page `payment_status` avec le statut calculé, sans e-mail.
3. Si `customer_email != null` : envoyer `TransactionStatusMail($status, $transaction)` (section 10.5).
4. `session()->flash('from_back', 1)` puis redirection vers `route('default_callback', ['status' => $status])`.

**Cas 2 : pas de `status`**
1. S'assurer que la plateforme `pay.generalinvasion.com` existe (sinon la créer avec le nom `GENERAL INVASION SARL`).
2. Afficher la vue `welcome-init` avec `plateform_name = PLATEFORMS_SLUG["youpilab-pay"]` (= `GENERAL INVASION SARL`), `fedapay_modes = all_fedapay_modes['bj']`, `all_fedapay_modes`, `countries`.

### 9.2 `POST /start_payment_init`

**Validation** (échec → retour arrière avec erreurs, comportement Laravel standard) :
```php
'lastname'  => 'required|string|max:250',
'firstname' => 'required|string|max:250',
'email'     => 'required|email',
'amount'    => 'required|numeric',
'phone'     => 'required|regex:/^\+?\d{1,4}?[-.\s]?\(?\d{1,3}?\)?[-.\s]?\d{1,4}[-.\s]?\d{1,4}[-.\s]?\d{1,9}$/',
'comment'   => 'nullable|string',
```
Autres champs envoyés par le formulaire : `country`, `mode`, `plateform_name`, `reference` (caché, optionnel).

**Logique**
1. `$plateform = Plateform::where('name', $request->plateform_name)->first()`.
2. Normaliser le téléphone (10.1).
3. **Si `reference` est présent** (transaction déjà créée via l'API) :
   - `Transaction::where('initial_reference', $request->reference)->first()` ; absente → **500** `{"message":"Transaction 'REF' not found"}` (avec la vraie référence entre apostrophes) ;
   - `customer_info = ['country' => 'bj']` ; si `feda_customer_id` : `customer_info = FedaPayRepository::get_customer_info(feda_customer_id)` ; si l'e-mail saisi diffère de celui du client **ou** le montant saisi diffère de celui de la transaction :
     - montant différent → **500** `{"message":"Le montant de la transaction doit etre de '<montant transaction>' !"}` ;
     - sinon → **500** `{"message":"Adresse email invalide"}` ;
   - mettre à jour `phone_number` ; si `mode` fourni, `feda_payment_mode = mode` ; sauvegarder ;
   - si `mode` contient `other` : `redirect( FedaPayRepository::transaction_url($transaction) )` ;
   - sinon : `return make_payment($transaction->initial_reference, $transaction->phone_number, $transaction->feda_payment_mode, $customer_info["country"])`.
4. **Sinon (nouveau paiement libre)** :
   - `reference_id = UUID v4 inédit` (méthode `getPaymentReference`, section 11.2.1) ;
   - `service = FEDAPAY`, **sauf** si `mode` correspond à `/mtn/` **et** `country == "bj"` → `service = MTN MOMO PAY` ;
   - si `service == FEDAPAY` : `store_transaction_and_customer($payment_info)` (avec `customer_info` = `number, country, email, firstname, lastname, mode`) → `feda_transaction_id`, `feda_customer_id`, `redirect_url` ;
   - créer la ligne `transactions` : `reference = initial_reference = reference_id`, `origin = plateforme->origin`, `service`, `type = "REQUEST PAYMENT FROM USER"`, `status = "INITIALIZED"`, `phone_number`, `customer_email`, `amount` (chaîne), `feda_payment_mode = mode`, `comment` (CORRECTION D13), `response = ""`, `request = ""`, `callback_url = route('default_callback', ['status' => ':status'])` (soit `{APP_URL}/default_callback/:status`) — ou `route('start_pay_to')` si le mode contient `other` ;
   - mode `other` → `redirect($redirect_url)` ;
   - sinon → `make_payment($reference_id, $phone_number, $mode, $country)`.
5. Toute exception → **500** `{"message":"<message>"}`.

### 9.3 `GET /entry_point/{reference}`

1. `Transaction::where('initial_reference', $reference)` : si le nombre de lignes est **≥ 3** → retourner le texte brut `Une erreur s'est produite : Le lien de la transaction a expiré`.
2. Si aucune ligne → afficher la vue `welcome` avec `not_found` (CORRECTION D6 : la vue ne doit plus planter, voir 9.9).
3. Sinon, avec la **première** ligne :
   - `plateform_name` = nom de la plateforme dont `origin = transaction.origin`, sinon `"Inconnue"` ; logo = `PLATEFORMS_LOGOS[plateform_name]` s'il existe ;
   - `customer_info = ["mode" => "mtn_open", "country" => "bj"]` ; si `feda_customer_id != null` → `get_customer_info(feda_customer_id)` ;
   - si le service est `FEDAPAY` : `customer_info["mode"] = transaction.feda_payment_mode ?? "mtn_open"` ;
   - `customer_info["phone"] = transaction.phone_number`, `customer_info["amount"] = transaction.amount` ;
   - afficher `welcome-init` avec `plateform_name, plateform_logo, fedapay_modes (= all['bj']), all_fedapay_modes, countries, customer_info, reference`.

### 9.4 `GET /make_payment/{reference}/{number?}/{mode?}/{country?}` et `POST /start_payment`

Les deux appellent `make_payment($reference, $phone_number, $mode, $country)` (voir 10.2). `start_payment` lit `reference`, `phone`, `mode`, `country` dans le corps du formulaire.

### 9.5 `GET /payment_status_json/{reference}` (utilisé par la page d'attente)

Voir 10.3 : renvoie `{"status": "...", "url": "..."}`.

### 9.6 `GET /quit/{reference}`

Voir 10.4.

### 9.7 `GET /default_callback/{status}`

- Si la session contient `from_back` : la supprimer et afficher la vue `payment_status` avec `$status`.
- Sinon : retourner le texte brut `Not autorized`.

### 9.8 Vues et textes (à reproduire)

**`welcome-init`** (formulaire de paiement)
- En-tête : logo (ou logo par défaut), titre « **Paiement sécurisé** », texte « Vous vous apprêtez à effectuer un paiement à **{plateform_name}** », « Merci pour votre fidélité. »
- Formulaire `POST /start_payment_init` avec `@csrf`, champs : `reference` (caché, si présent), **Montant :** (`amount`, caché si `customer_info.amount` connu), **Téléphone** (`phone`), **Pays :** (`country`, `onchange="countryChange(this)"`), **Opérateur :** (`mode`, rempli depuis `all_fedapay_modes` ; les options sont groupées par pays avec la classe `feda_modes <pays>` ; le JavaScript masque celles qui ne correspondent pas au pays choisi et sélectionne la première), **Nom :** (`lastname`), **Prénom(s) :** (`firstname`), **Adresse mail :** (`email`, caché si connu), **Commentaire :** (`comment`), `plateform_name` (caché).
- Bouton vert de validation.
- Cas `not_found` : carte rouge « **Erreur** » / « Oups! Page inexistante ».
- Pied de page : « GENERAL INVASION SARL ».

**`secure_payment`** (attente de confirmation)
- Titre « **Bravo** », texte « Votre paiement a été initialisé, veuillez confirmer la transaction pour terminer / Vous pouvez réessayer 03 fois / ou quitter dès que vous aurez validé le paiement », puis « **En attente de confirmation ...** » (en bleu).
- Bouton **Réessayer** : lien vers `route('make_payment', [reference, mode, country, number])` ; **désactivé** (`href="#"`) si `count_transactions >= 3`.
- Bouton **Quitter** : lien vers `route('quit', ['reference' => $reference])`.
- Script : toutes les **2000 ms**, `fetch(check_status_url.replace(":reference", reference))` ; si `data.status` existe et `!= "PENDING"` : afficher une icône (verte si succès, rouge si `FAILED`) + « Vous serez redirigé dans **03 secondes** », puis `window.location.href = data.url` (avec `:reference` remplacé) après 3 s, et arrêter le sondage.
- Variables passées à la vue : `reference`, `callback_url`, `count_transactions`, `check_status_url` (`route('payment_status_json', ['reference' => ':reference'])`), `mode`, `country`, `phone_number`.

**`payment_status`** (résultat, variable `$status`)
- `FAILED` → icône rouge + « **La transaction a echouée** » (en rouge).
- `PENDING` → « ... » + « **Votre transaction est toujours en cours** » (en bleu).
- `SUCCESSFUL` → icône verte + « **Votre transaction a été effectuée avec succès** » (en vert).
- Bouton « **Quitter** » vers `route('start_pay_to')`.

**`welcome`** (transaction introuvable, utilisée par `entry_point`)
- Carte avec « Oups! Cette transaction n'existe pas ».
- Bouton « Quitter » : `{{ $callback_url ?? url('/') }}` (CORRECTION D6).

### 9.9 Messages texte bruts (pages web)

Les routes web renvoient parfois du **texte brut** (pas du JSON). Textes exacts :
- `Une erreur s'est produite : <détail>`
- `Une erreur s'est produite : Transaction inexistante`
- `Une erreur s'est produite : Le lien de la transaction a expiré`
- `Veuillez choisir un montant superieur a 100`
- `Not autorized`

---

## 10. Algorithmes détaillés

### 10.1 Normalisation du numéro de téléphone

Utilisée par `start_payment_init` et `make_payment` (fonction `normalizePhone`). Comportement d'origine **conservé par défaut** :

```php
function normalizePhone(?string $phone): ?string
{
    if ($phone === null || $phone === 'null') return $phone;
    if (str_starts_with($phone, '22901') || str_starts_with($phone, '+22901')) return $phone;
    if (!str_starts_with($phone, '01')) {
        return str_starts_with($phone, '+229')
            ? '+22901' . substr($phone, 4)
            : '+22901' . $phone;
    }
    return '+229' . $phone;
}
```

Exemples : `0197000000` → `+2290197000000` ; `97000000` → `+2290197000000` ; `+22997000000` → `+2290197000000` ; `+2290197000000` → inchangé.

> Attention : l'original applique ce préfixe **à tous les pays**. Option `PAY_PHONE_FORCE_BJ_PREFIX=false` : n'appliquer la normalisation que si `country == 'bj'` (ou absent). La valeur par défaut `true` reproduit l'original.

### 10.2 `make_payment($reference, $phone_number = null, $mode = null, $country = null)`

C'est le cœur du parcours A/C.

```
all = Transaction::where('initial_reference', $reference)->get()
```

**Si `count(all) <= 3` (tentative de paiement possible) :**
1. `transaction` = première ligne (`id` croissant). Si absente → page `secure_payment` avec `not_found` (voir fin).
2. Si `phone_number` ni `null` ni `"null"` : `phone_number = normalizePhone(...)` ; `transaction.phone_number = phone_number` ; sauvegarder.
3. `reference_id = nouvel UUID v4` ; `origin = transaction.origin` ; `service = transaction.service`.
4. `payment_info = {phone_number: transaction.phone_number, amount: transaction.amount, reference: reference_id, callback_url: transaction.callback_url}`.
5. Si `service == "FEDAPAY"` :
   - `customer_info = get_customer_info(transaction.feda_customer_id)` ;
   - si `phone_number` fourni : `customer_info.number = phone_number` ; si `country` fourni (≠ `null`/`"null"`) : `customer_info.country = country` ;
   - `payment_info.customer_info = customer_info` ; `payment_info.mode = $mode`.
6. `res = ['error' => "Payment Service <service> not found "]`.
7. Aiguillage :
   - si `service == "MTN MOMO PAY"` **ou** `$mode == "mtn_open"` → `res = MTNMoMoRepository::request_payment(payment_info, origin, "array")` (**le mode `mtn_open` passe par l'API MTN directe, même si le service est FEDAPAY**) ;
   - si `service == "FEDAPAY"` **et** `$mode != "mtn_open"` → si `(int) transaction.amount < 100` : retourner le texte `Veuillez choisir un montant superieur a 100` ; sinon `res = FedaPayRepository::request_payment(payment_info, origin, "array")`.
8. Si `count(res) != 0` → retourner le texte `Une erreur s'est produite : ` + (`res['error']` si présent, sinon `json_encode(res)`).
9. **Rattacher la nouvelle ligne** : `done = Transaction::where('reference', reference_id)->first()` ; `done.initial_reference = $reference` ; sauvegarder. (Chaque tentative crée une ligne dont l'`initial_reference` est ramenée à la référence d'origine : c'est ce qui incrémente le compteur.)
10. Afficher la vue `secure_payment` avec `reference`, `callback_url = transaction.callback_url`, `count_transactions = count(all)` (valeur **avant** la nouvelle ligne), `check_status_url = route('payment_status_json', ['reference' => ':reference'])`, `mode`, `country`, `phone_number`.

**Si `count(all) > 3` (plus de nouvelle tentative) :**
1. `transaction` = ligne la plus récente. Si `phone_number` fourni et différent : normaliser, sauvegarder.
2. Calculer le statut avec `payment_status_direct` du service de la ligne (MTN ou FedaPay).
3. Si le résultat contient `error` → retourner `Une erreur s'est produite : <error>`.
4. `status = res["status"]` ; si `callback_url` contient `http` :
   - `url = callback_url` ; si elle contient `:status`, le remplacer ; sinon ajouter `?status=<status>` (ou `&status=` si l'URL contient déjà `?`) ;
   - remplacer `:reference` par la référence si présent ;
   - si l'URL contient `backoffice` : appeler `GET url` côté serveur (Guzzle) ; en cas d'erreur, retourner ` Une erreur s'est produite : <message>` (**avec une espace initiale**, comme l'original) ;
   - `return redirect(url)`.
5. Sinon → vue `payment_status` avec `status`.

**Dernier recours** : si aucune transaction n'est trouvée → vue `secure_payment` avec `not_found`.

### 10.3 `GET /payment_status_json/{reference}`

1. `transaction` = ligne la plus récente de `initial_reference = reference` ; absente → **500** `{"message":"Transaction inexistante"}`.
2. `callback_url = transaction.callback_url ?? ""`.
3. `res` = `payment_status_direct` du service de la ligne (MTN ou FedaPay) ; défaut `{"error":"Payment Service <x> not found "}`.
4. Si `res` contient `error` → **500** `{"message":"<error>"}`.
5. `status = res["status"]`.
6. Calcul de `url` :
   - si `callback_url` contient `http` :
     - `url = callback_url` ; si elle contient `:status` → le remplacer par `status` ; sinon ajouter `?status=<status>` ou `&status=<status>` ;
     - si `url` contient `backoffice` : `GET url` côté serveur (erreur → **500** `{"message":"<message>"}`), puis `flash('from_back', 1)` et `url = route('default_callback', ['status' => $status])` ;
   - sinon (callback non HTTP, ex. `"TRANSACTION STATUS :status"`) : `flash('from_back', 1)` et `url = route('default_callback', ['status' => $status])`.
7. Si `status` n'est ni `pending` ni `PENDING` : envoyer **un** e-mail de résultat (10.5) à `customer_email` de la ligne **initiale** (`Transaction::where('reference', $reference)->first()`) si renseigné. L'e-mail dit « succès » si `status ∈ {approved, refunded, transferred, SUCCESSFUL}`, sinon « échec » (CORRECTION D8 ; l'original avait un bug qui envoyait toujours « échec »).
8. Réponse **200** : `{"status":"<status>","url":"<url>"}`.
9. Exception → **500** `{"message":"<message>"}`.

### 10.4 `GET /quit/{reference}`

1. `transaction` = ligne la plus récente ; absente → texte `Une erreur s'est produite : Transaction inexistante`.
2. `res = payment_status_direct(service)` ; si `error` → texte `Une erreur s'est produite : <error>`.
3. `status = res["status"]`.
4. Si `callback_url` contient `http` :
   - `url = callback_url` avec `:status` remplacé par `status` (**sans ajout** de `?status=` ici) ;
   - si `url` contient `:reference` → remplacé par `reference` ;
   - si `url` contient `backoffice` : `GET url` côté serveur (erreur → texte `Une erreur s'est produite : <message>`) ;
   - `return redirect(url)`.
5. Sinon → vue `payment_status` avec `status`.

### 10.5 E-mail `TransactionStatusMail`

- **Sujet** : `Paiement à GENERAL INVASION SARL`.
- Vue `emails.transaction_status`, variables `transaction_status` (`"SUCCESSFUL"` ou `"FAILED"`) et `transaction`.
- Contenu :
  - Titre : « Paiement effectué avec succès » si `SUCCESSFUL`, sinon « Votre paiement a échoué ».
  - Phrase : « Votre paiement à GENERAL INVASION SARL de **{amount} Fcfa** a été effectué avec succès » / « … a échoué ».
  - **Détails** : `Référence : {initial_reference}` ; `Date : {created_at au format Y-m-d  h:i:s}` (deux espaces avant l'heure).
  - Pied : « GENERAL INVASION SARL — Notre boutique : YoupiLab Components — Godomey Togoudo, République du Bénin — +229 61041622 ».
- Anti-doublon (CORRECTION D10) : n'envoyer qu'**un** e-mail par couple (référence, statut final) avec `Cache::add("mail_sent:{$reference}:{$final}", 1, now()->addDay())`.

---

## 11. Intégrations fournisseurs

### 11.1 `FedaPayRepository`

**Méthodes publiques** (mêmes noms que l'original) : `config()`, `getTransactionType($key)`, `getTransactionStatus($key)`, `getPaymentServiceName()` (renvoie `"FEDAPAY"`), `get_customer_info($feda_id)`, `transaction_url($transaction)`, `store_transaction_and_customer($payment_info, $is_fedapay = true)`, `request_payment($payment_info, $origin, $response_type)`, `check_payment_status($reference, $origin, $response_type)`, `payment_status($reference, $origin)` (= JSON), `payment_status_direct($reference, $origin)` (= tableau), `account_balance($origin)`.

#### 11.1.1 `config()` (CORRECTION D2/D3)

À appeler au début de **chaque** méthode qui contacte FedaPay :
```php
\FedaPay\FedaPay::setApiKey(config('fedapay.secret_key'));
\FedaPay\FedaPay::setEnvironment(config('fedapay.environment') ?: 'sandbox');
```

#### 11.1.2 `get_customer_info`, `transaction_url`, `store_transaction_and_customer`

- `get_customer_info($feda_customer_id)` : lit `fedapay_customers` où `feda_id = $feda_customer_id` ; renvoie `["number","country","firstname","lastname","email"]` ou `[]`.
- **Gestion client** (utilisée par `store_transaction_and_customer` et `request_payment`) : si `customer_info` contient `email`, `firstname`, `lastname` :
  1. `number` = `customer_info.number` (défaut `payment_info.phone_number`), `country` = `customer_info.country` (défaut `bj`) ;
  2. chercher le client local par e-mail ; absent → créer la ligne locale ;
  3. si `feda_id` est `null` → créer (ou retrouver par e-mail, CORRECTION D9) le client chez FedaPay avec `firstname, lastname, email, phone_number: {number, country}` et enregistrer `feda_id` ;
  4. si prénom, nom, e-mail, numéro ou pays diffèrent de la ligne locale → mettre à jour chez FedaPay **et** en local.
  Si FedaPay refuse la création du client, lever une exception de message `la création du client a échoué`.
- `store_transaction_and_customer($payment_info, $is_fedapay)` : exécute la gestion client ci-dessus (même si `is_fedapay` est faux, sans appel FedaPay dans ce cas) et, **si `is_fedapay` et un `mode` est fourni**, crée la transaction FedaPay :
  ```php
  Transaction::create([
      'description'  => $payment_info['reference'],
      'amount'       => intval($payment_info['amount']),
      'currency'     => $payment_info['currency'] ?? ['iso' => 'XOF'],
      'callback_url' => $payment_info['callback_url'] ?? null,
      'mode'         => $payment_info['mode'],
      'customer'     => ['id' => $customer_feda_id],
  ]);
  ```
  Si le `mode` contient `other`, `redirect_url = $feda_transaction->generateToken()->url`. Retour : `['feda_transaction' => <id FedaPay|null>, 'feda_customer' => <feda_id|null>, 'redirect_url' => <url|null>]` ; `null` si rien n'a été créé.
- `transaction_url($transaction)` : `config()` ; retrouver la transaction FedaPay par `feda_transaction_id` (`Transaction::retrieve`) ou, à défaut, la créer (`description = reference`, `amount = intval(amount)`, `currency = feda_currency_json décodé ou {"iso":"XOF"}`, `callback_url`, `customer`) ; renvoyer `generateToken()->url`.

#### 11.1.3 `request_payment($payment_info, $origin, $response_type)`

1. `config()` ; gestion client (11.1.2) ; `country` défaut `bj`.
2. Créer la transaction FedaPay (`description = reference`, `amount = intval`, `currency`, `callback_url`, `mode`, `customer.id`).
3. `$token = $feda_tx->generateToken()->token`.
4. **Paiement direct** : `$feda_tx->sendNowWithToken($mode, $token, ['phone_number' => ['number' => $number, 'country' => $country]])` (CORRECTION D4 : l'original envoyait `phonenumber` et `country` à plat, format que l'API ne reconnaît vraisemblablement pas).
5. Créer la ligne `transactions` :

| Colonne | Valeur |
|---|---|
| `reference` / `initial_reference` | `payment_info.reference` |
| `origin` | origine de la plateforme |
| `service` | `"FEDAPAY"` |
| `type` | `"REQUEST PAYMENT FROM USER"` |
| `status` | `"INITIALIZED"` |
| `amount` | `"" . amount` |
| `phone_number` | `payment_info.phone_number` |
| `feda_transaction_id` | id FedaPay |
| `feda_customer_id` | `feda_id` du client |
| `feda_payment_mode` | `mode` |
| `callback_url`, `customer_email`, `comment` | si présents dans `payment_info` |
| `request` | JSON : `mode`, `token`, numéro, pays, `method:"Transaction::sendNowWithToken"`, détails transaction |
| `response` | `json_encode` du résultat de `sendNowWithToken` |

6. Retour : `json` → **200** `{"message":"Transaction initialisée","reference":…,"request":…,"response":…,"code":0}` ; `array` → `[]`. Exception : `json` → 500 `{"message":…}` ; `array` → `{"error":…}`.

#### 11.1.4 `check_payment_status($reference, $origin, $response_type)`

1. Ligne la plus récente de `initial_reference = reference`.
2. Si elle existe **et** `feda_transaction_id != null` : `Transaction::retrieve(feda_transaction_id)` ; convertir `status` :

| Statut FedaPay | Statut renvoyé |
|---|---|
| `pending` | `PENDING` |
| `approved`, `refunded`, `transferred` | `SUCCESSFUL` |
| `declined`, `canceled` | `FAILED` |
| autre | `null` |

3. Si statut non nul : créer une **ligne de journal** (`reference` = nouvel UUID, `origin`, `service = "FEDAPAY"`, `phone_number = ligne.phone_number`, `type = "CHECK PAYMENT STATUS"`, `status = "SUCCESS"`, `request` = JSON `{id, method:"Transaction::retrieve"}`, `response` = JSON de la transaction FedaPay) puis renvoyer `{"message":"Transaction trouvée","status":…}` (200) en mode `json` ou `{"status":…}` en mode `array`.
4. Statut nul → `json` : 500 `{"message":"Status inconnu","status":null}` ; `array` : `{"error":"Status inconnu","status":null}`.
5. Transaction absente ou sans `feda_transaction_id` → `json` : 500 `{"message":"Transaction inexistante"}` ; `array` : `{"error":"Transaction inexistante"}`.
6. Exception → `json` : 500 `{"message":…}` ; `array` : `{"error":…}`.

**Ajout autorisé (section 12.4)** : à chaque statut résolu, mettre à jour la colonne `status` de la **ligne de paiement** (voir 12.4).

#### 11.1.5 `account_balance($origin)`

Voir 7.2 (FEDAPAY).

---

### 11.2 `MTNMoMoRepository` (MTN MoMo Collection, Bénin)

Paramètres (tous depuis `config/mtn.php` ← `.env`) : `base_url`, `target_environment = mtnbenin`, `api_user`, `api_key`, `subscription_key_primary`, `subscription_key_secondary`, `callback_url`.

Méthodes publiques : `getTransactionType`, `getTransactionStatus`, `getPaymentServiceName()` (renvoie `"MTN MOMO PAY"`), `getPaymentReference()`, `request_payment`, `check_payment_status`, `payment_status`, `payment_status_direct`, `account_balance`.

#### 11.2.1 `getPaymentReference()` (CORRECTION D17)
Génère un UUID v4 (`Ramsey\Uuid`) jusqu'à ce que `Transaction::where('reference', $uuid)->exists()` soit faux.

#### 11.2.2 Appels bruts vers MTN

- **Jeton** : `POST {base_url}/token/` avec `Authorization: Basic base64(api_user:api_key)` et `Ocp-Apim-Subscription-Key`. Réponse : `{"access_token":"…","token_type":"access_token","expires_in":3600}`. Mettre `access_token` en cache ~55 min.
- **Demande de paiement** : `POST {base_url}/v1_0/requesttopay` avec `Authorization: Bearer <token>`, `X-Reference-Id: <uuid>`, `X-Target-Environment: mtnbenin`, `X-Callback-Url: <MTN_CALLBACK_URL>`, `Ocp-Apim-Subscription-Key`, `Content-Type: application/json`. Corps :
```json
{
  "amount": "<montant>",
  "currency": "XOF",
  "externalId": "<uuid>",
  "payer": { "partyIdType": "MSISDN", "partyId": "<numéro sans + ni espaces>" },
  "payerMessage": "Transaction éffectuée",
  "payeeNote": "Auth"
}
```
Résultat interne : `{code: <HTTP>, response: <corps brut ou erreur cURL>, request: <corps envoyé en chaîne>}` + `reference` ajouté ensuite.
- **Statut** : `GET {base_url}/v1_0/requesttopay/{uuid}` avec `Authorization`, `X-Target-Environment`, `Ocp-Apim-Subscription-Key`. Résultat : `{request: "{}", response: <brut>, status: <data.status>}` (utiliser `$data['status'] ?? null`).
- **Solde** : `GET {base_url}/v1_0/account/balance` (voir 7.2). Résultat : `{request: "{}", response: <brut>, balance: "<availableBalance> <currency>"}`.

**Clés d'abonnement (CORRECTION D5)** : utiliser la clé **primaire** ; en cas de `401`, **réessayer une fois** avec la secondaire. (L'original tirait au hasard entre les deux, ce qui produit des échecs aléatoires si l'une est invalide.)

#### 11.2.3 `request_payment($payment_info, $origin, $response_type)`

1. Lire `phone_number`, `amount`, `reference` ; jeton ; `requesttopay` ; ajouter `reference` au résultat.
2. Si `code == 202` : créer la ligne `transactions` = le résultat (`request`, `response`) + `origin`, `initial_reference = reference`, `amount` (chaîne), `phone_number` (chaîne), `service = "MTN MOMO PAY"`, `type = "REQUEST PAYMENT FROM USER"`, `status = "INITIALIZED"`, et `callback_url`, `comment`, `customer_email` si fournis ; `reference` = la référence ; réponses selon la section 7.4 (`json`) ou `[]` (`array`).
3. Si `code != 202` : `json` → 500 `{"message":"Transaction non initialisée ","result":<résultat>}` ; `array` → retourne le résultat.
4. Exception : `json` → 500 `{"message":…}` ; `array` → `{"error":…}`.

#### 11.2.4 `check_payment_status($reference, $origin, $response_type)`

1. Ligne la plus récente de `initial_reference = reference` ; absente → `json` : 500 `{"message":"Transaction inexistante"}` / `array` : `{"error":"Transaction inexistante"}`.
2. Si `request` est `null`, `""` ou `"{}"` → `json` : 500 `{"message":"Transaction non initialisée"}` / `array` : `{"error":"Transaction non initialisée"}`.
3. Sinon appeler MTN avec la `reference` **de la ligne** (l'UUID envoyé à MTN) ; si `status` non nul : créer une ligne de journal (`reference` = nouvel UUID, `origin`, `service = "MTN MOMO PAY"`, `phone_number`, `type = "CHECK PAYMENT STATUS"`, `status = "SUCCESS"`, `request`, `response`) et répondre `{"message":"Transaction trouvée","status":"<status MTN>"}` (200) / `{"status":…}`.
4. Statut nul → `json` : 500 `{"message":"Status inconnu","status":null}` / `array` : `{"error":"Status inconnu","status":<résultat>}`.
5. Exception → comme ailleurs.

#### 11.2.5 `account_balance($origin)`
Voir 7.2.

---

## 12. Interface d'administration (NOUVEAU — absente de l'original)

### 12.1 Principe

- Authentification Laravel classique par session sur la table `users` (e-mail + mot de passe `bcrypt`). Pas de rôle : **tout utilisateur est administrateur**.
- Création d'un administrateur par commande : `php artisan pay:make-admin {name} {email}` (mot de passe demandé de façon interactive).
- Toutes les routes `/admin/*` sont protégées par le middleware `auth`. Interface en français, Blade + Bootstrap 5.
- **Aucune modification de schéma.** La notion de « transactions d'une plateforme » = lignes de `transactions` où `transactions.origin = plateforms.origin`.

### 12.2 Routes

| Méthode | URL | Écran |
|---|---|---|
| GET/POST | `/admin/login` | Connexion |
| POST | `/admin/logout` | Déconnexion |
| GET | `/admin` | **Tableau de bord** : une carte par plateforme |
| GET | `/admin/plateforms/{plateform}` | **Fiche plateforme** : infos + statistiques + 10 dernières transactions |
| POST | `/admin/plateforms/{plateform}/token` | Régénérer le jeton (même logique que 7.1) |
| GET | `/admin/plateforms/{plateform}/transactions` | **Liste des transactions de la plateforme** (filtres, pagination) |
| GET | `/admin/plateforms/{plateform}/transactions/export` | Export CSV des résultats filtrés |
| GET | `/admin/transactions` | Liste globale (filtre « plateforme » en plus) |
| GET | `/admin/transactions/{reference}` | **Détail** d'une transaction logique |
| POST | `/admin/transactions/{reference}/refresh` | Interroger le fournisseur et mettre à jour le statut |

### 12.3 Contenu des écrans

**Tableau de bord** — pour chaque plateforme : nom, `origin`, date `token_created_at` (ou « Jamais »), nombre de paiements, nombre **réussis / en attente / échoués**, **somme des montants réussis** (en Fcfa), date du dernier paiement. Filtre de période (aujourd'hui, 7 j, 30 j, personnalisé).

**Liste des transactions d'une plateforme**
- **Ne lister par défaut que les lignes de paiement** : `type IN ("REQUEST PAYMENT FROM USER", "CREATE PAYMENT URL")`, **dédoublonnées par `initial_reference`** (une ligne affichée par transaction logique : la plus récente). Une case « Afficher le journal technique » ajoute les lignes `CHECK PAYMENT STATUS` et `CHECK ACCOUNT BALANCE`.
- Colonnes : date, `initial_reference`, service, mode (`feda_payment_mode`), montant, téléphone, e-mail client, **statut** (badge), nombre de tentatives, bouton « Détail ».
- Filtres : période, statut, service, mode, recherche texte (référence, téléphone, e-mail, montant), tri par date/montant.
- Pagination 25 par page, requêtes **indexées côté application** (pas de `LIKE '%…%'` sur `request`/`response`).

**Détail d'une transaction** (`/admin/transactions/{initial_reference}`)
- En-tête : référence, plateforme, service, mode, montant, téléphone, e-mail, `callback_url`, lien de paiement `{APP_URL}/entry_point/{reference}` (bouton copier).
- **Chronologie** : toutes les lignes ayant cette `initial_reference` (date, `type`, `status`, `reference`), classées par date.
- Pour chaque ligne : `request` et `response` affichés en JSON indenté repliable (tronqués si > 20 000 caractères).
- Bouton **« Vérifier le statut »** : appelle le fournisseur (via `payment_status_direct`) et affiche le résultat (`PENDING`/`SUCCESSFUL`/`FAILED`).

**Statistiques de la fiche plateforme** : graphique par jour (nombre de paiements et montant réussi sur 30 jours), répartition par service et par mode.

### 12.4 Statut affiché et mise à jour (ajout sans changement de schéma)

L'original **n'actualise jamais** la colonne `status` des lignes de paiement (elles restent `INITIALIZED`/`PENDING`). Pour que l'interface soit utile :
- À chaque résolution de statut (API `payment_status`, `payment_status_json`, retour FedaPay, bouton « Vérifier le statut »), mettre à jour la colonne `status` de la **ligne de paiement concernée** : `PENDING` → `PENDING` ; `SUCCESSFUL` → `SUCCESS` ; `FAILED` → `FAILED` (valeurs de `TRANSACTION_STATUS`).
- Cette mise à jour **ne change aucune réponse d'API** (les statuts renvoyés aux clients restent `PENDING` / `SUCCESSFUL` / `FAILED`).
- Badge : vert `SUCCESS`, orange `INITIALIZED`/`PENDING`, rouge `FAILED`/`REJECTED`.
- Une commande planifiée `php artisan pay:refresh-pending` (toutes les 10 minutes, `Schedule`) interroge les paiements encore `INITIALIZED`/`PENDING` créés il y a moins de 24 h.

---

## 13. Écarts volontaires par rapport à l'original (corrections)

| # | Défaut de l'original | Correction à appliquer |
|---|---|---|
| **D1** | **Faille d'authentification** : sans en-tête `Authorization`, `Plateform::where('api_token', null)` devient `api_token IS NULL` et authentifie la requête comme n'importe quelle plateforme sans jeton (ex. celle créée par `GET /`). | Refuser tout jeton absent ou vide (section 6.2). |
| **D2** | Clé secrète FedaPay codée en dur dans plusieurs fichiers ; clés MTN dans le code. | Tout en `.env` / `config`. |
| **D3** | `FedaPayRepository::config()` force `live` et ignore `.env`. | Clé et environnement lus dans `config/fedapay.php`. |
| **D4** | `sendNowWithToken` reçoit `phonenumber`/`country` à plat. | Envoyer `phone_number: {number, country}`. À valider en sandbox. |
| **D5** | Clé d'abonnement MTN tirée au hasard (`rand(0,1)`). | Primaire + repli sur la secondaire en cas de `401`. |
| **D6** | La vue `welcome` plante (`$callback_url` indéfini) quand la transaction n'existe pas. | `{{ $callback_url ?? url('/') }}`. |
| **D7** | Plantages sur objet `null` (`payment_status` avec référence inconnue ; retour FedaPay avec `id` inconnu). | Vérifier `null` et renvoyer les messages indiqués en 7.3 et 9.1. |
| **D8** | `payment_status_json` : `final_status` devient toujours `FAILED` (deux `if` identiques). | Succès si `approved/refunded/transferred/SUCCESSFUL`, échec sinon. |
| **D9** | `create_customer` charge **tous** les clients FedaPay à chaque paiement. | Recherche locale par e-mail ; si création refusée pour doublon, recherche paginée ciblée. |
| **D10** | E-mails de résultat potentiellement en double (sondage toutes les 2 s). | Anti-doublon par cache (10.5). |
| **D11** | Routes `store_transaction_only_whmcs` sans méthode. | Implémentée (7.6). |
| **D12** | `APP_DEBUG=true` / `APP_ENV=local` en production. | `APP_DEBUG=false`, `APP_ENV=production`. |
| **D13** | Le champ `comment` du formulaire est validé puis perdu. | Stocké dans `transactions.comment`. |
| **D14** | `CURLOPT_SSL_VERIFYPEER=false` vers MTN. | Vérification SSL activée. |
| **D15** | Tri `orderBy('created_at')` ambigu (secondes identiques). | `orderBy('created_at','desc')->orderBy('id','desc')`. |
| **D16** | Route `GET /test` (clé live en dur). | Supprimée. |
| **D17** | `getPaymentReference` charge toute la table. | `exists()`. |

---

## 14. Tests d'acceptation et exemples

### 14.1 Exemples `curl`

```bash
# 1. Jeton
curl -s -X POST $BASE/api/create_acess_token -H "X-GI-Pateform-Origin: youpilab.com/components"
# → {"message":"Success","token":"..."}

# 2. Sans jeton → 403
curl -s -X POST $BASE/api/payment_status -d '{"reference":"X"}' -H "Content-Type: application/json"
# → {"message":"Unauthenticated"}

# 3. Créer un lien de paiement
curl -s -X POST $BASE/api/store_transaction_only \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"payment_info":{"reference":"CMD-1","amount":1000,"phone_number":"0197000000","mode":"mtn_open",
       "callback_url":"https://client.com/retour?status=:status",
       "customer_info":{"email":"a@b.com","firstname":"A","lastname":"B","country":"bj"}}}'

# 4. Service inconnu
curl -s -X POST $BASE/api/account_balance -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" -d '{"payment_service":"PAYPAL"}'
# → {"message":"Payment Service PAYPAL not found ","allowed_are":{"mtn_momo_pay":"MTN MOMO PAY","feda_pay":"FEDAPAY"}}

# 5. Montant trop faible
curl -s -X POST $BASE/api/request_payment -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" -d '{"payment_service":"FEDAPAY","payment_info":{"amount":50}}'
# → {"message":"Veuillez choisir un montant superieur a 100"}
```

### 14.2 Checklist (chaque ligne = un test automatisé)

- [ ] Schéma : `php artisan migrate:fresh` reproduit exactement les tables de la section 4 (comparer `SHOW CREATE TABLE`).
- [ ] `create_acess_token` : 200 / 403 / réponse 200 sur exception ; le second appel invalide le premier jeton.
- [ ] Middleware : jeton absent, vide, inconnu → 403 `Unauthenticated`.
- [ ] `account_balance` : MTN (ligne de journal créée), FEDAPAY (pas de ligne), service inconnu.
- [ ] `payment_status` : MTN et FedaPay, toutes les erreurs du tableau 7.3.
- [ ] `request_payment` : MTN 202 / non-202 ; FEDAPAY < 100 ; FEDAPAY succès.
- [ ] `store_transaction_only` : création, **idempotence** (même `reference` → même transaction), `redirect_url` `other` vs `entry_point`, `callback_url` par défaut `TRANSACTION STATUS :status`.
- [ ] `init_payment` : 403, 500 `Paiement non initialisée`, 200 `Payment initialisé `.
- [ ] `make_payment` : 1re à 3e tentative, au-delà de 3 redirection/statut ; ligne rattachée à `initial_reference` ; mode `mtn_open` → MTN même pour un service FEDAPAY.
- [ ] `entry_point` : `>= 3` lignes → « Le lien de la transaction a expiré ».
- [ ] `payment_status_json` : construction de `url` (`:status`, `?status=`, `&status=`, `backoffice`, callback non HTTP) ; un seul e-mail.
- [ ] `quit` : remplacement `:status` / `:reference`.
- [ ] `default_callback` : sans session → `Not autorized`.
- [ ] Normalisation du téléphone (les 4 exemples de 10.1).
- [ ] Administration : isolation par plateforme (aucune ligne d'une autre `origin` visible), filtres, export CSV, détail avec chronologie.

---

## 15. Plan de livraison (à suivre dans l'ordre, une étape à la fois)

1. **Squelette** : projet Laravel, `.env.example`, `config/{constants,fedapay,mtn}.php`.
2. **Migrations + modèles** conformes à la section 4 ; test de comparaison du schéma.
3. **Authentification des plateformes** : `AccessTokenController`, middleware, tests.
4. **Repositories** `MTNMoMoRepository` puis `FedaPayRepository` (avec doubles de test), tests unitaires.
5. **API** : `account_balance`, `payment_status`, `request_payment`, `store_transaction_only`, `store_transaction_only_whmcs`, `init_payment` ; tests de contrat sur les JSON exacts.
6. **Pages publiques** : `start_pay_to`, `start_payment_init`, `entry_point`, `make_payment`, `start_payment`, `payment_status_json`, `quit`, `default_callback` et les 4 vues ; e-mail.
7. **Administration** : authentification, tableau de bord, liste par plateforme, détail, rafraîchissement, export CSV, commandes artisan.
8. **Durcissement** : relire la section 13, lancer la checklist 14.2, passer en `APP_DEBUG=false`.

**Format de sortie attendu à chaque étape** : liste des fichiers créés ou modifiés, code complet de chaque fichier (pas d'extraits), commandes à exécuter, puis résultat des tests correspondants.
