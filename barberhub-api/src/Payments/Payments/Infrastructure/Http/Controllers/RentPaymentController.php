<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Http\Controllers;

use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Src\Payments\Payments\Application\Exceptions\PaymentRequestRejectedException;
use Src\Payments\Payments\Application\Exceptions\PaymentServiceUnavailableException;
use Src\Payments\Payments\Application\UseCases\GetRentPayment;
use Src\Payments\Payments\Application\UseCases\PayRent;
use Src\Payments\Payments\Infrastructure\Http\Requests\PayRentRequest;
use Src\Payments\Payments\Infrastructure\Http\Resources\RentPaymentResource;
use Src\Shared\Domain\Contracts\Clock;
use Src\Shared\Infrastructure\Http\Problem\ProblemDetailsRenderer;

#[Group('Alquiler', 'Cuotas del alquiler de la barbería a la plataforma, meses pendientes y su pago, a cargo del dueño.')]
final readonly class RentPaymentController
{
    /** Receive the port that tells the current instant. */
    public function __construct(private Clock $clock) {}

    /** Pay the pending months of the rent. */
    #[Endpoint(
        title: 'Pagar el alquiler',
        description: 'Solo el dueño (RF-59, PL-06), también con la barbería bloqueada. Crea un solo cobro en la pasarela activa de la plataforma (una configuración de la plataforma, no la que la barbería eligió para sus reservas) por **todos** los meses pendientes: la suma de las cuotas vencidas sin pagar; una cuota que vence más adelante no se cobra. Con `metodo` `tarjeta` o `sinpe_movil`, el cuerpo lleva solo los campos que esa pasarela exige para el medio (`token`, o `telefono`, `identificacion` y `tipo_identificacion`); el número de la tarjeta nunca llega a este servidor y el monto, las cuotas y la barbería nunca vienen del cuerpo. Responde 201 con el pago; `accion_siguiente` dice qué hace el dueño (ir a una página o transferir por SINPE Móvil el monto exacto). Este cobro no paga las cuotas ni desbloquea la barbería: eso lo hace solo el aviso verificado e idempotente de la pasarela (PA-03, RF-22); la redirección del navegador no cambia nada. El cliente consulta el estado con `GET /barberias/{barberia}/administracion/alquiler/pagos/{pago_alquiler}` hasta que el pago queda `aprobado`. `vence_el` dice desde cuándo un pago `pendiente` deja de reutilizarse: hasta entonces pagar de nuevo devuelve ese mismo pago y, pasada esa hora, crea otro. Si la barbería ya tiene un pago de alquiler `pendiente` de hace menos de 30 minutos, devuelve ese pago con 200 y no cobra otra vez; uno más antiguo (la persona cerró la página de la pasarela sin pagar) pasa a `vencido` y se crea uno nuevo con 201, así que el dueño de una barbería bloqueada nunca queda atrapado. Si la aprobación de un pago vencido llega tarde, igual liquida las cuotas que sigan pendientes. Un pago `rechazado` trae el `motivo`, deja las cuotas pendientes y se puede reintentar. Sin meses pendientes responde 409 `conflicto`. Si la pasarela no responde o rechaza nuestras credenciales responde 503 `servicio-no-disponible` (si no llegó a crear el cobro el pago queda `fallido`; si falló al confirmarlo queda `pendiente` y no se vuelve a cobrar solo); si no acepta los datos, 422 `datos-invalidos`. Un método que la pasarela de la plataforma no admite responde 422 `datos-invalidos` en `metodo`. Todo cobro corre en el modo de pruebas de la pasarela (PA-09). Un colaborador o un cliente recibe 403 `prohibido` (409 `barberia-bloqueada` si la barbería está bloqueada); quien no tiene rol en la barbería, incluido el operador de plataforma, 404 `no-encontrado`.',
    )]
    #[ApiResponse(status: 201, description: 'El pago creado: su estado y lo que la persona hace para pagar (`accion_siguiente`).', type: RentPaymentResource::class)]
    #[ApiResponse(status: 200, description: 'El pago pendiente que ya existía, sin cobrar otra vez.', type: RentPaymentResource::class)]
    public function store(PayRentRequest $request, PayRent $payRent): JsonResponse
    {
        $outcome = $payRent->execute($request->toCommand(), $this->clock->now());

        // The payment is already saved: the 503 and the 422 are responses, not exceptions, so the transaction of the request commits.
        if ($outcome->gatewayUnavailable || $outcome->requestRejected) {
            $renderer = new ProblemDetailsRenderer;

            return $renderer($outcome->requestRejected ? PaymentRequestRejectedException::create() : PaymentServiceUnavailableException::create());
        }

        return new RentPaymentResource($outcome->payment, $outcome->nextAction)
            ->response()
            ->setStatusCode($outcome->created ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /** Show a rent payment as it is stored. */
    #[Endpoint(
        title: 'Consultar un pago de alquiler',
        description: 'Solo el dueño (RF-59). Devuelve el pago de alquiler tal como está guardado y no consulta a la pasarela ni cambia nada: solo el aviso verificado de la pasarela lo aprueba, paga las cuotas y desbloquea la barbería, así que el cliente espera aquí la confirmación y no la da por hecha (PA-03). Un pago `pendiente` sigue esperando el aviso y trae `vence_el`; `aprobado` quiere decir que las cuotas ya están pagadas y la barbería desbloqueada; `rechazado` y `fallido` dejan las cuotas pendientes y permiten pagar de nuevo; `vencido` es un pago pendiente que pasó de 30 minutos y fue reemplazado por uno nuevo. Un pago inexistente o de otra barbería responde 404 `no-encontrado`. Un colaborador o un cliente recibe 403 `prohibido` (409 `barberia-bloqueada` si la barbería está bloqueada).',
    )]
    public function show(string $barberia, string $pago_alquiler, GetRentPayment $getRentPayment): RentPaymentResource
    {
        return new RentPaymentResource($getRentPayment->execute($pago_alquiler));
    }
}
