<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\DTOs;

use Src\Catalog\Barbershops\Domain\ValueObjects\BarbershopStatus;

final readonly class PlatformBarbershop
{
    /** Carry the data of a barbershop the platform operator may see (PL-03): never its phone, services, reservations or people. */
    public function __construct(
        public string $id,
        public string $name,
        public string $city,
        public string $link,
        public BarbershopStatus $status,
        public ?PlatformOwner $owner,
    ) {}
}
