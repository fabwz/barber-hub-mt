# ADR 0020: El pago del alquiler es un concepto propio y se cobra con la pasarela de la plataforma

Estado: aceptada.
Fecha: 4 de diciembre de 2026.

## Contexto

RF-59 pide que el dueño de una barbería bloqueada vea sus cuotas y pague todos los meses pendientes, y que la confirmación llegue solo por el aviso verificado e idempotente de la pasarela (RF-22, PA-03, PA-05), que además desbloquea la barbería en la misma operación (PL-11). El pago de una reserva (`payments`) está ligado a una reserva o a un bono y a la pasarela que eligió cada barbería (PA-02): el alquiler no es de ninguna de las dos cosas.

## Decisión

**Un concepto propio, no una reserva forzada.** `RentPayment` (tabla `rent_payments`, módulo `Payments/Payments`) es un pago de la barbería a la plataforma. Comparte con `Payment` los estados (sin reembolso), los objetos de valor y los puertos de pasarela, verificación de avisos e idempotencia (`webhook_events`), pero no su tabla ni su agregado: meter el alquiler en `payments` habría obligado a anular `reservation_id` y `purchased_voucher_id`, a cambiar la regla «un pago es de una reserva o de un bono» y a mezclar el dinero de los clientes con el de la plataforma en el reporte de ingresos del dueño.

**Qué liquida.** Un pago guarda el conjunto de cuotas que liquida en `rent_payment_installments`, fijado al crearlo, y su monto es la suma de esas cuotas: las **vencidas sin pagar**, que son los meses pendientes (PL-05, PL-06). Una cuota que vence más adelante no se cobra. El aviso que lo aprueba marca pagadas exactamente esas cuotas, aunque otra haya vencido mientras tanto; si queda un mes pendiente, la barbería sigue bloqueada y el dueño paga de nuevo.

**Un pago abierto a la vez.** Un índice único parcial (`WHERE status = 'pending'`) deja a lo sumo un pago de alquiler pendiente por barbería. Si el dueño vuelve a pagar con uno pendiente, se le devuelve ese en lugar de crear otro (la misma idempotencia del botón de pagar de las reservas). Un pago rechazado o fallido no impide el siguiente.

**El pago pendiente vence.** Si el aviso nunca llega (el dueño cerró la página de la pasarela), el pago pendiente no puede devolverse para siempre: el dueño de una barbería bloqueada quedaría atrapado. Al pedir pagar, un pago pendiente de más de `RentPayment::VALIDITY_MINUTES` (30) pasa a `expired` (`vencido` en la API) y se crea uno nuevo; uno más reciente se sigue devolviendo. Los 30 minutos quedan dentro de lo que las pasarelas mantienen abierto un cobro (ninguno de los dos adaptadores fija un límite propio más corto). El pago vencido conserva su cobro: si el aviso que lo aprueba llega tarde, el dinero ya se cobró y **igual liquida las cuotas que sigan pendientes** (`SettleRentInstallments` solo toca las que están pendientes). Si otro pago ya las había pagado, no se tocan y el caso queda en el registro técnico como `rent_payment.installments_already_paid` (esperadas y pagadas ahora), para que alguien devuelva ese dinero: el sistema no reembolsa un alquiler. Un aviso fallido de un pago vencido no hace nada. El índice único parcial no cambia: un pago vencido ya no es `pending`. La fila del pago pendiente se bloquea (`FOR UPDATE`) al pagar, así que el vencimiento y un aviso que lo aprueba se turnan y nunca se pisa una aprobación.

**La pasarela de la plataforma.** Una sola, elegida por `RENT_PAYMENT_GATEWAY` (`onvo` o `paypal`), que `RentGatewayResolver` entrega sin mirar la barbería. Reutiliza los adaptadores existentes y sus credenciales de `.env` (que ya son de la plataforma: la barbería elige el proveedor, no tiene credenciales propias), en modo de pruebas (PA-09). No se agregan secretos nuevos: solo la variable que elige el proveedor. `ChargeRequest` gana un tercer sujeto opcional (`rentPaymentId`) para que el cobro lleve a qué pertenece.

**Solo el aviso confirma.** `PayRent` crea el cobro y nada más; una aprobación que venga en la respuesta del cobro deja el pago pendiente. El aviso se resuelve con el mecanismo de los avisos de pagos: una segunda función de la base, `locate_rent_payment_of_notice`, que busca por proveedor y referencia en `rent_payments`; `ProcessGatewayNotice` prueba primero en `payments` y, si no está, `ProcessRentGatewayNotice` en `rent_payments`. La referencia de un cobro es única en la pasarela, así que los dos nunca se confunden. La consulta del estado (`GET .../alquiler/pagos/{pago_alquiler}`) devuelve lo guardado y no consulta a la pasarela, para que ni siquiera esa ruta confirme nada.

**Una sola transacción con el mismo candado.** El aviso aprobado marca el pago, las cuotas y desbloquea la barbería en la transacción del aviso: `SettleRentInstallments` toma el candado de la fila de la barbería (el de la tarea diaria de bloqueo) y llama a `UnblockBarbershopWithoutPendingRent`, que cuenta de nuevo con el candado tomado. El aviso y la tarea se turnan y terminan consistentes.

**Las rutas** (`owner-rent`, ADR 0019): `GET /barberias/{barberia}/administracion/alquiler`, `POST .../alquiler/pagos` y `GET .../alquiler/pagos/{pago_alquiler}`. Solo el dueño de esa barbería; el operador sigue viendo el estado del alquiler por sus rutas (#302), nunca el medio de pago.

**Registro técnico.** `rent_payment.started` (autor: el dueño) y `rent_payment.settled` (autor: el sistema), con solo estado y monto; el desbloqueo ya queda como `barbershop.unblocked` (sistema).

**Ampliación (#308): lo que el cliente necesita para pagar.** `GET .../alquiler` suma `pasarela` (`onvo` o `paypal`) y `metodos_de_pago` (`tarjeta` y `sinpe_movil` con ONVO; solo `tarjeta` con PayPal), con la misma forma que la reserva y tomados de `RENT_PAYMENT_GATEWAY` por el puerto `RentPaymentChannel` de `Catalog/RentInstallments`, que `PaymentsRentPaymentChannel` implementa preguntando a `QuoteRentPaymentChannel`; sin ellos el cliente no sabe si pedir el formulario de la tarjeta, el de SINPE Móvil o ninguno. Sus `cuotas` pasan a tener `CuotaDeAlquiler` como tipo (antes `unknown[]`). El pago de alquiler suma `vence_el`: mientras está `pendiente`, el instante (`RentPayment::expiresAt`, 30 minutos después de crearse) desde el que volver a pagar crea otro pago en lugar de devolver el mismo; el cliente lo usa para decirle al dueño desde cuándo puede intentarlo de nuevo. Es `null` cuando el pago ya no está pendiente.

## Consecuencias

- Un aviso aprobado tardío de un pago vencido cuyas cuotas ya pagó otro deja un cobro duplicado que el sistema no devuelve: queda solo en el registro técnico.
- Cambiar `RENT_PAYMENT_GATEWAY` no toca los pagos en curso: cada uno sigue con su proveedor.
- La función `locate_rent_payment_of_notice` recorre las barberías igual que la de los pagos de reservas; si el volumen lo exigiera, ambas se resolverían de otra forma a la vez.
- El reporte de ingresos del dueño (RF-25) no suma el alquiler: lee `payments`.
