# habibou84/socle

Briques techniques communes à **Jibiat** (`habibou84/deliverynew`) et **Jibiat Marchand** (`habibou84/ecommerce`),
sans logique métier (voir `docs/PLAN.md` §4.5) :

| Classe | Rôle |
|---|---|
| `Money` | Affichage des montants (`12 500 F`) |
| `PhoneNumber` | Normalisation E.164, affichage, mobiles ivoiriens |
| `Rules\PhoneNumber` | Règle de validation Laravel |
| `Sms\SmsGateway`, `Sms\LogSmsGateway`, `Sms\TwilioSmsGateway` | Envoi de SMS (pilote `log` en développement) |
| `Webhooks\WebhookSignature` | Signature et vérification HMAC des webhooks (`X-Webhook-Signature`) |
| `Places\Places` | Liste commune des lieux (villes, communes, quartiers), codes fixes, recherche dans un texte |
| `Contract\Contract` | Contrat de l'API publique de Jibiat et de ses webhooks (schémas, exemples, statuts, événements) |

Installation (dépôt public, versions étiquetées `vX.Y.Z`) :

```json
"repositories": [{ "type": "vcs", "url": "https://github.com/habibou84/socle" }],
"require": { "habibou84/socle": "^1.0@dev" }
```

La branche `main` porte la version 1.7.x (alias Composer `1.7.x-dev`) ; le `composer.lock` de chaque application
fixe le commit exact. Toute modification passe par ce dépôt, puis `composer update habibou84/socle` dans chaque
application. Quand des étiquettes `vX.Y.Z` seront publiées, les applications pourront exiger `^1.0`. La signature des webhooks fait partie du contrat entre les deux applications : ne la changez qu'avec
une nouvelle version majeure.

Configuration (`config/services.php` de l'application) :

```php
'sms' => [
    'driver' => env('SMS_DRIVER', 'log'), // log | twilio | none
    'sender' => env('SMS_SENDER', 'Jibiat'),
    'twilio' => ['sid' => env('TWILIO_SID'), 'token' => env('TWILIO_TOKEN'), 'from' => env('TWILIO_FROM')],
],
```

## Contrat entre Jibiat et Jibiat Marchand

`contract/v1/` décrit ce que Jibiat Marchand lit de l'API publique de Jibiat (`/api/public/v1`) et de ses webhooks :

- `schemas/` : un schéma JSON par réponse ou webhook (`order`, `order-response`, `order-list`, `webhook`,
  `order-webhook`, `payout-webhook`, `payout`, `payout-list`, `me`, `zones`, `delivery-day`, `quote`,
  `webhook-created`, `error`, `directory`, `directory-quotes`, `connect-token`, `connect-direct-request`, `connect-direct`,
  `connect-decision`, `merchant-app`, `premium-card-request`, `premium-card`, `premium-card-list`, `return-handover`,
  `return-handover-list`, `return-handover-response`, `return-handover-webhook`, `payment-method`, `payment-method-list`,
  `payment-method-response`, `balance`, `balance-entries`, `order-edit-preview`, `returning-parcel-list`, `product`, `product-list`, `product-response`, `stock-movement-list`, `stock-webhook`, `report-summary`, `report-deliveries`, `pickup-location`, `label-batch`, `report-schedule`, `availability`, `availability-response`, `directory-availability`,
  `availability-webhook`). La course porte `ratings` depuis la 1.3, `label_url` depuis la 1.5, `cancellation` depuis la 1.9, `reschedule` depuis la 1.10, `return_cause` depuis la 1.11, `reassigned_to` et `reassigned_from` depuis la 1.15, `delivery.is_shipping` et `delivery.shipping` depuis la 1.17, `pending_change` depuis la 1.18. Seuls les champs réellement lus sont obligatoires ; les champs en plus sont permis.
- `examples/` : des réponses et webhooks réels, chacun avec son schéma (`"$schema": "order-response"`). Les dates
  relatives s'écrivent `{{today}}`, `{{today+1}}`, `{{now}}`.

```php
use Jibiat\Socle\Contract\Contract;

Contract::validate('order-response', $response->json()); // [] si conforme, sinon la liste des écarts
Contract::example('order-failed-needs-decision');      // réponse simulée, dates du jour
Contract::ORDER_STATUSES; Contract::WEBHOOK_EVENTS;
```

Les deux côtés le testent :

- **Jibiat** (fournisseur) appelle ses vraies routes et capture ses vrais webhooks, puis les valide contre les
  schémas ; ses énumérations `OrderStatus` et `WebhookEvent` doivent égaler `Contract::ORDER_STATUSES` et
  `Contract::WEBHOOK_EVENTS`.
- **Jibiat Marchand** (client) simule Jibiat avec les exemples et vérifie qu'il les comprend tous (chaque statut
  a son équivalent, dates, décision attendue, retour, encaissement, photos).

### Envois du marchand (1.23)
Les corps envoyés à l'API publique ont leurs schémas dans `contract/v1/requests/` (exemples dans
`contract/v1/request-examples/`). Ils sont stricts : un champ que l'API ne connaît pas est une erreur, au lieu d'être
ignoré en silence. `Contract::REQUESTS` relie chaque route d'écriture à son schéma.

```php
Contract::validateRequest('POST', '/orders', $corps);   // [] si conforme, sinon la liste des erreurs
```

- Jibiat : `PublicContractTest` compare chaque schéma aux règles de validation réelles de la route.
- Jibiat Marchand : `tests/TestCase.php` vérifie chaque envoi fait pendant les tests.
- Ajouter un champ à une route : le schéma ici d'abord, puis la règle dans Jibiat, puis l'envoi dans Jibiat Marchand.

### Lieux communs (1.7)

Les deux applications utilisent la même liste de lieux, `Jibiat\Socle\Places\Places` :

```php
use Jibiat\Socle\Places\Places;

Places::all();                     // [['code' => 'abidjan-cocody-angre', 'type' => 'neighborhood', 'name' => 'Angré', 'parent' => 'abidjan-cocody', 'aliases' => []], …]
Places::label('abidjan-cocody-angre');   // « Angré, Cocody »
Places::lineage('abidjan-cocody-angre'); // ['abidjan-cocody-angre', 'abidjan-cocody', 'abidjan']
Places::inText('yop siporex');      // le quartier Siporex de Yopougon (le plus précis d'abord)
Places::named('riv 3');             // Riviera 3, par son nom ou une variante exacte
```

Un code ne change jamais. Depuis la 1.13, la liste est le référentiel unique des deux applications : quartiers des
13 communes d'Abidjan et des grandes villes. Ni les e-commerçants ni les entreprises n'ajoutent de lieux : un quartier
manquant est signalé, puis ajouté ici pour tout le monde. `Places::checksum()` change quand la liste change ; chaque
application resynchronise alors ses lieux au déploiement. Chez Jibiat, chaque zone d'une entreprise porte le code de son lieu (`place` dans
`GET /zones`, `null` pour une zone propre à l'entreprise). Pour créer une course (`POST /orders`) ou demander un
devis (`POST /quotes`), Jibiat Marchand peut envoyer `delivery_place` et `pickup_place` (codes) à la place de
`delivery_zone_id` et `pickup_zone_id` : Jibiat prend la zone de ce lieu, sinon celle du lieu qui le contient
(quartier, puis commune). Un identifiant de zone envoyé passe avant le code.

### Annuaire et connexion en un clic (1.2)

**Annuaire** : `GET https://jibiat.com/api/public/directory` (sans clé), schéma `directory`. Seules les entreprises
qui l'ont choisi y figurent. `stats` porte sur les 90 derniers jours ; `success_rate` (0 à 1) et
`average_delivery_hours` valent `null` sous 20 courses. `accepts` : `signup` (le marchand ouvre son compte seul) ou
`request` (sa demande est validée par l'entreprise).

**Connexion en un clic** (autorisation de type OAuth 2 avec PKCE, sans secret) :

1. Jibiat Marchand ouvre `connect_url` avec `client_id=jibiat-marchand`, `redirect_uri` (adresse de retour, hôte
   déclaré chez Jibiat), `state`, `code_challenge` (SHA-256 en base64url du `code_verifier`),
   `code_challenge_method=S256`, et pour préremplir : `business_name`, `phone`, `city`.
2. Le marchand se connecte, ouvre son compte ou demande à devenir client, puis autorise l'accès.
3. Retour sur `redirect_uri` avec `code` et `state` (valable 10 minutes, une seule fois) ; sinon `error` :
   `access_denied` (refusé) ou `request_pending` (demande envoyée, l'entreprise doit la valider ; le marchand
   recommence ensuite).
4. `POST {url}/api/public/connect/token` avec `grant_type=authorization_code`, `client_id`, `code`,
   `code_verifier`, `redirect_uri` : réponse `connect-token` (clé `lv_…` avec ses portées, dont `webhooks:write`).
   Erreur : `400` avec `error` = `invalid_grant` ou `invalid_request`.

### Notation du livreur (1.3)

La course porte `ratings` (absent avec une version plus ancienne de Jibiat : rien à afficher) :

- `can_rate` : l'e-commerçant peut noter le livreur (course livrée, pas encore notée, 7 jours au plus).
- `merchant` : sa note (`score` de 1 à 5, `tags` parmi `Contract::MERCHANT_RATING_TAGS`, `comment`, `rated_at`), ou `null`.
- `recipient` : la note laissée par son client (`score`, `comment`, `rated_at`), ou `null`. Anonyme : ni nom ni numéro.

Noter : `POST /api/public/v1/orders/{tracking_code}/rating` (portée `orders:write`) avec `score` (1 à 5), `tags`
(facultatif) et `comment` (facultatif, 500 caractères) ; réponse `order-response`. `422` si la course n'est pas
livrée, déjà notée ou livrée depuis plus de 7 jours.

### Annulation : qui et pourquoi (1.9)

La course porte `cancellation` (`null` tant qu'elle n'est pas annulée ; absent avec une version plus ancienne de Jibiat) :

- `by` : `merchant` (l'e-commerçant) ou `company` (l'entreprise de livraison) ; `name` : la personne, `role` : son rôle
  dans l'entreprise (`null` côté e-commerçant).
- `reason` : code du motif, parmi `Contract::CANCEL_REASONS_MERCHANT` ou `Contract::CANCEL_REASONS_COMPANY` selon
  `by` (`null` pour une annulation ancienne sans motif) ; `reason_label` ; `note` : la précision écrite.
- `rejected` : `true` quand l'entreprise a refusé la course à la création (statut `rejected`) ; `cancelled_at`.

Annuler : `POST /api/public/v1/orders/{tracking_code}/cancel` (portée `orders:write`) avec `reason_code` parmi
`Contract::CANCEL_REASONS_MERCHANT` et `reason` (précision, obligatoire avec `other`). Un motif est obligatoire :
`reason_code`, ou à défaut `reason` seul (compté comme `other`). Exemple : `order-cancelled`.

### Colis pas ramassé à sa date : nouvelle date (1.10)

Quand un colis n'a pas été ramassé à son jour de livraison, l'entreprise demande à l'e-commerçant une nouvelle date
(message du soir ou demande du dispatch). Tant que la réponse est attendue, la course porte `reschedule` (`null`
sinon ; absent avec une version plus ancienne de Jibiat) et elle n'apparaît plus chez les livreurs :

- `status` : `pending` ; `missed_day` : le jour de livraison passé ; `requested_at` ; `max_date` : date la plus
  lointaine acceptée (aujourd'hui + `Contract::RESCHEDULE_MAX_DAYS` jours) ; `answer_url` : page de réponse sans
  connexion (lien personnel), ou `null`.

Répondre : `POST /api/public/v1/orders/{tracking_code}/reschedule` (portée `orders:write`) avec `date`
(`YYYY-MM-DD`, d'aujourd'hui à `max_date`) ; réponse `order-response`, `reschedule` repasse à `null` et la course
revient chez les livreurs à cette date. Annuler : `POST …/cancel` comme d'habitude. Le même report reste possible
sans demande en cours (colis pas encore ramassé). Un événement `order.updated` part à chaque changement.
Exemple : `order-reschedule-requested`.

### Pourquoi le colis repart : `return_cause` (1.11)

Quand `return_requested` vaut `true`, la course porte `return_cause` (`null` sans retour ; absent avec une version
plus ancienne de Jibiat) : `refused` (le client a refusé le colis), `max_attempts` (tentatives épuisées), `company`
(décision de l'entreprise) ou `merchant` (l'e-commerçant l'a demandé). Le retour n'est donc « demandé » par
l'e-commerçant que pour `merchant` : afficher la phrase de `Contract::RETURN_CAUSES`, pas « Retour demandé ».
Une valeur inconnue doit s'afficher comme un retour sans raison précise. Exemples : `order-refused`,
`order-return-requested`.

### Colis en retour réaffecté : `reassigned` (1.15)

Un colis en retour (refusé, tentatives épuisées…) peut partir directement chez un autre client du même e-commerçant
qui a commandé le même article, au lieu de revenir à la boutique. La course d'origine se termine avec le statut
`reassigned` et porte `reassigned_to` (code de suivi de la nouvelle course) ; pas de frais de retour. La nouvelle
course porte `reassigned_from` et commence à `picked_up` (ou `at_hub`), sans ramassage. Afficher « Réaffecté à
LV-… » ; un statut inconnu doit s'afficher sans rien casser. Exemple : `order-reassigned`.

### Parrainage des marchands par les entreprises (1.4)

Une entreprise invite ses marchands sur Jibiat Marchand (lien `…/creer-ma-boutique?partenaire={slug}`) ; elle reçoit
une part de l'abonnement de chaque marchand parrainé (taux et durée dans `commission`), payée par Jibiat Marchand.

Jibiat Marchand tient l'entreprise informée avec la clé de la connexion du marchand à cette entreprise :
`PUT /api/public/v1/merchant-app` (toute portée), corps = l'objet `data` du schéma `merchant-app` sans `reported_at` ;
réponse `merchant-app` (ce que Jibiat a enregistré, avec `reported_at`). Envoyé seulement pour une boutique parrainée
par l'entreprise de la clé (`referred` vaut alors `true`), à chaque paiement d'abonnement et une fois par jour.

- `plan.status` : parmi `Contract::MERCHANT_APP_PLAN_STATUSES` (`none` : pas d'abonnement).
- `commission` : `rate` (0 à 1), `months` (durée à compter du premier paiement), `ends_at` (`null` avant le premier
  paiement), montants entiers en `currency` : `earned_total` (gagné depuis le début), `earned_month` (mois en cours),
  `paid_total` (déjà versé à l'entreprise).

### Étiquette de la course (1.5)

La course porte `label_url` (absent avec une version plus ancienne de Jibiat : pas de bouton) : l'étiquette
10 × 15 cm à imprimer (QR code de suivi, expéditeur, destinataire, montant à encaisser selon les réglages de
l'entreprise), ouverte sans connexion. Le lien est signé et valable 7 jours : prenez celui de la dernière lecture de
la course ou du dernier webhook, ne le gardez pas plus longtemps. L'impression est notée chez l'entreprise.

### Cartes Membre Premium Jibiat Marchand (1.6)

Une entreprise de Jibiat offre à ses meilleurs marchands la carte « Membre Premium Jibiat Marchand » : à la main,
ou toute seule quand le marchand remplit les conditions de l'entreprise (carte automatique). C'est **Jibiat** qui
appelle **Jibiat Marchand**, de serveur à serveur, avec un secret partagé (variable d'environnement des deux côtés,
jamais dans le code) :

- `X-Jibiat-Timestamp` (secondes) et `X-Jibiat-Signature` = `WebhookSignature::sign(secret, timestamp, contenu)`,
  refusé au-delà de 5 minutes. Le contenu signé est le corps brut pour `POST`, le chemin avec sa requête pour `GET`
  et `DELETE` (ex. `/api/partners/v1/premium-cards?company=livraison-express-ci`). `401` si la signature est fausse.
- `POST {Jibiat Marchand}/api/partners/v1/premium-cards`, corps `premium-card-request` : `201` et `premium-card`
  (carte créée), ou `200` et la carte déjà offerte à ce marchand (`company.slug` + `merchant.reference`) si elle
  n'est pas annulée. `merchant.reference` est l'identifiant du marchand chez Jibiat.
- `GET …/premium-cards?company={slug}` : `premium-card-list`, les cartes de l'entreprise, les plus récentes d'abord.
- `DELETE …/premium-cards/{code}?company={slug}` : annule une carte de l'entreprise ; réponse `premium-card`.

La carte : `url` (page du QR code, où le marchand ouvre ou rattache sa boutique ; la boutique créée est parrainée par
l'entreprise, voir 1.4), `label` à afficher tel quel, offre `plan` pendant `free_months` mois à partir de
l'activation (`free_until`), puis `discount_rate` (0 à 1) de réduction sur l'abonnement tant que le marchand livre
avec l'entreprise. `state` parmi `Contract::PREMIUM_CARD_STATES`. Qui paie les cartes et combien chaque entreprise
peut en offrir se règle chez Jibiat ; l'offre (offre, mois, réduction) se règle chez Jibiat Marchand.

Depuis 1.8, la demande peut porter `offer` (`plan` parmi `Contract::PREMIUM_CARD_PLANS`, `free_months` de 0 à 36,
`discount_rate` de 0 à 0,9) : la formule choisie par l'entreprise, dans les limites fixées par la console Jibiat.
Jibiat Marchand l'applique à la carte ; sans `offer`, il applique sa formule par défaut. La carte rendue décrit
toujours la formule réellement appliquée.

### Connexion directe et devis de l'annuaire (1.12)

Jibiat Marchand ouvre le compte d'une boutique chez une entreprise **sans redirection, sans mot de passe et sans
code** : les deux serveurs se parlent directement. Le marchand touche « Travailler avec … » (écran des entreprises
ou choix du livreur d'une commande) et confirme qu'il partage les informations de sa boutique. La connexion en un
clic de la 1.2 reste valable (applications tierces, entreprises qui n'ont pas `direct`).

**Signature** : comme pour les cartes Premium (1.6), `X-Jibiat-Timestamp` et `X-Jibiat-Signature` =
`WebhookSignature::sign(secret, timestamp, contenu)`, refusé au-delà de 5 minutes, dans les deux sens. Le secret
est celui du client `jibiat-marchand` (variable d'environnement des deux côtés, jamais dans le code). Contenu signé :
le corps brut pour `POST`, le chemin avec sa requête pour `GET` et `DELETE`. `401` si la signature est fausse.

**Devis de l'annuaire** : `POST https://jibiat.com/api/public/directory/quotes` (sans clé ni signature) avec
`delivery_place` (code du lieu, obligatoire), `pickup_place`, `weight_kg`, `fragile` et `slugs` (facultatifs) ;
réponse `directory-quotes`, une ligne par entreprise de l'annuaire qui a `direct`. `total` est le prix de la grille
par défaut de l'entreprise, celle que reçoit un nouveau marchand : c'est le prix qui sera appliqué après la
connexion. `covered` à `false` : l'entreprise ne livre pas ce lieu (`total` à `null`, `message` dit pourquoi).

**Connexion directe** : `POST {url}/api/public/connect/direct`, corps `connect-direct-request`, réponse
`connect-direct` (`201` à la création, `200` si `request_id` est déjà connu : même demande, même réponse).

- `owner.phone_verified_at` est obligatoire : seul un téléphone vérifié par Jibiat Marchand est accepté.
- `consent_at` : moment où le marchand a accepté de partager les informations de sa boutique.
- `waiting_orders` : colis qui attendent déjà l'ouverture du compte (affiché à l'entreprise) ; avec au moins un colis,
  `decide_before` = maintenant + `Contract::CONNECT_DIRECT_WAIT_HOURS` heures.
- `activity` (facultatif, avec l'accord du marchand) : aperçu de son activité pour aider l'entreprise à décider.

`status` parmi `Contract::CONNECT_DIRECT_STATUSES` :

- `connected` : nouveau marchand et inscriptions ouvertes ; compte créé, `connection` porte la clé (`api_key`,
  `scopes`, `merchant`). La clé ne passe que de serveur à serveur.
- `pending` : inscriptions sur demande ; l'entreprise est prévenue et décide. `connection` à `null`.
- `confirmation` : le téléphone a déjà un compte chez l'entreprise. Il n'est **jamais** rattaché sans l'accord du
  marchand : Jibiat lui demande sur WhatsApp « Oui / Non ».
- `declined`, `cancelled`, `expired` : fin de la demande, `reason` dit pourquoi quand l'entreprise l'a écrit.

Suivre ou annuler : `GET {url}/api/public/connect/direct/{request_id}` et `DELETE …/{request_id}` (signés), réponse
`connect-direct`. Une demande annulée ou expirée ne peut plus être acceptée.

**Décision** : dès que la demande `pending` ou `confirmation` est tranchée ou expire, Jibiat appelle
`POST {Jibiat Marchand}/api/partners/v1/connections` (signé), corps `connect-decision` (`status` parmi
`Contract::CONNECT_DECISION_STATUSES`, `connection` avec la clé quand `connected`). Jibiat Marchand répond `200` ; sans
réponse, Jibiat réessaie, et Jibiat Marchand peut toujours relire l'état par `GET`. Une décision déjà reçue pour le
même `request_id` est ignorée.

Exemples : `directory-quotes`, `connect-direct-request`, `connect-direct-connected`, `connect-direct-pending`,
`connect-direct-confirmation`, `connect-decision-connected`, `connect-decision-declined`. L'annuaire porte `direct`.

### Arrivages de stock (1.27)
Le marchand annonce son dépôt à l'entrepôt de l'entreprise (`POST /stock/arrivals`, portée `stock:write`) : jour,
lignes (`product_id` d'un produit déjà déclaré par `POST /products`, quantité), note. Tant que l'arrivage n'est pas
reçu, il le modifie (`PATCH`) ou l'annule (`POST …/cancel`). L'entreprise compte chaque ligne à la réception : ses
quantités font foi et entrent dans son stock (mouvements `receipt`), l'écart est expliqué dans `difference_note`, et
le webhook `stock.arrival_received` porte l'arrivage compté. `is_late` : jour annoncé passé, pas encore reçu.
Lecture : `GET /stock/arrivals` (`stock-arrival-list`). Exemples `stock-arrival-announced`, `stock-arrival-list`,
`webhook-stock-arrival-received`.

### Disponibilité en direct des livreurs (1.26)
Pendant qu'il saisit une course, le marchand voit quelles entreprises ont des livreurs disponibles **maintenant** près
de son point de ramassage, et lesquelles ont un livreur sur le **chemin retour** qui passe par la destination.
L'objet `availability` ne donne que des compteurs et des noms de zones : jamais le nom, le téléphone ou la position
d'un livreur.

- `live` : l'entreprise partage sa disponibilité (module « Disponibilité en direct » des formules Pro de Jibiat). À
  `false`, rien d'autre n'est donné : ne rien afficher, surtout pas « indisponible ».
- `level` (`Contract::AVAILABILITY_LEVELS`, du meilleur au moins bon) : `available` (livreurs libres près du
  ramassage), `return_trip` (un livreur finit sa tournée dans la zone du ramassage et rentre en passant par la
  destination : livraison possible aujourd'hui), `soon` (une ou deux courses restantes), `busy`, `closed`. Un niveau
  inconnu est ignoré. `message` : la phrase à montrer.
- `couriers_free`, `couriers_soon`, `pickup_eta_minutes`, `cutoff_time`, `pickup_zone`.
- `return_trips` : `ends_in` (zone où il finit), `heads_to` (ses communes retour dans l'ordre), `in_progress` (déjà
  en phase retour, ou plus tard dans la journée), `covers_delivery` (la destination est sur son chemin ; `null` sans
  destination). Vide quand le chemin retour est coupé chez l'entreprise.
- `as_of` : moment du calcul. Une disponibilité vaut `Contract::AVAILABILITY_MAX_AGE_SECONDS` (60 s) au plus.

Où la lire :
- `POST /quotes` (clé du marchand) : `data.availability` pour le trajet du devis (`pickup_place`, `delivery_place`) ;
- `GET /api/public/v1/availability?pickup_place=…&delivery_place=…` (clé, portée `orders:read`), schéma
  `availability-response` ; sans `pickup_place`, son lieu de ramassage habituel ; sans `delivery_place`, pas de
  `covers_delivery` ;
- annuaire, sans clé : `availability` dans chaque devis de `directory-quotes`, et
  `GET https://jibiat.com/api/public/directory/availability?pickup_place=…&delivery_place=…`, schéma
  `directory-availability` : seules les entreprises qui partagent et ramassent à ce point de départ ;
- webhook `availability.changed` (`data.pickup_place`, `data.availability`) : envoyé au marchand quand le niveau de
  son lieu de ramassage habituel change (un livreur se libère, un livreur entre en phase retour, la journée ferme),
  au plus une fois par minute.

Exemples : `availability`, `availability-free`, `availability-not-shared`, `quote-with-availability`,
`directory-availability`, `webhook-availability-changed`.

### Invitation par une entreprise et conditions du parrainage (1.25)

Une entreprise invite ses e-commerçants avec son lien `{Jibiat Marchand}/creer-ma-boutique?partenaire={slug}`.

- **Fiche de l'entreprise** : `GET https://jibiat.com/api/public/directory/{slug}` (sans clé), réponse
  `directory-company`. Elle existe pour toute entreprise active, même absente de l'annuaire (`listed` à `false`) :
  l'invitation ne dépend pas de l'annuaire.
- **Connexion dès l'inscription** : la boutique créée, Jibiat Marchand envoie la connexion directe avec `invited` à
  `true`. Jibiat ouvre le compte tout de suite, quel que soit le réglage des inscriptions, et rattache sans
  confirmation un téléphone déjà client : réponse `connected` avec la clé. Seuls refus : le numéro d'un membre de
  l'équipe, un compte suspendu par l'entreprise.
- **Conditions du parrainage** : `GET {Jibiat Marchand}/api/partners/v1/referral-terms` (sans clé ni signature),
  réponse `referral-terms`. `enabled` à `false` : aucune part de l'abonnement n'est versée, Jibiat n'en parle plus
  à l'entreprise ; le mois d'essai en plus (`bonus_days`) reste.

Exemples : `connect-direct-request-invited`, `directory-company`, `referral-terms`, `referral-terms-off`.

### Tarifs selon le point de départ et demande de tarifs (1.24)

Le marchand choisit son **point de départ** (une de ses adresses de ramassage, rattachée à un lieu de la liste
commune) et voit les prix de l'entreprise depuis ce lieu, avant comme après la connexion :

- avant : `GET https://jibiat.com/api/public/directory/{slug}/tariffs?pickup_place=…` (sans clé), grille par défaut ;
- après : `GET /api/public/v1/tariffs?pickup_place=…` (clé du marchand), ses propres prix.

Réponse `tariffs` : `defined` à `false` quand l'entreprise n'a encore défini aucun tarif (Jibiat Marchand affiche
« Tarifs non définis » et propose de les demander) ; `pickup.covered` à `false` quand elle ne ramasse pas au point de
départ (`lines` vide, `pickup.message` dit pourquoi) ; sinon une ligne par destination, `price` à `null` pour un
trajet sans prix. Sans `pickup_place` sur l'annuaire : `pickup` à `null` et `lines` vide, seul `defined` compte.

**Demander les tarifs** : `POST {url}/api/public/connect/direct/tariff-requests` (signature de la connexion directe),
corps `tariff-request`. L'entreprise est prévenue (cloche et notification) ; une même boutique ne la relance pas plus
d'une fois par jour. Jibiat Marchand relit ensuite `tariffs` pour prévenir le marchand quand les prix sont définis.

**Point de départ d'une course** : `pickup_place` dans `POST /orders` (depuis 1.7) et `POST /quotes` (1.24). Une
entreprise qui ne ramasse pas là répond `422` sur `pickup_place` ; dans les devis de l'annuaire, `pickup_covered` est
à `false` et l'entreprise ne peut pas être choisie.

**Règle de version** (`Contract::VERSION`) :

- *Ajouter* un champ, un statut, un événement ou un exemple : version 1.x suivante. Jibiat Marchand doit d'abord
  savoir le recevoir (un statut inconnu ne doit rien casser), puis Jibiat l'envoie.
- *Retirer, renommer ou changer le type* d'un champ, retirer un statut ou un événement : nouvelle version majeure
  (`contract/v2`), annoncée et déployée des deux côtés ; Jibiat garde `v1` tant que Jibiat Marchand l'utilise.
- Après chaque changement : `composer update habibou84/socle` dans les deux applications, leurs tests du contrat
  doivent passer avant la mise en production.

### Remise des retours confirmée par le marchand (1.14)

Quand l'entreprise fait confirmer les retours (réglage de Jibiat), le livreur qui rapporte des colis crée une
remise : code `R-4821`, colis concernés (`orders` : `tracking_code`, `recipient_name`, `status`), livreur. Le
marchand la confirme en scannant le QR code du livreur (WhatsApp) ou dans Jibiat Marchand :

- `GET /api/public/v1/return-handovers` (portée `orders:read`) : remises encore confirmables (`return-handover-list`) ;
- `POST /api/public/v1/return-handovers/{reference}/confirm` (portée `orders:write`) : tout reçu, les colis passent
  `returned` (`return-handover-response`) ;
- `POST /api/public/v1/return-handovers/{reference}/dispute` : il en manque, les colis restent chez le livreur et
  l'agence tranche.

Chaque changement de la remise part en webhook `return_handover.updated` (`data.return_handover`). Les courses
changent aussi de statut par leurs propres webhooks : la remise en stock suit `returned` comme avant. États :
`Contract::RETURN_HANDOVER_STATUSES` (`expired` : QR code périmé, le livreur le renouvelle). Exemples :
`return-handover-list`, `return-handover-confirmed`, `webhook-return-handover`.

