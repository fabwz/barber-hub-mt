<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Infrastructure\Http\Resources;

use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Catalog\RentInstallments\Application\DTOs\RentInstallmentSummary;

/**
 * @property-read RentInstallmentSummary $resource
 */
#[SchemaName('CuotaDeAlquiler')]
final class RentInstallmentResource extends JsonResource
{
    /** Wrap one installment of the rent of the barbershop. */
    public function __construct(private readonly RentInstallmentSummary $installment)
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
