<?php

declare(strict_types=1);

namespace Src\Reservations\Reservations\Application\UseCases;

use Src\Reservations\Reservations\Application\Contracts\CustomerDirectory;
use Src\Reservations\Reservations\Domain\Contracts\ReservationRepository;
use Src\Reservations\Reservations\Domain\ValueObjects\CustomerMembershipId;
use Src\Reservations\Reservations\Domain\ValueObjects\ReservationFilter;
use Src\Shared\Domain\ValueObjects\PageRequest;

final readonly class HasCustomerReservations
{
    /** Receive the reservation repository and the port that finds the customer role of a person. */
    public function __construct(private ReservationRepository $reservations, private CustomerDirectory $customers) {}

    /**
     * Whether the person has any reservation, of any status, in the current barbershop (PL-09). It reads one row of the listing of their own reservations and
     * creates nothing; a person without a customer role has none.
     */
    public function execute(string $userId): bool
    {
        $membershipId = $this->customers->find($userId);

        return $membershipId !== null
            && $this->reservations->page(new ReservationFilter(new CustomerMembershipId($membershipId)), new PageRequest(1, 1))->total > 0;
    }
}
