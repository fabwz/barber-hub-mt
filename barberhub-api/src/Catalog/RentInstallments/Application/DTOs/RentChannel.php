<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\DTOs;

final readonly class RentChannel
{
    /**
     * Carry the gateway the platform charges the rent with and the methods it admits, by their names in the API.
     *
     * @param  list<string>  $methods
     */
    public function __construct(public string $gateway, public array $methods) {}
}
