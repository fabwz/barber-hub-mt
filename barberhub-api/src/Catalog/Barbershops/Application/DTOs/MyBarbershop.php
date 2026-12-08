<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\DTOs;

final readonly class MyBarbershop
{
    /**
     * Carry a barbershop of the person together with the role they hold in it and their collaborator profile there, if any. `blocked` tells that the
     * platform blocked it for unpaid rent (PL-09) and `hasActivity`, only for a customer of a blocked barbershop, whether they have reservations, vouchers or
     * rows of the line there; it is null everywhere else, where it does not apply.
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $link,
        public string $role,
        public ?string $collaboratorId,
        public bool $blocked = false,
        public ?bool $hasActivity = null,
    ) {}
}
