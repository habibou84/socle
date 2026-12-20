<?php

namespace Jibiat\Socle\Tests;

use Jibiat\Socle\Contract\Contract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContractTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function examples(): array
    {
        return array_combine(Contract::examples(), array_map(fn ($name) => [$name], Contract::examples()));
    }

    #[DataProvider('examples')]
    public function test_each_example_respects_its_schema(string $name): void
    {
        $this->assertContains(Contract::schemaOf($name), Contract::schemas());
        $this->assertSame([], Contract::validate(Contract::schemaOf($name), Contract::example($name)));
    }

    public function test_every_schema_is_valid_json(): void
    {
        $this->assertCount(58, Contract::schemas());
        foreach (Contract::schemas() as $name) {
            $this->assertIsArray(Contract::schema($name), $name);
        }
    }

    public function test_a_cancellation_says_who_and_why(): void
    {
        $cancellation = Contract::example('order-cancelled')['data']['cancellation'];

        $this->assertSame('company', $cancellation['by']);
        $this->assertArrayHasKey($cancellation['reason'], Contract::CANCEL_REASONS_COMPANY);
        $this->assertSame(Contract::CANCEL_REASONS_COMPANY[$cancellation['reason']], $cancellation['reason_label']);
        $this->assertArrayHasKey('other', Contract::CANCEL_REASONS_MERCHANT);

        $wrong = Contract::example('order-cancelled');
        $wrong['data']['cancellation']['by'] = 'courier';
        $this->assertNotSame([], Contract::validate('order-response', $wrong));
    }

    public function test_a_return_says_why_the_parcel_goes_back(): void
    {
        $this->assertSame('refused', Contract::example('order-refused')['data']['return_cause']);
        $this->assertSame('merchant', Contract::example('order-return-requested')['data']['return_cause']);
        $this->assertSame(['refused', 'max_attempts', 'company', 'merchant'], array_keys(Contract::RETURN_CAUSES));

        $wrong = Contract::example('order-refused');
        $wrong['data']['return_cause'] = 'lost';
        $this->assertNotSame([], Contract::validate('order-response', $wrong));

        // Champ facultatif : une course d'une version plus ancienne de Jibiat reste valable
        $old = Contract::example('order-refused');
        unset($old['data']['return_cause']);
        $this->assertSame([], Contract::validate('order-response', $old));
    }

    public function test_a_reschedule_request_gives_the_missed_day_and_the_limit(): void
    {
        $reschedule = Contract::example('order-reschedule-requested')['data']['reschedule'];

        $this->assertSame('pending', $reschedule['status']);
        $this->assertSame(date('Y-m-d', strtotime('-1 day')), $reschedule['missed_day']);
        $this->assertSame(date('Y-m-d', strtotime('+'.Contract::RESCHEDULE_MAX_DAYS.' days')), $reschedule['max_date']);
        // Pas de demande : null ; absent pour une version plus ancienne
        $this->assertNull(Contract::example('order-cancelled')['data']['reschedule'] ?? null);

        $wrong = Contract::example('order-reschedule-requested');
        $wrong['data']['reschedule']['status'] = 'answered';
        $this->assertNotSame([], Contract::validate('order-response', $wrong));
    }

    public function test_relative_dates_are_replaced(): void
    {
        $order = Contract::example('order-scheduled-tomorrow')['data'];

        $this->assertSame(date('Y-m-d', strtotime('+1 day')), $order['delivery']['scheduled_date']);
        $this->assertArrayNotHasKey('$schema', Contract::example('order-pending'));
        $this->assertStringNotContainsString('{{', json_encode(Contract::example('webhook-order-status-changed')));
    }

    public function test_a_missing_field_a_wrong_type_or_an_unknown_status_is_reported(): void
    {
        $order = Contract::example('order-pending');

        $missing = $order;
        unset($missing['data']['tracking_code']);
        $this->assertSame(['$.data.tracking_code : champ obligatoire absent'], Contract::validate('order-response', $missing));

        $wrongType = $order;
        $wrongType['data']['amounts']['cod_amount'] = '31500';
        $this->assertStringStartsWith('$.data.amounts.cod_amount : ', Contract::validate('order-response', $wrongType)[0] ?? '');

        $unknown = $order;
        $unknown['data']['status'] = 'perdue';
        $this->assertStringContainsString('« perdue » hors de la liste', Contract::validate('order-response', $unknown)[0] ?? '');

        $badDate = $order;
        $badDate['data']['delivery']['scheduled_date'] = '20/12/2026';
        $this->assertNotSame([], Contract::validate('order-response', $badDate));
    }

    public function test_an_added_field_never_breaks_the_contract(): void
    {
        $order = Contract::example('order-pending');
        $order['data']['nouveau_champ'] = ['x' => 1];

        $this->assertSame([], Contract::validate('order-response', $order));
    }

    public function test_a_returned_parcel_can_leave_with_another_order(): void
    {
        $order = Contract::example('order-reassigned')['data'];
        $this->assertSame(['reassigned', 'LV-4HRW-91KD', null], [$order['status'], $order['reassigned_to'], $order['reassigned_from']]);
        $this->assertContains('reassigned', Contract::ORDER_STATUSES);

        // Champs facultatifs : une course d'une version plus ancienne de Jibiat reste valable
        $old = Contract::example('order-refused');
        $this->assertArrayNotHasKey('reassigned_to', $old['data']);
        $this->assertSame([], Contract::validate('order-response', $old));
    }

    public function test_the_merchant_reads_what_the_company_owes_and_says_how_to_be_paid(): void
    {
        $method = Contract::schema('payment-method')['properties'];
        $this->assertSame(array_keys(Contract::PAYMENT_METHOD_TYPES), $method['type']['enum']);
        $this->assertSame(Contract::PAYMENT_METHOD_STATUSES, $method['status']['enum']);

        $list = Contract::example('payment-method-list');
        $this->assertSame(Contract::PAYMENT_METHOD_MAX, $list['meta']['max']);
        $this->assertSame([true, false], array_column($list['data'], 'is_preferred'));
        $this->assertSame('pending', Contract::example('payment-method-created')['data']['status']);

        $wrong = Contract::example('payment-method-created');
        $wrong['data']['type'] = 'cash';
        $this->assertNotSame([], Contract::validate('payment-method-response', $wrong));

        // Solde : ce qui peut être reversé + l'argent encore chez les livreurs = ce que l'entreprise doit
        $balance = Contract::example('balance')['data'];
        $this->assertSame($balance['unpaid_total'], $balance['available'] + $balance['pending_cash']);
        $none = Contract::example('balance');
        $none['data']['preferred_payment_method'] = null;
        $none['data']['last_payout'] = null;
        $this->assertSame([], Contract::validate('balance', $none));
        $wrong = Contract::example('balance');
        $wrong['data']['preferred_payment_method']['status'] = 'ok';
        $this->assertNotSame([], Contract::validate('balance', $wrong));

        foreach (Contract::example('balance-entries')['data'] as $entry) {
            $this->assertSame(Contract::BALANCE_ENTRY_TYPES[$entry['type']], $entry['type_label']);
        }
    }

    public function test_an_order_for_another_city_says_where_and_with_which_carrier(): void
    {
        $delivery = Contract::example('order-shipped')['data']['delivery'];
        $this->assertTrue($delivery['is_shipping']);
        $this->assertSame(['city' => 'Bouaké', 'carrier' => 'UTB', 'reference' => 'TK-88213'], $delivery['shipping']);
        $this->assertSame(2000, Contract::example('order-shipped')['data']['amounts']['shipping_fee']);

        $wrong = Contract::example('order-shipped');
        $wrong['data']['delivery']['is_shipping'] = 'oui';
        $this->assertNotSame([], Contract::validate('order-response', $wrong));

        // Champs facultatifs : une course d'une version plus ancienne de Jibiat reste valable
        $this->assertArrayNotHasKey('is_shipping', Contract::example('order-pending')['data']['delivery']);
    }

    public function test_returning_parcels_are_listed_by_tracking_code(): void
    {
        $parcel = Contract::example('returning-parcel-list')['data'][0];
        $this->assertStringStartsWith('LV-', $parcel['tracking_code']);
        $this->assertContains($parcel['status'], Contract::ORDER_STATUSES);
        // Pas d'identifiant interne : le colis se désigne par son code de suivi (reuse_tracking_code)
        $this->assertArrayNotHasKey('id', $parcel);

        $wrong = Contract::example('returning-parcel-list');
        unset($wrong['data'][0]['tracking_code']);
        $this->assertNotSame([], Contract::validate('returning-parcel-list', $wrong));
    }

    public function test_stock_at_the_company_is_read_and_declared(): void
    {
        $product = Contract::example('product-list')['data'][0];
        $this->assertSame($product['on_hand'] - $product['reserved'], $product['available']);
        // Un produit tout juste déclaré : aucun stock tant que l'entreprise n'a pas enregistré le dépôt
        $this->assertSame([], Contract::example('product-created')['data']['levels']);

        foreach (Contract::example('stock-movement-list')['data'] as $movement) {
            $this->assertSame(Contract::STOCK_MOVEMENT_TYPES[$movement['type']], $movement['type_label']);
        }
        $this->assertContains('stock.low', Contract::WEBHOOK_EVENTS);
        $this->assertSame('stock.low', Contract::example('webhook-stock-low')['event']);

        $wrong = Contract::example('webhook-stock-low');
        unset($wrong['data']['product']['available']);
        $this->assertNotSame([], Contract::validate('stock-webhook', $wrong));
    }

    public function test_a_stock_arrival_is_announced_then_counted_by_the_company(): void
    {
        $announced = Contract::example('stock-arrival-announced')['data'];
        $this->assertSame('announced', $announced['status']);
        $this->assertSame(array_sum(array_column($announced['lines'], 'announced')), $announced['announced_total']);
        $this->assertNull($announced['received_total']);
        $this->assertArrayHasKey($announced['method'], Contract::STOCK_ARRIVAL_METHODS);

        // Reçu : chaque ligne comptée, le total compté et l'écart dit pourquoi
        $hook = Contract::example('webhook-stock-arrival-received');
        $this->assertSame('stock.arrival_received', $hook['event']);
        $this->assertContains('stock.arrival_received', Contract::WEBHOOK_EVENTS);
        $this->assertSame(Contract::WEBHOOK_EVENTS, Contract::schema('me')['properties']['data']['properties']['webhook_events']['items']['enum']);
        $received = $hook['data']['arrival'];
        $this->assertSame(array_sum(array_column($received['lines'], 'received')), $received['received_total']);
        $this->assertLessThan($received['announced_total'], $received['received_total']);
        $this->assertNotNull($received['difference_note']);

        foreach (Contract::example('stock-arrival-list')['data'] as $arrival) {
            $this->assertArrayHasKey($arrival['status'], Contract::STOCK_ARRIVAL_STATUSES);
        }
        $bad = Contract::example('stock-arrival-announced');
        $bad['data']['status'] = 'lost';
        $this->assertNotSame([], Contract::validate('stock-arrival-response', $bad));
        $this->assertNotSame([], Contract::validateRequest('POST', '/stock/arrivals', ['expected_date' => '2027-01-02', 'lines' => [['product_id' => 31, 'qty' => 2]]]));
        $this->assertSame([], Contract::validateRequest('POST', '/stock/arrivals/12/cancel', []));
    }

    public function test_reports_give_the_period_and_the_quality_of_deliveries(): void
    {
        $summary = Contract::example('report-summary')['data'];
        $this->assertSame($summary['amounts']['collected'] - $summary['amounts']['fees'] - $summary['amounts']['shipping_fees'] - $summary['amounts']['other_fees'], $summary['amounts']['net_to_merchant']);

        $quality = Contract::example('report-deliveries')['data'];
        $this->assertSame($quality['failed_attempts'], array_sum(array_column($quality['failure_reasons'], 'count')));
        $this->assertSame($summary['period']['from'], $quality['period']['from']);

        // Aucune livraison sur la période : les taux sont nuls, pas zéro
        $empty = Contract::example('report-deliveries');
        $empty['data'] = ['delivered' => 0, 'first_attempt_rate' => null, 'same_day_rate' => null, 'failure_reasons' => [], 'zones' => [],
            'delays' => ['to_pickup' => null, 'pickup_to_delivery' => null, 'total' => null]] + $empty['data'];
        $this->assertSame([], Contract::validate('report-deliveries', $empty));
    }

    public function test_the_merchant_settings_at_the_company_are_described(): void
    {
        // Lieu de ramassage : la zone change seulement vers celle trouvée à la position (detected_zone)
        $this->assertNull(Contract::example('pickup-location')['data']['detected_zone']);
        $batch = Contract::example('label-batch')['data'];
        $this->assertSame(3, $batch['count']);
        $this->assertStringContainsString('/etiquettes-partagees/', $batch['url']);
        // Aucune course imprimable : pas de lien
        $this->assertSame([], Contract::validate('label-batch', ['data' => ['url' => null, 'count' => 0, 'missing' => ['LV-1']]]));
        $this->assertSame(['daily', 'weekly'], array_keys(Contract::example('report-schedule')['data']['reports']));
    }

    public function test_a_change_is_previewed_then_waits_for_the_company(): void
    {
        $preview = Contract::example('order-edit-preview')['data'];
        $this->assertTrue($preview['needs_approval']);
        $this->assertSame(['from' => 1500, 'to' => 2000], $preview['fees']);

        $pending = Contract::example('order-change-pending')['data']['pending_change'];
        $this->assertSame($preview['changes'], $pending['changes']);
        $this->assertSame($preview['fees'], $pending['fees']);

        $wrong = Contract::example('order-change-pending');
        unset($wrong['data']['pending_change']['fees']);
        $this->assertNotSame([], Contract::validate('order-response', $wrong));

        // Champ facultatif : null quand rien n'attend, absent pour une version plus ancienne de Jibiat
        $none = Contract::example('order-change-pending');
        $none['data']['pending_change'] = null;
        $this->assertSame([], Contract::validate('order-response', $none));
        $this->assertArrayNotHasKey('pending_change', Contract::example('order-pending')['data']);
    }

    public function test_statuses_and_events_match_the_schemas(): void
    {
        $order = Contract::schema('order');
        $this->assertSame(Contract::ORDER_STATUSES, $order['properties']['status']['enum']);
        $this->assertCount(18, Contract::ORDER_STATUSES);

        $webhook = Contract::schema('webhook');
        $this->assertSame(Contract::WEBHOOK_EVENTS, $webhook['properties']['event']['enum']);
        $this->assertSame([], array_diff(Contract::ORDER_EVENTS, Contract::WEBHOOK_EVENTS));
    }

    public function test_merchant_rating_tags_match_the_schema(): void
    {
        $ratings = Contract::schema('order')['properties']['ratings'];
        $this->assertSame(array_keys(Contract::MERCHANT_RATING_TAGS), $ratings['properties']['merchant']['properties']['tags']['items']['enum']);

        // Note inconnue refusée, course sans « ratings » (Jibiat plus ancien) toujours conforme
        $rated = Contract::example('order-delivered-rated');
        $rated['data']['ratings']['merchant']['score'] = 6;
        $this->assertNotSame([], Contract::validate('order-response', $rated));
        $old = Contract::example('order-delivered');
        unset($old['data']['ratings']);
        $this->assertSame([], Contract::validate('order-response', $old));
    }

    public function test_direct_connection_statuses_match_the_schemas(): void
    {
        $this->assertSame(Contract::CONNECT_DIRECT_STATUSES, Contract::schema('connect-direct')['properties']['data']['properties']['status']['enum']);
        $this->assertSame(Contract::CONNECT_DECISION_STATUSES, Contract::schema('connect-decision')['properties']['status']['enum']);
        $this->assertSame([], array_diff(Contract::CONNECT_DECISION_STATUSES, Contract::CONNECT_DIRECT_STATUSES));
        $this->assertSame(24, Contract::CONNECT_DIRECT_WAIT_HOURS);
    }

    public function test_a_direct_connection_gives_the_key_only_once_connected(): void
    {
        $this->assertNotNull(Contract::example('connect-direct-connected')['data']['connection']['api_key']);
        $this->assertNull(Contract::example('connect-direct-pending')['data']['connection']);
        $this->assertNull(Contract::example('connect-direct-confirmation')['data']['connection']);
        $this->assertNull(Contract::example('connect-decision-declined')['connection']);

        // Un téléphone non vérifié n'est pas une demande valable
        $request = Contract::example('connect-direct-request');
        unset($request['owner']['phone_verified_at']);
        $this->assertNotSame([], Contract::validate('connect-direct-request', $request));

        $unknown = Contract::example('connect-decision-connected');
        $unknown['status'] = 'pending';
        $this->assertNotSame([], Contract::validate('connect-decision', $unknown));
    }

    public function test_a_directory_without_direct_still_respects_the_contract(): void
    {
        $directory = Contract::example('directory');
        foreach ($directory['data'] as $i => $company) {
            unset($directory['data'][$i]['direct']);
        }
        $this->assertSame([], Contract::validate('directory', $directory));

        $quotes = Contract::example('directory-quotes')['data'];
        $this->assertTrue($quotes[0]['covered']);
        $this->assertIsInt($quotes[0]['total']);
        $this->assertNull($quotes[1]['total']);
    }

    public function test_an_invited_store_is_connected_without_the_directory(): void
    {
        $invited = Contract::example('connect-direct-request-invited');
        $this->assertTrue($invited['invited']);
        $this->assertSame([], Contract::validate('connect-direct-request', $invited));
        // Une demande d'avant 1.25, sans « invited », reste valable
        $this->assertArrayNotHasKey('invited', Contract::example('connect-direct-request'));
        $invited['invited'] = 'oui';
        $this->assertNotSame([], Contract::validate('connect-direct-request', $invited));

        $company = Contract::example('directory-company')['data'];
        $this->assertFalse($company['listed']);
        $this->assertTrue($company['direct']);

        $this->assertTrue(Contract::example('referral-terms')['data']['enabled']);
        $off = Contract::example('referral-terms-off')['data'];
        $this->assertFalse($off['enabled']);
        $this->assertSame(0, $off['rate']);
    }

    public function test_tariffs_say_whether_they_are_defined_and_whether_the_company_picks_up(): void
    {
        $tariffs = Contract::example('tariffs')['data'];
        $this->assertTrue($tariffs['defined']);
        $this->assertTrue($tariffs['pickup']['covered']);
        $this->assertIsInt($tariffs['lines'][0]['price']);
        $this->assertNull($tariffs['lines'][2]['price']);

        $this->assertFalse(Contract::example('tariffs-undefined')['data']['defined']);
        $this->assertFalse(Contract::example('tariffs-no-pickup')['data']['pickup']['covered']);

        // Devis de l'annuaire : l'entreprise qui ne ramasse pas au point de départ ne peut pas être choisie
        $refused = Contract::example('directory-quotes')['data'][2];
        $this->assertFalse($refused['pickup_covered']);
        $this->assertFalse($refused['covered']);

        // Un devis d'avant 1.24, sans pickup_covered, reste valable
        $old = Contract::example('directory-quotes');
        unset($old['data'][0]['pickup_covered']);
        $this->assertSame([], Contract::validate('directory-quotes', $old));

        $this->assertSame([], Contract::validateRequest('POST', '/quotes', ['pickup_place' => 'abidjan-cocody-angre', 'delivery_place' => 'abidjan-yopougon']));
        $this->assertNotSame([], Contract::validate('tariff-request', ['client_id' => 'jibiat-marchand']));
    }

    public function test_a_return_handover_lists_its_parcels_and_a_known_status(): void
    {
        $this->assertSame(Contract::RETURN_HANDOVER_STATUSES, Contract::schema('return-handover')['properties']['status']['enum']);
        $this->assertSame([], array_diff(Contract::RETURN_HANDOVER_OPEN_STATUSES, Contract::RETURN_HANDOVER_STATUSES));
        $this->assertContains('return_handover.updated', Contract::WEBHOOK_EVENTS);
        $this->assertSame(Contract::WEBHOOK_EVENTS, Contract::schema('me')['properties']['data']['properties']['webhook_events']['items']['enum']);
        $this->assertNotContains('return_handover.updated', Contract::ORDER_EVENTS);

        $handover = Contract::example('webhook-return-handover')['data']['return_handover'];
        $this->assertSame('pending', $handover['status']);
        $this->assertCount(2, $handover['orders']);
        $this->assertSame('confirmed', Contract::example('return-handover-confirmed')['data']['status']);

        $unknown = Contract::example('return-handover-confirmed');
        $unknown['data']['status'] = 'lost';
        $this->assertNotSame([], Contract::validate('return-handover-response', $unknown));
    }

    public function test_live_availability_counts_couriers_and_return_trips_without_naming_them(): void
    {
        $levels = Contract::schema('availability')['properties']['level']['enum'];
        $this->assertSame(array_keys(Contract::AVAILABILITY_LEVELS), array_values(array_filter($levels)));

        // Chemin retour : il finit près du ramassage et rentre en passant par la destination
        $returning = Contract::example('availability')['data'];
        $this->assertTrue($returning['live']);
        $this->assertSame('return_trip', $returning['level']);
        $this->assertTrue($returning['return_trips'][0]['in_progress']);
        $this->assertTrue($returning['return_trips'][0]['covers_delivery']);
        $this->assertContains('Yopougon', $returning['return_trips'][0]['heads_to']);

        // Sans destination, on ne sait pas si elle est sur son chemin
        $free = Contract::example('availability-free')['data'];
        $this->assertSame(3, $free['couriers_free']);
        $this->assertNull($free['return_trips'][0]['covers_delivery']);

        // Aucune donnée personnelle de livreur
        foreach (['availability', 'availability-free', 'directory-availability', 'webhook-availability-changed', 'quote-with-availability', 'directory-quotes'] as $name) {
            $json = json_encode(Contract::example($name));
            foreach (['"name"', '"phone"', '"lat"', '"lng"', '"courier"'] as $key) {
                $this->assertStringNotContainsString($key, $json, "{$name} : {$key}");
            }
        }
    }

    public function test_a_company_without_live_availability_says_nothing(): void
    {
        $none = Contract::example('availability-not-shared')['data'];
        $this->assertFalse($none['live']);
        $this->assertNull($none['level']);
        $this->assertNull($none['as_of']);
        $this->assertSame([], $none['return_trips']);
    }

    public function test_availability_rides_on_quotes_the_directory_and_a_webhook(): void
    {
        $this->assertSame('available', Contract::example('quote-with-availability')['data']['availability']['level']);
        $this->assertSame([], Contract::validate('quote', Contract::example('quote')), 'un devis sans disponibilité reste conforme');
        $this->assertSame('return_trip', Contract::example('directory-quotes')['data'][0]['availability']['level']);
        $this->assertArrayNotHasKey('availability', Contract::example('directory-quotes')['data'][1]);

        $this->assertContains('availability.changed', Contract::WEBHOOK_EVENTS);
        $this->assertNotContains('availability.changed', Contract::ORDER_EVENTS);
        $this->assertSame(Contract::WEBHOOK_EVENTS, Contract::schema('me')['properties']['data']['properties']['webhook_events']['items']['enum']);
        $hook = Contract::example('webhook-availability-changed');
        $this->assertSame('availability.changed', $hook['event']);
        $this->assertSame('busy', $hook['data']['availability']['level']);
        $this->assertGreaterThan(0, Contract::AVAILABILITY_MAX_AGE_SECONDS);

        // Un niveau inconnu est refusé côté Jibiat (le fournisseur) ; Jibiat Marchand doit l'ignorer
        $bad = Contract::example('availability-free');
        $bad['data']['level'] = 'teleport';
        $this->assertNotSame([], Contract::validate('availability-response', $bad));
    }

    public function test_every_write_route_has_a_strict_request_schema_and_an_example(): void
    {
        $this->assertSame('1.27', Contract::VERSION);
        $names = array_values(array_unique(array_filter(Contract::REQUESTS)));
        sort($names);
        $this->assertSame(Contract::requests(), $names);

        $strict = function (array $schema, string $where) use (&$strict): void {
            if (in_array('object', (array) ($schema['type'] ?? []), true)) {
                $this->assertFalse($schema['additionalProperties'] ?? true, "{$where} doit refuser les champs inconnus");
                foreach ($schema['required'] ?? [] as $key) {
                    $this->assertArrayHasKey($key, $schema['properties'], "{$where}.{$key}");
                }
            }
            foreach ($schema['properties'] ?? [] as $key => $sub) {
                $strict($sub, "{$where}.{$key}");
            }
            if (isset($schema['items'])) {
                $strict($schema['items'], "{$where}[]");
            }
        };
        foreach (Contract::REQUESTS as $route => $name) {
            if ($name === null) {
                continue;
            }
            $strict(Contract::requestSchema($name), $name);
            [$method, $path] = explode(' ', $route);
            $this->assertSame([], Contract::validateRequest($method, str_replace(['{tracking_code}', '{method}', '{product}', '{arrival}'], ['LV-7K2M-QX9P', '3', '7', '12'], $path), Contract::requestExample($name)), $route);
        }
    }

    public function test_a_request_is_checked_against_its_route(): void
    {
        // Adresse complète, code de suivi dans le chemin
        $this->assertSame('POST /orders/{tracking_code}/cancel', Contract::requestRoute('post', 'https://rapide.jibiat.com/api/public/v1/orders/LV-7K2M-QX9P/cancel'));
        $this->assertSame('PATCH /orders/{tracking_code}', Contract::requestRoute('PATCH', '/orders/LV-7K2M-QX9P'));
        $this->assertNull(Contract::requestRoute('POST', '/orders/LV-7K2M-QX9P/unknown'));

        // Champ mal nommé, type faux, champ obligatoire absent, valeur hors liste
        $this->assertSame(
            ['POST /orders — $.recipient_phone : champ obligatoire absent', 'POST /orders — $.cod_amount : champ inconnu du contrat'],
            Contract::validateRequest('POST', '/orders', ['cod_amount' => 5000]),
        );
        $this->assertNotSame([], Contract::validateRequest('POST', '/orders', ['recipient_phone' => '+2250506070809', 'items' => [['quantity' => 1, 'qty' => 2]]]));
        $this->assertNotSame([], Contract::validateRequest('POST', '/quotes', ['delivery_zone_id' => '14']));
        $this->assertNotSame([], Contract::validateRequest('POST', '/orders/LV-1/decision', ['decision' => 'later']));
        $this->assertNotSame([], Contract::validateRequest('PUT', '/report-schedule', ['reports' => ['monthly' => ['active' => true, 'send_time' => '19:00']]]));

        // Sans corps, route inconnue, lecture
        $this->assertSame([], Contract::validateRequest('POST', '/payment-methods/3/preferred', []));
        $this->assertSame(['POST /payment-methods/{method}/preferred : aucun corps attendu'], Contract::validateRequest('POST', '/payment-methods/3/preferred', ['x' => 1]));
        $this->assertCount(1, Contract::validateRequest('POST', '/coupons', []));
        $this->assertSame([], Contract::validateRequest('GET', '/orders', ['per_page' => 5]));
        $this->assertSame([], Contract::validateRequest('DELETE', '/webhooks/4', []));
    }
}
