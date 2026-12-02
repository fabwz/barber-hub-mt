<?php

declare(strict_types=1);

namespace Src\Catalog\OpeningHours\Infrastructure\Closures;

use DateTimeImmutable;
use Src\Catalog\Closures\Application\UseCases\ListClosures;
use Src\Catalog\Closures\Domain\Entities\Closure;
use Src\Catalog\Closures\Domain\ValueObjects\ClosureDate;
use Src\Catalog\OpeningHours\Application\Contracts\ClosedDates;

final class ClosuresClosedDates implements ClosedDates
{
    private ?string $loadedFrom = null;

    /** @var array<string, true> The closed dates from `$loadedFrom` onward. */
    private array $closed = [];

    /** Receive the Closures use case that lists the upcoming closures. */
    public function __construct(private readonly ListClosures $closures) {}

    /**
     * Ask the Closures module whether the barbershop is closed on the date of the moment.
     * A search over many days reads the closures once, from its first date onward, instead of once per day.
     */
    public function isClosedOn(DateTimeImmutable $date): bool
    {
        $day = ClosureDate::fromMoment($date)->value;

        if ($this->loadedFrom === null || $day < $this->loadedFrom) {
            $this->closed = array_fill_keys(array_map(fn (Closure $closure): string => $closure->date->value, $this->closures->execute($date)), true);
            $this->loadedFrom = $day;
        }

        return isset($this->closed[$day]);
    }
}
