<?php

declare(strict_types=1);

namespace Src\Waitlist\Entries\Application\UseCases;

use Src\Waitlist\Entries\Application\Contracts\CustomerMemberships;
use Src\Waitlist\Entries\Domain\Contracts\WaitlistEntryRepository;
use Src\Waitlist\Entries\Domain\ValueObjects\CustomerMembershipId;

final readonly class HasCustomerLineEntries
{
    /** Receive the repository and the port that finds the customer role of a person. */
    public function __construct(private WaitlistEntryRepository $entries, private CustomerMemberships $customers) {}

    /**
     * Whether the person has an active row (waiting or offered) in the current barbershop (PL-09), which is what their own list of rows shows. It creates
     * nothing; a person without a customer role has none.
     */
    public function execute(string $userId): bool
    {
        $membershipId = $this->customers->find($userId);

        return $membershipId !== null && $this->entries->countActiveOfCustomer(new CustomerMembershipId($membershipId)) > 0;
    }
}
