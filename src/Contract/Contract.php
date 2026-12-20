<?php

namespace Jibiat\Socle\Contract;

use InvalidArgumentException;

/**
 * Contrat de l'API publique de Jibiat (/api/public/v1) et de ses webhooks, tel que Jibiat Marchand l'utilise :
 * schémas des réponses (contract/v1/schemas), exemples réels (contract/v1/examples), statuts et événements.
 *
 * Jibiat vérifie que ses vraies réponses respectent les schémas ; Jibiat Marchand simule Jibiat avec les exemples.
 * Règle : on peut ajouter un champ, un statut ou un événement (version 1.x suivante) ; on ne retire ni ne renomme
 * rien sans une version majeure annoncée des deux côtés.
 */
final class Contract
{
    public const VERSION = '1.27';

    /** Statuts d'une course (champ « status ») */
    public const ORDER_STATUSES = [
        'pending', 'confirmed', 'rejected', 'pickup_assigned', 'pickup_in_progress', 'picked_up', 'at_hub',
        'delivery_assigned', 'out_for_delivery', 'delivered', 'delivery_failed', 'rescheduled',
        'return_assigned', 'returning', 'returned', 'cancelled', 'lost', 'reassigned',
    ];

    /** Événements envoyés par webhook (en-tête X-Webhook-Event, champ « event ») */
    public const WEBHOOK_EVENTS = ['order.created', 'order.status_changed', 'order.incident', 'order.updated', 'payout.paid', 'stock.low', 'return_handover.updated', 'availability.changed', 'stock.arrival_received'];

    /** Événements qui portent une course dans data.order */
    public const ORDER_EVENTS = ['order.created', 'order.status_changed', 'order.incident', 'order.updated'];

    /**
     * Remarques de l'e-commerçant quand il note le livreur (champ « ratings.merchant.tags », POST …/rating) :
     * les quatre premières sont des points forts, les autres des points à améliorer.
     */
    public const MERCHANT_RATING_TAGS = [
        'pickup_on_time' => 'Ramassage à l\'heure',
        'careful' => 'Colis bien traité',
        'good_with_customers' => 'Bon contact avec mes clients',
        'cash_returned' => 'Argent bien rendu',
        'pickup_late' => 'Ramassage en retard',
        'customer_mistreated' => 'Client mal traité',
        'unreachable' => 'Pas joignable',
    ];

    /**
     * Motifs d'annulation donnés par l'e-commerçant (champ « cancellation.reason » quand « by » = merchant,
     * et « reason_code » de POST …/cancel). « other » demande une précision écrite.
     */
    public const CANCEL_REASONS_MERCHANT = [
        'customer_cancelled' => 'Le client a annulé sa commande',
        'out_of_stock' => 'Produit en rupture',
        'order_mistake' => 'Erreur dans la course',
        'self_delivery' => 'Je livre moi-même',
        'other' => 'Autre',
    ];

    /** Motifs d'annulation ou de refus donnés par l'entreprise de livraison (« cancellation.reason » quand « by » = company) */
    public const CANCEL_REASONS_COMPANY = [
        'merchant_request' => 'Demande de l\'e-commerçant',
        'recipient_unreachable' => 'Client injoignable avant le ramassage',
        'out_of_area' => 'Adresse hors zone desservie',
        'duplicate' => 'Course en double',
        'other' => 'Autre',
    ];

    /**
     * Pourquoi le colis repart chez l'e-commerçant (champ « return_cause », depuis 1.11) : phrase à lui montrer.
     * Le retour n'est « demandé » par lui que pour merchant ; les autres sont décidés par le client ou l'entreprise.
     */
    public const RETURN_CAUSES = [
        'refused' => 'Refusé par le client : le colis vous sera retourné',
        'max_attempts' => 'Tentatives épuisées : le colis vous sera retourné',
        'company' => 'L\'entreprise de livraison vous retourne le colis',
        'merchant' => 'Vous avez demandé le retour',
    ];

    /**
     * Report d'un colis pas ramassé à sa date (champ « reschedule », depuis 1.10) : date la plus lointaine acceptée,
     * en jours après aujourd'hui, pour POST …/reschedule.
     */
    public const RESCHEDULE_MAX_DAYS = 14;

    /** Statuts de l'abonnement Jibiat Marchand d'un marchand parrainé (champ « plan.status » de merchant-app) */
    public const MERCHANT_APP_PLAN_STATUSES = ['trialing', 'active', 'past_due', 'cancelled', 'expired', 'none'];

    /**
     * États d'une carte Membre Premium Jibiat Marchand (champ « state » de premium-card) : pas encore activée,
     * mois offerts en cours, réduction en cours (le marchand livre toujours avec l'entreprise), réduction arrêtée
     * (il ne livre plus avec elle), annulée.
     */
    public const PREMIUM_CARD_STATES = ['available', 'free', 'discount', 'lapsed', 'revoked'];

    /** Origine d'une carte Premium (champ « reason » de premium-card-request) : offerte à la main ou gagnée */
    public const PREMIUM_CARD_REASONS = ['manual', 'automatic'];

    /** Formules Jibiat Marchand qu'une entreprise peut offrir avec une carte (champ « offer.plan », depuis 1.8) */
    public const PREMIUM_CARD_PLANS = ['starter', 'pro', 'business'];

    /**
     * En-têtes des appels de Jibiat à Jibiat Marchand pour les cartes Premium (secret partagé entre les deux
     * serveurs, signature WebhookSignature).
     */
    public const PARTNER_SIGNATURE_HEADER = 'X-Jibiat-Signature';

    public const PARTNER_TIMESTAMP_HEADER = 'X-Jibiat-Timestamp';

    /**
     * États d'une connexion directe (champ « status » de connect-direct, depuis 1.12) : compte ouvert et clé donnée,
     * demande à valider par l'entreprise, compte existant à confirmer par le marchand (WhatsApp), refusée, annulée
     * par Jibiat Marchand, expirée (pas de décision avant « decide_before »).
     */
    public const CONNECT_DIRECT_STATUSES = ['connected', 'pending', 'confirmation', 'declined', 'cancelled', 'expired'];

    /** Décisions envoyées par Jibiat à Jibiat Marchand (champ « status » de connect-decision, depuis 1.12) */
    public const CONNECT_DECISION_STATUSES = ['connected', 'declined', 'expired'];

    /**
     * Délai de décision de l'entreprise quand un colis attend l'ouverture du compte (« decide_before », depuis 1.12) :
     * passé ce délai, la demande expire et la commande revient « à assigner » chez Jibiat Marchand.
     */
    public const CONNECT_DIRECT_WAIT_HOURS = 24;

    /**
     * États d'une remise de retour (1.14) : pending (livreur chez le marchand, à confirmer), expired (QR code
     * périmé, le livreur peut le renouveler), confirmed (le marchand a tout reçu), unconfirmed (remise de secours
     * sans confirmation, l'agence vérifie), disputed (« Il en manque », l'agence tranche), resolved, cancelled.
     */
    public const RETURN_HANDOVER_STATUSES = ['pending', 'expired', 'confirmed', 'unconfirmed', 'disputed', 'resolved', 'cancelled'];

    /** Remises que le marchand peut encore confirmer ou contester */
    public const RETURN_HANDOVER_OPEN_STATUSES = ['pending', 'unconfirmed'];

    /**
     * Moyens par lesquels le marchand veut être payé (champ « type » de payment-method, depuis 1.16). Un numéro de
     * téléphone pour le mobile money, un RIB pour « bank » (avec « bank_name »).
     */
    public const PAYMENT_METHOD_TYPES = [
        'wave' => 'Wave',
        'orange_money' => 'Orange Money',
        'mtn_momo' => 'MTN MoMo',
        'moov_money' => 'Moov Money',
        'bank' => 'Virement bancaire',
    ];

    /**
     * État d'un moyen de paiement (1.16) : ce que le marchand ajoute ou change reste « pending » jusqu'à la
     * vérification de l'entreprise ; « rejected » porte « rejected_reason ».
     */
    public const PAYMENT_METHOD_STATUSES = ['pending', 'verified', 'rejected'];

    /** Moyens de paiement au plus par marchand (champ « meta.max » de payment-method-list) */
    public const PAYMENT_METHOD_MAX = 6;

    /**
     * Mouvements de stock (champ « type » de stock-movement-list, depuis 1.20). Un type inconnu ne doit rien casser :
     * « type_label » le nomme.
     */
    public const STOCK_MOVEMENT_TYPES = [
        'receipt' => 'Entrée',
        'withdrawal' => 'Retrait',
        'adjustment' => 'Inventaire',
        'reservation' => 'Réservé',
        'release' => 'Libéré',
        'shipment' => 'Livré',
    ];

    /**
     * États d'un arrivage (champ « status » de stock-arrival, depuis 1.27) : annoncé par le marchand, reçu et compté
     * par l'entreprise (« received » par ligne, écart dans « difference_note »), ou annulé par le marchand avant la
     * réception. Un état inconnu ne doit rien casser.
     */
    public const STOCK_ARRIVAL_STATUSES = [
        'announced' => 'Annoncé',
        'received' => 'Reçu',
        'cancelled' => 'Annulé',
    ];

    /** Comment le stock arrive à l'entrepôt (champ « method », depuis 1.27) : déposé par le marchand */
    public const STOCK_ARRIVAL_METHODS = [
        'drop_off' => 'Déposé par la boutique',
    ];

    /**
     * Mouvements du solde (champ « type » de balance-entries, depuis 1.16) : montant positif = dû au marchand,
     * négatif = retenu ou déjà reversé. Un type inconnu ne doit rien casser : « type_label » le nomme.
     */
    public const BALANCE_ENTRY_TYPES = [
        'cod_credit' => 'Encaissement',
        'delivery_fee' => 'Frais de livraison',
        'return_fee' => 'Frais de retour',
        'shipping_fee' => 'Frais d\'expédition',
        'other_fee' => 'Autres frais',
        'storage_fee' => 'Frais de stockage',
        'lost_compensation' => 'Indemnité colis perdu',
        'live_fee' => 'Outil live',
        'adjustment' => 'Ajustement',
        'payout' => 'Reversement',
    ];

    /**
     * Disponibilité en direct d'une entreprise (champ « level » de availability, depuis 1.26), du meilleur au moins
     * bon : livreurs libres près du point de ramassage, livreur sur le chemin retour qui passe par la destination,
     * livreurs bientôt libres, tous occupés, journée fermée ou personne en service. Libellés courts pour une pastille ;
     * la phrase à montrer est dans « message ». Un niveau inconnu ne doit rien casser : l'ignorer.
     */
    public const AVAILABILITY_LEVELS = [
        'available' => 'Livreurs disponibles',
        'return_trip' => 'Livreur sur le chemin retour',
        'soon' => 'Bientôt disponible',
        'busy' => 'Livreurs occupés',
        'closed' => 'Fermé',
    ];

    /** Une disponibilité vaut ce temps-là au plus (secondes) : au-delà, la redemander */
    public const AVAILABILITY_MAX_AGE_SECONDS = 60;

    /**
     * Envois du marchand à l'API publique (contrat 1.23) : schéma du corps de chaque route d'écriture, dans
     * « requests/ ». null : la route ne prend pas de corps. Ces schémas sont stricts : un champ inconnu est une erreur.
     */
    public const REQUESTS = [
        'POST /orders' => 'order-create',
        'PATCH /orders/{tracking_code}' => 'order-update',
        'POST /orders/{tracking_code}/edit-preview' => 'order-update',
        'POST /orders/{tracking_code}/cancel' => 'order-cancel',
        'POST /orders/{tracking_code}/decision' => 'order-decision',
        'POST /orders/{tracking_code}/reschedule' => 'order-reschedule',
        'POST /orders/{tracking_code}/return-request' => 'order-return-request',
        'POST /orders/{tracking_code}/notes' => 'order-note',
        'POST /orders/{tracking_code}/rating' => 'order-rating',
        'POST /quotes' => 'quote',
        'POST /webhooks' => 'webhook',
        'POST /payment-methods' => 'payment-method',
        'PATCH /payment-methods/{method}' => 'payment-method-update',
        'POST /payment-methods/{method}/preferred' => null,
        'POST /products' => 'product-create',
        'PATCH /products/{product}' => 'product-update',
        'POST /stock/arrivals' => 'stock-arrival-create',
        'PATCH /stock/arrivals/{arrival}' => 'stock-arrival-update',
        'POST /stock/arrivals/{arrival}/cancel' => null,
        'POST /return-handovers/{reference}/confirm' => null,
        'POST /return-handovers/{reference}/dispute' => null,
        'PUT /merchant-app' => 'merchant-app',
        'PUT /pickup-location' => 'pickup-location',
        'PUT /report-schedule' => 'report-schedule',
        'POST /labels' => 'labels',
    ];

    public static function path(string $relative = ''): string
    {
        return dirname(__DIR__, 2).'/contract/v1'.($relative !== '' ? '/'.ltrim($relative, '/') : '');
    }

    /**
     * @return list<string>
     */
    public static function schemas(): array
    {
        return self::names('schemas');
    }

    /**
     * @return list<string>
     */
    public static function examples(): array
    {
        return self::names('examples');
    }

    /**
     * @return array<string, mixed>
     */
    public static function schema(string $name): array
    {
        return self::read("schemas/{$name}.json");
    }

    /**
     * Exemple réel (réponse ou webhook) ; les dates relatives « {{today}} », « {{today+N}} » et « {{now}} » sont
     * remplacées par les dates du jour.
     *
     * @return array<string, mixed>
     */
    public static function example(string $name): array
    {
        return self::read("examples/{$name}.json", dates: true);
    }

    /**
     * Schéma d'un exemple (son champ « $schema » en tête du fichier)
     */
    public static function schemaOf(string $example): string
    {
        $raw = json_decode((string) file_get_contents(self::path("examples/{$example}.json")), true);

        return (string) ($raw['$schema'] ?? throw new InvalidArgumentException("Exemple {$example} sans \$schema"));
    }

    /**
     * @return list<string> erreurs, vide si les données respectent le schéma
     */
    public static function validate(string $schema, mixed $data): array
    {
        return (new SchemaValidator(fn (string $name) => self::schema($name)))->validate($data, self::schema($schema));
    }

    /**
     * @return list<string> noms des schémas d'envoi (« order-create »)
     */
    public static function requests(): array
    {
        return self::names('requests');
    }

    /**
     * @return array<string, mixed>
     */
    public static function requestSchema(string $name): array
    {
        return self::read("requests/{$name}.json");
    }

    /**
     * Exemple de corps envoyé par le marchand (mêmes dates relatives que les exemples de réponses)
     *
     * @return array<string, mixed>
     */
    public static function requestExample(string $name): array
    {
        return self::read("request-examples/{$name}.json", dates: true);
    }

    /**
     * Route du contrat (« POST /orders/{tracking_code}/cancel ») pour une méthode et un chemin réels. Le chemin peut
     * être une adresse complète : seule la partie après « /api/public/v1 » compte. null : route inconnue.
     */
    public static function requestRoute(string $method, string $path): ?string
    {
        $path = (string) parse_url($path, PHP_URL_PATH);
        if (($at = strpos($path, '/api/public/v1')) !== false) {
            $path = substr($path, $at + strlen('/api/public/v1'));
        }
        $actual = strtoupper($method).' /'.trim($path, '/');
        foreach (array_keys(self::REQUESTS) as $route) {
            if (preg_match('#^'.preg_replace('/\\\{\w+\\\}/', '[^/]+', preg_quote($route, '#')).'$#', $actual)) {
                return $route;
            }
        }

        return null;
    }

    /**
     * Vérifie un envoi du marchand : la route d'écriture existe dans le contrat et le corps respecte son schéma,
     * sans champ inconnu. Les lectures et suppressions (GET, DELETE) n'ont pas de corps : rien à vérifier.
     *
     * @param  array<mixed>  $body
     * @return list<string> erreurs, vide si l'envoi est conforme
     */
    public static function validateRequest(string $method, string $path, array $body): array
    {
        if (! in_array(strtoupper($method), ['POST', 'PUT', 'PATCH'], true)) {
            return [];
        }
        $route = self::requestRoute($method, $path);
        if ($route === null) {
            return [strtoupper($method).' '.$path.' : route d\'écriture inconnue du contrat'];
        }
        $schema = self::REQUESTS[$route];
        if ($schema === null) {
            return $body === [] ? [] : ["{$route} : aucun corps attendu"];
        }

        return array_map(
            fn (string $error) => "{$route} — {$error}",
            (new SchemaValidator(fn (string $name) => self::requestSchema($name)))->validate($body, self::requestSchema($schema)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function read(string $relative, bool $dates = false): array
    {
        $file = self::path($relative);
        if (! is_file($file)) {
            throw new InvalidArgumentException("Contrat : {$relative} introuvable");
        }
        $json = (string) file_get_contents($file);
        if ($dates) {
            $json = preg_replace_callback('/\{\{today([+-]\d+)?\}\}/', fn ($m) => date('Y-m-d', strtotime(($m[1] ?? '+0').' days')), $json);
            $json = str_replace('{{now}}', gmdate('Y-m-d\TH:i:s\Z'), $json);
        }
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        unset($data['$schema']);

        return $data;
    }

    /**
     * @return list<string>
     */
    private static function names(string $dir): array
    {
        $names = array_map(fn (string $f) => basename($f, '.json'), glob(self::path("{$dir}/*.json")) ?: []);
        sort($names);

        return $names;
    }
}
