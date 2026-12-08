<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Rent;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Src\Payments\Payments\Domain\ValueObjects\PaymentMethod;
use Src\Payments\Payments\Domain\ValueObjects\PaymentProvider;
use Src\Shared\Domain\Contracts\Clock;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Payments\SimulatedPaymentGateway;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Reservations\SeedsBookableBarbershops;
use Tests\Support\Reservations\SeedsReservations;
use Tests\Support\Shared\MutableClock;
use Tests\TestCase;

/**
 * The payment of the rent and the unblock of the barbershop (RF-59, RF-22, PL-06, PL-08, PL-11, PL-12, PA-03, PA-05, PA-09): the owner sees their
 * installments even when blocked, pays all the pending months with the gateway of the platform, and only the verified notice of the gateway
 * pays them and unblocks. Today is Friday 1 March 2030; the installments of the scenario fell due on the 10th of December, January and
 * February (three pending months of ₡25.000) and the one of the 10th of March is not owed yet. The gateways are simulated (PA-09).
 */
final class PayRentTest extends TestCase
{
    use RefreshDatabaseAsOwner;
    use SeedsBookableBarbershops;
    use SeedsReservations;

    private const string SECRET = 'onvo-test-signing-secret';

    private const string CARD_TOKEN = 'pm_test_secret_card_token';

    private const string API_KEY = 'onvo_test_secret_key_for_the_rent';

    private SimulatedPaymentGateway $platformGateway;

    private SimulatedPaymentGateway $barbershopGateway;

    private MutableClock $clock;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->seedBookableBarbershops();
        $this->clock = new MutableClock(new DateTimeImmutable('2030-03-01 08:00:00', new DateTimeZone('America/Costa_Rica')));
        $this->app->instance(Clock::class, $this->clock);

        // The platform charges the rent with ONVO Pay; Pura Navaja chose PayPal for its reservations (PA-02): they never mix.
        $this->platformGateway = new SimulatedPaymentGateway(PaymentProvider::Onvo, [PaymentMethod::Card, PaymentMethod::SinpeMovil]);
        $this->barbershopGateway = new SimulatedPaymentGateway(PaymentProvider::Paypal, [PaymentMethod::Card]);
        $this->app->instance('tests.gateway.onvo', $this->platformGateway);
        $this->app->instance('tests.gateway.paypal', $this->barbershopGateway);
        config([
            'payments.gateways' => ['onvo' => 'tests.gateway.onvo', 'paypal' => 'tests.gateway.paypal'],
            'payments.rent_gateway' => 'onvo',
            'payments.onvo.webhook_secret' => self::SECRET,
            'payments.onvo.secret_key' => self::API_KEY,
        ]);
        $this->scopeQueriesTo($this->puraNavaja);
        DB::table('barbershops')->where('id', $this->puraNavaja)->update(['payment_gateway' => 'paypal']);

        foreach (['2029-12-10', '2030-01-10', '2030-02-10', '2030-03-10'] as $dueOn) {
            $this->installment($this->puraNavaja, $dueOn);
        }
    }

    /** The owner of a blocked barbershop sees all their installments and the three pending months, and can pay (RF-59, PL-08). */
    public function test_the_owner_sees_their_installments_even_when_the_barbershop_is_blocked(): void
    {
        $this->blockPuraNavaja();
        $this->actAs($this->owner);

        $this->getJson($this->rentUrl())
            ->assertOk()
            ->assertJsonPath('data.meses_pendientes', 3)
            ->assertJsonPath('data.monto_pendiente', 75000)
            ->assertJsonPath('data.puede_pagar', true)
            ->assertJsonCount(4, 'data.cuotas')
            ->assertJsonPath('data.cuotas.0', ['vence' => '2030-03-10', 'monto' => 25000, 'estado' => 'pendiente'])
            ->assertJsonPath('data.cuotas.3', ['vence' => '2029-12-10', 'monto' => 25000, 'estado' => 'pendiente']);
    }

    /** The rent says which gateway the platform charges with and its methods: ONVO Pay admits the card and SINPE Móvil, whatever the barbershop chose for its reservations (PA-02). */
    public function test_the_rent_tells_the_gateway_of_the_platform_with_its_methods(): void
    {
        $this->actAs($this->owner);

        $this->getJson($this->rentUrl())
            ->assertOk()
            ->assertJsonPath('data.pasarela', 'onvo')
            ->assertJsonPath('data.metodos_de_pago', ['tarjeta', 'sinpe_movil']);
    }

    /** With PayPal as the gateway of the platform the rent admits the card only, and it says so while the barbershop is blocked (RF-59, PL-08). */
    public function test_the_rent_of_a_blocked_barbershop_tells_paypal_with_the_card_only(): void
    {
        config(['payments.rent_gateway' => 'paypal']);
        $this->blockPuraNavaja();
        $this->actAs($this->owner);

        $this->getJson($this->rentUrl())
            ->assertOk()
            ->assertJsonPath('data.pasarela', 'paypal')
            ->assertJsonPath('data.metodos_de_pago', ['tarjeta'])
            ->assertJsonPath('data.cuotas.0', ['vence' => '2030-03-10', 'monto' => 25000, 'estado' => 'pendiente']);
    }

    /** With nothing pending the owner still sees the window («sin pendientes») but there is nothing to pay (RF-59). */
    public function test_a_barbershop_without_pending_months_shows_the_window_and_refuses_to_pay(): void
    {
        $this->scopeQueriesTo($this->puraNavaja);
        DB::table('rent_installments')->where('due_on', '<', '2030-03-01')->update(['status' => 'paid']);
        $this->actAs($this->owner);

        $this->getJson($this->rentUrl())
            ->assertOk()
            ->assertJsonPath('data.meses_pendientes', 0)
            ->assertJsonPath('data.monto_pendiente', 0)
            ->assertJsonPath('data.puede_pagar', false);
        $this->postJson($this->rentUrl('/pagos'), $this->cardBody())->assertStatus(409);
        $this->assertSame(0, $this->rentPaymentCount());
        $this->assertSame([], $this->platformGateway->charges);
    }

    /** Paying with three pending months charges their sum with the gateway of the platform, not the one of the barbershop, and settles nothing yet. */
    public function test_paying_charges_the_pending_months_with_the_gateway_of_the_platform(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();

        $response = $this->pay()
            ->assertCreated()
            ->assertJsonPath('data.estado', 'pendiente')
            ->assertJsonPath('data.monto', 75000)
            ->assertJsonPath('data.meses', 3)
            ->assertJsonPath('data.accion_siguiente.tipo', 'redireccion');

        $this->assertCount(1, $this->platformGateway->charges);
        $this->assertSame([], $this->barbershopGateway->charges);
        $charge = $this->platformGateway->charges[0];
        $this->assertSame(75000, $charge->amount->colones);
        $this->assertNull($charge->reservationId);
        $this->assertSame($response->json('data.id'), $charge->rentPaymentId?->value);
        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame(3, DB::table('rent_payment_installments')->count());
        $this->assertSame(3, $this->pendingMonths());
        $this->assertNotNull($this->blockedAt());
        $this->assertStringNotContainsString('onvo', (string) $response->getContent());
        $this->assertStringNotContainsString(self::CARD_TOKEN, (string) $response->getContent());
    }

    /** The amount, the months and the barbershop never come from the body: whatever the request says is ignored (PA-06). */
    public function test_nothing_of_the_amount_comes_from_the_request(): void
    {
        $this->platformGateway->leavesPending();
        $this->actAs($this->owner);

        $this->postJson($this->rentUrl('/pagos'), [...$this->cardBody(), 'monto' => 1, 'amount' => 1, 'meses' => 1, 'barberia' => $this->fadeLab])
            ->assertCreated()
            ->assertJsonPath('data.monto', 75000)
            ->assertJsonPath('data.meses', 3);
    }

    /** Pressing the button twice returns the payment that is open and charges nothing more. */
    public function test_a_second_press_returns_the_open_payment_and_charges_once(): void
    {
        $this->platformGateway->leavesPending();
        $first = $this->pay()->assertCreated()->json('data.id');

        $second = $this->pay()->assertOk()->json('data.id');

        $this->assertSame($first, $second);
        $this->assertCount(1, $this->platformGateway->charges);
        $this->assertSame(1, $this->rentPaymentCount());
    }

    /** The approval that comes with the answer to the charge settles nothing: only the verified notice does (PA-03). */
    public function test_an_approval_in_the_answer_of_the_charge_does_not_settle(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->approves();

        $this->pay()->assertCreated()->assertJsonPath('data.estado', 'pendiente');

        $this->assertSame(3, $this->pendingMonths());
        $this->assertNotNull($this->blockedAt());
    }

    /** The return of the browser, and the reading of the state, change nothing and ask nobody. */
    public function test_the_return_of_the_browser_without_a_notice_does_not_unblock(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $payment = $this->pay()->assertCreated()->json('data.id');
        $this->platformGateway->approves();
        $checks = count($this->platformGateway->statusChecks);

        $this->getJson('/api/v1/pagos/retorno?status=succeeded&payment_intent='.$this->referenceOf($payment))->assertOk();
        $this->actAs($this->owner);
        $this->getJson($this->rentUrl("/pagos/{$payment}"))->assertOk()->assertJsonPath('data.estado', 'pendiente');

        $this->assertSame($checks, count($this->platformGateway->statusChecks));
        $this->assertSame(3, $this->pendingMonths());
        $this->assertNotNull($this->blockedAt());
    }

    /** An approved notice pays the three months, leaves 0 and unblocks the barbershop in the same operation (PL-11). */
    public function test_a_verified_approved_notice_pays_everything_and_unblocks(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $payment = $this->pay()->assertCreated()->json('data.id');
        $this->platformGateway->approves();

        $this->notice('evt_rent_1', $this->referenceOf($payment))->assertOk()->assertJson(['recibido' => true]);

        $this->assertSame(0, $this->pendingMonths());
        $this->assertNull($this->blockedAt());
        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame(['paid', 'paid', 'paid', 'pending'], DB::table('rent_installments')->orderBy('due_on')->pluck('status')->all());
        $this->actAs($this->owner);
        $this->getJson($this->rentUrl("/pagos/{$payment}"))->assertOk()->assertJsonPath('data.estado', 'aprobado');
        $this->getJson($this->rentUrl())->assertOk()->assertJsonPath('data.meses_pendientes', 0)->assertJsonPath('data.puede_pagar', false);
        // The barbershop is open again on the very next request (PL-11).
        $this->getJson("/api/v1/barberias/{$this->puraNavaja}/servicios")->assertOk();
    }

    /** The cuota that falls due later is not charged and stays pending after the payment. */
    public function test_the_installment_not_yet_due_is_left_out(): void
    {
        $this->platformGateway->leavesPending();
        $payment = $this->pay()->assertCreated()->assertJsonPath('data.monto', 75000)->json('data.id');
        $this->platformGateway->approves();
        $this->notice('evt_rent_1', $this->referenceOf($payment))->assertOk();

        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame('pending', DB::table('rent_installments')->where('due_on', '2030-03-10')->value('status'));
        $this->assertSame(3, DB::table('rent_payment_installments')->count());
    }

    /** The same event ten times leaves one settlement: one record, one entry of the payment and one of the unblock (PA-05). */
    public function test_the_same_notice_ten_times_leaves_one_settlement(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $payment = $this->pay()->assertCreated()->json('data.id');
        $this->platformGateway->approves();
        $reference = $this->referenceOf($payment);

        foreach (range(1, 10) as $ignored) {
            $this->notice('evt_rent_same', $reference)->assertOk();
        }

        $this->assertSame(1, DB::table('webhook_events')->count());
        $this->assertCount(1, $this->platformGateway->statusChecks);
        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'rent_payment.settled')->count());
        $this->assertSame(1, DB::table('audit_log')->where('action', 'barbershop.unblocked')->count());
        $this->assertSame('approved', DB::table('rent_payments')->value('status'));
        $this->assertSame(0, $this->pendingMonths());
    }

    /** A notice with a wrong or missing signature is refused and changes nothing (PA-04). */
    public function test_a_notice_with_an_invalid_signature_changes_nothing(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $payment = $this->pay()->assertCreated()->json('data.id');
        $this->platformGateway->approves();
        $body = $this->event('evt_rent_1', $this->referenceOf($payment));

        $this->call('POST', '/api/v1/pagos/avisos/onvo', [], [], [], $this->server('t='.$this->now().',v1='.str_repeat('0', 64)), $body)->assertUnauthorized();
        $this->call('POST', '/api/v1/pagos/avisos/onvo', [], [], [], $this->server(null), $body)->assertUnauthorized();
        $this->call('POST', '/api/v1/pagos/avisos/onvo', [], [], [], $this->server($this->signature($body, 'another-secret')), $body)->assertUnauthorized();

        $this->assertSame(0, DB::table('webhook_events')->count());
        $this->assertSame(3, $this->pendingMonths());
        $this->assertNotNull($this->blockedAt());
        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame('pending', DB::table('rent_payments')->value('status'));
    }

    /** A failed payment leaves the installments pending, the barbershop blocked, and the owner can try again until it works. */
    public function test_a_failed_payment_leaves_the_months_pending_and_allows_a_retry(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $first = $this->pay()->assertCreated()->json('data.id');
        $this->platformGateway->rejects('Card declined');

        $this->notice('evt_rent_failed', $this->referenceOf($first), 'payment_intent.failed')->assertOk();

        $this->actAs($this->owner);
        $this->getJson($this->rentUrl("/pagos/{$first}"))->assertOk()->assertJsonPath('data.estado', 'rechazado');
        $this->assertSame(3, $this->pendingMonths());
        $this->assertNotNull($this->blockedAt());

        $this->platformGateway->leavesPending();
        $second = $this->pay()->assertCreated()->assertJsonPath('data.monto', 75000)->json('data.id');
        $this->assertNotSame($first, $second);
        $this->platformGateway->approves();
        $this->notice('evt_rent_ok', $this->referenceOf($second))->assertOk();

        $this->assertSame(0, $this->pendingMonths());
        $this->assertNull($this->blockedAt());
    }

    /** A refusal that comes with the answer to the charge is a result of the payment, not a failure of the system, and can be retried. */
    public function test_a_refusal_when_charging_leaves_a_rejected_payment_with_its_reason(): void
    {
        $this->platformGateway->rejects('Card declined');

        $this->pay()->assertCreated()->assertJsonPath('data.estado', 'rechazado')->assertJsonPath('data.motivo', 'Card declined');

        $this->platformGateway->leavesPending();
        $this->pay()->assertCreated()->assertJsonPath('data.estado', 'pendiente');
        $this->assertSame(2, $this->rentPaymentCount());
    }

    /** If the gateway of the platform is down the payment fails, the answer is 503 and the owner can retry. */
    public function test_a_gateway_that_does_not_answer_gives_503_and_allows_a_retry(): void
    {
        $this->platformGateway->isUnavailable();

        $this->pay()->assertStatus(503);

        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame('failed', DB::table('rent_payments')->value('status'));
        $this->assertSame(3, $this->pendingMonths());
    }

    /** An owner of another barbershop gets the 404 of a resource that does not exist, and changes nothing. */
    public function test_the_owner_of_another_barbershop_gets_404(): void
    {
        $this->platformGateway->leavesPending();
        $payment = $this->pay()->assertCreated()->json('data.id');
        $stranger = $this->insertUser('Dueña de otra barbería');
        $this->grantRole($stranger, $this->fadeLab, 'owner');
        $this->actAs($stranger);
        $missing = (string) Str::uuid7();

        // The barbershop of the URL is not theirs.
        $this->getJson($this->rentUrl("/pagos/{$payment}"))->assertNotFound();
        $this->getJson($this->rentUrl())->assertNotFound();
        $this->postJson($this->rentUrl('/pagos'), $this->cardBody())->assertNotFound();
        // In their own barbershop, a payment of another one reads like a payment that does not exist.
        $other = $this->getJson("/api/v1/barberias/{$this->fadeLab}/administracion/alquiler/pagos/{$payment}")->assertNotFound();
        $none = $this->getJson("/api/v1/barberias/{$this->fadeLab}/administracion/alquiler/pagos/{$missing}")->assertNotFound();
        $this->assertSame($this->withoutInstance((array) $none->json()), $this->withoutInstance((array) $other->json()));
        // And their own window shows only their own rent: none.
        $this->getJson("/api/v1/barberias/{$this->fadeLab}/administracion/alquiler")->assertOk()->assertJsonPath('data.cuotas', []);
        $this->assertSame(1, $this->rentPaymentCount());
    }

    /** A collaborator and a customer are refused with 403 and, with the barbershop blocked, with `barberia-bloqueada` (PL-08). The operator has no role there: 404. */
    public function test_collaborator_customer_and_operator_do_not_reach_the_rent(): void
    {
        $kevin = (string) DB::table('collaborators')->where('id', $this->kevin)->value('user_id');
        $ana = $this->insertUser('Ana Rojas');
        $this->grantRole($ana, $this->puraNavaja, 'customer');
        $operator = $this->insertUser('Operadora');
        DB::table('users')->where('id', $operator)->update(['is_platform_operator' => true]);
        $routes = [['GET', $this->rentUrl()], ['POST', $this->rentUrl('/pagos')], ['GET', $this->rentUrl('/pagos/'.Str::uuid7())]];

        foreach ([$kevin, $ana] as $person) {
            $this->actAs($person);

            foreach ($routes as [$method, $uri]) {
                $this->json($method, $uri, $this->cardBody())->assertForbidden();
            }
        }

        $this->actAs($operator);

        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri, $this->cardBody())->assertNotFound();
        }

        $this->blockPuraNavaja();

        foreach ([$kevin, $ana] as $person) {
            $this->actAs($person);

            foreach ($routes as [$method, $uri]) {
                $response = $this->json($method, $uri, $this->cardBody())->assertStatus(409);
                $this->assertStringEndsWith('/problemas/barberia-bloqueada', (string) $response->json('type'));
            }
        }

        $this->assertSame(0, $this->rentPaymentCount());
        $this->assertSame([], $this->platformGateway->charges);
    }

    /** Anyone without a session is refused. */
    public function test_the_routes_need_a_session(): void
    {
        $this->getJson($this->rentUrl())->assertUnauthorized();
        $this->postJson($this->rentUrl('/pagos'), $this->cardBody())->assertUnauthorized();
        $this->getJson($this->rentUrl('/pagos/'.Str::uuid7()))->assertUnauthorized();
    }

    /** The payment of the rent and the one of a reservation are never mixed up: each notice finds its own payment and touches nothing else. */
    public function test_a_rent_notice_and_a_reservation_notice_are_not_mixed_up(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $rent = $this->pay()->assertCreated()->json('data.id');
        $rentReference = $this->referenceOf($rent);
        $reservation = $this->reservationPayment('pi_of_the_reservation');
        $other = $this->reservationPayment('pi_of_another_reservation', '2030-03-05 11:00:00-06:00');
        $this->platformGateway->approves();

        // The notice of a reservation payment leaves the rent as it was and settles only its own reservation.
        $this->notice('evt_reservation', 'pi_of_the_reservation')->assertOk();
        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame('pending', DB::table('rent_payments')->value('status'));
        $this->assertSame(3, $this->pendingMonths());
        $this->assertNotNull($this->blockedAt());
        $this->assertSame('approved', DB::table('payments')->where('id', $reservation['payment'])->value('status'));
        $this->assertSame('confirmed', DB::table('reservations')->where('id', $reservation['reservation'])->value('status'));

        // And the notice of the rent leaves the other reservation payment as it was.
        $this->notice('evt_rent', $rentReference)->assertOk();
        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame('approved', DB::table('rent_payments')->value('status'));
        $this->assertSame(0, $this->pendingMonths());
        $this->assertSame('pending', DB::table('payments')->where('id', $other['payment'])->value('status'));
        $this->assertSame('temporary', DB::table('reservations')->where('id', $other['reservation'])->value('status'));
    }

    /** A notice about a payment that is none of ours is acknowledged and changes nothing. */
    public function test_a_notice_of_an_unknown_payment_changes_nothing(): void
    {
        $this->blockPuraNavaja();

        $this->notice('evt_unknown', 'pi_nobody_knows')->assertOk();

        $this->assertSame(0, DB::table('webhook_events')->count());
        $this->assertNotNull($this->blockedAt());
    }

    /** The technical record: the owner starts the payment, the system settles it and unblocks, with no data of the method (SE-04, PL-12). */
    public function test_the_technical_record_has_the_owner_and_the_system_and_nothing_sensitive(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $payment = $this->pay()->assertCreated()->json('data.id');
        $this->platformGateway->approves();
        $this->notice('evt_rent_1', $this->referenceOf($payment))->assertOk();

        $this->scopeQueriesTo($this->puraNavaja);
        $entries = DB::table('audit_log')->orderBy('created_at')->orderBy('id')->get();
        $changes = $entries->map(fn (object $entry): mixed => json_decode((string) $entry->changes, true))->all();

        $this->assertSame(['rent_payment.started', 'barbershop.unblocked', 'rent_payment.settled'], $entries->pluck('action')->all());
        $this->assertSame([$this->owner, null, null], $entries->pluck('actor_user_id')->all());
        $this->assertEquals(['status' => ['previous' => null, 'new' => 'pending'], 'amount' => ['previous' => null, 'new' => 75000]], $changes[0]);
        $this->assertEquals(['status' => ['previous' => 'pending', 'new' => 'approved'], 'amount' => ['previous' => null, 'new' => 75000]], $changes[2]);

        foreach ($entries as $entry) {
            foreach ([self::CARD_TOKEN, self::API_KEY, 'tarjeta', 'card'] as $sensitive) {
                $this->assertStringNotContainsString($sensitive, (string) json_encode($entry));
            }
        }
    }

    /** Nothing sensitive is logged: no token of the card, no key and no secret, in the payment or in the notice (SE-04, PA-09). */
    public function test_the_logs_keep_no_credentials(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });
        $this->platformGateway->leavesPending();
        $payment = $this->pay()->assertCreated()->json('data.id');
        $this->platformGateway->approves();
        $this->notice('evt_rent_1', $this->referenceOf($payment))->assertOk();
        $this->call('POST', '/api/v1/pagos/avisos/onvo', [], [], [], $this->server('t='.$this->now().',v1='.str_repeat('0', 64)), $this->event('evt_x', 'pi_x'))->assertUnauthorized();

        $this->assertNotSame([], $logged);

        foreach ($logged as $line) {
            foreach ([self::CARD_TOKEN, self::API_KEY, self::SECRET, 'v1='] as $secret) {
                $this->assertStringNotContainsString($secret, $line);
            }
        }
    }

    /** The operator reads the state of the rent of a barbershop, and nothing of how its owner paid (PL-06, PL-03). */
    public function test_the_operator_sees_the_state_of_the_rent_and_never_the_payment_method(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $payment = $this->pay()->assertCreated()->json('data.id');
        $reference = $this->referenceOf($payment);
        $operator = $this->insertUser('Operadora');
        DB::table('users')->where('id', $operator)->update(['is_platform_operator' => true]);
        $this->actAs($operator);

        $before = $this->getJson("/api/v1/plataforma/barberias/{$this->puraNavaja}")->assertOk()->assertJsonPath('data.meses_pendientes', 3)->assertJsonPath('data.estado', 'bloqueada');
        $this->platformGateway->approves();
        $this->notice('evt_rent_1', $reference)->assertOk();
        $this->actAs($operator);
        $after = $this->getJson("/api/v1/plataforma/barberias/{$this->puraNavaja}")->assertOk()->assertJsonPath('data.meses_pendientes', 0)->assertJsonPath('data.estado', 'activa');
        $list = $this->getJson('/api/v1/plataforma/barberias')->assertOk();

        foreach ([$before, $after, $list] as $response) {
            $content = (string) $response->getContent();

            foreach (['tarjeta', 'sinpe', 'onvo', 'paypal', 'metodo', 'pago', $payment, $reference, self::CARD_TOKEN] as $forbidden) {
                $this->assertStringNotContainsStringIgnoringCase($forbidden, $content);
            }
        }

        $this->assertSame(['pendiente', 'pagada', 'pagada', 'pagada'], array_column($after->json('data.cuotas'), 'estado'));
    }

    /** A method the gateway of the platform does not admit is a 422, and nothing is charged by the gateway of the barbershop either. */
    public function test_a_method_the_gateway_of_the_platform_does_not_admit_is_refused(): void
    {
        config(['payments.rent_gateway' => 'paypal']);
        $this->actAs($this->owner);

        $this->postJson($this->rentUrl('/pagos'), ['metodo' => 'sinpe_movil', 'telefono' => '+50688888888', 'identificacion' => '01-1393-1919', 'tipo_identificacion' => 0])->assertStatus(422);

        $this->assertSame(0, $this->rentPaymentCount());
        $this->assertSame([], $this->barbershopGateway->charges);
        $this->assertSame([], $this->platformGateway->charges);
    }

    /** The owner pays with the gateway of the platform even when the barbershop charges nothing for its reservations. */
    public function test_the_rent_does_not_depend_on_the_payment_policy_of_the_barbershop(): void
    {
        $this->scopeQueriesTo($this->puraNavaja);
        DB::table('barbershops')->where('id', $this->puraNavaja)->update(['payment_mode' => 'none']);
        $this->platformGateway->leavesPending();

        $this->pay()->assertCreated()->assertJsonPath('data.monto', 75000);
    }

    /** A pending payment within its validity is the one that is returned: a second press 29 minutes later charges nothing. */
    public function test_a_recent_pending_payment_is_reused(): void
    {
        $this->platformGateway->leavesPending();
        $first = $this->pay()->assertCreated()->json('data.id');

        $this->clock->moveTo($this->clock->now()->modify('+29 minutes'));
        $second = $this->pay()->assertOk()->json('data.id');

        $this->assertSame($first, $second);
        $this->assertCount(1, $this->platformGateway->charges);
        $this->assertSame(['pending'], $this->statuses());
    }

    /**
     * A pending payment says until when it is reused: 30 minutes after it was created, in the offset of Costa Rica. The same payment that is returned
     * says the same, so the owner is told when they can try again; once it is not pending it says nothing (RF-59).
     */
    public function test_a_pending_payment_says_until_when_it_is_reused(): void
    {
        $this->platformGateway->leavesPending();
        $first = $this->pay()->assertCreated()->assertJsonPath('data.vence_el', '2030-03-01T08:30:00-06:00')->json('data.id');

        $this->clock->moveTo($this->clock->now()->modify('+29 minutes'));
        $this->pay()->assertOk()->assertJsonPath('data.id', $first)->assertJsonPath('data.vence_el', '2030-03-01T08:30:00-06:00');
        $this->getJson($this->rentUrl("/pagos/{$first}"))->assertOk()->assertJsonPath('data.estado', 'pendiente')->assertJsonPath('data.vence_el', '2030-03-01T08:30:00-06:00');
    }

    /** A payment that is approved, rejected or expired is no longer waiting, so it has no moment to be reused until. */
    public function test_a_payment_that_is_not_pending_has_no_validity(): void
    {
        $this->platformGateway->rejects('Card declined');
        $this->pay()->assertCreated()->assertJsonPath('data.estado', 'rechazado')->assertJsonPath('data.vence_el', null);

        $this->platformGateway->leavesPending();
        $stale = $this->pay()->assertCreated()->assertJsonPath('data.vence_el', '2030-03-01T08:30:00-06:00')->json('data.id');
        $this->clock->moveTo($this->clock->now()->modify('+30 minutes'));
        $fresh = $this->pay()->assertCreated()->assertJsonPath('data.vence_el', '2030-03-01T09:00:00-06:00')->json('data.id');

        $this->getJson($this->rentUrl("/pagos/{$stale}"))->assertOk()->assertJsonPath('data.estado', 'vencido')->assertJsonPath('data.vence_el', null);
        $this->platformGateway->approves();
        $this->notice('evt_rent_validity', $this->referenceOf($fresh))->assertOk();
        $this->actAs($this->owner);
        $this->getJson($this->rentUrl("/pagos/{$fresh}"))->assertOk()->assertJsonPath('data.estado', 'aprobado')->assertJsonPath('data.vence_el', null);
    }

    /** One that stayed pending past its validity expires and a new one is created, so the owner of a blocked barbershop is never trapped; only one stays pending. */
    public function test_an_old_pending_payment_expires_and_a_new_one_is_created(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $first = $this->pay()->assertCreated()->json('data.id');

        $this->clock->moveTo($this->clock->now()->modify('+30 minutes'));
        $second = $this->pay()->assertCreated()->assertJsonPath('data.estado', 'pendiente')->assertJsonPath('data.monto', 75000)->json('data.id');

        $this->assertNotSame($first, $second);
        $this->assertCount(2, $this->platformGateway->charges);
        $this->assertSame(['expired', 'pending'], $this->statuses());
        $this->actAs($this->owner);
        $this->getJson($this->rentUrl("/pagos/{$first}"))->assertOk()->assertJsonPath('data.estado', 'vencido');
        $this->assertSame(3, $this->pendingMonths());
        $this->assertNotNull($this->blockedAt());
    }

    /** An approval that arrives late for an expired payment still settles its installments that are still pending: the money was charged. */
    public function test_a_late_approved_notice_settles_an_expired_payment(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $first = $this->pay()->assertCreated()->json('data.id');
        $this->clock->moveTo($this->clock->now()->modify('+31 minutes'));
        $this->pay()->assertCreated();
        $this->platformGateway->approves();

        $this->notice('evt_late', $this->referenceOf($first))->assertOk();

        $this->assertSame(0, $this->pendingMonths());
        $this->assertNull($this->blockedAt());
        $this->assertContains('approved', $this->statuses());
        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame('approved', DB::table('rent_payments')->where('id', $first)->value('status'));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'rent_payment.settled')->count());
        $this->assertSame(0, DB::table('audit_log')->where('action', 'rent_payment.installments_already_paid')->count());
        $this->assertSame(1, DB::table('audit_log')->where('action', 'barbershop.unblocked')->count());
    }

    /** A late approval whose installments another payment already paid pays nothing twice and leaves the case in the technical record. */
    public function test_a_late_notice_with_the_installments_already_paid_does_not_duplicate(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $first = $this->pay()->assertCreated()->json('data.id');
        $this->clock->moveTo($this->clock->now()->modify('+31 minutes'));
        $second = $this->pay()->assertCreated()->json('data.id');
        $this->platformGateway->approves();
        $this->notice('evt_second', $this->referenceOf($second))->assertOk();
        $this->scopeQueriesTo($this->puraNavaja);
        $paidAt = DB::table('rent_installments')->orderBy('due_on')->pluck('updated_at')->all();

        $this->notice('evt_late', $this->referenceOf($first))->assertOk();

        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame(['paid', 'paid', 'paid', 'pending'], DB::table('rent_installments')->orderBy('due_on')->pluck('status')->all());
        $this->assertSame($paidAt, DB::table('rent_installments')->orderBy('due_on')->pluck('updated_at')->all());
        $this->assertSame('approved', DB::table('rent_payments')->where('id', $first)->value('status'));
        $this->assertNull($this->blockedAt());
        $this->assertSame(1, DB::table('audit_log')->where('action', 'barbershop.unblocked')->count());
        $overlap = DB::table('audit_log')->where('action', 'rent_payment.installments_already_paid')->get()->map(fn (object $entry): array => (array) $entry)->all();
        $this->assertCount(1, $overlap);
        $this->assertNull($overlap[0]['actor_user_id']);
        $this->assertSame($first, $overlap[0]['subject_id']);
        $this->assertEquals(['status' => ['previous' => 'expired', 'new' => 'approved'], 'installments_expected' => ['previous' => null, 'new' => 3], 'installments_paid_now' => ['previous' => null, 'new' => 0]], json_decode((string) $overlap[0]['changes'], true));
    }

    /** A failed notice for an expired payment is harmless: the payment stays expired and the installments stay pending. */
    public function test_a_late_failed_notice_changes_nothing(): void
    {
        $this->blockPuraNavaja();
        $this->platformGateway->leavesPending();
        $first = $this->pay()->assertCreated()->json('data.id');
        $this->clock->moveTo($this->clock->now()->modify('+31 minutes'));
        $this->pay()->assertCreated();
        $this->platformGateway->rejects('Card declined');
        $this->scopeQueriesTo($this->puraNavaja);
        $entries = DB::table('audit_log')->count();

        $this->notice('evt_late_failed', $this->referenceOf($first), 'payment_intent.failed')->assertOk();

        $this->scopeQueriesTo($this->puraNavaja);
        $this->assertSame('expired', DB::table('rent_payments')->where('id', $first)->value('status'));
        $this->assertSame($entries, DB::table('audit_log')->count());
        $this->assertSame(3, $this->pendingMonths());
        $this->assertNotNull($this->blockedAt());
        $this->assertSame(['expired', 'pending'], $this->statuses());
    }

    /**
     * The statuses of the rent payments of Pura Navaja, sorted.
     *
     * @return list<string>
     */
    private function statuses(): array
    {
        $this->scopeQueriesTo($this->puraNavaja);
        $statuses = DB::table('rent_payments')->pluck('status')->all();
        sort($statuses);

        return $statuses;
    }

    /**
     * Pay as the owner with a card.
     *
     * @return TestResponse<Response>
     */
    private function pay(): TestResponse
    {
        $this->actAs($this->owner);

        return $this->postJson($this->rentUrl('/pagos'), $this->cardBody());
    }

    /**
     * The body of a payment by card.
     *
     * @return array{metodo: string, token: string}
     */
    private function cardBody(): array
    {
        return ['metodo' => 'tarjeta', 'token' => self::CARD_TOKEN];
    }

    private function rentUrl(string $path = ''): string
    {
        return "/api/v1/barberias/{$this->puraNavaja}/administracion/alquiler{$path}";
    }

    private function installment(string $barbershopId, string $dueOn, string $status = 'pending'): void
    {
        $this->scopeQueriesTo($barbershopId);
        DB::table('rent_installments')->insert(['barbershop_id' => $barbershopId, 'amount' => 25000, 'due_on' => $dueOn, 'status' => $status]);
    }

    private function blockPuraNavaja(): void
    {
        DB::table('barbershops')->where('id', $this->puraNavaja)->update(['blocked_at' => '2030-03-01 00:10:00-06']);
    }

    private function blockedAt(): ?string
    {
        $value = DB::table('barbershops')->where('id', $this->puraNavaja)->value('blocked_at');

        return $value === null ? null : (string) $value;
    }

    /** The pending months of Pura Navaja as the system counts them: unpaid installments already past their due day. */
    private function pendingMonths(): int
    {
        $this->scopeQueriesTo($this->puraNavaja);

        return DB::table('rent_installments')->where('status', 'pending')->where('due_on', '<', '2030-03-01')->count();
    }

    private function rentPaymentCount(): int
    {
        $this->scopeQueriesTo($this->puraNavaja);

        return DB::table('rent_payments')->count();
    }

    /** The identifier the gateway gave to the charge of a rent payment. */
    private function referenceOf(string $payment): string
    {
        $this->scopeQueriesTo($this->puraNavaja);

        return (string) DB::table('rent_payments')->where('id', $payment)->value('provider_payment_id');
    }

    /**
     * A payment of a temporary reservation of Pura Navaja with the provider of the rent, still pending, with the reference given.
     *
     * @return array{payment: string, reservation: string}
     */
    private function reservationPayment(string $reference, string $startsAt = '2030-03-05 10:00:00-06:00'): array
    {
        $customer = $this->insertUser('Cliente '.Str::random(6));
        $this->scopeQueriesTo($this->puraNavaja);
        $membership = (string) Str::uuid7();
        DB::table('memberships')->insert(['id' => $membership, 'user_id' => $customer, 'barbershop_id' => $this->puraNavaja, 'role' => 'customer']);
        $reservation = $this->insertReservation($this->puraNavaja, $this->daniela, $this->degradado, $membership, $startsAt, 'temporary');
        $payment = (string) Str::uuid7();
        $this->scopeQueriesTo($this->puraNavaja);
        DB::table('reservations')->where('id', $reservation)->update(['expires_at' => '2030-03-01 08:30:00-06:00']);
        DB::table('payments')->insert([
            'id' => $payment, 'barbershop_id' => $this->puraNavaja, 'reservation_id' => $reservation, 'provider' => 'onvo',
            'method' => 'card', 'status' => 'pending', 'amount' => 2100, 'provider_payment_id' => $reference,
        ]);

        return ['payment' => $payment, 'reservation' => $reservation];
    }

    private function event(string $id, string $intent, string $type = 'payment_intent.succeeded'): string
    {
        return (string) json_encode([
            'id' => $id, 'object' => 'event', 'createdAt' => '2030-03-01T14:00:00Z', 'mode' => 'test', 'accountId' => 'acc_1', 'type' => $type,
            'data' => ['object' => ['object' => 'payment_intent', 'id' => $intent, 'status' => 'succeeded']],
        ]);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private function signature(string $body, string $secret = self::SECRET): string
    {
        $timestamp = $this->now();

        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    /**
     * The headers of a notice of ONVO Pay, with a signature or none.
     *
     * @return array<string, string>
     */
    private function server(?string $signature): array
    {
        return array_filter(['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_ONVO_SIGNATURE' => $signature]);
    }

    /**
     * Send a correctly signed notice of ONVO Pay.
     *
     * @return TestResponse<Response>
     */
    private function notice(string $eventId, string $reference, string $type = 'payment_intent.succeeded')
    {
        $body = $this->event($eventId, $reference, $type);

        return $this->call('POST', '/api/v1/pagos/avisos/onvo', [], [], [], $this->server($this->signature($body)), $body);
    }
}
