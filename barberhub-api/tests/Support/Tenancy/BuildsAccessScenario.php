<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Reservations\SeedsBookableBarbershops;
use Tests\Support\Reservations\SeedsReservations;
use Tests\Support\Vouchers\SeedsVouchers;
use Tests\Support\Waitlist\SeedsWaitlist;

/**
 * The two barbershops and the people of the permission tests (RF-42). Pura Navaja has its owner, the collaborators Daniela
 * and Kevin, and the customers Ana and Luis; Ana holds a reservation with Daniela and its payment. Fade Lab has its own owner,
 * the collaborator Mauricio and the customer Bea, with a reservation and a payment of their own. It builds on the barbershops
 * of the availability tests (SeedsBookableBarbershops). Requests go out with a real Sanctum token of each person.
 */
trait BuildsAccessScenario
{
    use SeedsBookableBarbershops;
    use SeedsReservations;
    use SeedsVouchers;
    use SeedsWaitlist;

    /** @var array<string, string> Account of each actor of AccessMatrix::ACTORS, but the anonymous one. */
    private array $accounts = [];

    /** @var array<string, string> Token of each actor with a session. */
    private array $tokens = [];

    /** @var array<string, string> The resources of the scenario by the name of the route parameter. */
    private array $resources = [];

    /** @var array<string, string> The resources of Fade Lab by the name of the route parameter. */
    private array $foreignResources = [];

    private string $ana;

    private string $anaMembership;

    private string $luis;

    private string $luisMembership;

    private string $bea;

    /** Build both barbershops, their people and their resources, and forbid any request to a provider. */
    protected function buildAccessScenario(): void
    {
        Http::preventStrayRequests();
        $this->seedBookableBarbershops();

        $this->scopeQueriesTo($this->puraNavaja);
        [$this->ana, $this->anaMembership] = $this->insertCustomer($this->puraNavaja, 'Ana Rojas');
        [$this->luis, $this->luisMembership] = $this->insertCustomer($this->puraNavaja, 'Luis Mora');
        $reservation = $this->insertReservation($this->puraNavaja, $this->daniela, $this->degradado, $this->anaMembership, self::TUESDAY_TEN);
        $this->resources = [
            'reserva' => $reservation,
            'pago' => $this->insertPayment($this->puraNavaja, $reservation),
            'servicio' => $this->degradado,
            'colaborador' => $this->daniela,
            'franja' => (string) DB::table('opening_hours')->value('id'),
            'cierre' => $this->insertClosure($this->puraNavaja),
            'ausencia' => $this->insertAbsence($this->puraNavaja, $this->daniela),
            'invitacion' => $this->insertInvitation($this->puraNavaja),
            'bono' => $this->insertVoucherDefinition($this->puraNavaja, [$this->degradado]),
            'fila' => $this->insertWaitlistEntry($this->puraNavaja, $this->anaMembership, $this->degradado),
            'oferta' => $this->insertLostOffer($this->puraNavaja, $this->anaMembership, $this->degradado, $this->daniela),
            'pago_alquiler' => $this->insertRentPayment($this->puraNavaja, $this->owner),
            // The barbershop that the operator reads in the detail of the platform: it is not the one of the URL, it is the resource.
            'inquilino' => $this->puraNavaja,
        ];
        $danielaAccount = (string) DB::table('collaborators')->where('id', $this->daniela)->value('user_id');
        $kevinAccount = (string) DB::table('collaborators')->where('id', $this->kevin)->value('user_id');

        $this->scopeQueriesTo($this->fadeLab);
        $foreignOwner = $this->insertUser('Dueño de Fade Lab');
        $this->grantRole($foreignOwner, $this->fadeLab, 'owner');
        [$this->bea, $beaMembership] = $this->insertCustomer($this->fadeLab, 'Bea Mora');
        $foreignReservation = $this->insertReservation($this->fadeLab, $this->mauricio, $this->corte, $beaMembership, self::TUESDAY_TEN, minutes: 30);
        $this->foreignResources = [
            'reserva' => $foreignReservation,
            'pago' => $this->insertPayment($this->fadeLab, $foreignReservation),
            'servicio' => $this->corte,
            'colaborador' => $this->mauricio,
            'franja' => (string) DB::table('opening_hours')->value('id'),
            'cierre' => $this->insertClosure($this->fadeLab),
            'ausencia' => $this->insertAbsence($this->fadeLab, $this->mauricio),
            'invitacion' => $this->insertInvitation($this->fadeLab),
            'bono' => $this->insertVoucherDefinition($this->fadeLab, [$this->corte]),
            'fila' => $this->insertWaitlistEntry($this->fadeLab, $beaMembership, $this->corte),
            'oferta' => $this->insertLostOffer($this->fadeLab, $beaMembership, $this->corte, $this->mauricio),
            'pago_alquiler' => $this->insertRentPayment($this->fadeLab, $foreignOwner),
            'inquilino' => $this->fadeLab,
        ];
        $mauricioAccount = (string) DB::table('collaborators')->where('id', $this->mauricio)->value('user_id');
        $this->scopeQueriesTo(null);

        // The platform operator is an account with the mark and no membership at all (PL-01).
        $operator = $this->insertUser('Operadora de plataforma');
        DB::table('users')->where('id', $operator)->update(['is_platform_operator' => true]);

        $this->accounts = [
            'customer' => $this->ana,
            'other_customer' => $this->luis,
            'collaborator' => $kevinAccount,
            'assigned_collaborator' => $danielaAccount,
            'owner' => $this->owner,
            'foreign_owner' => $foreignOwner,
            'foreign_collaborator' => $mauricioAccount,
            'platform_operator' => $operator,
        ];
        $this->tokens = array_map(fn (string $id): string => UserModel::query()->findOrFail($id)->createToken('prueba')->plainTextToken, $this->accounts);
    }

    /**
     * Send a request as one of the actors of the matrix; the anonymous one has no session.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function sendAs(string $actor, string $method, string $uri, array $payload = [], array $headers = []): TestResponse
    {
        // The guard remembers the person of the last request; each request here has its own.
        $this->app->make('auth')->forgetGuards();
        $this->flushHeaders();

        if (isset($this->tokens[$actor])) {
            $this->withToken($this->tokens[$actor]);
        }

        return $this->withHeaders($headers)->json($method, $uri, $payload);
    }

    /**
     * The address of a route of the matrix for a barbershop, with the resources of the scenario in its parameters.
     *
     * @param  array<string, string>  $resources
     */
    private function addressOf(string $template, string $barbershopId, array $resources): string
    {
        $uri = '/'.str_replace('{barberia}', $barbershopId, $template);

        foreach ($resources as $parameter => $id) {
            $uri = str_replace('{'.$parameter.'}', $id, $uri);
        }

        return $uri;
    }

    /**
     * The same resources with identifiers that exist nowhere.
     *
     * @return array<string, string>
     */
    private function missingResources(): array
    {
        return array_map(fn (): string => (string) Str::uuid7(), $this->resources);
    }

    /** Insert a pending payment of a reservation and return its identifier. It has no charge in the provider, so reading it asks nobody. */
    private function insertPayment(string $barbershopId, string $reservationId): string
    {
        $id = (string) Str::uuid7();
        $this->scopeQueriesTo($barbershopId);
        DB::table('payments')->insert([
            'id' => $id,
            'barbershop_id' => $barbershopId,
            'reservation_id' => $reservationId,
            'provider' => 'onvo',
            'method' => 'card',
            'status' => 'pending',
            'amount' => 2100,
        ]);

        return $id;
    }

    /**
     * Insert an overdue installment of the rent and the payment pending that settles it, and return the identifier of the payment. It has no charge in
     * the provider, so reading it asks nobody, and paying finds it open and returns it without charging.
     */
    private function insertRentPayment(string $barbershopId, string $ownerId): string
    {
        $installment = (string) Str::uuid7();
        $id = (string) Str::uuid7();
        $this->scopeQueriesTo($barbershopId);
        DB::table('rent_installments')->insert(['id' => $installment, 'barbershop_id' => $barbershopId, 'amount' => 25000, 'due_on' => '2026-09-10', 'status' => 'pending']);
        DB::table('rent_payments')->insert([
            'id' => $id,
            'barbershop_id' => $barbershopId,
            'provider' => 'onvo',
            'method' => 'card',
            'status' => 'pending',
            'amount' => 25000,
            'created_by_user_id' => $ownerId,
            // Just created at the instant of the scenario (the clock of the tests), so it is not stale and paying returns it.
            'created_at' => '2030-03-01 07:59:00-06',
        ]);
        DB::table('rent_payment_installments')->insert(['rent_payment_id' => $id, 'rent_installment_id' => $installment, 'barbershop_id' => $barbershopId]);

        return $id;
    }

    private function insertInvitation(string $barbershopId): string
    {
        $id = (string) Str::uuid7();
        $this->scopeQueriesTo($barbershopId);
        DB::table('invitations')->insert([
            'id' => $id,
            'barbershop_id' => $barbershopId,
            'email' => 'invitada-'.substr($id, -6).'@correo.cr',
            'token_hash' => hash('sha256', $id),
            'expires_at' => '2099-01-01 00:00:00-06',
            'invited_by_membership_id' => (string) DB::table('memberships')->where('barbershop_id', $barbershopId)->where('role', 'owner')->value('id'),
        ]);

        return $id;
    }

    private function insertAbsence(string $barbershopId, string $collaboratorId): string
    {
        $id = (string) Str::uuid7();
        $this->scopeQueriesTo($barbershopId);
        DB::table('collaborator_absences')->insert([
            'id' => $id, 'barbershop_id' => $barbershopId, 'collaborator_id' => $collaboratorId,
            'starts_at' => '2030-04-01 00:00:00-06', 'ends_at' => '2030-04-02 00:00:00-06', 'reason' => 'Vacaciones',
        ]);

        return $id;
    }

    private function insertClosure(string $barbershopId): string
    {
        $id = (string) Str::uuid7();
        $this->scopeQueriesTo($barbershopId);
        DB::table('closures')->insert(['id' => $id, 'barbershop_id' => $barbershopId, 'closed_on' => '2030-04-01', 'reason' => 'Feriado']);

        return $id;
    }

    /**
     * An offer of a customer that is past its 15 minutes, with the row it was made to, which keeps the offered state: the owner of the offer reaches it
     * and the rule that refuses an answer after the time answers, so the matrix does not book or move anything (LE-04, LE-05).
     */
    private function insertLostOffer(string $barbershopId, string $membershipId, string $serviceId, string $collaboratorId): string
    {
        $entryId = $this->insertWaitlistEntry($barbershopId, $membershipId, $serviceId, date: '2030-03-06', status: 'offered');
        $id = (string) Str::uuid7();
        DB::table('waitlist_offers')->insert([
            'id' => $id, 'barbershop_id' => $barbershopId, 'waitlist_entry_id' => $entryId, 'collaborator_id' => $collaboratorId,
            'starts_at' => '2030-03-06 10:00:00-06', 'ends_at' => '2030-03-06 10:50:00-06', 'expires_at' => '2020-01-01 08:15:00-06',
            'status' => 'pending', 'created_at' => '2020-01-01 08:00:00-06',
        ]);

        return $id;
    }

    /**
     * Every row that matters of both barbershops, as each one sees it, to compare before and after a refused request.
     *
     * @return array<string, string>
     */
    private function fingerprint(): array
    {
        $fingerprint = [];

        foreach ([$this->puraNavaja, $this->fadeLab] as $barbershopId) {
            $this->scopeQueriesTo($barbershopId);

            foreach (['reservations', 'reservation_status_history', 'payments', 'services', 'collaborators', 'collaborator_services', 'collaborator_shifts', 'closures', 'collaborator_absences', 'assisted_clients', 'opening_hours', 'waitlist_entries', 'waitlist_offers', 'rent_installments', 'rent_payments'] as $table) {
                $fingerprint["{$barbershopId} {$table}"] = md5((string) json_encode(DB::table($table)->orderBy('id')->get()));
            }
        }

        $this->scopeQueriesTo(null);

        foreach (['barbershops', 'memberships', 'users'] as $table) {
            $fingerprint[$table] = md5((string) json_encode(DB::table($table)->orderBy('id')->get()));
        }

        return $fingerprint;
    }

    /**
     * The body that lets a request reach the check of its resource: the validation of the body comes before it.
     *
     * @return array<string, mixed>
     */
    private function payloadOf(string $key): array
    {
        return match (true) {
            str_starts_with($key, 'PATCH ') && str_ends_with($key, '/reservas/{reserva}') => ['inicio' => '2030-03-05T14:00:00-06:00'],
            str_ends_with($key, '/reservas/{reserva}/cierre') => ['estado' => 'atendida'],
            str_ends_with($key, '/reservas/{reserva}/pagos'), str_ends_with($key, '/administracion/alquiler/pagos') => ['metodo' => 'tarjeta', 'token' => 'pm_test_1'],
            str_ends_with($key, '/administracion/ingresos') => ['desde' => '2030-03-01', 'hasta' => '2030-03-31'],
            default => [],
        };
    }

    /**
     * An answer without the identifier of the request, which is different each time.
     *
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private function problemOf(TestResponse $response): array
    {
        $problem = (array) $response->json();
        unset($problem['instance']);

        return $problem;
    }
}
