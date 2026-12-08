<?php

declare(strict_types=1);

namespace Src\Shared\Domain\ValueObjects;

/**
 * What a route of a barbershop lets through while the barbershop is blocked for unpaid rent (RF-59, PL-08, PL-09). Every route with
 * `{barberia}` declares one, so a new route cannot be left open to a blocked barbershop by forgetting it: the permission matrix and its
 * guard test demand the declaration.
 */
enum BlockedAccess: string
{
    /** Nobody: the answer is `barberia-bloqueada` for the public, the customer, the collaborator and the owner (the default). */
    case Closed = 'closed';

    /** Only the owner: the window of the rent, where they see their installments and pay them (PL-08, PL-11). */
    case OwnerRent = 'owner-rent';

    /**
     * Only the customer, and only to look after what they already have: see it, cancel it or leave the line (PL-09). A person without a role goes through too:
     * they own nothing there, so they find the empty list or the 404 they always found, and the block is not given away to them (UP-06).
     */
    case CustomerOwn = 'customer-own';

    /** Everybody, blocked or not: static files such as the logo, which offer nothing. */
    case Always = 'always';

    /** Whether a person with that role (none for the public or a person without a role) gets through to a blocked barbershop. */
    public function allows(?string $role): bool
    {
        return match ($this) {
            self::Closed => false,
            self::OwnerRent => $role === 'owner',
            self::CustomerOwn => $role === 'customer' || $role === null,
            self::Always => true,
        };
    }
}
