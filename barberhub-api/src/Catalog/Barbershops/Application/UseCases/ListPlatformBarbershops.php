<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\UseCases;

use DateTimeImmutable;
use Src\Catalog\Barbershops\Application\Contracts\PlatformBarbershopReader;
use Src\Catalog\Barbershops\Application\Contracts\PlatformRentReader;
use Src\Catalog\Barbershops\Application\DTOs\PlatformBarbershop;
use Src\Catalog\Barbershops\Application\DTOs\PlatformBarbershopEntry;
use Src\Catalog\Barbershops\Domain\ValueObjects\BarbershopStatus;

final readonly class ListPlatformBarbershops
{
    /** Receive the ports that read the barbershops and their rent across barbershops. */
    public function __construct(
        private PlatformBarbershopReader $barbershops,
        private PlatformRentReader $rent,
    ) {}

    /**
     * Every barbershop for the platform operator, by name, with its status, its owner and its pending months of rent (RF-56, PL-03). A
     * status or a text that matches none gives an empty list. Two reads in all, whatever the number of barbershops.
     *
     * @return list<PlatformBarbershopEntry>
     */
    public function execute(?BarbershopStatus $status, ?string $search, DateTimeImmutable $now): array
    {
        $pending = $this->rent->pendingMonthsOfAll($now);

        return array_map(
            static fn (PlatformBarbershop $barbershop): PlatformBarbershopEntry => new PlatformBarbershopEntry($barbershop, $pending[$barbershop->id] ?? 0),
            $this->barbershops->list($status, $search),
        );
    }
}
