<?php

declare(strict_types=1);

namespace Src\Catalog\RentInstallments\Application\Contracts;

use Src\Catalog\RentInstallments\Application\DTOs\RentChannel;

interface RentPaymentChannel
{
    /** Tell the gateway the platform charges the rent with and the methods it admits (RF-59). */
    public function current(): RentChannel;
}
