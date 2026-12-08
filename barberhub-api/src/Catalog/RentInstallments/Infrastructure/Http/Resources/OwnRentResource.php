<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Infrastructure\Http\Resources;

use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Catalog\RentInstallments\Application\DTOs\OwnRent;

/**
 * @property-read OwnRent $resource
 */
#[SchemaName('AlquilerDeLaBarberia')]
final class OwnRentResource extends JsonResource
{
    /** Wrap the rent of the barbershop as its owner sees it. */
    public function __construct(private readonly OwnRent $rent)
    {
        parent::__construct($rent);
    }

    /**
     * Expose the pending months, what paying them costs, whether paying is possible, the installments and how the platform charges the rent.
     *
     * @return array{meses_pendientes: int, monto_pendiente: int, puede_pagar: bool, cuotas: AnonymousResourceCollection, pasarela: string, metodos_de_pago: list<string>}
     */
    public function toArray(Request $request): array
    {
        return [
            /** Cuotas vencidas sin pagar; las que vencen más adelante no cuentan todavía. */
            'meses_pendientes' => $this->rent->pendingMonths,
            /** Colones que liquida un pago ahora: la suma de las cuotas vencidas sin pagar. */
            'monto_pendiente' => $this->rent->pendingAmount,
            /** Verdadero solo si hay meses pendientes: sin ellos no hay nada que pagar. */
            'puede_pagar' => $this->rent->pendingMonths > 0,
            /** Todas las cuotas, la de vencimiento más reciente primero. */
            'cuotas' => RentInstallmentResource::collection($this->rent->installments),
            /** Pasarela con la que la plataforma cobra el alquiler: `onvo` o `paypal`. Es la de la plataforma, nunca la que la barbería eligió para sus reservas. Ejemplo: onvo. */
            'pasarela' => $this->rent->channel->gateway,
            /** Métodos de pago que admite esa pasarela: `tarjeta` y `sinpe_movil` con ONVO, solo `tarjeta` con PayPal. Ejemplo: ["tarjeta","sinpe_movil"]. */
            'metodos_de_pago' => $this->rent->channel->methods,
        ];
    }
}
