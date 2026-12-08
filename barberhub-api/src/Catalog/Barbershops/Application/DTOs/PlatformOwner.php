<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\DTOs;

final readonly class PlatformOwner
{
    /** Carry the three data of an owner the platform operator may see: name, email and phone (PL-03). */
    public function __construct(
        public string $name,
        public string $email,
        public ?string $phone,
    ) {}
}
