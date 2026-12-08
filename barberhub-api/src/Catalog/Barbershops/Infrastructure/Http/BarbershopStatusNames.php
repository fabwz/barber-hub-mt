<?php

declare(strict_types=1);

namespace Src\Catalog\Barbershops\Infrastructure\Http;

use Src\Catalog\Barbershops\Domain\ValueObjects\BarbershopStatus;

final class BarbershopStatusNames
{
    /**
     * The name of each status in the API, in Spanish, as the glossary lists them.
     *
     * @var array<string, BarbershopStatus>
     */
    private const array BY_NAME = [
        'activa' => BarbershopStatus::Active,
        'bloqueada' => BarbershopStatus::Blocked,
    ];

    /** The name of the status in the API. */
    public static function of(BarbershopStatus $status): string
    {
        return (string) array_search($status, self::BY_NAME, true);
    }

    /** The status an API name stands for; the name must be one of `names()`. */
    public static function status(string $name): BarbershopStatus
    {
        return self::BY_NAME[$name];
    }

    /**
     * Every name of the API.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::BY_NAME);
    }
}
