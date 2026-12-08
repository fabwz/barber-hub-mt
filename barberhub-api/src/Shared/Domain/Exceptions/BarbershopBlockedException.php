<?php

declare(strict_types=1);

namespace Src\Shared\Domain\Exceptions;

final class BarbershopBlockedException extends BusinessRuleException implements HasProblemMembers
{
    private ?string $name = null;

    private ?string $city = null;

    /** Build the exception for a request to a barbershop that the platform blocked for unpaid rent (RF-59, PL-08). It names nothing of the barbershop. */
    public static function create(): self
    {
        return new self('shared.barbershop_blocked');
    }

    /**
     * The same error for the public link, which carries the name and the city of the barbershop and nothing else (RF-59, PL-08): they are what the
     * link already shows anyone, and the customer needs them to know which barbershop is not available. Never the contact, the owner or its operation.
     */
    public static function ofBarbershop(string $name, string $city): self
    {
        $exception = new self('shared.barbershop_blocked');
        $exception->name = $name;
        $exception->city = $city;

        return $exception;
    }

    /** The barbershop is not available: the stable type of RF-59. */
    public function rule(): string
    {
        return 'barberia-bloqueada';
    }

    /**
     * The public identity of the barbershop, only when the link raised the error.
     *
     * @return array{nombre?: string, ciudad?: string}
     */
    public function problemMembers(): array
    {
        return $this->name === null || $this->city === null ? [] : ['nombre' => $this->name, 'ciudad' => $this->city];
    }
}
