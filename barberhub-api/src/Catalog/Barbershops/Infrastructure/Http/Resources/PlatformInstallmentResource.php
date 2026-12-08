<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Http\Resources;

use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Catalog\Barbershops\Application\DTOs\PlatformInstallment;

/**
 * @property-read PlatformInstallment $resource
 */
#[SchemaName('CuotaDeAlquiler')]
final class PlatformInstallmentResource extends JsonResource
{
    /** Wrap one installment of the rent of a barbershop. */
    public function __construct(private readonly PlatformInstallment $installment)
    {
        parent::__construct($installment);
    }

    /**
     * Expose the due day, the amount in colones and whether it was paid.
     *
     * @return array{vence: string, monto: int, estado: 'pendiente'|'pagada'}
     */
    public function toArray(Request $request): array
    {
        return [
            /**
             * Día de vencimiento, `AAAA-MM-DD`.
             *
             * @example 2026-12-10
             */
            'vence' => $this->installment->dueOn,
            /**
             * Monto de la cuota en colones.
             *
             * @example 25000
             */
            'monto' => $this->installment->amount,
            /**
             * `pendiente` o `pagada`.
             *
             * @example pendiente
             */
            'estado' => $this->installment->status === 'paid' ? 'pagada' : 'pendiente',
        ];
    }
}
