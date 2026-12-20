# Journal des versions

## 1.27.0
- Arrivages : le marchand annonce un dépôt de stock à l'entrepôt de l'entreprise, l'entreprise le compte à la
  réception.
  - `POST /api/public/v1/stock/arrivals` (portée `stock:write`), corps `stock-arrival-create` : `hub_id` (facultatif,
    sinon l'entrepôt habituel), `expected_date`, `method` (`drop_off` : la boutique dépose ; seule valeur pour
    l'instant), `note`, `lines[]` (`product_id` d'un produit déclaré, `quantity`). Réponse `stock-arrival-response`.
  - `PATCH /stock/arrivals/{id}` (corps `stock-arrival-update`) et `POST /stock/arrivals/{id}/cancel` (sans corps) :
    seulement tant que l'arrivage n'est pas reçu (sinon `422`).
  - `GET /stock/arrivals` (portée `stock:read`), schéma `stock-arrival-list`.
  - Schéma `stock-arrival` : `reference`, `status` (`Contract::STOCK_ARRIVAL_STATUSES` : `announced`, `received`,
    `cancelled`), `is_late` (jour annoncé passé, pas encore reçu), `hub`, `expected_date`, `method`, `note`,
    `lines[]` (`product`, `announced`, `received` : compté par l'entreprise, `null` avant la réception),
    `announced_total`, `received_total`, `difference_note` (écart expliqué par l'entreprise), `received_at`,
    `cancelled_at`, `created_at`.
  - Webhook `stock.arrival_received` (schéma `stock-arrival-webhook`, `data.arrival`) : l'entreprise a compté
    l'arrivage ; ses quantités comptées font foi et sont entrées dans son stock. Ajouté à `Contract::WEBHOOK_EVENTS` et
    à `me.webhook_events`.
  Exemples `stock-arrival-announced`, `stock-arrival-list`, `webhook-stock-arrival-received`. Ajouts seulement : rien
  ne change pour la version 1.26. Jibiat Marchand doit être prêt (ignorer l'événement) avant que Jibiat l'envoie.

## 1.26.0
- Disponibilité en direct des livreurs d'une entreprise, pour un point de ramassage et une destination : objet
  `availability` (`live`, `level`, `message`, `pickup_zone`, `couriers_free`, `couriers_soon`, `pickup_eta_minutes`,
  `cutoff_time`, `return_trips`, `as_of`). Compteurs et zones seulement : aucun nom, téléphone ni position de livreur.
  - `Contract::AVAILABILITY_LEVELS` : `available`, `return_trip`, `soon`, `busy`, `closed` ;
    `Contract::AVAILABILITY_MAX_AGE_SECONDS` (60).
  - Chemin retour : `return_trips[]` (`ends_in`, `heads_to`, `in_progress`, `covers_delivery`) ; niveau
    `return_trip` quand un livreur en phase retour passe par la destination.
  - `live` à `false` pour une entreprise qui ne partage pas (module des formules Pro de Jibiat) : rien d'autre.
- Où : `data.availability` du devis (`POST /quotes`, facultatif) ; `GET /api/public/v1/availability?pickup_place=…&
  delivery_place=…` (schéma `availability-response`) ; `availability` de chaque devis de l'annuaire
  (`directory-quotes`, facultatif) ; `GET https://jibiat.com/api/public/directory/availability` (sans clé, schéma
  `directory-availability`).
- Webhook `availability.changed` (schéma `availability-webhook`) : le niveau du lieu de ramassage habituel du marchand
  a changé ; ajouté à `Contract::WEBHOOK_EVENTS` et à `me.webhook_events`.
  Ajouts seulement : rien ne change pour la version 1.25. Jibiat Marchand doit être prêt (ignorer l'événement et un
  niveau inconnu) avant que Jibiat envoie le webhook.

## 1.25.0
- Invitation d'un e-commerçant par une entreprise (lien `…/creer-ma-boutique?partenaire={slug}`) : l'entreprise est
  connectée dès l'inscription, sans validation ni confirmation.
  - `connect-direct-request` : `invited` (booléen, facultatif). À `true`, la boutique s'est inscrite avec le lien de
    cette entreprise : le compte est ouvert tout de suite même avec les inscriptions sur demande, et un téléphone déjà
    client est rattaché sans confirmation sur WhatsApp (réponse `connected` avec la clé). Restent refusés : le numéro
    d'un membre de l'équipe, et un compte que l'entreprise a suspendu. Exemple `connect-direct-request-invited`.
  - `GET https://jibiat.com/api/public/directory/{slug}` (sans clé), schéma `directory-company` : fiche courte de
    toute entreprise active, dans l'annuaire ou non (`slug`, `name`, `url`, `connect_url`, `logo_url`, `phone`,
    `direct`, `listed`). Le lien d'invitation ne dépend plus de l'annuaire. `404` pour une entreprise inconnue ou
    arrêtée.
- Conditions du parrainage, décidées dans la console de Jibiat Marchand et lues par Jibiat :
  `GET {Jibiat Marchand}/api/partners/v1/referral-terms` (sans clé ni signature), schéma `referral-terms` : `enabled`
  (une part de l'abonnement est-elle versée aux entreprises), `rate` (0 à 1, `0` quand `enabled` est faux), `months`,
  `bonus_days` (jours d'essai en plus pour l'e-commerçant invité). Exemples `referral-terms`, `referral-terms-off`.
  Quand la part est coupée, `merchant-app` porte `commission.rate` à `0` ; les parts déjà gagnées restent dues.
  Ajouts seulement : rien ne change pour la version 1.24.

## 1.24.0
- Tarifs d'une entreprise selon le point de départ, lisibles avant même la connexion :
  - `GET https://jibiat.com/api/public/directory/{slug}/tariffs?pickup_place=…` (sans clé) : grille par défaut de
    l'entreprise, celle d'un nouveau marchand ;
  - `GET /api/public/v1/tariffs?pickup_place=…` (clé du marchand) : ses prix à lui (grille négociée, réduction
    Premium). Sans `pickup_place`, son lieu de ramassage habituel ;
  - schéma `tariffs` : `defined` (l'entreprise a-t-elle défini des tarifs), `pickup` (`place`, `zone`, `covered` :
    ramasse-t-elle à ce point de départ, `message`), `lines` (`zone`, `place`, `price` ou `null` quand le prix de ce
    trajet n'est pas défini, `is_shipping`). Une commune dont tous les quartiers ont le même prix tient en une ligne.
    Exemples `tariffs`, `tariffs-undefined`, `tariffs-no-pickup`.
- Demande de tarifs d'une boutique à une entreprise qui n'en a pas défini :
  `POST {url}/api/public/connect/direct/tariff-requests`, signée comme la connexion directe ; corps `tariff-request`
  (`client_id`, `store`, `phone`, `pickup_place`, `message`), réponse `tariff-request-received`.
- Point de départ dans les devis :
  - `POST /quotes` accepte `pickup_place` et `delivery_place` (codes de la liste commune), comme `POST /orders` ;
    `422` sur `pickup_place` quand l'entreprise ne ramasse pas là ;
  - devis de l'annuaire (`directory-quotes`) : `pickup_covered` (`true`, `false`, ou `null` sans point de départ).
    Quand l'entreprise ne ramasse pas au point de départ : `covered` et `pickup_covered` à `false`, `total` à `null`,
    `message` dit pourquoi. Jusqu'ici le prix était alors calculé comme si le colis partait du lieu de livraison.
  Ajouts seulement : rien ne change pour la version 1.23.

## 1.23.0
- Envois du marchand décrits et vérifiés (jusqu'ici seules les réponses et les webhooks l'étaient) :
  - `contract/v1/requests/` : un schéma strict par route d'écriture de l'API publique (création et modification
    d'une course, annulation, décision, report, retour, note, notation, devis, webhook, moyens de paiement, produits,
    compte Jibiat Marchand, lieu de ramassage, rythme du point, étiquettes). Un champ inconnu est une erreur ;
  - `contract/v1/request-examples/` : un exemple de corps par schéma ;
  - `Contract::REQUESTS` (route → schéma, `null` sans corps), `Contract::validateRequest($méthode, $chemin, $corps)`,
    `Contract::requestRoute()`, `Contract::requestSchema()`, `Contract::requestExample()`.
- Jibiat vérifie que ces schémas décrivent exactement ce que son API valide ; Jibiat Marchand vérifie dans ses tests
  tout ce qu'il envoie. Aucun changement de l'API : les paramètres de lecture (`GET`) ne sont pas couverts.

## 1.22.0
- Réglages du marchand chez l'entreprise, depuis son application :
  - lieu de ramassage par défaut : `GET /api/public/v1/pickup-location` et `PUT /pickup-location` (portée
    `orders:write` ; `address`, `landmark`, et la position `lat`, `lng`, `accuracy`), schéma `pickup-location`. La
    zone de ramassage (dont dépendent les prix) ne change que vers `detected_zone`, la zone trouvée à la position
    envoyée, en renvoyant son identifiant dans `zone_id` ;
  - étiquettes de plusieurs courses : `POST /labels` (portée `orders:read` ; `tracking_codes`, 100 au plus), schéma
    `label-batch` : `url` d'une page à imprimer (lien signé, 7 jours au moins), `count`, et `missing` (codes
    inconnus ou sans étiquette : annulée, refusée, réaffectée) ;
  - rythme du point envoyé au marchand : `GET /report-schedule` et `PUT /report-schedule` (portée `orders:write` ;
    `reports.daily` et `reports.weekly` avec `active`, `send_time` « HH:MM », `weekday` 1 = lundi ; `phone`), schéma
    `report-schedule`.
  Exemples `pickup-location`, `label-batch`, `report-schedule`. Ajouts seulement : rien ne change pour la version 1.21.

## 1.21.0
- Statistiques de livraison du marchand chez l'entreprise :
  - `GET /api/public/v1/reports/summary` (existait sans schéma) : schéma `report-summary` (volumes par état, montants
    encaissés, frais, net, taux de livraison) ;
  - `GET /api/public/v1/reports/deliveries` (portée `orders:read` ; `from`, `to`, un an au plus, par défaut le mois
    en cours) : schéma `report-deliveries` : réussite au premier passage, livraison le jour même, délais médians en
    minutes, motifs d'échec, issues et communes de livraison. Un taux est `null` quand rien n'a été livré.
  Exemples `report-summary`, `report-deliveries`. Ajouts seulement : rien ne change pour la version 1.20.

## 1.20.0
- Stock du marchand à l'entrepôt de l'entreprise :
  - `GET /api/public/v1/products` (portée `stock:read`, existait sans schéma) : schémas `product` et `product-list`
    (`levels` par entrepôt, `hub_id` `null` = chez le marchand ; `on_hand`, `reserved`, `available`, `is_low`) ;
  - déclarer un produit à déposer : `POST /products` et `PATCH /products/{id}` (nouvelle portée `stock:write` ;
    `name`, `sku`, `price`, `weight_kg`, `low_stock_threshold`, `is_active`), schéma `product-response`. Le stock de
    l'entrepôt reste tenu par l'entreprise : elle enregistre les dépôts et les retraits ;
  - `GET /stock/movements` (portée `stock:read` ; filtres `product_id`, `hub_id`, `from`, `to`) : schéma
    `stock-movement-list`, `Contract::STOCK_MOVEMENT_TYPES` ;
  - webhook `stock.low` (existait sans schéma) : schéma `stock-webhook`.
  Exemples `product-list`, `product-created`, `stock-movement-list`, `webhook-stock-low`. Ajouts seulement : rien ne
  change pour la version 1.19.

## 1.19.0
- Colis en retour réutilisé pour une autre commande du même article (au lieu de revenir à la boutique) :
  - `GET /api/public/v1/returning-parcels` : colis en retour du marchand, pas encore rendus (schéma
    `returning-parcel-list`). Filtre facultatif par article : `items[][label]` et `description` ; sans filtre, tous ;
  - `POST /api/public/v1/orders` accepte `reuse_tracking_code` (code de suivi d'un colis en retour) : la nouvelle
    course part avec ce colis, sans ramassage (`status` `picked_up` ou `at_hub`, `reassigned_from`), et la course
    d'origine se termine `reassigned` (`reassigned_to`, webhook `order.status_changed`), sans frais de retour. Un
    colis qui n'est plus en retour est refusé (422) et rien n'est créé.
  Exemple `returning-parcel-list`. Ajouts seulement : rien ne change pour la version 1.18.

## 1.18.0
- Modification d'une course par l'e-commerçant :
  - aperçu avant d'enregistrer : `POST /api/public/v1/orders/{code}/edit-preview` (mêmes champs que `PATCH`), schéma
    `order-edit-preview` : `changes` (champ, libellé, avant, après), `fees` et `cod` (avant, après), `needs_approval`
    (la modification attendra la validation de l'entreprise) ;
  - modification en attente : champ facultatif `pending_change` sur la course (`changes`, `fees`, `cod`,
    `requested_at`), `null` quand rien n'attend : la réponse du `PATCH` le porte aussitôt. Acceptée, la demande
    arrive par `order.updated` comme une modification ; refusée, avec le champ `change_request` (comme avant).
  Exemples `order-edit-preview`, `order-change-pending`. Ajouts seulement : rien ne change pour la version 1.17.

## 1.17.0
- Expédition vers une autre ville par l'API publique : `POST /orders` et `PATCH /orders/{code}` acceptent
  `shipping_city` (ville de destination). Sans zone de livraison, la course prend la zone « Expédition » de
  l'entreprise (course jusqu'à la gare) ; un `delivery_place` situé dans une ville non desservie directement devient
  de lui-même une expédition vers cette ville. La course porte les champs facultatifs `delivery.is_shipping` et
  `delivery.shipping` (`city`, puis `carrier` et `reference` une fois le colis déposé à la gare ; les frais du
  transporteur restent dans `amounts.shipping_fee`). Exemple `order-shipped`. Ajouts seulement : rien ne change
  pour la version 1.16.

## 1.16.0
- Argent du marchand chez l'entreprise, pour Jibiat Marchand :
  - moyens de paiement (comment il veut être payé) : schémas `payment-method`, `payment-method-list`
    (`GET /api/public/v1/payment-methods`), `payment-method-response` (`POST /payment-methods`,
    `PATCH /payment-methods/{id}`, `POST /payment-methods/{id}/preferred` ; `DELETE /payment-methods/{id}` répond 204) ;
    `Contract::PAYMENT_METHOD_TYPES`, `Contract::PAYMENT_METHOD_STATUSES`, `Contract::PAYMENT_METHOD_MAX`. Ce que le
    marchand ajoute ou change reste `pending` jusqu'à la vérification de l'entreprise ;
  - solde tenu par l'entreprise : schéma `balance` (`GET /api/public/v1/balance` : `available` à reverser,
    `pending_cash` encore chez les livreurs, `unpaid_total` = les deux) et `balance-entries`
    (`GET /api/public/v1/balance/entries`, filtres `unpaid`, `from`, `to`, `per_page`) ; `Contract::BALANCE_ENTRY_TYPES`.
  - portée de clé `payouts:write` pour écrire les moyens de paiement ; la lecture reste sous `payouts:read`.
  Ajouts seulement : rien ne change pour la version 1.15.

## 1.15.0
- Colis en retour réaffecté à une autre course du même e-commerçant (même article) : nouveau statut final
  `reassigned` pour la course d'origine, champs facultatifs `reassigned_to` (code de la nouvelle course) et
  `reassigned_from` (sur la nouvelle course, qui commence à `picked_up` ou `at_hub`, sans ramassage). Exemple
  `order-reassigned`. Un statut inconnu ne doit rien casser chez l'e-commerçant. Ajouts seulement : rien ne change
  pour la version 1.14.

## 1.14.0
- Remise des retours confirmée par le marchand : quand le livreur rapporte des colis, Jibiat crée une remise
  (« R-4821 ») que le marchand confirme (QR code WhatsApp, ou Jibiat Marchand). Schémas `return-handover`,
  `return-handover-list` (`GET /api/public/v1/return-handovers` : remises encore confirmables),
  `return-handover-response` (`POST /api/public/v1/return-handovers/{reference}/confirm` : tout reçu ;
  `…/dispute` : il en manque), `return-handover-webhook` ; événement `return_handover.updated` ;
  `Contract::RETURN_HANDOVER_STATUSES`, `Contract::RETURN_HANDOVER_OPEN_STATUSES`. Les colis ne passent « returned »
  qu'une fois la remise confirmée (ou tranchée par l'agence) : la remise en stock suit le statut de la course comme
  avant. Ajouts seulement : rien ne change pour la version 1.12 (`Contract::VERSION` passe de 1.12 à 1.14, la 1.13
  ne touchant que les lieux).

## 1.13.0
- Référentiel des lieux complété, tenu par la plateforme : quartiers des 13 communes d'Abidjan (228 quartiers en
  tout), principaux quartiers des grandes villes (Bouaké, Yamoussoukro, San-Pédro, Daloa, Korhogo, Man, Gagnoa,
  Grand-Bassam), 37 villes. Les codes existants ne changent pas. `Places::checksum()` : empreinte de la liste, pour
  resynchroniser les applications quand elle change. `Places::directCities()` et `Places::isDirect()` : depuis Abidjan,
  seul Grand-Bassam est livré directement ; toutes les autres villes passent par l'expédition. Le contrat de l'API ne
  change pas (toujours 1.12).

## 1.12.0
- Connexion directe de Jibiat Marchand à une entreprise, de serveur à serveur, sans redirection ni mot de passe :
  schémas `connect-direct-request`, `connect-direct` (`POST`, `GET`, `DELETE {url}/api/public/connect/direct`) et
  `connect-decision` (`POST {Jibiat Marchand}/api/partners/v1/connections`), requêtes signées comme en 1.6,
  `Contract::CONNECT_DIRECT_STATUSES`, `Contract::CONNECT_DECISION_STATUSES`, `Contract::CONNECT_DIRECT_WAIT_HOURS`
  (24 h quand un colis attend). Un compte existant n'est jamais rattaché sans l'accord du marchand.
- Devis de l'annuaire pour un lieu, sans clé : schéma `directory-quotes` (`POST https://jibiat.com/api/public/directory/quotes`) ;
  champ facultatif `direct` dans l'annuaire. Ajouts seulement : rien ne change pour la version 1.11.

## 1.11.0
- Raison du retour : champ facultatif `return_cause` sur la course (`refused`, `max_attempts`, `company`, `merchant`
  ou `null`), `Contract::RETURN_CAUSES` (phrase à montrer à l'e-commerçant), exemple `order-refused`. Ajouts
  seulement : rien ne change pour la version 1.10.

## 1.10.0
- Colis pas ramassé à sa date : champ facultatif `reschedule` sur la course (`status` pending, `missed_day`,
  `requested_at`, `max_date`, `answer_url`), `Contract::RESCHEDULE_MAX_DAYS`, `POST …/reschedule` avec `date`,
  exemple `order-reschedule-requested`. Ajouts seulement : rien ne change pour la version 1.9.

## 1.9.0
- Annulation : champ facultatif `cancellation` sur la course (`by` merchant ou company, `name`, `role`, `reason`,
  `reason_label`, `note`, `rejected`, `cancelled_at`), `Contract::CANCEL_REASONS_MERCHANT`,
  `Contract::CANCEL_REASONS_COMPANY`, `reason_code` sur `POST …/cancel`, exemple `order-cancelled`. Ajouts seulement :
  rien ne change pour la version 1.8 (une annulation sans `reason_code` reste acceptée avec une précision `reason`).

## 1.8.0
- Cartes Membre Premium : champ facultatif `offer` (`plan`, `free_months`, `discount_rate`) dans
  `premium-card-request`, la formule choisie par l'entreprise ; `Contract::PREMIUM_CARD_PLANS`. Ajouts seulement :
  rien ne change pour la version 1.7.

## 1.7.0
- Liste commune des lieux : `Places\Places` (Abidjan, ses communes et leurs quartiers, principales villes), codes
  fixes (`abidjan-cocody-angre`), variantes d'écriture, `all()`, `find()`, `label()`, `lineage()`, `inText()`,
  `named()`, `normalize()`. Reprend la liste de Jibiat Marchand.
- Contrat : champ facultatif `place` (code du lieu, ou `null`) sur chaque zone de `GET /zones` ; à la création
  d'une course et pour un devis, `delivery_place` et `pickup_place` (codes) remplacent au besoin `delivery_zone_id`
  et `pickup_zone_id` (README). Ajouts seulement : rien ne change pour la version 1.6.

## 1.6.0
- Cartes Membre Premium Jibiat Marchand offertes par les entreprises de Jibiat : schémas et exemples
  `premium-card-request`, `premium-card`, `premium-card-list` (`POST`, `GET` et `DELETE /api/partners/v1/premium-cards`
  chez Jibiat Marchand, README), `Contract::PREMIUM_CARD_STATES`, `Contract::PREMIUM_CARD_REASONS`, en-têtes de
  signature `Contract::PARTNER_SIGNATURE_HEADER` et `Contract::PARTNER_TIMESTAMP_HEADER`. Ajouts seulement : rien
  ne change pour la version 1.5.

## 1.5.0
- Étiquette de la course : champ facultatif `label_url` (lien signé vers l'étiquette à imprimer, sans connexion,
  valable 7 jours, renouvelé à chaque lecture de la course ou webhook), dans les exemples de course et de webhook.
  Ajout seulement : rien ne change pour la version 1.4.

## 1.4.0
- Parrainage des marchands par les entreprises de livraison : schéma et exemple `merchant-app`
  (`PUT /api/public/v1/merchant-app`, README), `Contract::MERCHANT_APP_PLAN_STATUSES`. Ajouts seulement : rien ne
  change pour la version 1.3.

## 1.3.1
- `PhoneNumber::modernize()` et `PhoneNumber::sameNumber()` : un compte WhatsApp encore sous l'ancien numéro
  ivoirien à 8 chiffres (+225 47 12 34 56) est reconnu comme le numéro à 10 chiffres (+225 07 47 12 34 56).

## 1.3.0
- Notation du livreur : champ facultatif `ratings` sur la course (`can_rate`, note de l'e-commerçant, note du
  destinataire), `Contract::MERCHANT_RATING_TAGS`, action `POST /api/public/v1/orders/{tracking_code}/rating`
  (README), exemple `order-delivered-rated`. Ajouts seulement : rien ne change pour la version 1.2.

## 1.2.0
- Annuaire des entreprises de livraison (`directory`) et connexion en un clic (`connect-token`, flux PKCE décrit
  dans le README), avec leurs exemples. Ajouts seulement : rien ne change pour la version 1.1.

## 1.1.0
- `Contract\Contract` et `Contract\SchemaValidator` : contrat de l'API publique de Jibiat et de ses webhooks,
  `contract/v1` (14 schémas, 20 exemples), statuts et événements, règle de version (voir README).

## 1.0.0
- Première version, reprise de Delivery App et de Jibiat Marchand : `Money`, `PhoneNumber`, `Rules\PhoneNumber`,
  passerelles SMS (`log`, `twilio`), `Webhooks\WebhookSignature`.
- `Sms\SmsException::$retryable` : panne passagère (réseau, 5xx, 429), l'envoi peut être retenté.
