<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Src\Shared\Domain\ValueObjects\BlockedAccess;

/**
 * The permission matrix of the API (RF-42): every route with what it demands and what each kind of person gets. A route that
 * is not here fails the guard test, so a new route cannot reach the CI without its rule. docs/permissions.md shows the same list.
 */
final class AccessMatrix
{
    /** The people that try every route, in the order of the outcomes below. */
    public const array ACTORS = ['anonymous', 'customer', 'other_customer', 'collaborator', 'assigned_collaborator', 'owner', 'foreign_owner', 'foreign_collaborator', 'platform_operator'];

    /** A request that gets through the authorization (it may still fail later on its body or the state of the resource). */
    public const string OK = 'ok';

    /** A request that gets through and answers an empty list of data. */
    public const string EMPTY = 'empty';

    // Profiles of outcomes, one answer per actor in the order of ACTORS: a status, OK or EMPTY.
    public const string AUTHENTICATED = 'authenticated';

    public const string OWNER_ONLY = 'owner-only';

    public const string STAFF_AGENDA = 'staff-agenda';

    public const string CUSTOMER_OWN = 'customer-own';

    public const string OWNER_OR_CUSTOMER_OWN = 'owner-or-customer-own';

    public const string RESERVATION_DETAIL = 'reservation-detail';

    public const string OWNER_OR_ASSIGNED_COLLABORATOR = 'owner-or-assigned-collaborator';

    public const string CUSTOMER_OWN_LOST = 'customer-own-lost';

    public const string FIRST_USE = 'first-use';

    public const string FIRST_USE_LIST = 'first-use-list';

    public const string OPERATOR_ONLY = 'operator-only';

    /**
     * What each actor gets in each profile. "customer" is the person that owns the resource (Ana), "other_customer" another
     * customer of the same barbershop, "collaborator" one that does not hold the reservation, "assigned_collaborator" the
     * one that does, and the two "foreign" ones belong to another barbershop and have no role in this one (UP-06). The "platform_operator"
     * has no membership in any barbershop and never gets one (PL-01): in a route of a barbershop they get the 404 of anyone without a role.
     *
     * @var array<string, list<int|string>>
     */
    public const array OUTCOMES = [
        //                           anon  cust  other  collab assigned owner  f.own  f.col  oper
        self::AUTHENTICATED => [401, self::OK, self::OK, self::OK, self::OK, self::OK, self::OK, self::OK, self::OK],
        self::OWNER_ONLY => [401, 403, 403, 403, 403, self::OK, 404, 404, 404],
        self::STAFF_AGENDA => [401, 403, 403, self::OK, self::OK, self::OK, 404, 404, 404],
        self::CUSTOMER_OWN => [401, self::OK, 404, 403, 403, 403, 404, 404, 404],
        self::OWNER_OR_CUSTOMER_OWN => [401, self::OK, 404, 403, 403, self::OK, 404, 404, 404],
        // The offer of the scenario is past its 15 minutes, so its owner reaches it and the business rule answers 409 `oferta-vencida`: the success is proved by the tests of the offers.
        self::CUSTOMER_OWN_LOST => [401, 409, 404, 403, 403, 403, 404, 404, 404],
        self::RESERVATION_DETAIL => [401, self::OK, 404, 404, self::OK, self::OK, 404, 404, 404],
        self::OWNER_OR_ASSIGNED_COLLABORATOR => [401, 403, 403, 404, self::OK, self::OK, 404, 404, 404],
        self::FIRST_USE => [401, self::OK, self::OK, 403, 403, 403, self::OK, self::OK, 404],
        self::FIRST_USE_LIST => [401, self::OK, self::OK, 403, 403, 403, self::EMPTY, self::EMPTY, 404],
        // Only the platform operator gets in; every role of a barbershop is refused with 403 (RF-55).
        self::OPERATOR_ONLY => [401, 403, 403, 403, 403, 403, 403, 403, self::OK],
    ];

    /** The three roles of a barbershop (UP-01). */
    private const array ALL_ROLES = ['owner', 'collaborator', 'customer'];

    private const string BASE = 'api/v1/barberias/{barberia}';

    /**
     * The rule of every route, keyed "METHOD uri" as the router writes it (HEAD left out).
     *
     * @return array<string, RouteRule>
     */
    public static function rules(): array
    {
        $admin = static fn (string $note = 'Administración de la barbería: solo su dueño.'): RouteRule => RouteRule::role(['owner'], self::OWNER_ONLY, $note);
        $base = self::BASE;

        return [
            // Public on purpose.
            'GET api/v1' => RouteRule::public('Índice de la API: nombre y versión, sin datos de nadie.'),
            'POST api/v1/cuentas' => RouteRule::public('Registro de cliente (RF-01): todavía no hay sesión.'),
            'POST api/v1/tokens' => RouteRule::public('Inicio de sesión: entrega el token; limita los intentos (SE-05).'),
            'POST api/v1/contrasena/recuperacion' => RouteRule::public('Solicitud del enlace para restablecer la contraseña (RF-41): todavía no hay sesión; responde igual exista o no el correo y limita 5 solicitudes por hora por correo y por dirección (SE-06).'),
            'POST api/v1/contrasena/restablecimiento' => RouteRule::public('Restablece la contraseña con el enlace del correo (RF-41): todavía no hay sesión; el token es de un solo uso y vence a los 60 minutos (SE-06).'),
            'POST api/v1/invitaciones/consulta' => RouteRule::public('Dice qué barbería invita y si el correo ya tiene cuenta (RF-06): todavía no hay sesión; solo quien tiene el enlace del correo la usa y no lo gasta. La barbería sale del propio enlace, que la base de datos localiza con `locate_invitation_of_link`, nunca del cuerpo. Un enlace desconocido, vencido, usado o cancelado responde igual (UP-04). 10 por minuto por dirección.'),
            'POST api/v1/invitaciones/aceptacion' => RouteRule::public('Acepta la invitación de un colaborador (RF-06): todavía no hay sesión; el token es de un solo uso y vence a los 7 días (UP-04). Crea la cuenta con la contraseña que la persona eligió (SE-07) o, si el correo ya tiene cuenta, le asigna el rol sin cambiar su contraseña; un correo con rol en esa barbería recibe 409 (UP-07). 10 por minuto por dirección.'),
            'GET api/v1/enlaces/{enlace}' => RouteRule::public('Portada de la barbería por su enlace público (MT-07, RD-18): datos públicos (MT-09).'),
            'GET api/v1/directorio' => RouteRule::public('Directorio de las barberías que eligieron aparecer (RF-54, MT-10): solo nombre, ciudad, logo y enlace (MT-09).'),
            "GET {$base}/servicios" => RouteRule::public('Servicios activos de una barbería antes de tener sesión (RD-18).', scoped: true)->whenBlocked(BlockedAccess::Closed),
            'GET api/v1/archivos/barbershops/{barberia}/{carpeta}/{archivo}' => RouteRule::public('Logo, banner e imágenes de servicios de una barbería (MT-05, MT-08, SV-07): son datos públicos; la carpeta sale de la barbería de la ruta, así que no sirve archivos de otra.', scoped: true)->whenBlocked(BlockedAccess::Always),
            "GET {$base}/disponibilidad" => RouteRule::public('Espacios libres antes de tener sesión (RD-18).', scoped: true)->whenBlocked(BlockedAccess::Closed),
            'POST api/v1/pagos/avisos/onvo' => RouteRule::public('Aviso de ONVO Pay (RF-22): sin sesión; el origen se verifica con la firma del proveedor.'),
            'POST api/v1/pagos/avisos/paypal' => RouteRule::public('Aviso de PayPal (RF-22): sin sesión; el origen se verifica con la firma del proveedor.'),
            'GET api/v1/pagos/retorno' => RouteRule::public('Retorno de la pasarela: no pertenece a una barbería y no cambia nada.'),
            'GET salud' => RouteRule::public('Salud del servicio para el monitoreo: sin datos.'),
            'GET docs/api' => RouteRule::public('Documentación de la API (Scramble): describe el contrato, sin datos.'),
            'GET docs/api.json' => RouteRule::public('Contrato OpenAPI (Scramble): describe el contrato, sin datos.'),
            'GET _scramble/dev-tools/devtools.js' => RouteRule::public('Recurso de la documentación (Scramble).', conditional: true),
            'GET storage/{path}' => RouteRule::public('Disco local del framework: solo sirve URL firmadas.', conditional: true),
            'PUT storage/{path}' => RouteRule::public('Disco local del framework: solo recibe URL firmadas.', conditional: true),

            // Of the platform, not of a barbershop (ADR 0013).
            'GET api/v1/plataforma/cuenta' => RouteRule::operator('Cuenta del operador de plataforma (RF-55, PL-01): solo la abre una cuenta marcada como operador; dueño, colaborador y cliente reciben 403 `prohibido`. No lleva barbería.'),
            'POST api/v1/plataforma/barberias' => RouteRule::operator('Registrar una barbería y su dueño (RF-01, PL-02): solo el operador de plataforma; dueño, colaborador y cliente reciben 403 `prohibido`. Es la única ruta que registra una barbería y no lleva barbería: todavía no existe.'),
            'GET api/v1/plataforma/barberias' => RouteRule::operator('Listar las barberías con su estado, su dueño y sus meses pendientes (RF-56, PL-03): solo el operador de plataforma; dueño, colaborador y cliente reciben 403 `prohibido`. No lleva barbería: lee todas con funciones de solo lectura que no devuelven servicios, reservas, pagos, bonos, clientes ni colaboradores.'),
            'GET api/v1/plataforma/barberias/{inquilino}' => RouteRule::operator('Detalle de una barbería con sus cuotas de alquiler (RF-56, PL-03): solo el operador de plataforma; dueño, colaborador y cliente reciben 403 `prohibido`, aunque sea su propia barbería. El identificador va en `{inquilino}` y no en `{barberia}`: el operador no actúa dentro de una barbería y ningún middleware de barbería lo lee.'),
            'GET monitoreo' => RouteRule::platform('Panel de monitoreo (RNF-15, #118): solo lectura, con su propia autenticación básica de plataforma; un rol de barbería no abre nada y, sin el secreto configurado, responde 404.'),

            // A session and nothing more: the data are the person's own.
            'GET api/v1/mis-barberias' => RouteRule::authenticated('Barberías de la persona con su rol: nunca otras (UP-08, RF-43).'),
            'GET api/v1/cuenta' => RouteRule::authenticated('Datos de la propia cuenta y si la contraseña es temporal (RF-45, UP-04); es de las pocas rutas que una contraseña temporal permite.'),
            'PUT api/v1/cuenta' => RouteRule::authenticated('Corrige nombre, teléfono y correo de la propia cuenta (RF-45, CL-03): nunca la de otra persona.'),
            'PUT api/v1/cuenta/contrasena' => RouteRule::authenticated('Cambia la contraseña de la propia cuenta (RF-40); es de las pocas rutas que una contraseña temporal permite (UP-04).'),
            'GET api/v1/cuenta/avisos' => RouteRule::authenticated('Preferencias de avisos de la propia cuenta: si recibe los recordatorios por correo (RF-47, NO-10); es de la persona, de cualquier rol o sin ninguno, y no lleva barbería.'),
            'PUT api/v1/cuenta/avisos' => RouteRule::authenticated('Activa o desactiva los recordatorios por correo de la propia cuenta (RF-47, NO-10): nunca los de otra persona; la confirmación y los demás avisos no se pueden desactivar.'),
            'DELETE api/v1/tokens' => RouteRule::authenticated('Cierra todas las sesiones de la persona.'),
            'DELETE api/v1/tokens/actual' => RouteRule::authenticated('Cierra la sesión actual de la persona.'),
            'POST api/v1/tiempo-real/autorizacion' => RouteRule::authenticated('Autoriza la suscripción a un canal privado en vivo (RF-36, RF-35): el rol en la barbería sale del nombre del canal y lo decide el caso de uso (dueño: la agenda de la barbería; colaborador: la suya), con 404 sin rol y 403 con rol insuficiente (CO-04, UP-06); el canal de una persona (`usuario.{usuario}`, sus ofertas) es solo de ella, y el de otra, 404.'),

            // Customer operations that create the first membership (RD-18, UP-09).
            "POST {$base}/reservas" => RouteRule::firstUse(self::FIRST_USE, 'Reservar crea el rol de cliente; dueño y colaborador reciben 403.')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/reservas/propuesta" => RouteRule::firstUse(self::FIRST_USE, 'Propuesta de IA (RF-37): no crea nada; dueño y colaborador reciben 403.')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/mis-reservas" => RouteRule::firstUse(self::FIRST_USE_LIST, 'Lectura de lo propio (CL-04): sin rol, lista vacía.')->whenBlocked(BlockedAccess::CustomerOwn),
            "GET {$base}/mis-bonos" => RouteRule::firstUse(self::FIRST_USE_LIST, 'Lectura de lo propio (RF-29, CL-04): sin rol, lista vacía.')->whenBlocked(BlockedAccess::CustomerOwn),
            "GET {$base}/bonos" => RouteRule::firstUse(self::FIRST_USE, 'Bonos a la venta con sus servicios (RF-27, UP-09): sin rol pasa y no se crea membresía; dueño y colaborador reciben 403.')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/bonos/{bono}/compras" => RouteRule::firstUse(self::FIRST_USE, 'Comprar un bono crea el rol de cliente en la misma transacción (RF-27, UP-09); dueño y colaborador reciben 403.')->whenBlocked(BlockedAccess::Closed),

            // The waitlist (RF-30, RD-18, UP-09, CL-04).
            "POST {$base}/filas" => RouteRule::firstUse(self::FIRST_USE, 'Anotarse crea el rol de cliente en la misma transacción (RF-30, UP-09); dueño y colaborador reciben 403.')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/mis-filas" => RouteRule::firstUse(self::FIRST_USE_LIST, 'Lectura de lo propio (RF-30, CL-04): sin rol, lista vacía.')->whenBlocked(BlockedAccess::CustomerOwn),
            "GET {$base}/mis-ofertas" => RouteRule::firstUse(self::FIRST_USE_LIST, 'Lectura de lo propio (RF-32, CL-04): sin rol, lista vacía.')->whenBlocked(BlockedAccess::CustomerOwn),
            "POST {$base}/ofertas/{oferta}/aceptacion" => RouteRule::firstUse(self::CUSTOMER_OWN_LOST, 'Solo el cliente acepta su propia oferta (RF-32); la de otra persona, la inexistente y quien no tiene rol responden 404 (CL-04); dueño y colaborador reciben 403. La oferta del escenario está vencida: 409 `oferta-vencida`.')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/ofertas/{oferta}/rechazo" => RouteRule::firstUse(self::CUSTOMER_OWN_LOST, 'Solo el cliente rechaza su propia oferta (RF-32); la de otra persona, la inexistente y quien no tiene rol responden 404 (CL-04); dueño y colaborador reciben 403. La oferta del escenario está vencida: 409 `oferta-vencida`.')->whenBlocked(BlockedAccess::CustomerOwn),
            "DELETE {$base}/filas/{fila}" => RouteRule::firstUse(self::CUSTOMER_OWN, 'Solo el cliente sale de su propia fila; la de otra persona, la inexistente y quien no tiene rol responden 404 (CL-04); dueño y colaborador reciben 403.')->whenBlocked(BlockedAccess::CustomerOwn),

            // Reservations.
            "POST {$base}/reservas/asistida" => $admin('Reserva asistida (RF-12, UP-03): solo el dueño registra una reserva para una persona sin cuenta; colaborador y cliente reciben 403.')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/clientes-asistidos" => $admin('Búsqueda de clientes asistidos (RF-12, CL-06): solo el dueño, solo los de su barbería.')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/reservas" => RouteRule::owned(['owner', 'collaborator'], self::STAFF_AGENDA, 'El dueño ve la agenda de todos; un colaborador solo la suya (CO-04).')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/reservas/{reserva}" => RouteRule::owned(self::ALL_ROLES, self::RESERVATION_DETAIL, 'Cliente: solo las suyas; colaborador: solo las de su agenda; dueño: cualquiera de su barbería (UP-02, CO-04, CL-04).')->whenBlocked(BlockedAccess::CustomerOwn),
            "PATCH {$base}/reservas/{reserva}" => RouteRule::owned(['owner', 'customer'], self::OWNER_OR_CUSTOMER_OWN, 'El cliente reprograma la suya; el dueño, cualquiera de su barbería.')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/reservas/{reserva}/cancelacion" => RouteRule::owned(['owner', 'customer'], self::OWNER_OR_CUSTOMER_OWN, 'El cliente cancela la suya; el dueño, cualquiera de su barbería.')->whenBlocked(BlockedAccess::CustomerOwn),
            "POST {$base}/reservas/{reserva}/cierre" => RouteRule::owned(['owner', 'collaborator'], self::OWNER_OR_ASSIGNED_COLLABORATOR, 'El colaborador marca atendida o ausente solo las de su agenda; el dueño, cualquiera de su barbería (RF-18, CO-05). El cliente recibe 403.')->whenBlocked(BlockedAccess::Closed),

            // Payments.
            "POST {$base}/reservas/{reserva}/pagos" => RouteRule::owned(['customer'], self::CUSTOMER_OWN, 'Solo el cliente paga su propia reserva.')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/pagos/{pago}" => RouteRule::owned(['owner', 'customer'], self::OWNER_OR_CUSTOMER_OWN, 'El cliente lee los pagos de sus reservas y de sus bonos; el dueño, cualquiera de su barbería; el colaborador no (CO-04).')->whenBlocked(BlockedAccess::CustomerOwn),
            "POST {$base}/pagos/{pago}/reembolsos" => RouteRule::role(['owner'], self::OWNER_ONLY, 'Solo el dueño devuelve dinero (PA-08). El pago de un bono no se reembolsa (BO-07).')->whenBlocked(BlockedAccess::Closed),

            // The rent (RF-59, PL-06): only the owner, and also while the barbershop is blocked, which is what the block leaves open (PL-08).
            "GET {$base}/administracion/alquiler" => $admin('Alquiler de la barbería: cuotas y meses pendientes; solo su dueño, también con la barbería bloqueada (RF-59, PL-06, PL-08). El operador no entra: ve el estado del alquiler por la ruta de la plataforma, sin medio de pago.')->whenBlocked(BlockedAccess::OwnerRent),
            "POST {$base}/administracion/alquiler/pagos" => $admin('Pagar el alquiler: solo el dueño de la barbería, por la pasarela de la plataforma (RF-59, PL-06); colaborador y cliente reciben 403, y 409 `barberia-bloqueada` si está bloqueada. El pago pendiente que ya exista se devuelve sin cobrar otra vez.')->whenBlocked(BlockedAccess::OwnerRent),
            "GET {$base}/administracion/alquiler/pagos/{pago_alquiler}" => $admin('Estado de un pago de alquiler: solo el dueño de la barbería y solo de la suya (RF-59); no consulta a la pasarela. Uno de otra barbería responde 404.')->whenBlocked(BlockedAccess::OwnerRent),

            // Administration of the barbershop: only its owner.
            "GET {$base}/administracion/cobro" => $admin('Política de cobro: solo el dueño (UP-03).')->whenBlocked(BlockedAccess::Closed),
            "PATCH {$base}/administracion/cobro" => $admin('Política de cobro: solo el dueño (UP-03).')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/negocio" => $admin('Datos del negocio: solo el dueño (MT-09).')->whenBlocked(BlockedAccess::Closed),
            "PATCH {$base}/administracion/negocio" => $admin('Datos del negocio: solo el dueño (MT-09).')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/funciones" => $admin('Activación de bonos, lista de espera y aparición en el directorio: solo el dueño (RF-09, RF-54, UP-03).')->whenBlocked(BlockedAccess::Closed),
            "PATCH {$base}/administracion/funciones" => $admin('Activación de bonos, lista de espera y aparición en el directorio: solo el dueño (RF-09, RF-54, UP-03).')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/imagenes/logo" => $admin('Logo de la barbería: solo el dueño lo sube o lo reemplaza (RF-46, MT-09).')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/imagenes/banner" => $admin('Banner de la barbería: solo el dueño lo sube o lo reemplaza (RF-46, MT-09).')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/servicios/{servicio}/imagen" => $admin('Imagen de un servicio: solo el dueño la sube o la reemplaza (RF-46, SV-07).')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/servicios" => $admin()->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/servicios" => $admin()->whenBlocked(BlockedAccess::Closed),
            "PATCH {$base}/administracion/servicios/{servicio}" => $admin()->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/horario" => $admin()->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/horario" => $admin()->whenBlocked(BlockedAccess::Closed),
            "DELETE {$base}/administracion/horario/{franja}" => $admin()->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/cierres" => $admin()->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/cierres" => $admin()->whenBlocked(BlockedAccess::Closed),
            "DELETE {$base}/administracion/cierres/{cierre}" => $admin()->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/ausencias" => $admin('Bloqueos de agenda: solo el dueño los ve, los crea y los quita (RF-07).')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/ausencias" => $admin()->whenBlocked(BlockedAccess::Closed),
            "DELETE {$base}/administracion/ausencias/{ausencia}" => $admin()->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/colaboradores" => $admin()->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/colaboradores" => $admin()->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/colaboradores/mi-perfil" => $admin()->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/colaboradores/{colaborador}" => $admin()->whenBlocked(BlockedAccess::Closed),
            "PATCH {$base}/administracion/colaboradores/{colaborador}" => $admin()->whenBlocked(BlockedAccess::Closed),
            "PUT {$base}/administracion/colaboradores/{colaborador}/servicios" => $admin()->whenBlocked(BlockedAccess::Closed),
            "PUT {$base}/administracion/colaboradores/{colaborador}/horario" => $admin()->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/invitaciones" => $admin('Invitaciones de colaboradores: solo el dueño las ve, las envía y las cancela (RF-06, UP-03, UP-04).')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/invitaciones" => $admin('Invitaciones de colaboradores: solo el dueño las ve, las envía y las cancela (RF-06, UP-03, UP-04).')->whenBlocked(BlockedAccess::Closed),
            "DELETE {$base}/administracion/invitaciones/{invitacion}" => $admin('Invitaciones de colaboradores: solo el dueño las ve, las envía y las cancela (RF-06, UP-03, UP-04).')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/bonos" => $admin('Bonos de la barbería: solo su dueño (UP-03, RF-26).')->whenBlocked(BlockedAccess::Closed),
            "POST {$base}/administracion/bonos" => $admin('Bonos de la barbería: solo su dueño (UP-03, RF-26).')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/bonos/{bono}" => $admin('Bonos de la barbería: solo su dueño (UP-03, RF-26).')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/bonos-vendidos" => $admin('Bonos vendidos en la barbería, con saldo y vigencia: solo su dueño (RF-29, MT-02).')->whenBlocked(BlockedAccess::Closed),
            "GET {$base}/administracion/ingresos" => $admin('Reporte de ingresos de la barbería: solo su dueño (RF-25, PA-11, CO-04, MT-02).')->whenBlocked(BlockedAccess::Closed),
            "PATCH {$base}/administracion/bonos/{bono}" => $admin('Bonos de la barbería: solo su dueño (UP-03, RF-26). Editar, retirar o reactivar.')->whenBlocked(BlockedAccess::Closed),
        ];
    }

    /** The key a route has in the matrix: its methods without HEAD, then its URI. */
    public static function keyOf(string $methods, string $uri): string
    {
        return implode('|', array_diff(explode('|', $methods), ['HEAD'])).' '.$uri;
    }
}
