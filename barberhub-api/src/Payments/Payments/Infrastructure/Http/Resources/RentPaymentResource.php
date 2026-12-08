<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Infrastructure\Http\Resources;

use DateTimeZone;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Payments\Payments\Application\DTOs\NextAction;
use Src\Payments\Payments\Application\DTOs\NextActionType;
use Src\Payments\Payments\Domain\Entities\RentPayment;
use Src\Payments\Payments\Domain\ValueObjects\PaymentStatus;
use Src\Payments\Payments\Infrastructure\Http\PaymentNames;

/**
 * It names no provider and no data of the method: the owner sees the state and the amount of the payment, never how it was paid.
 *
 * @property-read RentPayment $resource
 */
#[SchemaName('PagoDeAlquiler')]
final class RentPaymentResource extends JsonResource
{
    /** Wrap a rent payment with what the owner does next, if the provider asked for something. */
    public function __construct(private readonly RentPayment $payment, private readonly ?NextAction $nextAction = null)
    {
        parent::__construct($payment);
    }

    /**
     * Expose the payment: its state, the method, the amount in colones, the months it settles and, only right after it is created, the next action.
     *
     * @return array{id: string, estado: string, metodo: string, monto: int, meses: int, motivo: string|null, vence_el: string|null, accion_siguiente: array<string, mixed>|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->payment->id->value,
            /** Estado del pago: `pendiente`, `aprobado`, `rechazado`, `fallido` o `vencido` (siguió pendiente más de 30 minutos y se creó otro; si su aprobación llega tarde, igual paga las cuotas que sigan pendientes). Las cuotas se pagan y la barbería se desbloquea solo cuando queda `aprobado`, por el aviso verificado de la pasarela. */
            'estado' => PaymentNames::status($this->payment->status),
            /** Medio de pago: `tarjeta` o `sinpe_movil`. */
            'metodo' => PaymentNames::method($this->payment->method),
            /** Colones cobrados: la suma de las cuotas vencidas que liquida. */
            'monto' => $this->payment->amount->colones,
            /** Cuotas (meses) que liquida este pago, fijadas al crearlo. */
            'meses' => count($this->payment->installmentIds),
            /**
             * Motivo del rechazo o del fallo, siempre en español y con lo que el dueño puede hacer; nulo en los demás estados.
             *
             * @example El banco rechazó el pago. Pruebe con otra tarjeta o con otro método.
             */
            'motivo' => $this->payment->failureReason,
            /** Instante desde el que un pago `pendiente` deja de reutilizarse: si el dueño no completó el pago hasta entonces, pagar de nuevo crea otro. ISO 8601 con el desfase de Costa Rica (-06:00); nulo si el pago ya no está pendiente. Ejemplo: 2030-03-01T08:30:00-06:00. */
            'vence_el' => $this->payment->status === PaymentStatus::Pending ? $this->payment->expiresAt()->setTimezone(new DateTimeZone((string) config('app.timezone')))->format(DATE_ATOM) : null,
            /** Solo al crear el pago: `redireccion` con la `url` a la que va el dueño a pagar o a verificar su tarjeta, o `instrucciones` con el `numero_destino` y el `monto` exacto de la transferencia SINPE Móvil. */
            'accion_siguiente' => $this->nextAction === null ? null : $this->nextActionToArray($this->nextAction),
        ];
    }

    /**
     * The next action as the API shows it.
     *
     * @return array<string, mixed>
     */
    private function nextActionToArray(NextAction $action): array
    {
        return match ($action->type) {
            NextActionType::Redirect => ['tipo' => 'redireccion', 'url' => $action->value],
            NextActionType::Instructions => ['tipo' => 'instrucciones', 'numero_destino' => $action->value, 'monto' => $action->amount?->colones],
        };
    }
}
