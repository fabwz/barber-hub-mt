<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Http\Resources;

use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Catalog\Barbershops\Application\DTOs\PlatformBarbershopEntry;
use Src\Catalog\Barbershops\Infrastructure\Http\BarbershopStatusNames;

/**
 * @property-read PlatformBarbershopEntry $resource
 */
#[SchemaName('BarberiaDePlataforma')]
final class PlatformBarbershopResource extends JsonResource
{
    /** Wrap a barbershop of the operator's list. */
    public function __construct(private readonly PlatformBarbershopEntry $entry)
    {
        parent::__construct($entry);
    }

    /**
     * Expose exactly what PL-03 allows the operator to see: the barbershop (without its phone), its owner and its pending months of rent.
     * Never services, reservations, payments, vouchers, customers or collaborators.
     *
     * @return array{id: string, nombre: string, ciudad: string, enlace: string, estado: string, dueno: array{nombre: string, correo: string, telefono: string|null}|null, meses_pendientes: int}
     */
    public function toArray(Request $request): array
    {
        $barbershop = $this->entry->barbershop;
        $owner = $barbershop->owner;

        return [
            /** Identificador de la barbería; sirve en `GET /plataforma/barberias/{inquilino}`. */
            'id' => $barbershop->id,
            'nombre' => $barbershop->name,
            'ciudad' => $barbershop->city,
            /** Enlace público de la barbería. */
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
            'meses_pendientes' => $this->entry->pendingMonths,
        ];
    }
}
