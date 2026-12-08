<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Http\Controllers;

use Dedoc\Scramble\Attributes\Endpoint;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Src\Catalog\Barbershops\Application\UseCases\GetPlatformBarbershop;
use Src\Catalog\Barbershops\Application\UseCases\ListPlatformBarbershops;
use Src\Catalog\Barbershops\Infrastructure\Http\Requests\ListPlatformBarbershopsRequest;
use Src\Catalog\Barbershops\Infrastructure\Http\Resources\PlatformBarbershopDetailResource;
use Src\Catalog\Barbershops\Infrastructure\Http\Resources\PlatformBarbershopResource;
use Src\Shared\Domain\Contracts\Clock;

#[Group('Barberías de la plataforma', 'Las barberías, su dueño y su alquiler, solo para el operador de plataforma.')]
final readonly class PlatformBarbershopController
{
    /** Receive the clock that gives the day the pending months are counted at. */
    public function __construct(private Clock $clock) {}

    /** List every barbershop for the platform operator. */
    #[Endpoint(
        title: 'Listar las barberías como operador',
        description: 'Solo el operador de plataforma (RF-56, PL-03). Lista todas las barberías por nombre, sin paginar. Cada una trae `id`, `nombre`, `ciudad`, `enlace`, `estado` (`activa` o `bloqueada`), `dueno` (`nombre`, `correo` y `telefono`) y `meses_pendientes` (cuotas vencidas sin pagar; una que vence hoy, en hora de Costa Rica, todavía no cuenta). Nunca trae el teléfono de la barbería, servicios, reservas, pagos de clientes, bonos, clientes ni colaboradores. `estado` filtra por estado y `buscar` por nombre, sin distinguir mayúsculas ni tildes; un filtro sin resultados responde una lista vacía. Si una barbería tuviera más de un dueño se muestra el activo más antiguo. Responde 401 `no-autenticado` sin token y 403 `prohibido` a toda cuenta que no sea operador.',
    )]
    public function index(ListPlatformBarbershopsRequest $request, ListPlatformBarbershops $listPlatformBarbershops): AnonymousResourceCollection
    {
        return PlatformBarbershopResource::collection($listPlatformBarbershops->execute($request->status(), $request->search(), $this->clock->now()));
    }

    /** Show one barbershop with its installments of rent for the platform operator. */
    #[Endpoint(
        title: 'Ver una barbería como operador',
        description: 'Solo el operador de plataforma (RF-56, PL-03). Trae los mismos datos del listado y `cuotas`, las cuotas del alquiler de la barbería con `vence`, `monto` (colones) y `estado` (`pendiente` o `pagada`), la de vencimiento más reciente primero. No trae el teléfono de la barbería ni nada de su operación. `{inquilino}` es el identificador de la barbería (no `{barberia}`: el operador no actúa dentro de una barbería); una barbería que no existe responde 404 `no-encontrado`. Responde 401 `no-autenticado` sin token y 403 `prohibido` a toda cuenta que no sea operador.',
    )]
    public function show(string $inquilino, GetPlatformBarbershop $getPlatformBarbershop): PlatformBarbershopDetailResource
    {
        return new PlatformBarbershopDetailResource($getPlatformBarbershop->execute($inquilino, $this->clock->now()));
    }
}
