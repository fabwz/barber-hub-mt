<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\UseCases;

use DateTimeImmutable;
use Src\Catalog\Barbershops\Application\Contracts\PlatformBarbershopReader;
use Src\Catalog\Barbershops\Application\Contracts\PlatformRentReader;
use Src\Catalog\Barbershops\Application\DTOs\PlatformBarbershopDetail;
use Src\Catalog\Barbershops\Domain\Exceptions\BarbershopNotFoundException;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\BarbershopId;

final readonly class GetPlatformBarbershop
{
    /** Receive the ports that read the barbershops and their rent across barbershops. */
    public function __construct(
        private PlatformBarbershopReader $barbershops,
        private PlatformRentReader $rent,
    ) {}

    /**
     * One barbershop for the platform operator: the data of the list plus its installments of rent (RF-56, PL-03).
     *
     * @throws BarbershopNotFoundException when the identifier is malformed or no barbershop has it
     */
    public function execute(string $barbershopId, DateTimeImmutable $now): PlatformBarbershopDetail
    {
        try {
            $id = new BarbershopId($barbershopId);
        } catch (InvalidValueException) {
            throw BarbershopNotFoundException::create();
        }

        $barbershop = $this->barbershops->find($id) ?? throw BarbershopNotFoundException::create();

        return new PlatformBarbershopDetail($barbershop, $this->rent->of($id, $now));
    }
}
