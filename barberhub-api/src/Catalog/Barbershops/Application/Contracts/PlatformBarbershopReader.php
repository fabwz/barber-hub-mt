<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Application\Contracts;

use Src\Catalog\Barbershops\Application\DTOs\PlatformBarbershop;
use Src\Catalog\Barbershops\Domain\ValueObjects\BarbershopStatus;
use Src\Shared\Domain\ValueObjects\BarbershopId;

/**
 * The barbershops and their owners as the platform operator reads them (RF-56, PL-03), across barbershops and with none in context. It
 * answers only the data PL-03 allows; the adapter must not read, and so cannot leak, anything else.
 */
interface PlatformBarbershopReader
{
    /**
     * Every barbershop by name, optionally only those in a status and whose name contains the text, ignoring case and accents. When
     * a barbershop has several owners the active one that joined first is shown (UP-05).
     *
     * @return list<PlatformBarbershop>
     */
    public function list(?BarbershopStatus $status, ?string $search): array;

    /** One barbershop, or null when it does not exist. */
    public function find(BarbershopId $id): ?PlatformBarbershop;
}
