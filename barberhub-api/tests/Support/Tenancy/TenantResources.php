<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every resource that belongs to a barbershop. The issue that creates a table with barbershop_id or a route with
 * {barberia} adds its entry here (docs/database.md, "Cómo agregar una tabla de una barbería"); the coverage test fails
 * until it does, and the isolation test then tries the resource against a second barbershop.
 */
final class TenantResources
{
    /**
     * Routes with {barberia} that are public on purpose, written "METHOD uri" as the router lists them. They must use
     * the "barbershop:public" middleware and expose only public data.
     *
     * @var list<string>
     */
    public const array PUBLIC_ROUTES = [
        'GET api/v1/barberias/{barberia}/servicios',
        'GET api/v1/barberias/{barberia}/disponibilidad',
        'GET api/v1/archivos/barbershops/{barberia}/{carpeta}/{archivo}',
    ];

    /**
     * The routes of customer operations that create the first membership (RD-18): they use the "customer" mode of the
     * barbershop middleware and, unlike the public ones, belong to a resource.
     *
     * @var list<string>
     */
    public const array CUSTOMER_ROUTES = [
        'POST api/v1/barberias/{barberia}/reservas',
        'GET api/v1/barberias/{barberia}/mis-reservas',
        'GET api/v1/barberias/{barberia}/mis-bonos',
        'GET api/v1/barberias/{barberia}/bonos',
        'POST api/v1/barberias/{barberia}/reservas/propuesta',
        'POST api/v1/barberias/{barberia}/bonos/{bono}/compras',
        'POST api/v1/barberias/{barberia}/filas',
        'GET api/v1/barberias/{barberia}/mis-filas',
        'DELETE api/v1/barberias/{barberia}/filas/{fila}',
        'GET api/v1/barberias/{barberia}/mis-ofertas',
        'POST api/v1/barberias/{barberia}/ofertas/{oferta}/aceptacion',
        'POST api/v1/barberias/{barberia}/ofertas/{oferta}/rechazo',
    ];

    /**
     * The routes of the owner that act on the barbershop itself, whose row is the barbershop (it has no barbershop_id), so
     * no resource in the registry stands for them. They use the "barbershop" middleware and the owner role, and their
     * isolation is proved in their own tests (PaymentPolicyTest, BarbershopFeaturesTest).
     *
     * @var list<string>
     */
    public const array BARBERSHOP_ROUTES = [
        'GET api/v1/barberias/{barberia}/administracion/cobro',
        'PATCH api/v1/barberias/{barberia}/administracion/cobro',
        'GET api/v1/barberias/{barberia}/administracion/negocio',
        'PATCH api/v1/barberias/{barberia}/administracion/negocio',
        'GET api/v1/barberias/{barberia}/administracion/funciones',
        'PATCH api/v1/barberias/{barberia}/administracion/funciones',
        'POST api/v1/barberias/{barberia}/administracion/imagenes/logo',
        'POST api/v1/barberias/{barberia}/administracion/imagenes/banner',
    ];

    /**
     * The resources to cover.
     *
     * @return list<TenantResource>
     */
    public static function all(): array
    {
        return [
            // The services the owner administers (#45); the public list is above. A service is never deleted (SV-04).
            new TenantResource(
                'services',
                function (string $barbershopId): string {
                    $id = (string) Str::uuid7();
                    DB::table('services')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'name' => 'Corte clásico',
                        'duration_minutes' => 30,
                        'price' => 7000,
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/administracion/servicios',
                [TenantResource::LIST, TenantResource::UPDATE],
                ['nombre' => 'Corte moderno'],
            ),
            // The weekly schedule the owner administers (#47). Each row takes the next half hour of Monday, because two slots of a barbershop never overlap.
            new TenantResource(
                'opening_hours',
                function (string $barbershopId): string {
                    static $hour = 6;
                    $id = (string) Str::uuid7();
                    DB::table('opening_hours')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'day_of_week' => 1,
                        'opens_at' => sprintf('%02d:00', $hour),
                        'closes_at' => sprintf('%02d:30', $hour++),
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/administracion/horario',
                [TenantResource::LIST, TenantResource::DELETE],
            ),
            // The closures the owner administers (#47). Each row takes the next day, because a barbershop closes a date once.
            new TenantResource(
                'closures',
                function (string $barbershopId): string {
                    static $day = 1;
                    $id = (string) Str::uuid7();
                    DB::table('closures')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'closed_on' => sprintf('2030-01-%02d', $day++),
                        'reason' => 'Feriado',
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/administracion/cierres',
                [TenantResource::LIST, TenantResource::DELETE],
            ),
            // The absences that block the agenda of a collaborator (#101). Each row takes the next day of the first collaborator of the barbershop.
            new TenantResource(
                'collaborator_absences',
                function (string $barbershopId): string {
                    static $day = 1;
                    $id = (string) Str::uuid7();
                    DB::table('collaborator_absences')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'collaborator_id' => DB::table('collaborators')->orderBy('id')->value('id'),
                        'starts_at' => sprintf('2030-02-%02d 00:00:00-06', $day),
                        'ends_at' => sprintf('2030-02-%02d 00:00:00-06', ++$day),
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/administracion/ausencias',
                [TenantResource::LIST, TenantResource::DELETE],
            ),
            // The people the owner registers for assisted reservations (#102, CL-06): the search lists only those of the barbershop, and the
            // owner of one barbershop never sees, in the list or in the database, a client of the other. Registering one is part of the
            // reservation, served at reservas/asistida, which the reservations resource owns.
            new TenantResource(
                'assisted_clients',
                function (string $barbershopId): string {
                    $id = (string) Str::uuid7();
                    DB::table('assisted_clients')->insert(['id' => $id, 'barbershop_id' => $barbershopId, 'name' => 'Rosa Campos', 'phone' => '87440021']);

                    return $id;
                },
                'api/v1/barberias/{barberia}/clientes-asistidos',
                [TenantResource::LIST],
            ),
            // The monthly rent installments (#295). The owner reads them in the window of the rent (#307), a route that is not a collection of
            // rows, and pays them under it, so the isolation test only checks that the database hides them; the routes are the ones it owns.
            // Each row takes the next day, because a barbershop has one installment per due date.
            new TenantResource(
                'rent_installments',
                function (string $barbershopId): string {
                    static $day = 1;
                    $id = (string) Str::uuid7();
                    DB::table('rent_installments')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'amount' => 25000,
                        'due_on' => sprintf('2030-01-%02d', $day++),
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/administracion/alquiler',
                [],
            ),
            // The payment of the rent (#307, RF-59) is read at alquiler/pagos/{id}; the owner of Pura Navaja tries it against Fade Lab. The row has no
            // charge in the provider, so reading it asks nobody. Paying is the POST of the same path, which only the owner reaches and which needs a
            // gateway, so it is proved in PayRentTest. The installments it settles are served inside the payment, so the audit only proves that the
            // database hides them.
            new TenantResource(
                'rent_payments',
                function (string $barbershopId): string {
                    $id = (string) Str::uuid7();
                    DB::table('rent_payments')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'provider' => 'onvo',
                        'method' => 'card',
                        'status' => 'rejected',
                        'amount' => 25000,
                        'failure_reason' => 'Declined',
                        'created_by_user_id' => (string) Str::uuid7(),
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/administracion/alquiler/pagos',
                [TenantResource::SHOW],
            ),
            new TenantResource(
                'rent_payment_installments',
                function (string $barbershopId): string {
                    static $day = 1;
                    $installment = (string) Str::uuid7();
                    $payment = (string) Str::uuid7();
                    $id = (string) Str::uuid7();
                    DB::table('rent_installments')->insert(['id' => $installment, 'barbershop_id' => $barbershopId, 'amount' => 25000, 'due_on' => sprintf('2031-01-%02d', $day++)]);
                    DB::table('rent_payments')->insert(['id' => $payment, 'barbershop_id' => $barbershopId, 'provider' => 'onvo', 'method' => 'card', 'status' => 'pending', 'amount' => 25000, 'created_by_user_id' => (string) Str::uuid7()]);
                    DB::table('rent_payment_installments')->insert(['id' => $id, 'rent_payment_id' => $payment, 'rent_installment_id' => $installment, 'barbershop_id' => $barbershopId]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/administracion/alquiler/pagos',
                [],
            ),
            // The collaborators the owner administers (#48). A profile belongs to an account, so each row brings its own.
            new TenantResource(
                'collaborators',
                fn (string $barbershopId): string => self::createCollaborator($barbershopId),
                'api/v1/barberias/{barberia}/administracion/colaboradores',
                [TenantResource::LIST, TenantResource::SHOW, TenantResource::UPDATE],
                ['activo' => false],
            ),
            // The children of a collaborator are served inside the collaborator, so they have no route of their own: the
            // isolation test checks that the database hides them.
            new TenantResource(
                'collaborator_services',
                function (string $barbershopId): string {
                    $collaboratorId = self::createCollaborator($barbershopId);
                    $serviceId = (string) Str::uuid7();
                    DB::table('services')->insert(['id' => $serviceId, 'barbershop_id' => $barbershopId, 'name' => 'Corte infantil', 'duration_minutes' => 30, 'price' => 5000]);
                    $id = (string) Str::uuid7();
                    DB::table('collaborator_services')->insert(['id' => $id, 'barbershop_id' => $barbershopId, 'collaborator_id' => $collaboratorId, 'service_id' => $serviceId]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/administracion/colaboradores',
                [],
            ),
            ...array_map(
                fn (string $table): TenantResource => new TenantResource(
                    $table,
                    function (string $barbershopId) use ($table): string {
                        $id = (string) Str::uuid7();
                        DB::table($table)->insert([
                            'id' => $id,
                            'barbershop_id' => $barbershopId,
                            'collaborator_id' => self::createCollaborator($barbershopId),
                            'day_of_week' => 1,
                            'starts_at' => '09:00',
                            'ends_at' => '12:00',
                        ]);

                        return $id;
                    },
                    'api/v1/barberias/{barberia}/administracion/colaboradores',
                    [],
                ),
                ['collaborator_shifts', 'collaborator_breaks'],
            ),
            // The invitations of collaborators the owner administers (#100): listed and cancelled. The services of an invitation are served inside it.
            new TenantResource(
                'invitations',
                fn (string $barbershopId): string => self::createInvitation($barbershopId)[0],
                'api/v1/barberias/{barberia}/administracion/invitaciones',
                [TenantResource::LIST, TenantResource::DELETE],
            ),
            new TenantResource(
                'invitation_services',
                fn (string $barbershopId): string => self::createInvitation($barbershopId)[1],
                'api/v1/barberias/{barberia}/administracion/invitaciones',
                [],
            ),
            // The creation of #56 and "my reservations" of #57 are customer routes (in CUSTOMER_ROUTES); the listing of the staff
            // is the LIST operation, which the owner of Pura Navaja tries against Fade Lab; the detail of #58 is SHOW; the
            // cancellation of #60 is CANCEL, the closing of #61 is CLOSE (only against the other barbershop: the rows are in the future) and the reschedule of #59 is UPDATE, which moves the reservation 15 minutes.
            // The history has no route of its own (it comes inside the detail), so the audit only proves what the database hides.
            new TenantResource(
                'reservations',
                fn (string $barbershopId): string => self::createReservation($barbershopId),
                'api/v1/barberias/{barberia}/reservas',
                [TenantResource::LIST, TenantResource::SHOW, TenantResource::UPDATE, TenantResource::CANCEL, TenantResource::CLOSE],
                ['inicio' => self::reservationStart('10:15')->format(DATE_ATOM)],
                ['api/v1/barberias/{barberia}/mis-reservas'],
            ),
            new TenantResource(
                'reservation_status_history',
                function (string $barbershopId): string {
                    $id = (string) Str::uuid7();
                    DB::table('reservation_status_history')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'reservation_id' => self::createReservation($barbershopId),
                        'to_status' => 'temporary',
                        'changed_at' => '2030-03-01 08:00:00-06',
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/reservas',
                [],
            ),
            // The payment is read at pagos/{id} (#63) and refunded at pagos/{id}/reembolsos; the owner of Pura Navaja tries both against
            // Fade Lab. Paying is a route under the reservation, which the reservations resource owns. The row has no charge in the
            // provider, so reading it asks nobody. The income report (#91) adds up these rows and is served at administracion/ingresos.
            new TenantResource(
                'payments',
                function (string $barbershopId): string {
                    $id = (string) Str::uuid7();
                    DB::table('payments')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'reservation_id' => self::createReservation($barbershopId),
                        'provider' => 'onvo',
                        'method' => 'card',
                        'status' => 'pending',
                        'amount' => 2550,
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/pagos',
                [TenantResource::SHOW, TenantResource::REFUND],
                [],
                ['api/v1/barberias/{barberia}/administracion/ingresos'],
            ),
            // The vouchers (#132). The owner administers the definitions (#87) and lists the vouchers sold (#90); the purchase (#88) and
            // the customer's own list (#90) are customer routes of the purchased voucher, so they are listed as its own paths. The use
            // of the voucher arrives with #89. The covered services are served inside the definition. The withdrawal (`activo: false`)
            // is the UPDATE, and the isolation test tries it against Fade Lab.
            new TenantResource(
                'voucher_definitions',
                fn (string $barbershopId): string => self::createVoucherDefinition($barbershopId)[0],
                'api/v1/barberias/{barberia}/administracion/bonos',
                [TenantResource::LIST, TenantResource::SHOW, TenantResource::UPDATE],
                ['activo' => false],
                ['api/v1/barberias/{barberia}/bonos'],
            ),
            new TenantResource(
                'voucher_definition_services',
                fn (string $barbershopId): string => self::createVoucherDefinition($barbershopId)[1],
                'api/v1/barberias/{barberia}/administracion/bonos',
                [],
            ),
            new TenantResource(
                'purchased_vouchers',
                fn (string $barbershopId): string => self::createPurchasedVoucher($barbershopId)[0],
                'api/v1/barberias/{barberia}/administracion/bonos-vendidos',
                [TenantResource::LIST],
                [],
                ['api/v1/barberias/{barberia}/mis-bonos', 'api/v1/barberias/{barberia}/bonos/{bono}/compras'],
            ),
            new TenantResource(
                'voucher_movements',
                fn (string $barbershopId): string => self::createPurchasedVoucher($barbershopId)[1],
                'api/v1/barberias/{barberia}/administracion/bonos-vendidos',
                [],
            ),
            // The waitlist (#92). Every route of it is a customer operation, so the owner of the isolation test is refused on his own
            // barbershop and no operation is listed: the routes count as the resource's own, and the isolation of a row is proved by
            // the permission matrix (the row of another customer or barbershop answers 404) and by WaitlistTenancyTest.
            new TenantResource(
                'waitlist_entries',
                fn (string $barbershopId): string => self::createWaitlistEntry($barbershopId),
                'api/v1/barberias/{barberia}/filas',
                [],
                [],
                ['api/v1/barberias/{barberia}/mis-filas'],
            ),
            // The offers of the waitlist (#93, #94). Like the rows, every route of them is a customer operation (RF-32): the owner of the isolation
            // test is refused on his own barbershop, so no operation is listed and the routes count as the resource's own. The isolation test proves
            // that the database hides the offers of the other barbershop; the permission matrix proves that the offer of another customer or
            // barbershop answers 404, and WaitlistOffersTenancyTest the rest.
            new TenantResource(
                'waitlist_offers',
                fn (string $barbershopId): string => self::createWaitlistOffer($barbershopId),
                'api/v1/barberias/{barberia}/ofertas',
                [],
                [],
                ['api/v1/barberias/{barberia}/mis-ofertas'],
            ),
            // The reminders of the reservations (#95). They have no route: the queue leaves and sends them and nobody reads them, so the isolation
            // test only proves that the database hides the rows of the other barbershop. The path is where a read would be, and no route answers there.
            new TenantResource(
                'reservation_reminders',
                function (string $barbershopId): string {
                    $reservationId = self::createReservation($barbershopId);
                    $id = (string) Str::uuid7();
                    DB::table('reservation_reminders')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'reservation_id' => $reservationId,
                        'kind' => '24h',
                        'scheduled_for' => '2030-03-04 15:00:00-06',
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/recordatorios',
                [],
            ),
            // The technical record (#51, SE-04). It has no route: nothing reads it, so the isolation test only proves that the database
            // hides the entries of the other barbershop. The path is where a read would be, and no route answers there.
            new TenantResource(
                'audit_log',
                function (string $barbershopId): string {
                    $userId = (string) Str::uuid7();
                    $id = (string) Str::uuid7();
                    DB::table('users')->insert(['id' => $userId, 'name' => 'Ana Rojas', 'email' => "{$userId}@barberhub.test", 'password' => 'hash']);
                    DB::table('audit_log')->insert([
                        'id' => $id,
                        'barbershop_id' => $barbershopId,
                        'actor_user_id' => $userId,
                        'action' => 'barbershop.features.updated',
                        'subject_type' => 'barbershop',
                        'subject_id' => $barbershopId,
                        'changes' => '{"vouchers_enabled": {"previous": false, "new": true}}',
                    ]);

                    return $id;
                },
                'api/v1/barberias/{barberia}/administracion/auditoria',
                [],
            ),
        ];
    }

    /**
     * A Wednesday at least a week from now at the given time, in Costa Rica. Both demo barbershops open on Wednesdays, so
     * the reservation of the audit can really be moved there, inside the booking window of the real clock.
     */
    private static function reservationStart(string $time): DateTimeImmutable
    {
        $zone = new DateTimeZone('America/Costa_Rica');

        return new DateTimeImmutable('next wednesday +1 week '.$time, $zone);
    }

    /**
     * Insert a reservation with its own collaborator, service and customer in a barbershop and return its identifier. The
     * collaborator offers the service on Wednesdays from 10:00 to 18:00 and the reservation is at 10:00 on one, so it can be
     * rescheduled.
     */
    private static function createReservation(string $barbershopId): string
    {
        $serviceId = (string) Str::uuid7();
        $membershipId = (string) Str::uuid7();
        $userId = (string) Str::uuid7();
        $id = (string) Str::uuid7();
        DB::table('services')->insert(['id' => $serviceId, 'barbershop_id' => $barbershopId, 'name' => 'Degradado', 'duration_minutes' => 45, 'price' => 8500]);
        DB::table('users')->insert(['id' => $userId, 'name' => 'Ana Rojas', 'email' => "{$userId}@barberhub.test", 'password' => 'hash']);
        DB::table('memberships')->insert(['id' => $membershipId, 'user_id' => $userId, 'barbershop_id' => $barbershopId, 'role' => 'customer']);
        $collaboratorId = self::createCollaborator($barbershopId);
        DB::table('collaborator_services')->insert(['id' => (string) Str::uuid7(), 'barbershop_id' => $barbershopId, 'collaborator_id' => $collaboratorId, 'service_id' => $serviceId]);
        DB::table('collaborator_shifts')->insert(['id' => (string) Str::uuid7(), 'barbershop_id' => $barbershopId, 'collaborator_id' => $collaboratorId, 'day_of_week' => 3, 'starts_at' => '10:00', 'ends_at' => '18:00']);
        $start = self::reservationStart('10:00');
        DB::table('reservations')->insert([
            'id' => $id,
            'barbershop_id' => $barbershopId,
            'collaborator_id' => $collaboratorId,
            'service_id' => $serviceId,
            'customer_membership_id' => $membershipId,
            'status' => 'confirmed',
            'starts_at' => $start->format('Y-m-d H:i:sP'),
            'ends_at' => $start->modify('+45 minutes')->format('Y-m-d H:i:sP'),
            'blocked_until' => $start->modify('+50 minutes')->format('Y-m-d H:i:sP'),
            'price' => 8500,
            'duration_minutes' => 45,
            'cancellation_deadline_hours' => 4,
        ]);

        return $id;
    }

    /** Insert an account and its collaborator profile in a barbershop and return the identifier of the profile. */
    private static function createCollaborator(string $barbershopId): string
    {
        $userId = (string) Str::uuid7();
        $collaboratorId = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $userId, 'name' => 'Kevin Solano', 'email' => "{$userId}@barberhub.test", 'password' => 'hash']);
        DB::table('collaborators')->insert(['id' => $collaboratorId, 'barbershop_id' => $barbershopId, 'user_id' => $userId]);

        return $collaboratorId;
    }

    /**
     * Insert a pending invitation with a service, made by a member of the barbershop that the row needs to reference.
     *
     * @return array{string, string} The identifiers of the invitation and of the row of its service.
     */
    private static function createInvitation(string $barbershopId): array
    {
        $userId = (string) Str::uuid7();
        $membershipId = (string) Str::uuid7();
        $serviceId = (string) Str::uuid7();
        $invitationId = (string) Str::uuid7();
        $linkId = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $userId, 'name' => 'Dueño', 'email' => "{$userId}@barberhub.test", 'password' => 'hash']);
        DB::table('memberships')->insert(['id' => $membershipId, 'user_id' => $userId, 'barbershop_id' => $barbershopId, 'role' => 'owner']);
        DB::table('services')->insert(['id' => $serviceId, 'barbershop_id' => $barbershopId, 'name' => 'Corte infantil', 'duration_minutes' => 30, 'price' => 5000]);
        DB::table('invitations')->insert([
            'id' => $invitationId,
            'barbershop_id' => $barbershopId,
            'email' => "{$invitationId}@correo.cr",
            'token_hash' => hash('sha256', $invitationId),
            'expires_at' => '2099-01-01 00:00:00-06',
            'invited_by_membership_id' => $membershipId,
        ]);
        DB::table('invitation_services')->insert(['id' => $linkId, 'barbershop_id' => $barbershopId, 'invitation_id' => $invitationId, 'service_id' => $serviceId]);

        return [$invitationId, $linkId];
    }

    /**
     * Insert a voucher definition with its own service and the row that makes the service covered, in a barbershop.
     *
     * @return array{string, string} The identifiers of the definition and of the covered service.
     */
    private static function createVoucherDefinition(string $barbershopId): array
    {
        $serviceId = (string) Str::uuid7();
        $definitionId = (string) Str::uuid7();
        $coveredId = (string) Str::uuid7();
        DB::table('services')->insert(['id' => $serviceId, 'barbershop_id' => $barbershopId, 'name' => 'Corte clásico', 'duration_minutes' => 30, 'price' => 6000]);
        DB::table('voucher_definitions')->insert(['id' => $definitionId, 'barbershop_id' => $barbershopId, 'name' => 'Bono 5 cortes', 'sessions_count' => 5, 'price' => 30000, 'validity_days' => 90]);
        DB::table('voucher_definition_services')->insert(['id' => $coveredId, 'barbershop_id' => $barbershopId, 'voucher_definition_id' => $definitionId, 'service_id' => $serviceId]);

        return [$definitionId, $coveredId];
    }

    /** Insert a row of the waitlist of its own customer for its own service, waiting for any collaborator. */
    private static function createWaitlistEntry(string $barbershopId): string
    {
        $userId = (string) Str::uuid7();
        $membershipId = (string) Str::uuid7();
        $serviceId = (string) Str::uuid7();
        $entryId = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $userId, 'name' => 'Ana Rojas', 'email' => "{$userId}@barberhub.test", 'password' => 'hash']);
        DB::table('memberships')->insert(['id' => $membershipId, 'user_id' => $userId, 'barbershop_id' => $barbershopId, 'role' => 'customer']);
        DB::table('services')->insert(['id' => $serviceId, 'barbershop_id' => $barbershopId, 'name' => 'Corte clásico', 'duration_minutes' => 30, 'price' => 6000]);
        DB::table('waitlist_entries')->insert([
            'id' => $entryId, 'barbershop_id' => $barbershopId, 'customer_membership_id' => $membershipId, 'service_id' => $serviceId,
            'desired_date' => '2030-03-05', 'status' => 'waiting', 'joined_at' => '2030-03-01 08:00:00-06',
        ]);

        return $entryId;
    }

    /** Insert a pending offer of its own row of the line, for its own collaborator. */
    private static function createWaitlistOffer(string $barbershopId): string
    {
        $entryId = self::createWaitlistEntry($barbershopId);
        $collaboratorId = self::createCollaborator($barbershopId);
        $offerId = (string) Str::uuid7();
        DB::table('waitlist_offers')->insert([
            'id' => $offerId, 'barbershop_id' => $barbershopId, 'waitlist_entry_id' => $entryId, 'collaborator_id' => $collaboratorId,
            'starts_at' => '2030-03-05 13:00:00-06', 'ends_at' => '2030-03-05 14:05:00-06', 'expires_at' => '2030-03-05 11:15:00-06',
            'status' => 'pending', 'created_at' => '2030-03-05 11:00:00-06',
        ]);

        return $offerId;
    }

    /**
     * Insert an active voucher, bought by its own customer from its own definition, with the purchase in its record.
     *
     * @return array{string, string} The identifiers of the voucher and of the entry of its record.
     */
    private static function createPurchasedVoucher(string $barbershopId): array
    {
        $userId = (string) Str::uuid7();
        $membershipId = (string) Str::uuid7();
        $voucherId = (string) Str::uuid7();
        $movementId = (string) Str::uuid7();
        DB::table('users')->insert(['id' => $userId, 'name' => 'Ana Rojas', 'email' => "{$userId}@barberhub.test", 'password' => 'hash']);
        DB::table('memberships')->insert(['id' => $membershipId, 'user_id' => $userId, 'barbershop_id' => $barbershopId, 'role' => 'customer']);
        $definitionId = self::createVoucherDefinition($barbershopId)[0];
        DB::table('purchased_vouchers')->insert([
            'id' => $voucherId, 'barbershop_id' => $barbershopId, 'customer_membership_id' => $membershipId, 'voucher_definition_id' => $definitionId,
            'name' => 'Bono 5 cortes', 'price' => 30000, 'sessions_count' => 5, 'validity_days' => 90, 'status' => 'active',
            'activated_at' => '2030-03-01 08:00:00-06', 'expires_at' => '2030-05-30 08:00:00-06', 'remaining_sessions' => 5,
        ]);
        DB::table('voucher_movements')->insert(['id' => $movementId, 'barbershop_id' => $barbershopId, 'purchased_voucher_id' => $voucherId, 'type' => 'purchase', 'sessions_delta' => 5]);

        return [$voucherId, $movementId];
    }
}
