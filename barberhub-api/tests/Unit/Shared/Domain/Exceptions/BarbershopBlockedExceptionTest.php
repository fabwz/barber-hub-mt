<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Domain\Exceptions;

use PHPUnit\Framework\TestCase;
use Src\Shared\Domain\Exceptions\BarbershopBlockedException;

/** The block of a barbershop (RF-59, PL-08) names nothing of it, except through its public link, which names its name and city and nothing else. */
final class BarbershopBlockedExceptionTest extends TestCase
{
    /** The error of a route or a channel carries no data of the barbershop. */
    public function test_the_error_of_a_route_names_nothing_of_the_barbershop(): void
    {
        $exception = BarbershopBlockedException::create();

        $this->assertSame('barberia-bloqueada', $exception->rule());
        $this->assertSame('shared.barbershop_blocked', $exception->translationKey());
        $this->assertSame([], $exception->problemMembers());
    }

    /** The error of the public link carries exactly the name and the city, in the attributes of the API. */
    public function test_the_error_of_the_link_carries_only_the_name_and_the_city(): void
    {
        $exception = BarbershopBlockedException::ofBarbershop('Barbería Pura Navaja', 'Ciudad Quesada');

        $this->assertSame('barberia-bloqueada', $exception->rule());
        $this->assertSame(['nombre' => 'Barbería Pura Navaja', 'ciudad' => 'Ciudad Quesada'], $exception->problemMembers());
    }
}
