<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Domain\ValueObjects;

/** Whether the platform lets a barbershop operate: it is blocked while it has an unpaid overdue installment of rent (PL-07, PL-08). */
enum BarbershopStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}
