<?php

declare(strict_types=1);

namespace Src\Payments\Payments\Application\DTOs;

final readonly class RentSettled
{
    /** Carry what settling the installments of a rent payment did: how many it paid now and whether it unblocked the barbershop. */
    public function __construct(public int $paid, public bool $unblocked) {}
}
