<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Infrastructure\Http\Controllers;

use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Src\Catalog\RentInstallments\Application\UseCases\GetOwnRent;
use Src\Catalog\RentInstallments\Infrastructure\Http\Resources\OwnRentResource;
use Src\Shared\Domain\Contracts\Clock;

#[Group('Alquiler', 'Cuotas del alquiler de la barbería a la plataforma, meses pendientes y su pago, a cargo del dueño.')]
final readonly class OwnRentController
{
    /** Receive the port that tells the current instant. */
    public function __construct(private Clock $clock) {}

    /** Show the rent of the barbershop to its owner. */
    #[Endpoint(
        title: 'Consultar el alquiler de la barbería',
        description: 'Solo el dueño de la barbería (RF-59, PL-06), también con la barbería bloqueada: es la única ventana que el bloqueo le deja abierta (PL-08). Trae `meses_pendientes` (las cuotas vencidas sin pagar, contadas; una que vence hoy, en hora de Costa Rica, todavía no cuenta), `monto_pendiente` (colones que liquida un pago ahora: la suma de esas cuotas, con el IVA de 13 % incluido), `puede_pagar` (verdadero solo si hay meses pendientes) y `cuotas`, todas, la de vencimiento más reciente primero, con `vence`, `monto` y `estado` (`pendiente` o `pagada`), más `pasarela` (`onvo` o `paypal`) y `metodos_de_pago` (`tarjeta` y `sinpe_movil` con ONVO, solo `tarjeta` con PayPal): la pasarela con la que la plataforma cobra el alquiler, que no es la que la barbería eligió para sus reservas, para que el cliente sepa qué pedir antes de pagar. Una barbería sin pendientes responde 200 con `meses_pendientes` en 0 y `puede_pagar` en falso. Un colaborador o un cliente recibe 403 `prohibido` (409 `barberia-bloqueada` si la barbería está bloqueada); quien no tiene rol en la barbería, incluido el operador de plataforma, 404 `no-encontrado`. Nunca trae el medio con que el dueño pagó.',
    )]
    public function show(GetOwnRent $getOwnRent): OwnRentResource
    {
        return new OwnRentResource($getOwnRent->execute($this->clock->now()));
    }
}
