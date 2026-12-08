<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Http\Resources;

use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Catalog\Barbershops\Application\DTOs\PlatformBarbershopDetail;
use Src\Catalog\Barbershops\Infrastructure\Http\BarbershopStatusNames;

/**
 * @property-read PlatformBarbershopDetail $resource
 */
#[SchemaName('BarberiaDePlataformaConCuotas')]
final class PlatformBarbershopDetailResource extends JsonResource
{
    /** Wrap the detail of a barbershop for the operator. */
    public function __construct(private readonly PlatformBarbershopDetail $detail)
    {
        parent::__construct($detail);
    }

    /**
     * Expose the same fields as the list plus the installments of rent. The phone of the barbershop is not among them (PL-03).
     *
     * @return array{id: string, nombre: string, ciudad: string, enlace: string, estado: string, dueno: array{nombre: string, correo: string, telefono: string|null}|null, meses_pendientes: int, cuotas: AnonymousResourceCollection}
     */
    public function toArray(Request $request): array
    {
        $barbershop = $this->detail->barbershop;
        $owner = $barbershop->owner;

        return [
            'id' => $barbershop->id,
            'nombre' => $barbershop->name,
            'ciudad' => $barbershop->city,
            'enlace' => $barbershop->link,
            /** `activa` o `bloqueada`. */
            'estado' => BarbershopStatusNames::of($barbershop->status),
            /** Dueño de la barbería: si hubiera más de uno, el activo más antiguo. `null` solo si no tuviera ninguno. */
            'dueno' => $owner === null ? null : [
                'nombre' => $owner->name,
                'correo' => $owner->email,
                'telefono' => $owner->phone,
            ],
            /** Cuotas vencidas sin pagar; una que vence hoy todavía no cuenta. */
            'meses_pendientes' => $this->detail->rent->pendingMonths,
            /** Cuotas del alquiler, la de vencimiento más reciente primero. */
            'cuotas' => PlatformInstallmentResource::collection($this->detail->rent->installments),
        ];
    }
}
