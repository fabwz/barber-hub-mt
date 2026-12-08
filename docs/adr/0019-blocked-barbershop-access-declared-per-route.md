# ADR 0019: Lo que permite una barbería bloqueada se declara en cada ruta y lo aplica el middleware de la barbería

Estado: aceptada.
Fecha: 3 de diciembre de 2026.

## Contexto

RF-59 y PL-08 a PL-10 piden que una barbería bloqueada por falta de pago (`barbershops.blocked_at`, ADR 0016) deje de ofrecer sus servicios sin deshacer lo ya confirmado: las rutas públicas, el colaborador y el dueño reciben `barberia-bloqueada`, salvo el dueño en lo del alquiler; el cliente conserva el acceso a lo que ya tiene. Repetir la comprobación en cada caso de uso dejaría la regla en un descuido por ruta nueva.

## Decisión

**Cada ruta con `{barberia}` declara qué deja pasar con la barbería bloqueada, en el segundo argumento del middleware `barbershop`.** `barbershop:<modo>,<acceso>`, con el acceso en el enum `BlockedAccess`:

| Acceso | Quién pasa con la barbería bloqueada |
| --- | --- |
| `closed` | Nadie: público, cliente, colaborador y dueño reciben `barberia-bloqueada`. Es el valor si el argumento falta. |
| `owner-rent` | Solo el dueño: la ventana del alquiler (las rutas llegan en el issue siguiente; el mecanismo y su prueba ya existen). |
| `customer-own` | Solo el cliente, y quien no tiene rol (no tiene nada que ver ni perder): ver lo suyo, cancelar una reserva, salir de una fila, rechazar una oferta y leer un pago. |
| `always` | Todos: los archivos públicos (logo, banner, imágenes de servicios), que no ofrecen nada. |

**La comprobación vive dentro de `ScopeRequestToBarbershop`, no en un middleware aparte.** Va después de resolver la barbería y el rol (sin rol sigue el 404 de UP-06 y el estado de bloqueo no se filtra), y antes del filtro de rol y del 403 del dueño o colaborador en una operación de cliente. Con un middleware aparte, un colaborador que pide `POST /reservas` recibiría `prohibido` y no `barberia-bloqueada` (PL-08: «en cualquier operación»), porque el modo de cliente lo rechaza antes. Un rol que la declaración deja pasar no hace la lectura. La comprobación es **una consulta por petición** (`BlockedBarbershops::isBlocked`, un `EXISTS` sobre `barbershops`, que no tiene política de fila), **sin caché**: desbloquear se ve en la petición siguiente.

**El código HTTP es 409.** Es el que ya usan los errores de estado del recurso (`plazo-vencido`, `bono-vencido`, `oferta-vencida`, `espacio-no-disponible`); 403 queda para «tu rol no alcanza» (`prohibido`) y 404 para «no existe para ti». El tipo estable es `barberia-bloqueada`, de `BarbershopBlockedException` (en `Shared`, porque la lanzan el middleware y casos de uso de varios contextos).

**La matriz de acceso obliga a declararlo.** `RouteRule::whenBlocked(BlockedAccess)` es obligatorio en toda ruta con `{barberia}`, y `RouteAccessGuardTest` falla si la regla no lo declara, si el middleware no lo repite o si ambos difieren. `BlockedBarbershopAccessTest` recorre todas esas rutas con la barbería bloqueada, como las nueve personas de la matriz, y exige lo que cada declaración dice.

**La ruta pública por enlace** (`GET /enlaces/{enlace}`) no lleva `{barberia}`: `GetBarbershopByLink` lanza la misma excepción y no devuelve los datos de la barbería. **Ampliación (#308):** ese 409 lleva solo `nombre` y `ciudad` (`BarbershopBlockedException::ofBarbershop`, que implementa `HasProblemMembers`), los dos datos que el enlace ya mostraba a cualquiera y que el cliente web necesita para decir cuál barbería no está disponible. Nunca el `id`, el teléfono, la dirección, el correo, las redes, el dueño, el enlace ni nada de su operación; el resto de las rutas y los canales siguen sin nombrar la barbería (`BarbershopBlockedException::create()`). El contrato lo declara aparte (`BarbershopBlockedByLink`, con `nombre` y `ciudad` obligatorios) porque es el único 409 de bloqueo que los trae. El directorio no cambia.

**Los procesos sin sesión no pasan por el middleware**: webhooks, expiración de reservas temporales, reembolsos y recordatorios usan `BarbershopProcessScope` y no se ven afectados (PL-10). Dos pruebas lo demuestran, junto con la de #296.

**La lista de espera deja de ofrecer.** `OfferReleasedSpace`, el caso de uso que usan el listener de `SpaceReleased`, la expiración de una oferta, el rechazo y la salida de una fila, no crea ofertas nuevas en una barbería bloqueada (PL-08: ninguna ruta ofrece espacios): el espacio liberado queda público y las filas siguen esperando. Al desbloquear, la siguiente liberación vuelve a ofrecer. Las ofertas ya hechas antes del bloqueo siguen su curso.

**Canales privados de tiempo real.** `AuthorizeAgendaChannel` y `AuthorizeCollaboratorChannel` aplican la misma regla (409 `barberia-bloqueada` a dueño, colaborador y cliente mientras la barbería esté bloqueada); sin rol sigue el 404. El canal de la persona (`usuario.{usuario}`) no cambia.

**La lista de barberías de una persona (RF-43)** suma, de forma aditiva, `bloqueada` y `tiene_actividad`. Esta última solo se calcula para el cliente de una barbería bloqueada (reservas de cualquier estado, bonos pagados o filas activas, preguntados a los tres contextos por un puerto) y es `null` en los demás casos.

## Alternativas descartadas

- **Un middleware aparte.** Ver arriba: el orden con el modo de cliente rompe «el colaborador recibe `barberia-bloqueada` en cualquier operación».
- **Comprobarlo en cada caso de uso.** Una ruta nueva olvidaría la regla; aquí la prueba guardiana falla.
- **Guardar el estado en caché.** Un desbloqueo (PL-11) tardaría en verse.
- **403 como código.** Se confundiría con `prohibido`, que el cliente web usa para «rol insuficiente».

## Consecuencias

- Cada petición a una ruta `closed` cuesta una consulta más (una fila por llave primaria).
- Quien conoce el enlace de una barbería bloqueada ve su nombre y su ciudad en el 409: no es una filtración, porque son los datos que ese mismo enlace entrega mientras la barbería está activa, y `BlockedBarbershopAccessTest` y `PublicBarbershopLinkTest` exigen que no salga nada más.
- Con la barbería bloqueada, una persona sin rol que pide `mis-reservas`, `mis-bonos`, `mis-filas` o `mis-ofertas` sigue recibiendo la lista vacía y no se le da pista del bloqueo; `POST /reservas`, `/bonos/.../compras`, `/filas` y `/reservas/propuesta` le responden 409: son operaciones que ofrecen algo, y el enlace público ya le dice lo mismo.
- El cliente puede cancelar su reserva con la barbería bloqueada; el reembolso del depósito sigue su camino (PL-10). El dueño no puede devolver dinero a mano (`POST /pagos/{pago}/reembolsos` está cerrada): es una operación de la barbería, no del alquiler.
- Ver el detalle de un pago con la barbería bloqueada es de `customer-own`, así que el dueño no lo lee; el cliente sí, porque así confirma un pago ya iniciado (PL-10).
